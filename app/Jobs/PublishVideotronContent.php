<?php

namespace App\Jobs;

use App\Models\PublishLog;
use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Publishing\PlaylistManifest;
use App\Services\Publishing\PublisherManager;
use App\Services\Publishing\PublishResult;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Kirim daftar konten satu videotron ke controller-nya, di background.
 */
class PublishVideotronContent implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800; // upload video besar bisa lama

    public int $uniqueFor = 1800;

    /**
     * @param  string  $trigger  manual | bulk | copy | auto (untuk riwayat)
     * @param  int|null  $userId  siapa yang memicu (null = sistem)
     */
    public function __construct(
        public VideoProcessor $processor,
        public string $trigger = 'manual',
        public ?int $userId = null,
    ) {
    }

    public function uniqueId(): string
    {
        return (string) $this->processor->getKey();
    }

    public function handle(PublisherManager $publishers): void
    {
        $log = PublishLog::create([
            'video_processor_id' => $this->processor->id,
            'user_id' => $this->userId,
            'trigger' => array_key_exists($this->trigger, PublishLog::TRIGGER_LABELS) ? $this->trigger : 'manual',
            'status' => 'running',
            'started_at' => now(),
        ]);

        $manifest = PlaylistManifest::build($this->processor);

        if ($manifest->isEmpty()) {
            $result = PublishResult::failed('Tidak ada konten yang sedang dalam masa berlaku & jam tayang untuk dikirim.');
            $this->processor->recordPublish($result);
            $this->finishLog($log, $result, $manifest);

            return;
        }

        try {
            $result = $publishers->driverFor($this->processor)->publish($this->processor, $manifest);
        } catch (Throwable $e) {
            Log::error('Gagal mengirim konten ke videotron.', [
                'video_processor_id' => $this->processor->id,
                'error' => $e->getMessage(),
            ]);

            $result = PublishResult::failed('Terjadi kesalahan saat mengirim: '.$e->getMessage());
        }

        $this->processor->recordPublish($result, $manifest->signature());
        $this->finishLog($log, $result, $manifest);
    }

    /** Job gagal total (mis. timeout): catatan riwayat yang masih "sedang dikirim" ditandai gagal. */
    public function failed(?Throwable $e): void
    {
        PublishLog::query()
            ->where('video_processor_id', $this->processor->id)
            ->where('status', 'running')
            ->update([
                'status' => 'failed',
                'message' => mb_substr('Proses pengiriman terhenti: '.($e?->getMessage() ?? 'tidak diketahui'), 0, 5000),
                'finished_at' => now(),
            ]);
    }

    /** Lengkapi catatan riwayat: hasil, pesan, dan ringkasan page yang dikirim. */
    private function finishLog(PublishLog $log, PublishResult $result, PlaylistManifest $manifest): void
    {
        $pages = array_map(function (array $item): array {
            $widgets = array_map(
                fn (array $w): string => VideotronContent::WIDGET_LABELS[$w['type']] ?? $w['type'],
                $item['widgets'] ?? [],
            );

            return [
                'title' => mb_substr((string) ($item['title'] ?? 'Konten'), 0, 150),
                'type' => VideotronContent::TYPE_LABELS[$item['type']] ?? $item['type'],
                'duration' => $item['duration_seconds'] ?? null,
                'widgets' => array_values(array_unique($widgets)),
            ];
        }, array_slice($manifest->items, 0, 200));

        $log->forceFill([
            'status' => $result->status,
            'message' => filled($result->message) ? mb_substr((string) $result->message, 0, 5000) : null,
            'page_count' => count($manifest->items),
            'pages' => $pages,
            'finished_at' => now(),
        ])->save();
    }
}