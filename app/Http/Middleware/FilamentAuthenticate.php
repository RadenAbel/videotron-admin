<?php

namespace App\Http\Middleware;

use Filament\Http\Middleware\Authenticate;

/**
 * Panel Filament tidak memakai halaman login bawaannya;
 * tamu diarahkan ke halaman login Breeze. Pengecekan
 * canAccessPanel() (admin aktif) tetap dijalankan oleh parent.
 */
class FilamentAuthenticate extends Authenticate
{
    protected function redirectTo($request): ?string
    {
        return route('login');
    }
}