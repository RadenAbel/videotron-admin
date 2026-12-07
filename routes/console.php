<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cek koneksi semua video processor aktif tiap 5 menit.
// Lokal: php artisan schedule:work | Server: cron "* * * * * php artisan schedule:run"
Schedule::command('videotron:check-status')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Kirim ulang playlist bila konten yang sedang tayang berubah karena masa berlaku / jadwal.
Schedule::command('videotron:sync-schedules')
    ->everyMinute()
    ->withoutOverlapping();

// Hapus riwayat pengiriman yang sudah melewati batas simpan (VIDEOTRON_PUBLISH_LOG_DAYS).
Schedule::command('model:prune', ['--model' => [\App\Models\PublishLog::class]])->daily();