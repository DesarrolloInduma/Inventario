<?php

namespace Tests\Feature;

use App\Mail\AlertasResumenMail;
use App\Models\Hardware;
use App\Models\Leasing;
use App\Models\Mantenimiento;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\User;
use App\Models\UsuarioInv;
use App\Services\AlertasInventario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Phase3AlertasTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_center_lists_maintenance_leasing_and_assignment_gaps(): void
    {
        config([
            'alerts.warn_days' => 30,
            'alerts.critical_days' => 15,
            'alerts.mantenimiento_ciclo_dias' => 180,
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
            'email' => 'ops@induma.com',
        ]);

        $base = $this->seedCatalog();

        // Mantenimiento vencido: última hace 200 días, ciclo 180 → vencido
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'ALR-MANT',
            'Hw_Nombre' => 'Mant vencido',
            'UsuarioInvID' => 'USR-ALR',
            'UbicacionId' => $base['UbicacionId'],
            'LeasingID' => $base['LeasingID'],
            'Hw_FechaIngresoInventario' => now()->subDays(400)->toDateString(),
        ]));
        Mantenimiento::create([
            'Hw_Serial' => 'ALR-MANT',
            'mantenimiento_fecha' => now()->subDays(200)->toDateString(),
            'mantenimiento_Realiza' => 'TI',
            'mantenimiento_Recibe' => 'User',
        ]);

        // Leasing próximo (10 días) → crítico
        $leasingPronto = Leasing::create([
            'Entidad' => 'LeaseSoon',
            'Contrato' => 'C-SOON',
            'FechaInicio' => now()->subYear()->toDateString(),
            'FechaVencimiento' => now()->addDays(10)->toDateString(),
        ]);
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'ALR-LEASE',
            'Hw_Nombre' => 'Lease pronto',
            'UsuarioInvID' => 'USR-ALR',
            'UbicacionId' => $base['UbicacionId'],
            'LeasingID' => $leasingPronto->LeasingID,
            'Hw_FechaRenovacion' => now()->addDays(20)->toDateString(),
        ]));

        // Sin responsable / sin ubicación
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'ALR-GAP',
            'Hw_Nombre' => 'Sin datos',
            'UsuarioInvID' => null,
            'UbicacionId' => null,
            'LeasingID' => $base['LeasingID'],
        ]));

        $this->actingAs($admin)
            ->get(route('alertas.index'))
            ->assertOk()
            ->assertSee('Centro de alertas')
            ->assertSee('Mantenimiento vencido')
            ->assertSee('Leasing próximo a vencer')
            ->assertSee('Equipo sin responsable')
            ->assertSee('Equipo sin ubicación')
            ->assertSee('Correo no configurado');

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('alerta(s) activas')
            ->assertSee(route('alertas.index', absolute: false), false);
    }

    public function test_thresholds_are_configurable(): void
    {
        config([
            'alerts.warn_days' => 5,
            'alerts.critical_days' => 2,
            'alerts.mantenimiento_ciclo_dias' => 100,
        ]);

        $base = $this->seedCatalog();
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'ALR-THR',
            'Hw_Nombre' => 'Umbral',
            'UsuarioInvID' => 'USR-ALR',
            'UbicacionId' => $base['UbicacionId'],
            'LeasingID' => $base['LeasingID'],
        ]));
        Mantenimiento::create([
            'Hw_Serial' => 'ALR-THR',
            'mantenimiento_fecha' => now()->subDays(96)->toDateString(),
            'mantenimiento_Realiza' => 'TI',
            'mantenimiento_Recibe' => 'User',
        ]);

        $resumen = app(AlertasInventario::class)->resumen();
        $tipos = $resumen['items']->pluck('tipo');

        $this->assertTrue($tipos->contains('mantenimiento_proximo'));
        $this->assertSame(5, $resumen['umbrales']['warn_days']);
        $this->assertSame(2, $resumen['umbrales']['critical_days']);
    }

    public function test_email_notification_to_induma_admins_when_enabled(): void
    {
        Mail::fake();
        config(['alerts.email_enabled' => true]);

        User::factory()->create([
            'role' => 'admin',
            'email' => 'admin.ops@induma.com',
            'activo' => true,
        ]);
        User::factory()->create([
            'role' => 'admin',
            'email' => 'externo@gmail.com',
            'activo' => true,
        ]);
        User::factory()->create([
            'role' => 'consulta',
            'email' => 'consulta@induma.com',
            'activo' => true,
        ]);

        $base = $this->seedCatalog();
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'ALR-MAIL',
            'Hw_Nombre' => 'Mail test',
            'UsuarioInvID' => null,
            'UbicacionId' => $base['UbicacionId'],
            'LeasingID' => $base['LeasingID'],
        ]));

        $admin = User::factory()->create(['role' => 'admin', 'email' => 'boss@induma.com']);

        $this->actingAs($admin)
            ->post(route('alertas.notificar'))
            ->assertRedirect()
            ->assertSessionHas('ok');

        Mail::assertSent(AlertasResumenMail::class, 2);
        Mail::assertSent(AlertasResumenMail::class, fn (AlertasResumenMail $mail) => $mail->hasTo('admin.ops@induma.com'));
        Mail::assertSent(AlertasResumenMail::class, fn (AlertasResumenMail $mail) => $mail->hasTo('boss@induma.com'));
        Mail::assertNotSent(AlertasResumenMail::class, fn (AlertasResumenMail $mail) => $mail->hasTo('externo@gmail.com'));
        Mail::assertNotSent(AlertasResumenMail::class, fn (AlertasResumenMail $mail) => $mail->hasTo('consulta@induma.com'));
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
        $proveedor = Proveedor::create(['ProveedorID' => 'PROV-ALR', 'Nombre' => 'Prov']);
        $leasing = Leasing::create([
            'Entidad' => 'LeasingOK',
            'Contrato' => 'C-OK',
            'FechaInicio' => now()->subYear()->toDateString(),
            'FechaVencimiento' => now()->addYears(2)->toDateString(),
        ]);
        $ubicacion = Ubicacion::create(['UbicacionNombre' => 'Sede']);
        UsuarioInv::create([
            'UsuarioInvID' => 'USR-ALR',
            'UsuarioInvNombre' => 'Usuario Alerta',
            'UsuarioInvArea' => 'TI',
            'UsuarioInvCorreo' => 'alerta@induma.com',
        ]);
        $proc = \App\Models\Procesador::create(['Nombre' => 'Intel i5']);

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
