<?php

namespace Tests\Feature;

use App\Mail\AlertasResumenMail;
use App\Models\AlertaNotificacion;
use App\Models\Hardware;
use App\Models\Leasing;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\User;
use App\Services\AlertasInventario;
use App\Support\IndumaEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Phase5AlertasNotificacionesTest extends TestCase
{
    use RefreshDatabase;

    public function test_induma_domain_is_com_co(): void
    {
        $this->assertSame('@induma.com.co', IndumaEmail::DOMAIN);
        $this->assertTrue(IndumaEmail::isValid('practicante.infra@induma.com.co'));
        $this->assertFalse(IndumaEmail::isValid('ops@induma.com'));
        $this->assertFalse(IndumaEmail::isValid('x@gmail.com'));
    }

    public function test_dedupe_prevents_second_send_for_same_threshold_and_recipient(): void
    {
        Mail::fake();
        config([
            'alerts.email_enabled' => true,
            'alerts.email_recipients' => 'practicante.infra@induma.com.co',
            'alerts.critical_days' => 15,
            'alerts.warn_days' => 30,
        ]);

        $this->seedGapHardware();

        $svc = app(AlertasInventario::class);
        $first = $svc->notificarAdmins();
        $this->assertSame(1, $first['sent']);
        $this->assertGreaterThan(0, $first['records']);
        Mail::assertSent(AlertasResumenMail::class, 1);

        $second = $svc->notificarAdmins();
        $this->assertSame(0, $second['sent']);
        $this->assertGreaterThan(0, $second['omitted']);
        Mail::assertSent(AlertasResumenMail::class, 1);

        $this->assertDatabaseHas('alerta_notificaciones', [
            'destinatario' => 'practicante.infra@induma.com.co',
            'estado' => AlertaNotificacion::ESTADO_ENVIADO,
            'tipo' => 'sin_responsable',
        ]);
    }

    public function test_failed_send_records_historial_via_mailable_exception(): void
    {
        config([
            'alerts.email_enabled' => true,
            'alerts.email_recipients' => 'practicante.infra@induma.com.co',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 9,
            'mail.mailers.smtp.username' => 'x',
            'mail.mailers.smtp.password' => 'y',
            'mail.mailers.smtp.timeout' => 1,
        ]);

        $this->seedGapHardware();

        $resultado = app(AlertasInventario::class)->notificarAdmins();
        $this->assertSame(0, $resultado['sent']);
        $this->assertSame(1, $resultado['failed']);
        $this->assertDatabaseHas('alerta_notificaciones', [
            'destinatario' => 'practicante.infra@induma.com.co',
            'estado' => AlertaNotificacion::ESTADO_FALLIDO,
        ]);
        $this->assertNotNull(AlertaNotificacion::query()->where('estado', 'fallido')->value('error'));
    }

    public function test_historial_admin_only_and_consulta_forbidden(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@induma.com.co']);
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'consulta@induma.com.co']);

        AlertaNotificacion::create([
            'dedupe_key' => hash('sha256', 'demo'),
            'tipo' => 'sin_responsable',
            'activo_serial' => 'X1',
            'umbral' => '30',
            'destinatario' => 'practicante.infra@induma.com.co',
            'canal' => 'email',
            'estado' => 'enviado',
            'intentos' => 1,
            'notificado_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('alertas.historial'))->assertOk()->assertSee('Historial de notificaciones');
        $this->actingAs($consulta)->get(route('alertas.historial'))->assertForbidden();
    }

    public function test_computadores_index_hides_fecha_entrega_for_consulta(): void
    {
        $base = $this->seedCatalog();
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'HIDE-FECHA',
            'Hw_Nombre' => 'PC',
            'UsuarioInvID' => null,
            'UbicacionId' => $base['UbicacionId'],
            'LeasingID' => $base['LeasingID'],
            'Hw_FechaEntrega' => '2024-01-20',
        ]));

        $admin = User::factory()->create(['role' => 'admin', 'email' => 'a@induma.com.co']);
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'c@induma.com.co']);

        $this->actingAs($admin)
            ->get(route('hardware.index'))
            ->assertOk()
            ->assertSee('Fecha de entrega');

        $this->actingAs($consulta)
            ->get(route('hardware.index'))
            ->assertOk()
            ->assertDontSee('Fecha de entrega');
    }

    public function test_artisan_dry_run_and_schedule_lists_command(): void
    {
        config(['alerts.email_recipients' => 'practicante.infra@induma.com.co']);
        $this->artisan('alertas:notificar', ['--dry-run' => true])
            ->assertSuccessful();

        $this->artisan('schedule:list')->assertSuccessful();
    }

    public function test_mail_content_has_no_inventory_date_field_labels(): void
    {
        Mail::fake();
        config([
            'alerts.email_enabled' => true,
            'alerts.email_recipients' => 'practicante.infra@induma.com.co',
        ]);
        $this->seedGapHardware();
        app(AlertasInventario::class)->notificarAdmins();

        Mail::assertSent(AlertasResumenMail::class, function (AlertasResumenMail $mail) {
            $html = $mail->render();

            return ! str_contains($html, 'Hw_FechaEntrega')
                && ! str_contains($html, 'Hw_FechaIngresoInventario')
                && ! str_contains($html, 'Fecha de ingreso al inventario')
                && ! str_contains($html, 'Fecha de entrega');
        });
    }

    private function seedGapHardware(): void
    {
        $base = $this->seedCatalog();
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'ALR-GAP2',
            'Hw_Nombre' => 'Sin responsable',
            'UsuarioInvID' => null,
            'UbicacionId' => $base['UbicacionId'],
            'LeasingID' => $base['LeasingID'],
        ]));
    }

    /**
     * @return array<string,mixed>
     */
    private function seedCatalog(): array
    {
        $tipo = Tipo::create(['Nombre' => 'Portátil']);
        $marca = Marca::create(['Nombre' => 'Dell']);
        $modelo = Modelo::create(['Nombre' => 'Latitude', 'MarcaID' => $marca->MarcaID]);
        $propietario = Propietario::create(['Nombre' => 'INDUMA']);
        $proveedor = Proveedor::create(['ProveedorID' => 'PROV-P5', 'Nombre' => 'Prov']);
        $leasing = Leasing::create([
            'Entidad' => 'Lease',
            'Contrato' => 'C1',
            'FechaInicio' => now()->subYear()->toDateString(),
            'FechaVencimiento' => now()->addYears(2)->toDateString(),
        ]);
        $ubicacion = Ubicacion::create(['UbicacionNombre' => 'Sede']);
        $proc = \App\Models\Procesador::create(['Nombre' => 'i5']);

        return [
            'ProcesadorID' => $proc->ProcesadorID,
            'TipoID' => $tipo->TipoID,
            'ModeloID' => $modelo->ModeloID,
            'PropietarioID' => $propietario->PropietarioID,
            'ProveedorID' => $proveedor->ProveedorID,
            'LeasingID' => $leasing->LeasingID,
            'UbicacionId' => $ubicacion->UbicacionId,
            'Hw_Estado' => 'Bueno',
            'Activo' => true,
        ];
    }
}
