<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi akses web admin hanya dari IP/CIDR tertentu
 * (config videotron.admin_allowed_ips / env ADMIN_ALLOWED_IPS).
 * Jika daftar kosong, semua IP diizinkan.
 */
class RestrictAdminIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = config('videotron.admin_allowed_ips', []);

        if ($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            Log::warning('Akses web admin ditolak: IP tidak diizinkan.', [
                'ip' => $request->ip(),
                'path' => $request->path(),
            ]);

            abort(403);
        }

        return $next($request);
    }
}