<?php

namespace App\Services\Publishing;

use App\Models\VideoProcessor;
use App\Services\Publishing\Drivers\UnsupportedPublisher;
use InvalidArgumentException;

/**
 * Memilih driver pengiriman sesuai merek video processor.
 */
class PublisherManager
{
    public function driverFor(VideoProcessor $processor): ContentPublisher
    {
        $class = config('videotron.publishing.drivers', [])[$processor->brand] ?? null;

        if ($class === null) {
            return app(UnsupportedPublisher::class);
        }

        $driver = app($class);

        if (! $driver instanceof ContentPublisher) {
            throw new InvalidArgumentException("Driver [{$class}] harus mengimplementasikan ContentPublisher.");
        }

        return $driver;
    }

    public function supports(VideoProcessor $processor): bool
    {
        return isset(config('videotron.publishing.drivers', [])[$processor->brand]);
    }
}