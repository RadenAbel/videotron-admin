<?php

namespace App\Services\Publishing;

use App\Models\VideoProcessor;

/**
 * Kontrak driver pengiriman konten ke controller videotron.
 *
 * Satu driver per merek controller (NovaStar, Colorlight, Huidu, ...).
 * Daftarkan di config/videotron.php → publishing.drivers.
 */
interface ContentPublisher
{
    public function publish(VideoProcessor $processor, PlaylistManifest $manifest): PublishResult;
}