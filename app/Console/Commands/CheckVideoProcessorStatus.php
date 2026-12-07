<?php

namespace App\Console\Commands;

use App\Jobs\CheckVideoProcessorConnectivity;
use App\Models\VideoProcessor;
use App\Services\Connectivity\ConnectivityChecker;
use Illuminate\Console\Command;

class CheckVideoProcessorStatus extends Command
{
    protected $signature = 'videotron:check-status
        {--all : Ikut cek video processor yang nonaktif}
        {--queue : Jalankan lewat queue (butuh queue worker)}';

    protected $description = 'Cek koneksi semua video processor (port TCP atau ping)';

    public function handle(ConnectivityChecker $checker): int
    {
        $query = VideoProcessor::query()->orderBy('ip_long');

        if (! $this->option('all')) {
            $query->where('is_active', true);
        }

        if ($this->option('queue')) {
            $count = 0;

            foreach ($query->cursor() as $processor) {
                CheckVideoProcessorConnectivity::dispatch($processor);
                $count++;
            }

            $this->components->info("{$count} pengecekan dikirim ke queue.");

            return self::SUCCESS;
        }

        $rows = [];
        $online = 0;

        foreach ($query->cursor() as $processor) {
            $result = $checker->check($processor);
            $processor->recordConnectivity($result);

            $online += $result->online ? 1 : 0;
            $rows[] = [
                $processor->name,
                $processor->ip_address,
                $result->online ? 'ONLINE' : 'OFFLINE',
                $result->online ? $result->latencyMs.' ms' : ($result->error ?? '-'),
            ];
        }

        if ($rows === []) {
            $this->components->warn('Tidak ada video processor untuk dicek.');

            return self::SUCCESS;
        }

        $this->table(['Nama', 'IP', 'Status', 'Latensi / keterangan'], $rows);
        $this->components->info(sprintf('%d dari %d video processor online.', $online, count($rows)));

        return self::SUCCESS;
    }
}