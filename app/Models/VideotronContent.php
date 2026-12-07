<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Satu item di daftar konten (playlist) sebuah videotron.
 *
 * Penayangan diatur oleh:
 *  - masa berlaku (validity range): valid_from – valid_until (tanggal, inklusif)
 *  - jadwal (schedules): satu atau lebih slot {start, end, days}, seperti di ViPlex.
 *    Konten tayang bila waktu sekarang masuk ke SALAH SATU slot.
 *    Jika jam selesai < jam mulai, slot melewati tengah malam (mis. 22:00–02:00).
 *    Tanpa slot = tayang sepanjang hari setiap hari.
 *
 * Semua perhitungan memakai zona waktu config('videotron.timezone').
 */
class VideotronContent extends Model
{
    use HasFactory;

    public const TYPE_MEDIA = 'media';

    public const TYPE_STREAM = 'stream';

    public const TYPE_WEATHER = 'weather';

    /** Page berisi beberapa widget gambar/video (editor program ala ViPlex). */
    public const TYPE_LAYOUT = 'layout';

    public const WIDGET_IMAGE = 'image';

    public const WIDGET_VIDEO = 'video';

    public const WIDGET_TEXT = 'text';

    public const WIDGET_CLOCK = 'clock';

    public const WIDGET_WEATHER = 'weather';

    public const WIDGET_RSS = 'rss';

    public const WIDGET_TIMER = 'timer';

    public const WIDGET_MIXED = 'mixed';

    public const WIDGET_TABLE = 'table';

    public const WIDGET_DOCUMENT = 'document';

    public const WIDGET_COLORFUL = 'colorful';

    public const WIDGET_ENVIRONMENT = 'environment';

    public const WIDGET_STREAM = 'stream';

    public const WIDGET_WEBPAGE = 'webpage';

    public const WIDGET_CUT = 'cut';

    public const WIDGET_LABELS = [
        self::WIDGET_IMAGE => 'Gambar',
        self::WIDGET_VIDEO => 'Video',
        self::WIDGET_TEXT => 'Teks',
        self::WIDGET_CLOCK => 'Jam',
        self::WIDGET_WEATHER => 'Cuaca',
        self::WIDGET_RSS => 'RSS',
        self::WIDGET_TIMER => 'Timer',
        self::WIDGET_MIXED => 'Mixed Media',
        self::WIDGET_TABLE => 'Tabel',
        self::WIDGET_DOCUMENT => 'Dokumen',
        self::WIDGET_COLORFUL => 'Colorful Word',
        self::WIDGET_ENVIRONMENT => 'Environment Monitoring',
        self::WIDGET_STREAM => 'Streaming Media',
        self::WIDGET_WEBPAGE => 'Web Page',
        self::WIDGET_CUT => 'Cut-to-Display',
    ];

    /** Widget yang berisi daftar file media (tabel & dokumen = gambar hasil render). */
    public const MEDIA_WIDGETS = [self::WIDGET_IMAGE, self::WIDGET_VIDEO, self::WIDGET_MIXED, self::WIDGET_TABLE, self::WIDGET_DOCUMENT, self::WIDGET_CUT];

    /** Jenis file yang boleh masuk ke tiap widget media. */
    public static function widgetItemTypes(string $widgetType): array
    {
        return match ($widgetType) {
            self::WIDGET_VIDEO => [MediaFile::TYPE_VIDEO],
            self::WIDGET_MIXED => [MediaFile::TYPE_IMAGE, MediaFile::TYPE_VIDEO],
            self::WIDGET_IMAGE, self::WIDGET_TABLE, self::WIDGET_DOCUMENT, self::WIDGET_CUT => [MediaFile::TYPE_IMAGE],
            default => [],
        };
    }

    /** Sensor Environment Monitoring VNNOX (kunci asli VNNOX => [label, satuan]). */
    public const ENVIRONMENT_SENSORS = [
        'temperature' => ['Suhu', '°C'],
        'airHumidity' => ['Kelembapan', '%RH'],
        'airPressure' => ['Tekanan udara', 'bar'],
        'windSpeed' => ['Kecepatan angin', 'km/h'],
        'windDirection' => ['Arah angin', ''],
        'rainfall' => ['Curah hujan', 'mm'],
        'pmIIV' => ['PM2.5', 'μg/m³'],
        'pmX' => ['PM10', 'μg/m³'],
        'pmC' => ['PM100', 'μg/m³'],
        'noise' => ['Kebisingan', 'dB'],
        'UVR' => ['Radiasi UV', 'nm'],
        'ambiantLight' => ['Cahaya', 'Lux'],
        'coII' => ['CO2', 'ppm'],
        'NOI' => ['Ion negatif', 'ions/cm³'],
        'soilTemperature' => ['Suhu tanah', '°C'],
        'soilMoisture' => ['Kelembapan tanah', 'rh'],
        'soilPH' => ['pH tanah', 'pH'],
        'sunshineDuration' => ['Radiasi matahari', 'W/m²'],
        'snowfall' => ['Salju', 'mm'],
    ];

    public const DEFAULT_ENVIRONMENT = [
        'sensors' => ['temperature', 'airHumidity', 'pmIIV', 'noise'],
        'label_size' => 32,
        'value_size' => 40,
        'color' => '#ffffff',
        'background' => null,
        'bold' => true,
        'scroll' => false,
        'refresh_minutes' => 10,
    ];

