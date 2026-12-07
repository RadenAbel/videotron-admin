<?php

use App\Http\Middleware\RestrictAdminIp;
use App\Http\Middleware\SecurityHeaders;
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
        // Header keamanan untuk semua response (termasuk panel Filament).
        $middleware->append(SecurityHeaders::class);

        // Batasi akses halaman Breeze (login, profil, dst.) berdasarkan IP.
        // Panel Filament memasang middleware yang sama di AdminPanelProvider.
        $middleware->web(append: [
            RestrictAdminIp::class,
        ]);

        // Jika di belakang reverse proxy (Nginx/LB), aktifkan & sesuaikan:
        // $middleware->trustProxies(at: ['10.0.0.0/8']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();