<?php

namespace Tests\Feature;

use Tests\TestCase;

class DockerProduccionTest extends TestCase
{
    public function test_compose_incluye_app_y_scheduler_de_alertas(): void
    {
        $compose = file_get_contents(base_path('docker-compose.yml'));
        $this->assertNotFalse($compose);
        $this->assertStringContainsString('inventario-app', $compose);
        $this->assertStringContainsString('inventario-scheduler', $compose);
        $this->assertStringContainsString('schedule:work', $compose);
        $this->assertStringContainsString('8093:80', $compose);
        $this->assertStringContainsString('America/Bogota', $compose);
        $this->assertStringContainsString('RUN_MIGRATIONS', $compose);
    }

    public function test_dockerfile_usa_entrypoint_y_limites_php(): void
    {
        $dockerfile = file_get_contents(base_path('Dockerfile'));
        $this->assertNotFalse($dockerfile);
        $this->assertStringContainsString('inventario-entrypoint.sh', $dockerfile);
        $this->assertStringContainsString('docker/php-custom.ini', $dockerfile);
        $this->assertStringContainsString('ENTRYPOINT', $dockerfile);

        $ini = file_get_contents(base_path('docker/php-custom.ini'));
        $this->assertStringContainsString('memory_limit = 512M', $ini);
        $this->assertStringContainsString('max_execution_time = 120', $ini);

        $entry = file_get_contents(base_path('docker/entrypoint.sh'));
        $this->assertStringContainsString('migrate --force', $entry);
        $this->assertStringContainsString('RUN_MIGRATIONS', $entry);
        $this->assertStringContainsString('APP_KEY', $entry);
    }

    public function test_guia_docker_ti_existe_y_menciona_scheduler(): void
    {
        $path = base_path('docs/despliegue-docker.md');
        $this->assertFileExists($path);
        $doc = file_get_contents($path);
        $this->assertStringContainsString('inventario-scheduler', $doc);
        $this->assertStringContainsString('alertas:notificar', $doc);
        $this->assertStringContainsString('docker compose up -d --build', $doc);

        $ti = file_get_contents(base_path('docs/SOLICITUD-TI.md'));
        $this->assertStringContainsString('inventario-scheduler', $ti);
    }

    public function test_schedule_lista_comando_de_alertas(): void
    {
        $this->artisan('schedule:list')
            ->assertSuccessful()
            ->expectsOutputToContain('alertas:notificar');
    }
}
