<?php

namespace Tests\Feature;

use App\Models\Hardware;
use App\Models\Leasing;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Propietario;
use App\Models\Proveedor;
use App\Models\Tipo;
use App\Models\Ubicacion;
use App\Models\User;
use App\Services\AlertasSchedulerEstado;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AlertasSchedulerHeartbeatTest extends TestCase
{
    use RefreshDatabase;

    public function test_comando_exitoso_persiste_ultima_ejecucion(): void
    {
        config([
            'alerts.email_enabled' => false,
            'mail.default' => 'array',
        ]);

        $this->artisan('alertas:notificar')
            ->assertSuccessful();

        $ultima = app(AlertasSchedulerEstado::class)->ultimaEjecucionExitosa();
        $this->assertNotNull($ultima);
        $this->assertTrue($ultima->greaterThanOrEqualTo(now()->subMinute()));
    }

    public function test_dry_run_no_actualiza_heartbeat(): void
    {
        $this->artisan('alertas:notificar', ['--dry-run' => true])
            ->assertSuccessful();

        $this->assertNull(app(AlertasSchedulerEstado::class)->ultimaEjecucionExitosa());
        $this->assertDatabaseMissing('alerta_scheduler_estado', [
            'clave' => AlertasSchedulerEstado::CLAVE,
        ]);
    }

    public function test_fallo_total_no_actualiza_heartbeat(): void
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

        $this->artisan('alertas:notificar')->assertFailed();

        $this->assertNull(app(AlertasSchedulerEstado::class)->ultimaEjecucionExitosa());
    }

    public function test_admin_ve_aviso_si_pasaron_mas_de_25_horas(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@induma.com.co']);
        $consulta = User::factory()->create(['role' => 'consulta', 'email' => 'consulta@induma.com.co']);

        $hace = Carbon::now()->subHours(26);
        DB::table('alerta_scheduler_estado')->updateOrInsert(
            ['clave' => AlertasSchedulerEstado::CLAVE],
            ['ultima_ejecucion_exitosa' => $hace],
        );

        $this->actingAs($admin)
            ->get(route('alertas.index'))
            ->assertOk()
            ->assertSee('El programador de alertas no ha corrido a tiempo', false)
            ->assertSee($hace->timezone(config('app.timezone'))->format('d/m/Y H:i'), false);

        $this->actingAs($consulta)
            ->get(route('alertas.index'))
            ->assertOk()
            ->assertDontSee('El programador de alertas no ha corrido a tiempo', false);
    }

    public function test_admin_ve_confirmacion_si_ejecucion_reciente(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@induma.com.co']);
        $reciente = Carbon::now()->subHours(2);

        DB::table('alerta_scheduler_estado')->updateOrInsert(
            ['clave' => AlertasSchedulerEstado::CLAVE],
            ['ultima_ejecucion_exitosa' => $reciente],
        );

        $this->actingAs($admin)
            ->get(route('alertas.index'))
            ->assertOk()
            ->assertSee('Última ejecución exitosa de', false)
            ->assertDontSee('El programador de alertas no ha corrido a tiempo', false);
    }

    public function test_admin_aviso_sin_ninguna_ejecucion(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@induma.com.co']);

        $this->actingAs($admin)
            ->get(route('alertas.index'))
            ->assertOk()
            ->assertSee('Aún no hay registro de una ejecución exitosa', false);
    }

    public function test_servicio_detecta_retraso_y_horas(): void
    {
        $svc = app(AlertasSchedulerEstado::class);
        $this->assertTrue($svc->estaRetrasado(25));

        $svc->marcarExito(Carbon::now()->subHours(30));
        $this->assertTrue($svc->estaRetrasado(25));
        $this->assertGreaterThan(25, (float) $svc->horasSinEjecucion());

        $svc->marcarExito(Carbon::now()->subHours(1));
        $this->assertFalse($svc->estaRetrasado(25));
    }

    private function seedGapHardware(): void
    {
        $base = $this->seedCatalog();
        Hardware::create(array_merge($base, [
            'Hw_Serial' => 'GAP-HB-1',
            'Hw_Nombre' => 'PC gap',
            'UsuarioInvID' => null,
            'UbicacionId' => $base['UbicacionId'],
            'LeasingID' => $base['LeasingID'],
        ]));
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
        $proveedor = Proveedor::create(['ProveedorID' => 'PROV-HB', 'Nombre' => 'Prov']);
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
