<?php

namespace App\Console\Commands;

use App\Jobs\PublishVideotronContent;
use App\Models\VideoProcessor;
use App\Services\Publishing\PlaylistManifest;
use App\Services\Publishing\PublisherManager;
use App\Services\Publishing\PublishResult;
use Illuminate\Console\Command;

/**
 * Kirim ulang playlist otomatis bila susunan konten yang sedang tayang berubah
 * karena masa berlaku / jadwal (mis. konten pagi selesai, konten malam mulai).
 *
 * Dijalankan scheduler tiap menit. Hanya untuk videotron yang:
 *  - aktif,
 *  - punya driver pengiriman (mis. NovaStar via VNNOX),
 *  - pengiriman terakhirnya BERHASIL (agar tidak mengulang kegagalan tiap menit).
 */
class SyncVideotronSchedules extends Command
{
    protected $signature = 'videotron:sync-schedules';

    protected $description = 'Kirim ulang playlist videotron bila konten yang sedang tayang berubah karena jadwal';

    public function handle(PublisherManager $publishers): int
    {
        if (! config('videotron.publishing.auto_sync', true)) {
            $this->components->info('Sinkronisasi otomatis dimatikan (VIDEOTRON_AUTO_SYNC=false).');

            return self::SUCCESS;
        }

        $queued = 0;

        $processors = VideoProcessor::query()
            ->where('is_active', true)
            ->where('publish_status', PublishResult::SUCCESS)
            ->whereNotNull('published_signature')
            ->cursor();

        foreach ($processors as $processor) {
            if (! $publishers->supports($processor)) {
                continue;
            }

            $signature = PlaylistManifest::build($processor)->signature();

            if ($signature === $processor->published_signature) {
                continue;
            }

            $processor->markPublishQueued();
            PublishVideotronContent::dispatch($processor, 'auto');
            $queued++;
        }

        $this->components->info("{$queued} videotron dijadwalkan untuk dikirim ulang.");

        return self::SUCCESS;
    }
}