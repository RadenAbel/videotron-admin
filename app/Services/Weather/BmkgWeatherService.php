<?php

namespace App\Services\Weather;

use App\Models\VideoProcessor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ambil prakiraan cuaca BMKG per kode wilayah adm4 (kelurahan/desa).
 * Sumber: https://api.bmkg.go.id/publik/prakiraan-cuaca — wajib mencantumkan BMKG.
 *
 * Hasil di-cache (default 30 menit) agar tidak membebani API BMKG.
 * Kegagalan tidak di-cache lama, jadi akan dicoba lagi pada permintaan berikutnya.
 */
class BmkgWeatherService
{
    public function forecastFor(VideoProcessor $processor): ?BmkgForecast
    {
        return filled($processor->bmkg_adm4) ? $this->forecast((string) $processor->bmkg_adm4) : null;
    }

    public function forecast(string $adm4): ?BmkgForecast
    {
        if (! preg_match(VideoProcessor::ADM4_PATTERN, $adm4)) {
            return null;
        }

        $cacheKey = 'bmkg:forecast:'.$adm4;

        $json = Cache::get($cacheKey);

        if (! is_array($json)) {
            $json = $this->fetch($adm4);

            if ($json === null) {
                return null;
            }

            Cache::put($cacheKey, $json, now()->addMinutes((int) config('videotron.bmkg.cache_minutes', 30)));
        }

        return BmkgForecast::fromApi($json);
    }

    public function forget(string $adm4): void
    {
        Cache::forget('bmkg:forecast:'.$adm4);
    }

    private function fetch(string $adm4): ?array
    {
        try {
            $response = Http::acceptJson()
                ->timeout((int) config('videotron.bmkg.timeout', 8))
                ->retry(2, 500, throw: false)
                ->get((string) config('videotron.bmkg.endpoint'), ['adm4' => $adm4]);

            if (! $response->successful() || ! is_array($response->json())) {
                Log::warning('Gagal mengambil cuaca BMKG.', ['adm4' => $adm4, 'status' => $response->status()]);

                return null;
            }

            return $response->json();
        } catch (Throwable $e) {
            Log::warning('Gagal mengambil cuaca BMKG.', ['adm4' => $adm4, 'error' => $e->getMessage()]);

            return null;
        }
    }
}