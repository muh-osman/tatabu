<?php

use App\Jobs\RefreshSallaTokenJob;
use App\Jobs\RefreshZidTokenJob;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\AllowStorefrontCors::class);

        $middleware->validateCsrfTokens(except: [
            'webhook',
            'api/*',
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\NgrokMiddleware::class,
        ]);

        $middleware->api(prepend: [
            \Illuminate\Http\Middleware\HandleCors::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })
    ->withSchedule(function (\Illuminate\Console\Scheduling\Schedule $schedule) {
        $schedule->job(new RefreshSallaTokenJob)->daily();
        $schedule->job(new RefreshZidTokenJob)->daily();
        $schedule->command('queue:work --stop-when-empty --max-time=55')->everyMinute();
        // Safety net: Zid sometimes returns 200 for order webhooks we cannot parse.
        $schedule->command('zid:sync-orders')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('salla:sync-orders')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('stores:sync-catalogs')->daily()->withoutOverlapping();
    })
    ->create();
