<?php

namespace Tests\Feature;

use App\Mail\AlertasResumenMail;
use App\Models\AlertaNotificacion;
use App\Models\Hardware;
use App\Models\Mantenimiento;
use App\Models\Tecnico;
use App\Models\Ubicacion;
use App\Models\User;
use App\Services\AlertasInventario;
use App\Services\MantenimientoBackfill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MantenimientoProgramacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_consulta_cannot_mutate_mantenimientos(): void
    {
        $this->seed();
        $consulta = User::where('email', 'consulta@inventario.local')->firstOrFail();
        $mant = Mantenimiento::query()->firstOrFail();

        $this->actingAs($consulta)->get(route('mant.create', 'DL3420-IND-001'))->assertForbidden();
        $this->actingAs($consulta)->post(route('mant.store', 'DL3420-IND-001'), [
            'mantenimiento_fecha' => '2026-12-11',
        ])->assertForbidden();
        $this->actingAs($consulta)->get(route('mant.edit', $mant->mantenimiento_Id))->assertForbidden();
        $this->actingAs($consulta)->put(route('mant.update', $mant->mantenimiento_Id), [
            'tipo' => 'correctivo',
        ])->assertForbidden();
        $this->actingAs($consulta)->patch(route('mant.estado', $mant->mantenimiento_Id), [
            'estado' => 'en_proceso',
        ])->assertForbidden();
        $this->actingAs($consulta)->delete(route('mant.destroy', $mant->mantenimiento_Id))->assertForbidden();

        $this->actingAs($consulta)
            ->get(route('hardware.show', 'DL3420-IND-001'))
            ->assertOk()
            ->assertDontSee('Registrar mantenimiento');
    }

    public function test_valid_and_invalid_state_transitions(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@inventario.local')->firstOrFail();

        $this->actingAs($admin)->post(route('mant.store', 'DL3420-IND-001'), [
            'estado' => 'programado',
            'tipo' => 'preventivo',
            'fecha_programada' => now()->addDays(10)->toDateString(),
            'tecnico_nuevo' => 'Técnico Agenda',
        ])->assertRedirect();

        $mant = Mantenimiento::where('estado', 'programado')->latest('mantenimiento_Id')->firstOrFail();

        $this->actingAs($admin)
            ->patch(route('mant.estado', $mant->mantenimiento_Id), ['estado' => 'completado'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('programado', $mant->fresh()->estado);

        $this->actingAs($admin)
            ->patch(route('mant.estado', $mant->mantenimiento_Id), ['estado' => 'en_proceso'])
            ->assertRedirect()
            ->assertSessionHas('ok');
        $this->assertSame('en_proceso', $mant->fresh()->estado);

        $this->actingAs($admin)
            ->patch(route('mant.estado', $mant->mantenimiento_Id), [
                'estado' => 'completado',
                'fecha_realizacion' => now()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('ok');
        $this->assertSame('completado', $mant->fresh()->estado);

        $this->actingAs($admin)
            ->patch(route('mant.estado', $mant->mantenimiento_Id), ['estado' => 'en_proceso'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('completado', $mant->fresh()->estado);

        $this->actingAs($admin)
            ->delete(route('mant.destroy', $mant->mantenimiento_Id))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('Mantenimiento', ['mantenimiento_Id' => $mant->mantenimiento_Id]);
    }

    public function test_programado_with_past_date_is_shown_as_vencido(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@inventario.local')->firstOrFail();

        $mant = Mantenimiento::create([
            'Hw_Serial' => 'DL3420-IND-001',
            'tipo' => 'correctivo',
            'estado' => 'programado',
            'fecha_programada' => now()->subDay()->toDateString(),
            'mantenimiento_fecha' => now()->subDay()->toDateString(),
            'diagnostico_reservado' => false,
        ]);

        $this->assertSame('vencido', $mant->estadoVisible());
        $this->assertSame('programado', $mant->fresh()->estado);

        $this->actingAs($admin)
            ->get(route('mant.show', $mant->mantenimiento_Id))
            ->assertOk()
            ->assertSee('Vencido');
    }

    public function test_existing_rows_migrate_as_completado_without_losing_data(): void
    {
        $this->seed();

        $id = DB::table('Mantenimiento')->insertGetId([
            'Hw_Serial' => 'DL3420-IND-001',
            'mantenimiento_fecha' => '2024-03-02',
            'mantenimiento_Realiza' => 'Técnico histórico',
            'mantenimiento_Recibe' => 'Ana',
            'mantenimiento_Observaciones' => 'Registro previo a la programación.',
            'mantenimiento_RFE_C' => true,
        ], 'mantenimiento_Id');

        MantenimientoBackfill::run();

        $row = DB::table('Mantenimiento')->where('mantenimiento_Id', $id)->first();
        $this->assertSame('completado', $row->estado);
        $this->assertSame('preventivo', $row->tipo);
        $this->assertSame('2024-03-02', substr((string) $row->fecha_realizacion, 0, 10));
        $this->assertSame('2024-03-02', substr((string) $row->fecha_programada, 0, 10));
        $this->assertSame('Técnico histórico', $row->mantenimiento_Realiza);
        $this->assertSame('Registro previo a la programación.', $row->mantenimiento_Observaciones);
        $this->assertFalse((bool) $row->diagnostico_reservado);
        $this->assertNotNull($row->tecnico_id);
    }

    public function test_consulta_sees_status_and_hides_reserved_diagnosis(): void
    {
        $this->seed();
        $consulta = User::where('email', 'consulta@inventario.local')->firstOrFail();

        $abierto = Mantenimiento::create([
            'Hw_Serial' => 'DL3420-IND-001',
            'tipo' => 'preventivo',
            'estado' => 'programado',
            'fecha_programada' => now()->addDays(5)->toDateString(),
            'mantenimiento_fecha' => now()->addDays(5)->toDateString(),
            'diagnostico' => 'Diagnóstico visible',
            'actividades_realizadas' => 'Limpieza visible',
            'diagnostico_reservado' => false,
        ]);
        $reservado = Mantenimiento::create([
            'Hw_Serial' => 'DL3420-IND-001',
            'tipo' => 'correctivo',
            'estado' => 'programado',
            'fecha_programada' => now()->addDays(6)->toDateString(),
            'mantenimiento_fecha' => now()->addDays(6)->toDateString(),
            'diagnostico' => 'Diagnóstico interno reservado',
            'actividades_realizadas' => 'Actividad interna reservada',
            'diagnostico_reservado' => true,
        ]);

        $this->actingAs($consulta)
            ->get(route('mant.show', $abierto->mantenimiento_Id))
            ->assertOk()
            ->assertSee('Programado')
            ->assertSee('Fecha programada')
            ->assertSee('Diagnóstico visible')
            ->assertDontSee('Fecha de entrega')
            ->assertDontSee('Fecha de ingreso');

        $this->actingAs($consulta)
            ->get(route('mant.show', $reservado->mantenimiento_Id))
            ->assertOk()
            ->assertSee('Programado')
            ->assertDontSee('Diagnóstico interno reservado')
            ->assertDontSee('Actividad interna reservada');

        $html = view('mantenimiento.pdf', [
            'mantenimiento' => $reservado->load(['hardware.usuarioInv', 'hardware.modelo.marca', 'fotos', 'tecnico']),
            'checks' => [],
            'mostrarDiagnostico' => $reservado->diagnosticoVisiblePara($consulta),
        ])->render();

        $this->assertStringNotContainsString('Diagnóstico interno reservado', $html);
        $this->assertStringNotContainsString('Fecha de entrega', $html);
        $this->assertStringNotContainsString('Fecha de ingreso', $html);
        $this->assertStringNotContainsString('Hw_FechaEntrega', $html);
        $this->assertStringNotContainsString('Hw_FechaIngresoInventario', $html);

        $this->actingAs($consulta)
            ->get(route('mant.pdf', $reservado->mantenimiento_Id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_scheduled_alerts_include_maintenance_id_and_do_not_duplicate(): void
    {
        Mail::fake();
        config([
            'alerts.email_enabled' => true,
            'alerts.email_recipients' => 'practicante.infra@induma.com.co',
            'alerts.warn_days' => 30,
            'alerts.critical_days' => 15,
        ]);
        $this->seed();

        $uno = Mantenimiento::create([
            'Hw_Serial' => 'DL3420-IND-001',
            'tipo' => 'preventivo',
            'estado' => 'programado',
            'fecha_programada' => now()->addDays(10)->toDateString(),
            'mantenimiento_fecha' => now()->addDays(10)->toDateString(),
            'diagnostico_reservado' => false,
        ]);
        $dos = Mantenimiento::create([
            'Hw_Serial' => 'DL3420-IND-001',
            'tipo' => 'correctivo',
            'estado' => 'programado',
            'fecha_programada' => now()->addDays(20)->toDateString(),
            'mantenimiento_fecha' => now()->addDays(20)->toDateString(),
            'diagnostico_reservado' => false,
        ]);

        $items = app(AlertasInventario::class)->items();
        $programados = $items->where('tipo', 'mantenimiento_programado');
        $this->assertTrue($programados->contains(fn ($item) => (int) $item['mantenimiento_id'] === (int) $uno->mantenimiento_Id));
        $this->assertTrue($programados->contains(fn ($item) => (int) $item['mantenimiento_id'] === (int) $dos->mantenimiento_Id));

        $svc = app(AlertasInventario::class);
        $svc->notificarAdmins();
        $primera = AlertaNotificacion::query()->where('tipo', 'mantenimiento_programado')->count();
        $this->assertSame(2, $primera);

        $svc->notificarAdmins();
        $this->assertSame(2, AlertaNotificacion::query()->where('tipo', 'mantenimiento_programado')->count());
        Mail::assertSent(AlertasResumenMail::class);
    }

    public function test_cycle_alert_ignores_future_scheduled_maintenance(): void
    {
        config([
            'alerts.mantenimiento_ciclo_dias' => 180,
            'alerts.warn_days' => 30,
            'alerts.critical_days' => 15,
        ]);
        $this->seed();

        Mantenimiento::create([
            'Hw_Serial' => 'DL3420-IND-001',
            'tipo' => 'preventivo',
            'estado' => 'programado',
            'fecha_programada' => now()->addDays(40)->toDateString(),
            'mantenimiento_fecha' => now()->addDays(40)->toDateString(),
            'fecha_realizacion' => now()->addDays(40)->toDateString(),
            'diagnostico_reservado' => false,
        ]);

        $ciclo = app(AlertasInventario::class)->items()
            ->where('tipo', 'mantenimiento_ciclo')
            ->where('serial', 'DL3420-IND-001');

        $this->assertTrue($ciclo->isNotEmpty());
    }

    public function test_calendar_filters_by_type_status_technician_and_location(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@inventario.local')->firstOrFail();
        $tecnico = Tecnico::create(['nombre' => 'Filtro QA', 'activo' => true]);
        $otra = Ubicacion::create(['UbicacionNombre' => 'PYP']);

        $equipo = Hardware::where('Hw_Serial', 'DL3420-IND-001')->firstOrFail();
        $fecha = now()->addDays(2)->toDateString();
        $mes = now()->addDays(2)->format('Y-m');

        Mantenimiento::create([
            'Hw_Serial' => $equipo->Hw_Serial,
            'tipo' => 'preventivo',
            'estado' => 'programado',
            'fecha_programada' => $fecha,
            'mantenimiento_fecha' => $fecha,
            'tecnico_id' => $tecnico->id,
            'mantenimiento_Realiza' => 'Filtro QA',
            'diagnostico_reservado' => false,
        ]);

        $otro = Hardware::query()->where('Hw_Serial', '!=', $equipo->Hw_Serial)->first();
        if ($otro) {
            $otro->update(['UbicacionId' => $otra->UbicacionId]);
            Mantenimiento::create([
                'Hw_Serial' => $otro->Hw_Serial,
                'tipo' => 'correctivo',
                'estado' => 'cancelado',
                'fecha_programada' => $fecha,
                'mantenimiento_fecha' => $fecha,
                'diagnostico_reservado' => false,
            ]);
        }

        $this->actingAs($admin)
            ->get(route('mant.calendario', [
                'mes' => $mes,
                'tipo' => 'preventivo',
                'estado' => 'programado',
                'tecnico' => $tecnico->id,
                'ubicacion' => $equipo->UbicacionId,
            ]))
            ->assertOk()
            ->assertSee($equipo->Hw_Serial)
            ->assertDontSee($otro?->Hw_Serial ?? 'SERIAL-INEXISTENTE');
    }

    public function test_deleting_scheduled_maintenance_writes_audit_log(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@inventario.local')->firstOrFail();

        $mant = Mantenimiento::create([
            'Hw_Serial' => 'DL3420-IND-001',
            'tipo' => 'preventivo',
            'estado' => 'programado',
            'fecha_programada' => now()->addDays(4)->toDateString(),
            'mantenimiento_fecha' => now()->addDays(4)->toDateString(),
            'diagnostico_reservado' => false,
        ]);

        $this->actingAs($admin)
            ->delete(route('mant.destroy', $mant->mantenimiento_Id))
            ->assertRedirect();

        $this->assertDatabaseMissing('Mantenimiento', ['mantenimiento_Id' => $mant->mantenimiento_Id]);
        $this->assertDatabaseHas('Auditoria', [
            'Hw_Serial' => 'DL3420-IND-001',
        ]);
        $this->assertTrue(
            DB::table('Auditoria')->where('Observaciones', 'like', '%eliminado%')->exists()
        );
    }

    public function test_completing_preventive_offers_next_schedule_without_creating_it(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@inventario.local')->firstOrFail();

        $mant = Mantenimiento::create([
            'Hw_Serial' => 'DL3420-IND-001',
            'tipo' => 'preventivo',
            'estado' => 'en_proceso',
            'fecha_programada' => now()->toDateString(),
            'mantenimiento_fecha' => now()->toDateString(),
            'diagnostico_reservado' => false,
        ]);

        $antes = Mantenimiento::count();

        $this->actingAs($admin)
            ->patch(route('mant.estado', $mant->mantenimiento_Id), [
                'estado' => 'completado',
                'fecha_realizacion' => now()->toDateString(),
            ])
            ->assertRedirect(route('mant.show', $mant->mantenimiento_Id));

        $this->assertSame($antes, Mantenimiento::count());

        $this->actingAs($admin)
            ->get(route('mant.show', $mant->mantenimiento_Id))
            ->assertOk()
            ->assertSee('Programar el siguiente preventivo');
    }
}
