<?php

namespace App\Services\Publishing\Drivers;

use App\Models\MediaFile;
use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Publishing\ContentPublisher;
use App\Services\Publishing\PlaylistManifest;
use App\Services\Publishing\PublishResult;
use App\Services\Vnnox\VnnoxClient;

/**
 * Driver NovaStar lewat VNNOX Open API (POST /v2/player/program/normal).
 *
 * Setiap item playlist menjadi satu "page" berisi satu widget layar penuh,
 * sehingga diputar berurutan sesuai urutan di daftar konten.
 *
 * Catatan batasan API publik saat ini:
 *  - Hanya gambar (PICTURE) dan video (VIDEO) yang terdokumentasi.
 *  - Live stream & cuaca dilewati dan dicatat di keterangan pengiriman.
 *  - Player mengunduh media dari URL yang kita berikan, jadi URL aplikasi
 *    (APP_URL) harus bisa dijangkau dari jaringan player.
 */
class VnnoxPublisher implements ContentPublisher
{
    public function __construct(private readonly VnnoxClient $client)
    {
    }

    public function publish(VideoProcessor $processor, PlaylistManifest $manifest): PublishResult
    {
        if (! $this->client->isConfigured()) {
            return PublishResult::unsupported('Integrasi VNNOX belum dikonfigurasi. Isi VNNOX_BASE_URL, VNNOX_APP_KEY, dan VNNOX_APP_SECRET di .env.');
        }

        if (blank($processor->vnnox_player_id)) {
            return PublishResult::unsupported('Videotron ini belum dihubungkan ke player VNNOX. Pilih player-nya di menu Ubah.');
        }

        [$pages, $skipped] = static::buildPages($manifest);

        if ($pages === []) {
            return PublishResult::failed('Tidak ada konten yang bisa dikirim lewat VNNOX. '.implode(' ', $skipped));
        }

        $result = $this->client->publishNormalProgram([
            'playerIds' => [(string) $processor->vnnox_player_id],
            'schedule' => static::alwaysOnSchedule(),
            'pages' => $pages,
        ]);

        if (! in_array((string) $processor->vnnox_player_id, array_map('strval', $result['success']), true)) {
            return PublishResult::failed('VNNOX tidak berhasil mengirim ke player. Detail: '.json_encode($result['fail'], JSON_UNESCAPED_UNICODE));
        }

        $note = count($pages).' konten terkirim lewat VNNOX.';

        return PublishResult::success($skipped === [] ? $note : $note.' '.implode(' ', $skipped));
    }

    /**
     * Terjemahkan manifest netral ke "pages" VNNOX.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<string>}  [pages, catatan item yang dilewati]
     */
    public static function buildPages(PlaylistManifest $manifest): array
    {
        $pages = [];
        $skipped = [];

        foreach ($manifest->items as $item) {
            $title = (string) ($item['title'] ?? 'Konten');

            if ($item['type'] === VideotronContent::TYPE_LAYOUT) {
                array_push($pages, ...static::layoutPages($item, $skipped));

                continue;
            }

            if ($item['type'] !== VideotronContent::TYPE_MEDIA) {
                $label = VideotronContent::TYPE_LABELS[$item['type']] ?? $item['type'];
                $skipped[] = "\"{$title}\" ({$label}) dilewati: belum didukung VNNOX API.";

                continue;
            }

            $problem = static::fileProblem($item);

            if ($problem !== null) {
                $skipped[] = "\"{$title}\" dilewati: {$problem}";

                continue;
            }

            $seconds = $item['duration_seconds'] ?? null;

            if (! $seconds) {
                $skipped[] = "\"{$title}\" dilewati: durasi video tidak diketahui, isi durasi tayang secara manual.";

                continue;
            }

            $pages[] = [
                'name' => mb_substr($title, 0, 50),
                'repeatCount' => 1,
                'widgets' => [[
                    'zIndex' => 1,
                    'type' => ($item['media_type'] ?? null) === MediaFile::TYPE_VIDEO ? 'VIDEO' : 'PICTURE',
                    'size' => (int) ($item['size'] ?? 0),
                    'md5' => (string) $item['md5'],
                    'duration' => (int) $seconds * 1000, // VNNOX memakai milidetik
                    'url' => (string) $item['url'],
                    'layout' => ['x' => '0%', 'y' => '0%', 'width' => '100%', 'height' => '100%'],
                    'inAnimation' => ['type' => 'NONE', 'duration' => 0],
                ]],
            ];
        }

        return [$pages, $skipped];
    }

