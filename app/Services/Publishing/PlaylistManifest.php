<?php

namespace App\Services\Publishing;

use App\Models\MediaFile;
use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Rss\RssFeedService;
use App\Services\Weather\BmkgWeatherService;

/**
 * Daftar konten siap kirim untuk satu videotron, dalam bentuk netral
 * (tidak terikat merek). Driver tiap merek menerjemahkannya ke format controller.
 *
 * Media diberi URL sementara bertanda tangan, sehingga driver / controller
 * bisa mengunduhnya tanpa membuka folder media ke publik.
 */
final readonly class PlaylistManifest
{
    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function __construct(
        public int $videoProcessorId,
        public array $items,
        public string $generatedAt,
    ) {
    }

    public static function build(VideoProcessor $processor, ?int $urlTtlMinutes = null): self
    {
        // Player biasanya mengunduh media beberapa saat setelah publish (atau saat online
        // kembali), jadi URL dibuat berlaku cukup lama. Atur lewat config bila perlu.
        $urlTtlMinutes ??= (int) config('videotron.publishing.media_url_ttl_minutes', 10080);
        $weather = app(BmkgWeatherService::class);
        $items = [];

        // Hanya konten yang aktif, dalam masa berlaku, dan sedang masuk jam/hari tayang.
        $now = now();
        $contents = $processor->contents()->playable()->with('mediaFile')->get()
            ->filter(fn (VideotronContent $content): bool => $content->isPlayableAt($now));

        // Semua media yang dipakai widget Page, dimuat sekali.
        $widgetMedia = MediaFile::query()
            ->whereKey($contents->flatMap(fn (VideotronContent $c): array => $c->widgetMediaIds())->unique()->values())
            ->get()
            ->each(fn (MediaFile $media) => $media->ensureChecksums())
            ->keyBy('id');
        [$canvasW, $canvasH] = [$processor->canvasWidth(), $processor->canvasHeight()];

        // Lokasi cuaca diambil sekali saja per pengiriman, hanya jika ada widget cuaca.
        $place = false;
        $weatherPlace = function () use (&$place, $processor): ?array {
            if ($place === false) {
                $place = static::weatherPlace($processor);
            }

            return $place;
        };

        foreach ($contents as $content) {
            /** @var VideotronContent $content */
            $item = [
                'id' => $content->id,
                'type' => $content->type,
                'title' => $content->displayTitle(),
                'duration_seconds' => $content->effectiveDuration(),
            ];

            if ($content->type === VideotronContent::TYPE_MEDIA) {
                $media = $content->mediaFile;

                if (! $media) {
                    continue;
                }

                $media->ensureChecksums();

                $item += [
                    'media_type' => $media->type,
                    'mime_type' => $media->mime_type,
                    'size' => $media->size,
                    'width' => $media->width,
                    'height' => $media->height,
                    'checksum' => $media->checksum,
                    'md5' => $media->md5,
                    'media_duration_ms' => $media->duration_ms,
                    'url' => $media->temporaryUrl($urlTtlMinutes),
                    'file_exists' => $media->fileExists(),
                ];
            }

            if ($content->type === VideotronContent::TYPE_LAYOUT) {
                $widgets = static::layoutWidgets($content, $widgetMedia, $canvasW, $canvasH, $urlTtlMinutes, $weatherPlace);

                if ($widgets === []) {
                    continue; // page kosong tidak dikirim
                }

                $item = [
                    'duration_seconds' => $content->layoutDuration($widgetMedia),
                    'repeat_count' => $content->repeat_count ?: 1,
                    'canvas' => ['w' => $canvasW, 'h' => $canvasH],
                    'widgets' => $widgets,
                ] + $item;
            }

            if ($content->type === VideotronContent::TYPE_STREAM) {
                $item['url'] = $content->stream_url;
            }

            if ($content->type === VideotronContent::TYPE_WEATHER) {
                $forecast = $weather->forecastFor($processor);
                $item += [
                    'adm4' => $processor->bmkg_adm4,
                    'summary' => $forecast?->summary(),
                    'location' => $forecast?->location,
                    'source' => 'BMKG',
                ];
            }

            $items[] = $item;
        }

        return new self($processor->id, $items, now()->toIso8601String());
    }

    /**
     * Widget page dalam bentuk netral: posisi piksel + daftar file berurutan.
     *
     * @param  \Illuminate\Support\Collection<int, MediaFile>  $media
     */
    protected static function layoutWidgets(VideotronContent $page, $media, int $canvasW, int $canvasH, int $urlTtlMinutes, ?\Closure $weatherPlace = null): array
    {
        $widgets = [];

        foreach ($page->resolvedWidgets($canvasW, $canvasH) as $widget) {
            $position = [
                'id' => $widget['id'],
                'type' => $widget['type'],
                'x' => $widget['x'],
                'y' => $widget['y'],
                'w' => $widget['w'],
                'h' => $widget['h'],
                'z' => $widget['z'],
            ];

            // Teks & jam tidak punya file: kirim propertinya saja.
            if ($widget['type'] === VideotronContent::WIDGET_TEXT) {
                if (trim($widget['text']['content'] ?? '') !== '') {
                    $widgets[] = $position + ['text' => $widget['text']];
                }

                continue;
            }

            if ($widget['type'] === VideotronContent::WIDGET_CLOCK) {
                $widgets[] = $position + ['clock' => $widget['clock'], 'timezone' => VideotronContent::timezone()];

                continue;
            }

            // Widget yang cukup membawa propertinya saja.
            $propsKey = [
                VideotronContent::WIDGET_COLORFUL => 'colorful',
                VideotronContent::WIDGET_ENVIRONMENT => 'environment',
                VideotronContent::WIDGET_STREAM => 'stream',
                VideotronContent::WIDGET_WEBPAGE => 'webpage',
            ][$widget['type']] ?? null;

            if ($propsKey !== null) {
                $widgets[] = $position + [$propsKey => $widget[$propsKey]];

                continue;
            }

            if ($widget['type'] === VideotronContent::WIDGET_TIMER) {
                // Teks hitung mundur dihitung sekarang; ikut sidik playlist sehingga
                // dikirim ulang otomatis saat angkanya berubah (tiap hari / tiap jam).
                $widgets[] = $position + [
                    'timer' => $widget['timer'],
                    'timer_text' => VideotronContent::timerText($widget['timer']),
                ];

                continue;
            }

            if ($widget['type'] === VideotronContent::WIDGET_RSS) {
                $feed = filled($widget['rss']['url'])
                    ? app(RssFeedService::class)->fetch($widget['rss']['url'], $widget['rss']['max_items'])
                    : ['ok' => false, 'message' => 'Alamat feed RSS belum diisi.'];

                $widgets[] = $position + [
                    'rss' => $widget['rss'],
                    'headlines' => $feed['ok'] ? array_column($feed['items'], 'title') : [],
                    'feed_error' => $feed['ok'] ? null : $feed['message'],
                ];

                continue;
            }

            if ($widget['type'] === VideotronContent::WIDGET_WEATHER) {
                $widgets[] = $position + ['weather' => $widget['weather'], 'place' => $weatherPlace ? $weatherPlace() : null];

                continue;
            }

            $items = [];

            foreach ($widget['items'] as $entry) {
                /** @var MediaFile|null $file */
                $file = $media->get($entry['media_file_id']);

                if (! $file) {
                    continue;
                }

                $items[] = [
                    'media_file_id' => $file->id,
                    'title' => $file->name,
                    'media_type' => $file->type,
                    'mime_type' => $file->mime_type,
                    'size' => $file->size,
                    'width' => $file->width,
                    'height' => $file->height,
                    'checksum' => $file->checksum,
                    'md5' => $file->md5,
                    'duration_seconds' => VideotronContent::itemDuration($entry, $file),
                    'url' => $file->temporaryUrl($urlTtlMinutes),
                    'file_exists' => $file->fileExists(),
                ];
            }

            if ($items !== []) {
                $widgets[] = $position + ['items' => $items];
            }
        }

        return $widgets;
    }

    /**
     * Lokasi cuaca videotron (nama & koordinat) dari data wilayah BMKG.
     *
     * @return array{address: string, latitude: float, longitude: float}|null
     */
    public static function weatherPlace(VideoProcessor $processor): ?array
    {
        $forecast = app(BmkgWeatherService::class)->forecastFor($processor);

        return ($forecast && $forecast->latitude !== null && $forecast->longitude !== null)
            ? ['address' => $forecast->location, 'latitude' => $forecast->latitude, 'longitude' => $forecast->longitude]
            : null;
    }

    /**
     * Sidik susunan playlist (tanpa URL sementara yang selalu berubah).
     * Berubah bila konten yang sedang tayang, urutan, durasi, atau file-nya berubah.
     */
    public function signature(): string
    {
        $parts = array_map(function (array $item): array {
            $clean = static::withoutVolatile($item);

            if ($item['type'] === VideotronContent::TYPE_STREAM) {
                $clean['stream_url'] = $item['url'] ?? null;
            }

            return $clean;
        }, $this->items);

        return hash('sha256', json_encode($parts));
    }

    /** Buang data yang berubah sendiri (URL bertanda tangan, data cuaca) dari sidik. */
    protected static function withoutVolatile(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (in_array($key, ['url', 'summary', 'location', 'file_exists', 'title'], true)) {
                continue;
            }

            $result[$key] = is_array($value) ? static::withoutVolatile($value) : $value;
        }

        return $result;
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    public function toArray(): array
    {
        return [
            'video_processor_id' => $this->videoProcessorId,
            'generated_at' => $this->generatedAt,
            'items' => $this->items,
        ];
    }
}