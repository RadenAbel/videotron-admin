<?php

namespace App\Services\Vnnox;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Client NovaCloud / VNNOX Open API (resmi dari NovaStar).
 * Dokumentasi: https://developer-en.vnnox.com
 *
 * Setiap request membawa header AppKey, Nonce, CurTime, dan
 * CheckSum = SHA256(AppSecret + Nonce + CurTime).
 */
class VnnoxClient
{
    public function isConfigured(): bool
    {
        return filled($this->config('base_url'))
            && filled($this->config('app_key'))
            && filled($this->config('app_secret'));
    }

    /**
     * Semua player di akun VNNOX. Di-cache 1 menit agar form & cek koneksi
     * tidak boros kuota API (batas VNNOX 1.500 panggilan per jam).
     *
     * @return list<array{playerId: string, name: ?string, sn: ?string, ip: ?string, online: bool, lastOnlineTime: ?string}>
     */
    public function players(bool $fresh = false): array
    {
        $key = 'vnnox:players:'.md5((string) $this->config('app_key'));

        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addMinute(), function (): array {
            $players = [];
            $start = 0;
            $count = 100;

            for ($page = 0; $page < 50; $page++) {
                $data = $this->get('/v2/player/list', ['start' => $start, 'count' => $count]);
                $rows = $data['rows'] ?? [];

                foreach ($rows as $row) {
                    if (blank($row['playerId'] ?? null)) {
                        continue;
                    }

                    $players[] = [
                        'playerId' => (string) $row['playerId'],
                        'name' => isset($row['name']) ? (string) $row['name'] : null,
                        'sn' => isset($row['sn']) ? (string) $row['sn'] : null,
                        'ip' => isset($row['ip']) ? (string) $row['ip'] : null,
                        'online' => (int) ($row['onlineStatus'] ?? 0) === 1,
                        'lastOnlineTime' => isset($row['lastOnlineTime']) ? (string) $row['lastOnlineTime'] : null,
                    ];
                }

                $start += $count;

                if ($rows === [] || $start >= (int) ($data['total'] ?? 0)) {
                    break;
                }
            }

            return $players;
        });
    }

    /**
     * Publish "solusi umum" (program normal) ke player.
     *
     * @return array{success: list<string>, fail: list<mixed>}
     */
    public function publishNormalProgram(array $payload): array
    {
        $data = $this->post('/v2/player/program/normal', $payload);

        return [
            'success' => array_values((array) ($data['success'] ?? [])),
            'fail' => array_values((array) ($data['fail'] ?? [])),
        ];
    }

    /**
     * Header autentikasi VNNOX. Public agar bisa diuji.
     *
     * @return array<string, string>
     */
    public function authHeaders(?string $nonce = null, ?int $curTime = null): array
    {
        $nonce ??= Str::random(32); // 8-64 karakter huruf/angka
        $curTime ??= time();        // detik UTC

        return [
            'AppKey' => (string) $this->config('app_key'),
            'Nonce' => $nonce,
            'CurTime' => (string) $curTime,
            'CheckSum' => hash('sha256', $this->config('app_secret').$nonce.$curTime),
        ];
    }

    private function get(string $path, array $query = []): array
    {
        return $this->send(fn (PendingRequest $http): Response => $http->get($path, $query));
    }

    private function post(string $path, array $body): array
    {
        return $this->send(fn (PendingRequest $http): Response => $http->asJson()->post($path, $body));
    }

    private function send(callable $call): array
    {
        if (! $this->isConfigured()) {
            throw new VnnoxException('Integrasi VNNOX belum dikonfigurasi. Isi VNNOX_BASE_URL, VNNOX_APP_KEY, dan VNNOX_APP_SECRET di .env.');
        }

        try {
            $response = $call(
                Http::baseUrl(rtrim((string) $this->config('base_url'), '/'))
                    ->acceptJson()
                    ->timeout((int) $this->config('timeout', 30))
                    ->withHeaders($this->authHeaders())
            );
        } catch (Throwable $e) {
            throw new VnnoxException('Tidak bisa terhubung ke VNNOX: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            if ($response->json('error.code') === 'INSUFFICIENT_PERMISSIONS') {
                throw new VnnoxException(
                    'Akun VNNOX belum punya izin untuk API lanjutan (kirim program). Selesaikan verifikasi perusahaan '
                    .'(Enterprise Authentication) di akun VNNOX, atau hubungi NovaStar/distributor untuk mengaktifkannya. '
                    .'Sementara itu, kirim konten lewat ViPlex/VNNOX secara manual.'
                );
            }

            $detail = $response->json('message') ?? $response->json('msg') ?? $response->json('error.message') ?? Str::limit($response->body(), 200);

            throw new VnnoxException("VNNOX menolak permintaan (HTTP {$response->status()}): {$detail}");
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new VnnoxException('Respons VNNOX tidak valid.');
        }

        return $json;
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return config("videotron.vnnox.{$key}", $default);
    }
}