    /**
     * Page editor (multi-widget) → page VNNOX.
     *
     * Satu page VNNOX = satu set widget yang tayang bersamaan. Jika ada widget
     * berisi beberapa file (bergantian), page dipecah menjadi beberapa "langkah":
     * langkah ke-n memakai file ke-n dari tiap widget (berulang dari awal bila
     * file widget itu lebih sedikit). Durasi langkah = file terpanjang di langkah itu.
     *
     * @param  list<string>  $skipped
     * @return list<array<string, mixed>>
     */
    public static function layoutPages(array $item, array &$skipped): array
    {
        $title = (string) ($item['title'] ?? 'Page');
        $canvasW = max(1, (int) ($item['canvas']['w'] ?? 1920));
        $canvasH = max(1, (int) ($item['canvas']['h'] ?? 1080));
        $mediaWidgets = [];
        $staticWidgets = []; // teks & jam: tampil di semua langkah

        foreach ($item['widgets'] ?? [] as $widget) {
            // Format jam analog belum dipublikasikan di VNNOX OpenAPI: lewati dengan catatan.
            if (($widget['type'] ?? null) === VideotronContent::WIDGET_CLOCK && ($widget['clock']['style'] ?? 'digital') === 'analog') {
                $skipped[] = "\"{$title}\" › jam analog dilewati: belum didukung VNNOX OpenAPI (gunakan jam digital).";

                continue;
            }

            if (($widget['type'] ?? null) === VideotronContent::WIDGET_WEATHER && empty($widget['place'])) {
                $skipped[] = "\"{$title}\" › cuaca dilewati: lokasi belum diketahui. Isi kode wilayah BMKG videotron di tab Ubah.";

                continue;
            }

            // Belum ada format resminya di VNNOX OpenAPI: lewati dengan catatan.
            if (in_array($widget['type'] ?? null, [VideotronContent::WIDGET_STREAM, VideotronContent::WIDGET_WEBPAGE], true)) {
                $label = VideotronContent::WIDGET_LABELS[$widget['type']];
                $skipped[] = "\"{$title}\" › {$label} dilewati: belum didukung VNNOX OpenAPI.";

                continue;
            }

            if (($widget['type'] ?? null) === VideotronContent::WIDGET_COLORFUL && ($widget['colorful']['segments'] ?? []) === []) {
                $skipped[] = "\"{$title}\" › Colorful Word dilewati: teks masih kosong.";

                continue;
            }

            if (($widget['type'] ?? null) === VideotronContent::WIDGET_TIMER) {
                if (blank($widget['timer_text'] ?? null)) {
                    $skipped[] = "\"{$title}\" › timer dilewati: ".(blank($widget['timer']['target'] ?? null) ? 'tanggal tujuan belum diisi.' : 'waktunya sudah lewat dan teks selesai kosong.');

                    continue;
                }

                $t = $widget['timer'];
                $widget = [
                    'type' => VideotronContent::WIDGET_TEXT,
                    'text' => [
                        'content' => $widget['timer_text'],
                        'font_size' => $t['font_size'],
                        'color' => $t['color'],
                        'background' => $t['background'],
                        'bold' => $t['bold'],
                        'align' => $t['align'],
                        'mode' => 'static',
                        'speed' => 1,
                    ],
                ] + $widget;
            }

            if (($widget['type'] ?? null) === VideotronContent::WIDGET_RSS) {
                if (empty($widget['headlines'])) {
                    $skipped[] = "\"{$title}\" › RSS dilewati: ".($widget['feed_error'] ?? 'feed kosong.');

                    continue;
                }

                // Judul berita dikirim sebagai teks berjalan.
                $r = $widget['rss'];
                $widget = [
                    'type' => VideotronContent::WIDGET_TEXT,
                    'text' => [
                        'content' => implode("   {$r['separator']}   ", $widget['headlines']),
                        'font_size' => $r['font_size'],
                        'color' => $r['color'],
                        'background' => $r['background'],
                        'bold' => $r['bold'],
                        'align' => 'left',
                        'mode' => 'scroll',
                        'speed' => $r['speed'],
                    ],
                ] + $widget;
            }

            if (in_array($widget['type'] ?? null, [VideotronContent::WIDGET_TEXT, VideotronContent::WIDGET_CLOCK, VideotronContent::WIDGET_WEATHER, VideotronContent::WIDGET_COLORFUL, VideotronContent::WIDGET_ENVIRONMENT], true)) {
                $staticWidgets[] = $widget;

                continue;
            }

            $usable = [];

            foreach ($widget['items'] ?? [] as $file) {
                $problem = static::fileProblem($file);

                if ($problem !== null) {
                    $skipped[] = "\"{$title}\" › \"".($file['title'] ?? 'file')."\" dilewati: {$problem}";

                    continue;
                }

                $usable[] = $file;
            }

            if ($usable !== []) {
                $mediaWidgets[] = ['widget' => $widget, 'files' => $usable];
            }
        }

        if ($mediaWidgets === [] && $staticWidgets === []) {
            $skipped[] = "\"{$title}\" dilewati: tidak ada isi yang bisa dikirim.";

            return [];
        }

        $layout = fn (array $w): array => [
            'x' => static::percent($w['x'], $canvasW),
            'y' => static::percent($w['y'], $canvasH),
            'width' => static::percent($w['w'], $canvasW),
            'height' => static::percent($w['h'], $canvasH),
        ];

        $steps = $mediaWidgets === [] ? 1 : max(array_map(fn (array $w): int => count($w['files']), $mediaWidgets));
        $pages = [];

        for ($step = 0; $step < $steps; $step++) {
            $chosen = array_map(fn (array $w): array => ['widget' => $w['widget'], 'file' => $w['files'][$step % count($w['files'])]], $mediaWidgets);
            $seconds = $chosen === []
                ? max(1, (int) ($item['duration_seconds'] ?? 10))
                : max(array_map(fn (array $c): int => max(1, (int) $c['file']['duration_seconds']), $chosen));

            $widgets = array_map(fn (array $c): array => [
                'zIndex' => (int) $c['widget']['z'],
                'type' => ($c['file']['media_type'] ?? null) === MediaFile::TYPE_VIDEO ? 'VIDEO' : 'PICTURE',
                'size' => (int) ($c['file']['size'] ?? 0),
                'md5' => (string) $c['file']['md5'],
                'duration' => $seconds * 1000, // VNNOX memakai milidetik
                'url' => (string) $c['file']['url'],
                'layout' => $layout($c['widget']),
                'inAnimation' => ['type' => 'NONE', 'duration' => 0],
            ], $chosen);

            foreach ($staticWidgets as $widget) {
                $widgets[] = match ($widget['type']) {
                    VideotronContent::WIDGET_TEXT => static::textWidget($widget, $seconds, $layout($widget)),
                    VideotronContent::WIDGET_COLORFUL => static::colorfulWidget($widget, $seconds, $layout($widget)),
                    VideotronContent::WIDGET_ENVIRONMENT => static::environmentWidget($widget, $seconds, $layout($widget)),
                    VideotronContent::WIDGET_WEATHER => static::weatherWidget($widget, $seconds, $layout($widget)),
                    default => static::clockWidget($widget, $layout($widget)),
                };
            }

            usort($widgets, fn (array $a, array $b): int => $a['zIndex'] <=> $b['zIndex']);

            $pages[] = [
                'name' => mb_substr($steps > 1 ? "{$title} ".($step + 1) : $title, 0, 50),
                'repeatCount' => 1,
                'widgets' => $widgets,
            ];
        }

        // Ulang page N kali ("1times" di ViPlex).
        $repeat = max(1, (int) ($item['repeat_count'] ?? 1));

        if ($steps === 1) {
            $pages[0]['repeatCount'] = $repeat;

            return $pages;
        }

        // Page dengan beberapa langkah: ulang seluruh urutannya (dibatasi agar payload tetap kecil).
        $repeat = min($repeat, max(1, intdiv(200, $steps)));

        return array_merge(...array_fill(0, $repeat, $pages));
    }

