<?php

namespace App\Services\Publishing\Drivers;

use App\Models\VideoProcessor;
use App\Services\Publishing\ContentPublisher;
use App\Services\Publishing\PlaylistManifest;
use App\Services\Publishing\PublishResult;

/**
 * Dipakai untuk merek yang belum punya driver. Memberi pesan jelas
 * (bukan pura-pura sukses) supaya admin tahu konten belum terkirim.
 */
class UnsupportedPublisher implements ContentPublisher
{
    public function publish(VideoProcessor $processor, PlaylistManifest $manifest): PublishResult
    {
        $brand = $processor->brandLabel() ?? 'tanpa merek';

        return PublishResult::unsupported(
            "Pengiriman langsung ke controller {$brand} belum tersedia. Driver untuk merek ini perlu dibuat terlebih dahulu."
        );
    }
}