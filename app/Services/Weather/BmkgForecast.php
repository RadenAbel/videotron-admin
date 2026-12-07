<?php

namespace App\Services\Weather;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Hasil prakiraan cuaca BMKG yang sudah dirapikan.
 *
 * @phpstan-type Entry array{datetime: DateTimeImmutable, description: ?string, temperature: ?float, humidity: ?float, wind_speed: ?float, wind_direction: ?string, visibility: ?string, icon: ?string}
 */
final readonly class BmkgForecast
{
    /**
     * @param  list<Entry>  $entries  urut berdasarkan waktu
     */
    public function __construct(
        public string $location,
        public array $entries,
        public ?float $latitude = null,
        public ?float $longitude = null,
    ) {
    }

    /**
     * Ubah JSON mentah BMKG menjadi BmkgForecast.
     * Toleran terhadap dua bentuk: data[0].cuaca berupa array per-hari (bersarang) atau datar.
     */
    public static function fromApi(array $json): ?self
    {
        $data = $json['data'][0] ?? [];
        $lokasi = $json['lokasi'] ?? ($data['lokasi'] ?? []);
        $timezone = self::timezone($lokasi['timezone'] ?? null);

        $entries = [];

        foreach (self::flatten($data['cuaca'] ?? []) as $item) {
            $datetime = self::parseDate($item['local_datetime'] ?? null, $timezone);

            if (! $datetime) {
                continue;
            }

            $entries[] = [
                'datetime' => $datetime,
                'description' => self::str($item['weather_desc'] ?? null),
                'temperature' => self::num($item['t'] ?? null),
                'humidity' => self::num($item['hu'] ?? null),
                'wind_speed' => self::num($item['ws'] ?? null),
                'wind_direction' => self::str($item['wd'] ?? null),
                'visibility' => self::str($item['vs_text'] ?? null),
                'icon' => self::iconUrl($item['image'] ?? null),
            ];
        }

        if ($entries === []) {
            return null;
        }

        usort($entries, fn (array $a, array $b): int => $a['datetime'] <=> $b['datetime']);

        $location = implode(', ', array_filter([
            self::str($lokasi['desa'] ?? null),
            self::str($lokasi['kecamatan'] ?? null),
            self::str($lokasi['kotkab'] ?? null),
        ]));

        $lat = self::num($lokasi['lat'] ?? null);
        $lon = self::num($lokasi['lon'] ?? null);

        return new self(
            $location !== '' ? $location : '-',
            $entries,
            $lat !== null && abs($lat) <= 90 ? $lat : null,
            $lon !== null && abs($lon) <= 180 ? $lon : null,
        );
    }

    /**
     * Prakiraan untuk saat ini: slot terakhir yang sudah dimulai,
     * atau slot pertama jika semua masih di masa depan.
     *
     * @return Entry
     */
    public function current(?DateTimeInterface $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $current = $this->entries[0];

        foreach ($this->entries as $entry) {
            if ($entry['datetime'] > $now) {
                break;
            }

            $current = $entry;
        }

        return $current;
    }

    /** Ringkasan satu baris, mis. "Cerah Berawan · 29°C · RH 70% · Angin 10 km/j" */
    public function summary(?DateTimeInterface $now = null): string
    {
        $e = $this->current($now);

        return implode(' · ', array_filter([
            $e['description'],
            $e['temperature'] !== null ? round($e['temperature']).'°C' : null,
            $e['humidity'] !== null ? 'RH '.round($e['humidity']).'%' : null,
            $e['wind_speed'] !== null ? 'Angin '.round($e['wind_speed']).' km/j'.($e['wind_direction'] ? ' dari '.$e['wind_direction'] : '') : null,
        ]));
    }

    /** @return list<array<string, mixed>> */
    private static function flatten(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        if (array_key_exists('local_datetime', $items)) {
            return [$items];
        }

        $flat = [];

        foreach ($items as $item) {
            array_push($flat, ...self::flatten($item));
        }

        return $flat;
    }

    private static function timezone(mixed $value): ?DateTimeZone
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return new DateTimeZone($value);
        } catch (Throwable) {
            return null;
        }
    }

    private static function parseDate(mixed $value, ?DateTimeZone $tz): ?DateTimeImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value, $tz);
        } catch (Throwable) {
            return null;
        }
    }

    private static function num(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private static function str(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /** Hanya izinkan ikon via https, untuk mencegah URL aneh ikut tampil di halaman. */
    private static function iconUrl(mixed $value): ?string
    {
        $url = self::str($value);

        return $url && str_starts_with(strtolower($url), 'https://') ? str_replace(' ', '%20', $url) : null;
    }
}