    /** Widget teks VNNOX (ARCH_TEXT). */
    public static function textWidget(array $widget, int $seconds, array $layout): array
    {
        $t = $widget['text'];
        $scroll = $t['mode'] === 'scroll';
        // Mode berjalan: semua baris digabung jadi satu baris.
        $lines = $scroll
            ? [preg_replace('/\s*\n\s*/', '   ', trim($t['content']))]
            : explode("\n", $t['content']);

        $widgetData = [
            'zIndex' => (int) $widget['z'],
            'type' => 'ARCH_TEXT',
            'displayType' => $scroll ? 'SCROLL' : 'STATIC',
            'horizontalAlignment' => strtoupper($t['align']),
            'verticalAlignment' => 'CENTER',
            'backgroundColor' => static::argb($t['background']),
            'duration' => $seconds * 1000,
            'layout' => $layout,
            'lines' => array_map(fn (string $line): array => [
                'textAttributes' => [[
                    'content' => $line,
                    'fontFamily' => 'Arial',
                    'fontSize' => (int) $t['font_size'],
                    'textColor' => $t['color'],
                    'isBold' => (bool) $t['bold'],
                    'isUnderline' => false,
                    'backgroundColor' => '#00000000',
                ]],
            ], $lines),
        ];

        if ($scroll) {
            $widgetData['scrollAttribute'] = [
                'animation' => 'MARQUEE_LEFT',
                'speed' => (int) $t['speed'],
                'isHeadTail' => true,
            ];
        }

        return $widgetData;
    }

