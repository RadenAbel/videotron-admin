<?php

namespace Tests\Unit;

use App\Services\Weather\BmkgForecast;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class BmkgForecastTest extends TestCase
{
    private function item(string $at, string $desc, float $temp): array
    {
        return [
            'local_datetime' => $at, 'weather_desc' => $desc, 't' => $temp, 'hu' => 70,
            'ws' => 10.4, 'wd' => 'SE', 'vs_text' => '> 10 km',
            'image' => 'https://api-apps.bmkg.go.id/storage/icon/cuaca/cerah berawan-am.svg',
        ];
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('Asia/Jakarta'));
    }

    public function test_parses_nested_daily_groups(): void
    {
        $forecast = BmkgForecast::fromApi([
            'lokasi' => ['desa' => 'Gambir', 'kecamatan' => 'Gambir', 'kotkab' => 'Jakarta Pusat', 'timezone' => 'Asia/Jakarta'],
            'data' => [['cuaca' => [
                [$this->item('2026-10-03 09:00:00', 'Cerah', 27), $this->item('2026-10-03 12:00:00', 'Cerah Berawan', 31.2)],
                [$this->item('2026-10-04 00:00:00', 'Berawan', 25)],
            ]]],
        ]);

        $this->assertSame('Gambir, Gambir, Jakarta Pusat', $forecast->location);
        $this->assertCount(3, $forecast->entries);
        $this->assertSame('Cerah Berawan · 31°C · RH 70% · Angin 10 km/j dari SE', $forecast->summary($this->at('2026-10-03 13:00')));
    }

    public function test_reads_coordinates_when_available(): void
    {
        $forecast = BmkgForecast::fromApi([
            'lokasi' => ['desa' => 'Gambir', 'lat' => '-6.1754', 'lon' => 106.8272],
            'data' => [['cuaca' => [$this->item('2026-10-03 09:00:00', 'Cerah', 27)]]],
        ]);

        $this->assertSame(-6.1754, $forecast->latitude);
        $this->assertSame(106.8272, $forecast->longitude);

        $noCoords = BmkgForecast::fromApi([
            'lokasi' => ['desa' => 'X', 'lat' => 'abc', 'lon' => 999],
            'data' => [['cuaca' => [$this->item('2026-10-03 09:00:00', 'Cerah', 27)]]],
        ]);

        $this->assertNull($noCoords->latitude);
        $this->assertNull($noCoords->longitude);
    }

    public function test_parses_flat_list_and_sorts_by_time(): void
    {
        $forecast = BmkgForecast::fromApi([
            'data' => [['lokasi' => ['desa' => 'Desa X'], 'cuaca' => [
                $this->item('2026-10-03 12:00:00', 'Hujan Ringan', 24),
                $this->item('2026-10-03 09:00:00', 'Berawan', 23),
            ]]],
        ]);

        $this->assertSame('Desa X', $forecast->location);
        $this->assertSame('Berawan', $forecast->entries[0]['description']);
    }

    public function test_uses_first_slot_when_all_are_in_the_future(): void
    {
        $forecast = BmkgForecast::fromApi(['data' => [['cuaca' => [$this->item('2026-10-03 09:00:00', 'Cerah', 27)]]]]);

        $this->assertSame('Cerah', $forecast->current($this->at('2026-10-01 00:00'))['description']);
    }

    public function test_only_https_icons_are_kept(): void
    {
        $item = $this->item('2026-10-03 09:00:00', 'Cerah', 27);
        $item['image'] = 'javascript:alert(1)';

        $forecast = BmkgForecast::fromApi(['data' => [['cuaca' => [$item]]]]);

        $this->assertNull($forecast->entries[0]['icon']);
    }

    public function test_returns_null_for_empty_or_invalid_payload(): void
    {
        $this->assertNull(BmkgForecast::fromApi([]));
        $this->assertNull(BmkgForecast::fromApi(['data' => [['cuaca' => [['local_datetime' => 'bukan-tanggal']]]]]));
    }
}