<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->trimStrings(except: ['bulk_password']);
        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        $hour = max(0, min(23, (int) config('alerts.schedule_hour', 7)));
        $schedule->command('alertas:notificar')
            ->dailyAt(sprintf('%02d:00', $hour))
            ->timezone('America/Bogota')
            ->withoutOverlapping();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['bulk_password']);
    })->create();