    /**
     * Widget cuaca VNNOX (WEATHER). Data cuacanya diambil sendiri oleh player/VNNOX
     * berdasarkan koordinat; lokasi & koordinat diambil dari wilayah BMKG videotron.
     */
    public static function weatherWidget(array $widget, int $seconds, array $layout): array
    {
        $w = $widget['weather'];
        $place = $widget['place'];

        return [
            'zIndex' => (int) $widget['z'],
            'type' => 'WEATHER',
            'address' => mb_substr((string) $place['address'], 0, 100),
            'latitude' => (float) $place['latitude'],
            'longitude' => (float) $place['longitude'],
            'width' => (int) $widget['w'],
            'height' => (int) $widget['h'],
            'duration' => $seconds * 1000,
            'refreshPeriod' => 10_000,
            'fontSize' => (int) $w['font_size'],
            'bold' => (bool) $w['bold'],
            'italic' => false,
            'underline' => false,
            'color' => $w['color'],
            'tempUnit' => 0, // 0 = Celsius
            'unitSymbol' => '°C',
            'weatherEnable' => (bool) $w['show_condition'],
            'tempEnable' => (bool) $w['show_temp'],
            'currentTempEnable' => (bool) $w['show_temp'],
            'windEnable' => (bool) $w['show_wind'],
            'humidEnable' => (bool) $w['show_humidity'],
            'isShowInOneLine' => (bool) $w['one_line'],
            'layout' => $layout,
        ];
    }

    /**
     * Colorful Word → ARCH_TEXT dengan beberapa potongan teks (warna/tebal/latar sendiri-sendiri)
     * dalam satu baris. Enter di dalam potongan = baris baru.
     */
    public static function colorfulWidget(array $widget, int $seconds, array $layout): array
    {
        $c = $widget['colorful'];
        $scroll = $c['mode'] === 'scroll';
        $lines = [[]];

        foreach ($c['segments'] as $seg) {
            $parts = explode("\n", $scroll ? str_replace("\n", ' ', $seg['text']) : $seg['text']);

            foreach ($parts as $i => $part) {
                if ($i > 0) {
                    $lines[] = [];
                }

                if ($part === '') {
                    continue;
                }

                $lines[array_key_last($lines)][] = [
                    'content' => $part,
                    'fontFamily' => 'Arial',
                    'fontSize' => (int) $c['font_size'],
                    'textColor' => $seg['color'],
                    'isBold' => (bool) $seg['bold'],
                    'isUnderline' => false,
                    'backgroundColor' => static::argb($seg['background']),
                ];
            }
        }

        $widgetData = [
            'zIndex' => (int) $widget['z'],
            'type' => 'ARCH_TEXT',
            'displayType' => $scroll ? 'SCROLL' : 'STATIC',
            'horizontalAlignment' => strtoupper($c['align']),
            'verticalAlignment' => 'CENTER',
            'backgroundColor' => static::argb($c['background']),
            'duration' => $seconds * 1000,
            'layout' => $layout,
            'lines' => array_map(fn (array $attrs): array => ['textAttributes' => $attrs], array_values(array_filter($lines))),
        ];

        if ($scroll) {
            $widgetData['scrollAttribute'] = ['animation' => 'MARQUEE_LEFT', 'speed' => (int) $c['speed'], 'isHeadTail' => true];
        }

        return $widgetData;
    }