    public const DEFAULT_COLORFUL = [
        'segments' => [
            ['text' => 'Selamat ', 'color' => '#ffffff', 'bold' => false, 'background' => null],
            ['text' => 'Datang', 'color' => '#facc15', 'bold' => true, 'background' => null],
        ],
        'font_size' => 64,
        'background' => null,
        'align' => 'center',
        'mode' => 'static',
        'speed' => 3,
    ];

    public const DEFAULT_TABLE = [
        'rows' => [
            ['No', 'Kegiatan', 'Waktu'],
            ['1', 'Apel pagi', '07.00'],
            ['2', 'Rapat koordinasi', '09.00'],
        ],
        'header' => true,
        'font_size' => 32,
        'color' => '#ffffff',
        'background' => '#111827',
        'header_color' => '#111827',
        'header_background' => '#facc15',
        'border_color' => '#6b7280',
        'align' => 'center',
        'render_key' => null,   // sidik isi tabel saat gambar terakhir dibuat
    ];

    public const DEFAULT_DOCUMENT = [
        'name' => null,
        'pages' => 0,
    ];

    /** Cut-to-Display: potongan (dalam piksel gambar sumber) yang ditampilkan di area widget. */
    public const DEFAULT_CUT = [
        'source_id' => null,
        'sx' => 0,
        'sy' => 0,
        'sw' => 0,
        'sh' => 0,
        'fit' => 'stretch',   // stretch = isi penuh area | contain = utuh dengan bingkai hitam
        'render_key' => null,
    ];

    public const DEFAULT_STREAM = ['url' => ''];

    public const DEFAULT_WEBPAGE = ['url' => '', 'refresh_minutes' => 0];

    public const STREAM_SCHEMES_WIDGET = ['https', 'http', 'rtmp', 'rtmps', 'rtsp'];

    public const TEXT_MAX_LENGTH = 1000;

    /** Format jam yang tersedia (kunci => label). */
    public const CLOCK_FORMATS = [
        'time' => 'Jam (14:05:09)',
        'time_short' => 'Jam (14:05)',
        'date' => 'Tanggal (04/10/2026)',
        'date_time' => 'Tanggal & jam',
        'full' => 'Hari, tanggal & jam',
    ];

    public const DEFAULT_TEXT = [
        'content' => 'Teks berjalan',
        'font_size' => 64,
        'color' => '#ffffff',
        'background' => null,
        'bold' => false,
        'align' => 'center',
        'mode' => 'scroll',
        'speed' => 3,
    ];

    public const CLOCK_STYLES = [
        'digital' => 'Digital',
        'analog' => 'Analog',
    ];

    public const DEFAULT_WEATHER = [
        'font_size' => 48,
        'color' => '#ffffff',
        'background' => null,
        'bold' => false,
        'one_line' => true,
        'show_condition' => true,
        'show_temp' => true,
        'show_humidity' => false,
        'show_wind' => false,
    ];

    public const DEFAULT_RSS = [
        'url' => '',
        'max_items' => 10,
        'separator' => '•',
        'font_size' => 48,
        'color' => '#ffffff',
        'background' => null,
        'bold' => false,
        'speed' => 3,
    ];

    public const TIMER_UNITS = [
        'days' => 'Hari (berubah tiap tengah malam)',
        'days_hours' => 'Hari & jam (berubah tiap jam)',
    ];

    public const DEFAULT_TIMER = [
        'target' => null,          // 'Y-m-d\TH:i' di zona waktu videotron
        'unit' => 'days',
        'before' => 'Menuju acara',
        'after' => 'lagi',
        'finished' => 'Hari ini!',
        'font_size' => 64,
        'color' => '#ffffff',
        'background' => null,
        'bold' => true,
        'align' => 'center',
    ];

    public const DEFAULT_CLOCK = [
        'style' => 'digital',
        'format' => 'time',
        'font_size' => 64,
        'color' => '#ffffff',
        'background' => null,
        'bold' => true,
    ];

    public const MAX_WIDGETS = 20;

    public const MAX_WIDGET_ITEMS = 100;

    public const MAX_REPEAT = 999;

    public const TYPE_LABELS = [
        self::TYPE_MEDIA => 'Gambar / video',
        self::TYPE_STREAM => 'Live stream',
        self::TYPE_WEATHER => 'Cuaca BMKG',
        self::TYPE_LAYOUT => 'Page',
    ];

    /** Skema URL stream yang diizinkan */
    public const STREAM_SCHEMES = ['https', 'http', 'rtmp', 'rtmps', 'rtsp'];

    /** 0 = Minggu … 6 = Sabtu (sama dengan Carbon & VNNOX), urut tampilan Senin dulu. */
    public const WEEKDAYS = [
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
        0 => 'Min',
    ];

    public const PLAYBACK_LABELS = [
        'playing' => 'Sedang tayang',
        'off_schedule' => 'Di luar jam tayang',
        'upcoming' => 'Belum berlaku',
        'expired' => 'Kedaluwarsa',
        'inactive' => 'Nonaktif',
    ];

    public const PLAYBACK_COLORS = [
        'playing' => 'success',
        'off_schedule' => 'warning',
        'upcoming' => 'info',
        'expired' => 'danger',
        'inactive' => 'gray',
    ];

    protected $fillable = [
        'type',
        'title',
        'media_file_id',
        'stream_url',
        'duration_seconds',
        'sort_order',
        'is_active',
        'valid_from',
        'valid_until',
        'schedules',
        'widgets',
        'repeat_count',
    ];

