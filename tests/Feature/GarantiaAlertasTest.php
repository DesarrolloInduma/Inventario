<?php

namespace Tests\Feature;

use App\Mail\AlertasResumenMail;
use App\Models\Hardware;
use App\Models\Leasing;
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

class GarantiaAlertasTest extends TestCase
{
    use RefreshDatabase;

    public function test_warranty_alerts_warn_critical_and_skip_far_or_empty(): void
    {
        config([
            'alerts.warn_days' => 30,
            'alerts.critical_days' => 15,
        ]);

        $base = $this->seedCatalog();

        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'GAR-VENC',
            'Hw_Nombre' => 'Garantia vencida',
            'Hw_FechaFinGarantia' => now()->subDays(3)->toDateString(),
        ]));
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'GAR-CRIT',
            'Hw_Nombre' => 'Garantia critica',
            'Hw_FechaFinGarantia' => now()->addDays(10)->toDateString(),
        ]));
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'GAR-AVISO',
            'Hw_Nombre' => 'Garantia aviso',
            'Hw_FechaFinGarantia' => now()->addDays(25)->toDateString(),
        ]));
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'GAR-LEJOS',
            'Hw_Nombre' => 'Garantia lejos',
            'Hw_FechaFinGarantia' => now()->addDays(90)->toDateString(),
        ]));
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'GAR-SIN',
            'Hw_Nombre' => 'Sin garantia',
            'Hw_FechaFinGarantia' => null,
        ]));
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'GAR-OFF',
            'Hw_Nombre' => 'Inactiva',
            'Activo' => false,
            'Hw_FechaFinGarantia' => now()->subDay()->toDateString(),
        ]));

        $items = app(AlertasInventario::class)->items()->whereIn('tipo', ['garantia_vencida', 'garantia_proxima']);

        $this->assertCount(3, $items);
        $this->assertTrue($items->contains(fn ($i) => $i['serial'] === 'GAR-VENC' && $i['severidad'] === 'critica' && $i['titulo'] === 'Garantía vencida'));
        $this->assertTrue($items->contains(fn ($i) => $i['serial'] === 'GAR-CRIT' && $i['severidad'] === 'critica'));
        $this->assertTrue($items->contains(fn ($i) => $i['serial'] === 'GAR-AVISO' && $i['severidad'] === 'aviso'));
        $this->assertFalse($items->contains(fn ($i) => in_array($i['serial'], ['GAR-LEJOS', 'GAR-SIN', 'GAR-OFF'], true)));
    }

    public function test_warranty_date_is_visible_on_show_and_included_in_alert_mail(): void
    {
        Mail::fake();
        config([
            'alerts.email_enabled' => true,
            'alerts.email_recipients' => 'practicante.infra@induma.com.co',
            'alerts.warn_days' => 30,
            'alerts.critical_days' => 15,
        ]);

        $base = $this->seedCatalog();
        $fecha = now()->addDays(8)->toDateString();
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'GAR-MAIL',
            'Hw_Nombre' => 'Portatil garantia',
            'Hw_FechaFinGarantia' => $fecha,
        ]));

        $admin = User::factory()->create(['role' => 'admin', 'email' => 'ops@induma.com.co']);
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'consulta@induma.com.co']);

        $this->actingAs($consulta)
            ->get(route('hardware.show', 'GAR-MAIL'))
            ->assertOk()
            ->assertSee('Fin de garantía')
            ->assertSee(now()->addDays(8)->format('d/m/Y'))
            ->assertDontSee('Fecha de entrega');

        $this->actingAs($admin)
            ->get(route('alertas.index', ['tipo' => 'garantia']))
            ->assertOk()
            ->assertSee('Garantía próxima a vencer');

        app(AlertasInventario::class)->notificarAdmins();

        Mail::assertSent(AlertasResumenMail::class, function (AlertasResumenMail $mail) {
            return $mail->hasTo('practicante.infra@induma.com.co')
                && collect($mail->resumen['items'])->contains(fn ($i) => $i['tipo'] === 'garantia_proxima');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function seedCatalog(): array
    {
        $tipo = Tipo::create(['Nombre' => 'Portátil']);
        $marca = Marca::create(['Nombre' => 'Dell']);
        $modelo = Modelo::create(['Nombre' => 'Latitude', 'MarcaID' => $marca->MarcaID]);
        $propietario = Propietario::create(['Nombre' => 'INDUMA']);
        $proveedor = Proveedor::create(['ProveedorID' => 'PROV-GAR', 'Nombre' => 'Prov']);
        $leasing = Leasing::create([
            'Entidad' => 'LeasingOK',
            'Contrato' => 'C-GAR',
            'FechaInicio' => now()->subYear()->toDateString(),
            'FechaVencimiento' => now()->addYears(2)->toDateString(),
        ]);
        $ubicacion = Ubicacion::create(['UbicacionNombre' => 'Sede']);
        UsuarioInv::create([
            'UsuarioInvID' => 'USR-GAR',
            'UsuarioInvNombre' => 'Usuario Garantia',
            'UsuarioInvCorreo' => 'garantia@induma.com.co',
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
            'UsuarioInvID' => 'USR-GAR',
            'Hw_Estado' => 'Bueno',
            'Activo' => true,
        ];
    }
}
