<?php

namespace App\Jobs;

use App\Models\VideoProcessor;
use App\Services\Connectivity\ConnectivityChecker;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Cek koneksi satu video processor di background.
 * ShouldBeUnique: klik "cek" berulang kali tidak menumpuk job yang sama.
 */
class CheckVideoProcessorConnectivity implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public int $uniqueFor = 60;

    public function __construct(public VideoProcessor $processor)
    {
    }

    public function uniqueId(): string
    {
        return (string) $this->processor->getKey();
    }

    public function handle(ConnectivityChecker $checker): void
    {
        $this->processor->recordConnectivity($checker->check($this->processor));
    }
}