    /** Batas jumlah slot jadwal per konten. */
    public const MAX_SCHEDULE_SLOTS = 10;

    protected $attributes = [
        'is_active' => true,
        'sort_order' => 0,
        'valid_from' => null,
        'valid_until' => null,
        'schedules' => null,
        'widgets' => null,
        'repeat_count' => 1,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'duration_seconds' => 'integer',
            'sort_order' => 'integer',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'schedules' => 'array',
            'widgets' => 'array',
            'repeat_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $content): void {
            if ($userId = Auth::id()) {
                $content->created_by = $userId;
            }

            // Item baru otomatis ditaruh di urutan paling bawah.
            if (! $content->sort_order && $content->video_processor_id) {
                $content->sort_order = (int) static::query()
                    ->where('video_processor_id', $content->video_processor_id)
                    ->max('sort_order') + 1;
            }
        });

        static::saving(function (self $content): void {
            // Bersihkan kolom yang tidak relevan dengan tipe item.
            if ($content->type !== self::TYPE_MEDIA) {
                $content->media_file_id = null;
            }

            if ($content->type !== self::TYPE_STREAM) {
                $content->stream_url = null;
            }

            $content->schedules = self::normalizeSchedules($content->schedules);

            $content->widgets = $content->type === self::TYPE_LAYOUT
                ? self::normalizeWidgets($content->widgets)
                : null;
            $content->repeat_count = max(1, min(self::MAX_REPEAT, (int) ($content->repeat_count ?: 1)));
        });
    }

    public static function timezone(): string
    {
        return (string) config('videotron.timezone', 'Asia/Jakarta');
    }

    /**
     * Item aktif & dalam masa berlaku hari ini (filter cepat di database).
     * Jam & hari tayang dicek lewat isPlayableAt() setelah data diambil.
     */
    public function scopePlayable(Builder $query): Builder
    {
        $today = now(self::timezone())->toDateString();

        return $query
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))
            ->orderBy('sort_order');
    }

    public function isPlayableAt(?CarbonInterface $at = null): bool
    {
        return $this->playbackStatus($at) === 'playing';
    }

    /** @return 'playing'|'off_schedule'|'upcoming'|'expired'|'inactive' */
    public function playbackStatus(?CarbonInterface $at = null): string
    {
        $at = ($at ?? now())->copy()->setTimezone(self::timezone());
        $today = $at->toDateString();

        return match (true) {
            ! $this->is_active => 'inactive',
            $this->valid_from && $today < $this->valid_from->toDateString() => 'upcoming',
            $this->valid_until && $today > $this->valid_until->toDateString() => 'expired',
            ! $this->isWithinSchedule($at) => 'off_schedule',
            default => 'playing',
        };
    }

    public function isWithinSchedule(CarbonInterface $at): bool
    {
        return self::withinSlots($this->schedules, (int) $at->dayOfWeek, $at->format('H:i:s'));
    }

    /**
     * Masuk ke salah satu slot? Tanpa slot = selalu tayang.
     *
     * @param  list<array{start: ?string, end: ?string, days: list<int>}>|null  $slots
     */
    public static function withinSlots(?array $slots, int $dayOfWeek, string $time): bool
    {
        if (blank($slots)) {
            return true;
        }

        foreach ($slots as $slot) {
            if (self::withinSchedule($slot['days'] ?? null, $slot['start'] ?? null, $slot['end'] ?? null, $dayOfWeek, $time)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rapikan slot dari form/API: jam jadi H:i:s, hari jadi angka unik 0–6 terurut
     * (kosong = setiap hari), maksimal MAX_SCHEDULE_SLOTS. Tanpa slot = null.
     *
     * @return list<array{start: ?string, end: ?string, days: list<int>}>|null
     */
    public static function normalizeSchedules(mixed $slots): ?array
    {
        if (! is_array($slots)) {
            return null;
        }

        $normalized = [];

        foreach (array_values($slots) as $slot) {
            if (! is_array($slot)) {
                continue;
            }

            $days = collect((array) ($slot['days'] ?? []))
                ->map(fn ($day): int => (int) $day)
                ->filter(fn (int $day): bool => $day >= 0 && $day <= 6)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $normalized[] = [
                'start' => self::normalizeTime($slot['start'] ?? null),
                'end' => self::normalizeTime($slot['end'] ?? null),
                'days' => $days ?: [0, 1, 2, 3, 4, 5, 6],
            ];
        }

        $normalized = array_slice($normalized, 0, self::MAX_SCHEDULE_SLOTS);

        // Satu slot "setiap hari, sepanjang hari" sama saja dengan tanpa jadwal.
        if (count($normalized) === 1 && $normalized[0]['start'] === null && $normalized[0]['end'] === null && count($normalized[0]['days']) === 7) {
            return null;
        }

        return $normalized ?: null;
    }

    /**
     * Terapkan jadwal yang sama ke beberapa konten sekaligus ("Apply schedule").
     *
     * @param  iterable<self>  $contents
     * @return int  jumlah konten yang diperbarui
     */
    public static function applySchedules(iterable $contents, ?array $slots): int
    {
        $slots = self::normalizeSchedules($slots);
        $count = 0;

        foreach ($contents as $content) {
            $content->update(['schedules' => $slots]);
            $count++;
        }

        return $count;
    }

    /**
     * Logika jadwal murni (tanpa database/Carbon) agar mudah diuji.
     *
     * @param  list<int>|null  $days  0 = Minggu … 6 = Sabtu; null/kosong = setiap hari
     * @param  string  $time  format H:i:s
     */
    public static function withinSchedule(?array $days, ?string $start, ?string $end, int $dayOfWeek, string $time): bool
    {
        $days = $days ?: [0, 1, 2, 3, 4, 5, 6];
        $start = $start ?: '00:00:00';
        $end = $end ?: '24:00:00';
        $yesterday = ($dayOfWeek + 6) % 7;

        if ($start <= $end) {
            return in_array($dayOfWeek, $days, true) && $time >= $start && $time < $end;
        }

        // Melewati tengah malam: bagian malam (hari ini) atau bagian dini hari (lanjutan kemarin).
        return (in_array($dayOfWeek, $days, true) && $time >= $start)
            || (in_array($yesterday, $days, true) && $time < $end);
    }

    public function validitySummary(): ?string
    {
        $from = $this->valid_from?->translatedFormat('d M Y');
        $until = $this->valid_until?->translatedFormat('d M Y');

        return match (true) {
            $from && $until => "{$from} – {$until}",
            (bool) $from => "Mulai {$from}",
            (bool) $until => "Sampai {$until}",
            default => null,
        };
    }

    /** @return list<string> Mis. ["Setiap hari · 08:00–15:00", "Sen–Jum · 16:00–21:00"] */
    public function scheduleLines(): array
    {
        return array_map(fn (array $slot): string => self::slotSummary($slot), $this->schedules ?? []);
    }

    public function scheduleSummary(): ?string
    {
        $lines = $this->scheduleLines();

        return $lines === [] ? null : implode('; ', $lines);
    }

    /** @param array{start?: ?string, end?: ?string, days?: ?array} $slot */
    public static function slotSummary(array $slot): string
    {
        $days = array_map('intval', (array) ($slot['days'] ?? []));
        $dayText = ($days === [] || count(array_unique($days)) === 7) ? 'Setiap hari' : self::describeDays($days);

        $start = filled($slot['start'] ?? null) ? substr((string) $slot['start'], 0, 5) : '00:00';
        $end = filled($slot['end'] ?? null) ? substr((string) $slot['end'], 0, 5) : '24:00';

        return "{$dayText} · {$start}–{$end}";
    }

    /** Mis. [1,2,3,4,5] → "Sen–Jum", [0,6] → "Sab, Min" */
    public static function describeDays(array $days): string
    {
        $order = array_keys(self::WEEKDAYS); // Sen..Min
        $sorted = array_values(array_filter($order, fn (int $d): bool => in_array($d, $days, true)));

        $isRun = count($sorted) >= 3
            && array_slice($order, array_search($sorted[0], $order, true), count($sorted)) === $sorted;

        return $isRun
            ? self::WEEKDAYS[$sorted[0]].'–'.self::WEEKDAYS[end($sorted)]
            : implode(', ', array_map(fn (int $d): string => self::WEEKDAYS[$d], $sorted));
    }

    public function displayTitle(): string
    {
        return $this->title
            ?: match ($this->type) {
                self::TYPE_MEDIA => $this->mediaFile?->name ?? 'Media',
                self::TYPE_STREAM => 'Live stream',
                self::TYPE_WEATHER => 'Cuaca BMKG',
                self::TYPE_LAYOUT => 'Page '.$this->sort_order,
                default => 'Konten',
            };
    }

    /** Durasi tayang efektif; null = putar sampai selesai (video / stream). */
    public function effectiveDuration(): ?int
    {
        if ($this->type === self::TYPE_LAYOUT) {
            return $this->layoutDuration();
        }

        if ($this->duration_seconds) {
            return $this->duration_seconds;
        }

        return match (true) {
            $this->type === self::TYPE_MEDIA && $this->mediaFile?->isVideo() && $this->mediaFile->duration_ms => (int) ceil($this->mediaFile->duration_ms / 1000),
            $this->type === self::TYPE_MEDIA && $this->mediaFile?->isImage() => (int) config('videotron.media.default_image_duration', 10),
            $this->type === self::TYPE_WEATHER => (int) config('videotron.media.default_image_duration', 10),
            default => null,
        };
    }

    // ------------------------------------------------------------------
    //  Widget (Page editor)
    // ------------------------------------------------------------------

    /**
     * Rapikan struktur widget dari editor. Posisi & ukuran dalam piksel layar;
     * w/h = 0 berarti mengikuti lebar/tinggi layar penuh.
     *
     * @return list<array{id: string, type: string, x: int, y: int, w: int, h: int, z: int, items: list<array{media_file_id: int, duration: ?int}>}>
     */
    public static function normalizeWidgets(mixed $widgets): array
    {
        if (! is_array($widgets)) {
            return [];
        }

        $normalized = [];

        foreach (array_values($widgets) as $index => $widget) {
            if (! is_array($widget) || ! array_key_exists((string) ($widget['type'] ?? ''), self::WIDGET_LABELS)) {
                continue;
            }

            $type = (string) $widget['type'];
            $id = (string) ($widget['id'] ?? '');

            $base = [
                'id' => preg_match('/^[A-Za-z0-9-]{1,40}$/', $id) ? $id : (string) Str::uuid(),
                'type' => $type,
                'x' => self::px($widget['x'] ?? 0),
                'y' => self::px($widget['y'] ?? 0),
                'w' => self::px($widget['w'] ?? 0),
                'h' => self::px($widget['h'] ?? 0),
                'z' => max(1, min(999, (int) ($widget['z'] ?? $index + 1))),
            ];

            $normalized[] = $base + match ($type) {
                self::WIDGET_TEXT => ['items' => [], 'text' => self::normalizeTextProps($widget['text'] ?? [])],
                self::WIDGET_CLOCK => ['items' => [], 'clock' => self::normalizeClockProps($widget['clock'] ?? [])],
                self::WIDGET_WEATHER => ['items' => [], 'weather' => self::normalizeWeatherProps($widget['weather'] ?? [])],
                self::WIDGET_RSS => ['items' => [], 'rss' => self::normalizeRssProps($widget['rss'] ?? [])],
                self::WIDGET_TIMER => ['items' => [], 'timer' => self::normalizeTimerProps($widget['timer'] ?? [])],
                self::WIDGET_COLORFUL => ['items' => [], 'colorful' => self::normalizeColorfulProps($widget['colorful'] ?? [])],
                self::WIDGET_ENVIRONMENT => ['items' => [], 'environment' => self::normalizeEnvironmentProps($widget['environment'] ?? [])],
                self::WIDGET_STREAM => ['items' => [], 'stream' => ['url' => self::safeUrl($widget['stream']['url'] ?? '', self::STREAM_SCHEMES_WIDGET)]],
                self::WIDGET_WEBPAGE => ['items' => [], 'webpage' => [
                    'url' => self::safeUrl($widget['webpage']['url'] ?? '', ['https', 'http']),
                    'refresh_minutes' => max(0, min(1440, (int) ($widget['webpage']['refresh_minutes'] ?? 0))),
                ]],
                self::WIDGET_CUT => ['items' => self::normalizeItems($widget['items'] ?? []), 'cut' => self::normalizeCutProps($widget['cut'] ?? [])],
                self::WIDGET_TABLE => ['items' => self::normalizeItems($widget['items'] ?? []), 'table' => self::normalizeTableProps($widget['table'] ?? [])],
                self::WIDGET_DOCUMENT => ['items' => self::normalizeItems($widget['items'] ?? []), 'document' => [
                    'name' => mb_substr(trim(preg_replace('/[^\P{C}]/u', '', (string) ($widget['document']['name'] ?? '')) ?? ''), 0, 150) ?: null,
                    'pages' => max(0, min(self::MAX_WIDGET_ITEMS, (int) ($widget['document']['pages'] ?? 0))),
                ]],
                default => ['items' => self::normalizeItems($widget['items'] ?? [])],
            };
        }

        return array_slice($normalized, 0, self::MAX_WIDGETS);
    }

    /** @return list<array{media_file_id: int, duration: ?int}> */
    private static function normalizeItems(mixed $items): array
    {
        $result = [];

        foreach (array_values((array) $items) as $item) {
            $mediaId = (int) (is_array($item) ? ($item['media_file_id'] ?? 0) : 0);

            if ($mediaId <= 0) {
                continue;
            }

            $duration = (int) ($item['duration'] ?? 0);
            $result[] = [
                'media_file_id' => $mediaId,
                'duration' => $duration > 0 ? min($duration, 86_400) : null,
            ];
        }

        return array_slice($result, 0, self::MAX_WIDGET_ITEMS);
    }

    public static function normalizeTextProps(mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $d = self::DEFAULT_TEXT;

        // Teks disimpan apa adanya (ditampilkan sebagai teks, bukan HTML); karakter kontrol dibuang.
        $content = preg_replace('/[^\P{C}\n]/u', '', str_replace(["\r\n", "\r"], "\n", (string) ($props['content'] ?? $d['content']))) ?? '';

        return [
            'content' => mb_substr($content, 0, self::TEXT_MAX_LENGTH),
            'font_size' => max(8, min(1000, (int) ($props['font_size'] ?? $d['font_size']))),
            'color' => self::color($props['color'] ?? null) ?? $d['color'],
            'background' => self::color($props['background'] ?? null),
            'bold' => (bool) ($props['bold'] ?? $d['bold']),
            'align' => in_array($props['align'] ?? null, ['left', 'center', 'right'], true) ? $props['align'] : $d['align'],
            'mode' => in_array($props['mode'] ?? null, ['scroll', 'static'], true) ? $props['mode'] : $d['mode'],
            'speed' => max(1, min(10, (int) ($props['speed'] ?? $d['speed']))),
        ];
    }

    public static function normalizeClockProps(mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $d = self::DEFAULT_CLOCK;

        return [
            'style' => array_key_exists((string) ($props['style'] ?? ''), self::CLOCK_STYLES) ? $props['style'] : $d['style'],
            'format' => array_key_exists((string) ($props['format'] ?? ''), self::CLOCK_FORMATS) ? $props['format'] : $d['format'],
            'font_size' => max(8, min(1000, (int) ($props['font_size'] ?? $d['font_size']))),
            'color' => self::color($props['color'] ?? null) ?? $d['color'],
            'background' => self::color($props['background'] ?? null),
            'bold' => (bool) ($props['bold'] ?? $d['bold']),
        ];
    }

    public static function normalizeWeatherProps(mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $d = self::DEFAULT_WEATHER;
        $bool = fn (string $key): bool => (bool) ($props[$key] ?? $d[$key]);

        $result = [
            'font_size' => max(8, min(1000, (int) ($props['font_size'] ?? $d['font_size']))),
            'color' => self::color($props['color'] ?? null) ?? $d['color'],
            'background' => self::color($props['background'] ?? null),
            'bold' => $bool('bold'),
            'one_line' => $bool('one_line'),
            'show_condition' => $bool('show_condition'),
            'show_temp' => $bool('show_temp'),
            'show_humidity' => $bool('show_humidity'),
            'show_wind' => $bool('show_wind'),
        ];

        // Minimal satu informasi tampil.
        if (! $result['show_condition'] && ! $result['show_temp'] && ! $result['show_humidity'] && ! $result['show_wind']) {
            $result['show_temp'] = true;
        }

        return $result;
    }

    public static function normalizeRssProps(mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $d = self::DEFAULT_RSS;

        $url = trim((string) ($props['url'] ?? ''));
        $validUrl = mb_strlen($url) <= 2048
            && filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);

        $separator = trim(preg_replace('/[^\P{C}]/u', '', (string) ($props['separator'] ?? $d['separator'])) ?? '');

        return [
            'url' => $validUrl ? $url : '',
            'max_items' => max(1, min(30, (int) ($props['max_items'] ?? $d['max_items']))),
            'separator' => mb_substr($separator !== '' ? $separator : $d['separator'], 0, 5),
            'font_size' => max(8, min(1000, (int) ($props['font_size'] ?? $d['font_size']))),
            'color' => self::color($props['color'] ?? null) ?? $d['color'],
            'background' => self::color($props['background'] ?? null),
            'bold' => (bool) ($props['bold'] ?? $d['bold']),
            'speed' => max(1, min(10, (int) ($props['speed'] ?? $d['speed']))),
        ];
    }

    public static function normalizeTimerProps(mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $d = self::DEFAULT_TIMER;
        $line = fn (string $key, int $max): string => mb_substr(trim(preg_replace('/[^\P{C}]/u', '', (string) ($props[$key] ?? $d[$key])) ?? ''), 0, $max);

        $target = null;
        $raw = str_replace(' ', 'T', trim((string) ($props['target'] ?? '')));

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/', $raw, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[4] < 24 && (int) $m[5] < 60) {
            $target = "{$m[1]}-{$m[2]}-{$m[3]}T{$m[4]}:{$m[5]}";
        }

        return [
            'target' => $target,
            'unit' => array_key_exists((string) ($props['unit'] ?? ''), self::TIMER_UNITS) ? $props['unit'] : $d['unit'],
            'before' => $line('before', 100),
            'after' => $line('after', 100),
            'finished' => $line('finished', 150),
            'font_size' => max(8, min(1000, (int) ($props['font_size'] ?? $d['font_size']))),
            'color' => self::color($props['color'] ?? null) ?? $d['color'],
            'background' => self::color($props['background'] ?? null),
            'bold' => (bool) ($props['bold'] ?? $d['bold']),
            'align' => in_array($props['align'] ?? null, ['left', 'center', 'right'], true) ? $props['align'] : $d['align'],
        ];
    }

    /**
     * Teks hitung mundur pada waktu tertentu, mis. "Menuju HUT TNI 3 hari lagi".
     * Setelah waktunya tiba, tampil teks "selesai".
     */
    public static function timerText(array $timer, ?CarbonInterface $now = null): ?string
    {
        if (blank($timer['target'] ?? null)) {
            return null;
        }

        $tz = self::timezone();
        $now = ($now ?? now())->copy()->setTimezone($tz);
        $target = \Illuminate\Support\Carbon::createFromFormat('Y-m-d\TH:i', $timer['target'], $tz);

        if (($timer['unit'] ?? 'days') === 'days') {
            // Selisih hari kalender (H-3, H-2, H-1, lalu "hari ini").
            $days = (int) $now->copy()->startOfDay()->diffInDays($target->copy()->startOfDay(), false);
            $value = $days > 0 ? "{$days} hari" : null;
        } else {
            $seconds = (int) $now->diffInSeconds($target, false);
            $days = intdiv(max(0, $seconds), 86_400);
            $hours = intdiv(max(0, $seconds) % 86_400, 3_600);

            $value = match (true) {
                $seconds <= 0 => null,
                $days > 0 && $hours > 0 => "{$days} hari {$hours} jam",
                $days > 0 => "{$days} hari",
                $hours > 0 => "{$hours} jam",
                default => 'kurang dari 1 jam',
            };
        }

        if ($value === null) {
            return ($timer['finished'] ?? '') !== '' ? $timer['finished'] : null;
        }

        return trim(implode(' ', array_filter([$timer['before'] ?? '', $value, $timer['after'] ?? ''], fn ($part) => $part !== '')));
    }

    /** URL dengan skema yang diizinkan, atau string kosong. */
    private static function safeUrl(mixed $url, array $schemes): string
    {
        $url = trim((string) $url);

        return mb_strlen($url) <= 2048
            && filter_var($url, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), $schemes, true)
            ? $url : '';
    }

    private static function plainLine(mixed $value, int $max, bool $allowNewline = false): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", (string) $value);
        $value = preg_replace($allowNewline ? '/[^\P{C}\n]/u' : '/[^\P{C}]/u', '', $value) ?? '';

        return mb_substr($value, 0, $max);
    }

    public static function normalizeColorfulProps(mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $d = self::DEFAULT_COLORFUL;
        $segments = [];

        foreach (array_values((array) ($props['segments'] ?? $d['segments'])) as $seg) {
            if (! is_array($seg)) {
                continue;
            }

            $text = self::plainLine($seg['text'] ?? '', 300, true);

            if ($text === '') {
                continue;
            }

            $segments[] = [
                'text' => $text,
                'color' => self::color($seg['color'] ?? null) ?? '#ffffff',
                'bold' => (bool) ($seg['bold'] ?? false),
                'background' => self::color($seg['background'] ?? null),
            ];
        }

        return [
            'segments' => array_slice($segments, 0, 20),
            'font_size' => max(8, min(1000, (int) ($props['font_size'] ?? $d['font_size']))),
            'background' => self::color($props['background'] ?? null),
            'align' => in_array($props['align'] ?? null, ['left', 'center', 'right'], true) ? $props['align'] : $d['align'],
            'mode' => in_array($props['mode'] ?? null, ['scroll', 'static'], true) ? $props['mode'] : $d['mode'],
            'speed' => max(1, min(10, (int) ($props['speed'] ?? $d['speed']))),
        ];
    }

    public static function normalizeEnvironmentProps(mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $d = self::DEFAULT_ENVIRONMENT;
        $sensors = array_values(array_intersect(array_keys(self::ENVIRONMENT_SENSORS), (array) ($props['sensors'] ?? $d['sensors'])));

        return [
            'sensors' => $sensors ?: $d['sensors'],
            'label_size' => max(8, min(1000, (int) ($props['label_size'] ?? $d['label_size']))),
            'value_size' => max(8, min(1000, (int) ($props['value_size'] ?? $d['value_size']))),
            'color' => self::color($props['color'] ?? null) ?? $d['color'],
            'background' => self::color($props['background'] ?? null),
            'bold' => (bool) ($props['bold'] ?? $d['bold']),
            'scroll' => (bool) ($props['scroll'] ?? $d['scroll']),
            'refresh_minutes' => max(1, min(1440, (int) ($props['refresh_minutes'] ?? $d['refresh_minutes']))),
        ];
    }

    public static function normalizeCutProps(mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $int = fn (string $key): int => max(0, min(100_000, (int) round((float) ($props[$key] ?? 0))));
        $source = (int) ($props['source_id'] ?? 0);

        return [
            'source_id' => $source > 0 ? $source : null,
            'sx' => $int('sx'),
            'sy' => $int('sy'),
            'sw' => $int('sw'),
            'sh' => $int('sh'),
            'fit' => in_array($props['fit'] ?? null, ['stretch', 'contain'], true) ? $props['fit'] : 'stretch',
            'render_key' => is_string($props['render_key'] ?? null) && preg_match('/^[a-z0-9]{1,64}$/', $props['render_key']) ? $props['render_key'] : null,
        ];
    }

    public static function normalizeTableProps(mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $d = self::DEFAULT_TABLE;
        $rows = [];

        foreach (array_slice(array_values((array) ($props['rows'] ?? $d['rows'])), 0, 30) as $row) {
            $rows[] = array_map(fn ($cell): string => self::plainLine($cell, 100), array_slice(array_values((array) $row), 0, 10));
        }

        // Semua baris dibuat sama panjang.
        $cols = max(1, max(array_map('count', $rows ?: [[]])));
        $rows = array_map(fn (array $row): array => array_pad($row, $cols, ''), $rows ?: [array_fill(0, $cols, '')]);

        return [
            'rows' => $rows,
            'header' => (bool) ($props['header'] ?? $d['header']),
            'font_size' => max(8, min(500, (int) ($props['font_size'] ?? $d['font_size']))),
            'color' => self::color($props['color'] ?? null) ?? $d['color'],
            'background' => self::color($props['background'] ?? null) ?? $d['background'],
            'header_color' => self::color($props['header_color'] ?? null) ?? $d['header_color'],
            'header_background' => self::color($props['header_background'] ?? null) ?? $d['header_background'],
            'border_color' => self::color($props['border_color'] ?? null) ?? $d['border_color'],
            'align' => in_array($props['align'] ?? null, ['left', 'center', 'right'], true) ? $props['align'] : $d['align'],
            'render_key' => is_string($props['render_key'] ?? null) && preg_match('/^[a-z0-9]{1,64}$/', $props['render_key']) ? $props['render_key'] : null,
        ];
    }

    /** Warna #rrggbb (huruf kecil) atau null. */
    private static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : null;
    }

    private static function px(mixed $value): int
    {
        return max(0, min(16_384, (int) round((float) $value)));
    }

    /**
     * Widget dengan ukuran final di kanvas: w/h = 0 diganti ukuran layar,
     * dan semuanya dijepit agar tidak keluar dari layar.
     */
    public function resolvedWidgets(int $canvasWidth, int $canvasHeight): array
    {
        return array_map(function (array $widget) use ($canvasWidth, $canvasHeight): array {
            $w = $widget['w'] ?: $canvasWidth;
            $h = $widget['h'] ?: $canvasHeight;
            $x = min($widget['x'], max(0, $canvasWidth - 1));
            $y = min($widget['y'], max(0, $canvasHeight - 1));

            return ['w' => max(1, min($w, $canvasWidth - $x)), 'h' => max(1, min($h, $canvasHeight - $y)), 'x' => $x, 'y' => $y] + $widget;
        }, $this->widgets ?? []);
    }

    /** @return list<int> */
    public function widgetMediaIds(): array
    {
        return collect($this->widgets ?? [])
            ->flatMap(fn (array $widget): array => array_column($widget['items'] ?? [], 'media_file_id'))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** Durasi 1 item widget dalam detik. */
    public static function itemDuration(array $item, ?MediaFile $media): int
    {
        if (! empty($item['duration'])) {
            return (int) $item['duration'];
        }

        if ($media?->isVideo() && $media->duration_ms) {
            return (int) ceil($media->duration_ms / 1000);
        }

        return (int) config('videotron.media.default_image_duration', 10);
    }

    /**
     * Durasi 1 kali putar Page = widget dengan total durasi terpanjang.
     *
     * @param  Collection<int, MediaFile>|null  $media  media per id (opsional, agar tidak query ulang)
     */
    public function layoutDuration(?Collection $media = null): ?int
    {
        $media ??= MediaFile::query()->whereKey($this->widgetMediaIds())->get()->keyBy('id');
        $longest = 0;

        foreach ($this->widgets ?? [] as $widget) {
            $total = 0;

            foreach ($widget['items'] ?? [] as $item) {
                $total += self::itemDuration($item, $media->get($item['media_file_id']));
            }

            $longest = max($longest, $total);
        }

        if ($longest > 0) {
            return $longest;
        }

        // Page tanpa gambar/video (hanya teks/jam): pakai durasi page.
        $hasWidgets = ($this->widgets ?? []) !== [];

        return $hasWidgets
            ? ($this->duration_seconds ?: (int) config('videotron.media.default_image_duration', 10))
            : null;
    }

    /**
     * Sesuaikan posisi, ukuran, dan ukuran huruf widget ke resolusi layar lain
     * (dipakai saat menyalin program ke videotron dengan resolusi berbeda).
     */
    public static function scaleWidgets(array $widgets, int $fromW, int $fromH, int $toW, int $toH): array
    {
        if ($fromW === $toW && $fromH === $toH) {
            return $widgets;
        }

        $sx = $toW / max(1, $fromW);
        $sy = $toH / max(1, $fromH);
        $font = fn ($v): int => max(8, min(1000, (int) round((int) $v * $sy)));

        return array_map(function (array $w) use ($sx, $sy, $font, $fromW, $fromH, $toW, $toH): array {
            // 0 = ikut ukuran layar: tetap 0.
            $w['x'] = (int) round($w['x'] * $sx);
            $w['y'] = (int) round($w['y'] * $sy);
            $w['w'] = $w['w'] ? (int) round($w['w'] * $sx) : 0;
            $w['h'] = $w['h'] ? (int) round($w['h'] * $sy) : 0;

            foreach (['text', 'clock', 'weather', 'rss', 'timer', 'colorful', 'table'] as $key) {
                if (isset($w[$key]['font_size'])) {
                    $w[$key]['font_size'] = $font($w[$key]['font_size']);
                }
            }

            if (isset($w['environment'])) {
                $w['environment']['label_size'] = $font($w['environment']['label_size']);
                $w['environment']['value_size'] = $font($w['environment']['value_size']);
            }

            if (isset($w['cut'])) {
                $w['cut']['render_key'] = null;
            }

            if (isset($w['table'])) {
                $w['table']['render_key'] = null; // gambar tabel dibuat ulang saat page dibuka & disimpan
            }

            return $w;
        }, $widgets);
    }

    /**
     * Salin semua page (konten, jadwal, masa berlaku) dari satu videotron ke videotron lain.
     *
     * @param  bool  $replace  true = hapus dulu semua konten di tujuan
     * @return int  jumlah page yang disalin
     */
    public static function copyProgram(VideoProcessor $from, VideoProcessor $to, bool $replace = true): int
    {
        if ($from->is($to)) {
            return 0;
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($from, $to, $replace): int {
            if ($replace) {
                $to->contents()->delete();
            }

            $order = (int) $to->contents()->max('sort_order');
            $count = 0;

            foreach ($from->contents()->get() as $page) {
                $copy = $page->replicate(['created_by', 'video_processor_id']);
                $copy->video_processor_id = $to->id;
                $copy->sort_order = ++$order;

                if ($page->type === self::TYPE_LAYOUT) {
                    $copy->widgets = self::scaleWidgets(
                        array_map(fn (array $w): array => ['id' => (string) Str::uuid()] + $w, $page->widgets ?? []),
                        $from->canvasWidth(), $from->canvasHeight(), $to->canvasWidth(), $to->canvasHeight(),
                    );
                }

                $copy->save();
                $count++;
            }

            return $count;
        });
    }

    /** Hapus media tertentu dari semua widget (dipanggil saat media dihapus). */
    public static function removeMediaFromWidgets(int $mediaId): void
    {
        static::query()->where('type', self::TYPE_LAYOUT)->orderBy('id')->each(function (self $page) use ($mediaId): void {
            if (! in_array($mediaId, $page->widgetMediaIds(), true)) {
                return;
            }

            $page->widgets = array_map(function (array $widget) use ($mediaId): array {
                $widget['items'] = array_values(array_filter(
                    $widget['items'] ?? [],
                    fn (array $item): bool => (int) $item['media_file_id'] !== $mediaId,
                ));

                return $widget;
            }, $page->widgets ?? []);

            $page->saveQuietly();
        });
    }

    private static function normalizeTime(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?/', (string) $value, $m)
            ? sprintf('%02d:%02d:%02d', $m[1], $m[2], $m[3] ?? 0)
            : null;
    }

    public function videoProcessor(): BelongsTo
    {
        return $this->belongsTo(VideoProcessor::class);
    }

    public function mediaFile(): BelongsTo
    {
        return $this->belongsTo(MediaFile::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}