    /** Environment Monitoring VNNOX (RT_MEDIA): data dari sensor yang terpasang di player. */
    public static function environmentWidget(array $widget, int $seconds, array $layout): array
    {
        $e = $widget['environment'];
        $labels = [];

        foreach (VideotronContent::ENVIRONMENT_SENSORS as $key => [$name, $unit]) {
            $label = ['name' => $name, 'enable' => in_array($key, $e['sensors'], true)];

            if ($key === 'windDirection') {
                $label['templates'] = ['Angin Utara', 'Angin Timur Laut', 'Angin Timur', 'Angin Tenggara', 'Angin Selatan', 'Angin Barat Daya', 'Angin Barat', 'Angin Barat Laut'];
            } else {
                $label['unit'] = $unit;
            }

            if (in_array($key, ['temperature', 'soilTemperature', 'airPressure', 'windSpeed'], true)) {
                $label['type'] = 0;
            }

            if ($key === 'temperature') {
                $label['tempCompensate'] = 0;
            }

            $labels[$key] = $label;
        }

        return [
            'zIndex' => (int) $widget['z'],
            'type' => 'RT_MEDIA',
            'fontFamily' => 'Arial',
            'labelFontSize' => (int) $e['label_size'],
            'valueFontSize' => (int) $e['value_size'],
            'unitFontSize' => (int) $e['label_size'],
            'bold' => (bool) $e['bold'],
            'italic' => false,
            'underline' => false,
            'textColor' => $e['color'],
            'refreshPeriod' => (int) $e['refresh_minutes'] * 60_000,
            'style' => 1,
            'playMode' => $e['scroll'] ? 'SCROLL' : 'STATIC',
            'seedByPixelEnable' => false,
            'speedGear' => 3,
            'speedPixel' => 160,
            'customLabel' => $labels,
            'duration' => $seconds * 1000,
            'layout' => $layout,
        ];
    }

    /** Widget jam VNNOX (DRAWN_DIGITAL_CLOCK). */
    public static function clockWidget(array $widget, array $layout): array
    {
        $c = $widget['clock'];
        $zone = (string) ($widget['timezone'] ?? 'Asia/Jakarta');

        return [
            'zIndex' => (int) $widget['z'],
            'type' => 'DRAWN_DIGITAL_CLOCK',
            'zone' => $zone,
            'gmt' => 'GMT'.now($zone)->format('P'),
            // $HH = jam 24, $hh = jam 12 (mengikuti pola tanggal Java yang dipakai VNNOX).
            'regular' => match ($c['format']) {
                'time_short' => '$HH:$mm',
                'date' => '$dd/$MM/$yyyy',
                'date_time' => '$dd/$MM/$yyyy $HH:$mm:$ss',
                'full' => "\$E, \$dd/\$MM/\$yyyy\n\$HH:\$mm:\$ss",
                default => '$HH:$mm:$ss',
            },
            'weekTemplates' => ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'],
            'suffixTemplates' => ['AM', 'PM'],
            'textColor' => $c['color'],
            'fontSize' => (int) $c['font_size'],
            'fontFamily' => ['Arial'],
            'fontStyle' => $c['bold'] ? 'Bold' : 'Normal',
            'fontIsUnderline' => false,
            'backgroundColor' => static::argb($c['background']),
            'shadowEnable' => false,
            'shadowRadius' => 0,
            'shadowDx' => 0,
            'shadowDy' => 0,
            'shadowColor' => '#00000000',
            'layout' => $layout,
        ];
    }

    /** Warna latar: #rrggbb → dipakai apa adanya; null → transparan (#00000000). */
    private static function argb(?string $color): string
    {
        return $color ?: '#00000000';
    }

    private static function percent(int|float $value, int $total): string
    {
        return rtrim(rtrim(number_format($value / $total * 100, 4, '.', ''), '0'), '.').'%';
    }

    /** Alasan file tidak bisa dikirim, atau null jika siap. */
    private static function fileProblem(array $file): ?string
    {
        return match (true) {
            ($file['file_exists'] ?? true) === false => 'file tidak ditemukan di storage server (mungkin terhapus/terpindah). Unggah ulang medianya.',
            blank($file['url'] ?? null) => "link unduhan tidak bisa dibuat. Pastikan disk 'local' di config/filesystems.php punya 'serve' => true, lalu jalankan php artisan optimize:clear.",
            blank($file['md5'] ?? null) => 'checksum MD5 file tidak bisa dihitung. Unggah ulang medianya.',
            default => null,
        };
    }

    /** Tayang setiap hari, sepanjang hari. Jadwal per item sudah disaring di manifest. */
    public static function alwaysOnSchedule(): array
    {
        return [
            'startDate' => now()->format('Y-m-d'),
            'endDate' => now()->addYears(5)->format('Y-m-d'),
            'plans' => [[
                'weekDays' => [0, 1, 2, 3, 4, 5, 6],
                'startTime' => '00:00:00',
                'endTime' => '23:59:59',
            ]],
        ];
    }
}