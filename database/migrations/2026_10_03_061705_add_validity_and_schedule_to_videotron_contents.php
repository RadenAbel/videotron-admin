<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ganti starts_at/ends_at dengan:
 *  - masa berlaku (validity range): valid_from – valid_until (tanggal)
 *  - jadwal tayang (schedule): hari dalam seminggu + jam mulai – jam selesai
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->date('valid_from')->nullable()->after('is_active');
            $table->date('valid_until')->nullable()->after('valid_from');
            $table->json('schedule_days')->nullable()->after('valid_until'); // null = setiap hari; 0 = Minggu … 6 = Sabtu
            $table->time('schedule_start')->nullable()->after('schedule_days');
            $table->time('schedule_end')->nullable()->after('schedule_start');
        });

        // Pindahkan data lama (starts_at/ends_at) ke masa berlaku.
        $tz = config('videotron.timezone', 'Asia/Jakarta');

        DB::table('videotron_contents')
            ->where(fn ($q) => $q->whereNotNull('starts_at')->orWhereNotNull('ends_at'))
            ->orderBy('id')
            ->each(function (object $row) use ($tz): void {
                DB::table('videotron_contents')->where('id', $row->id)->update([
                    'valid_from' => $row->starts_at ? Carbon::parse($row->starts_at)->setTimezone($tz)->toDateString() : null,
                    'valid_until' => $row->ends_at ? Carbon::parse($row->ends_at)->setTimezone($tz)->toDateString() : null,
                ]);
            });

        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->dropColumn(['starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
        });

        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->dropColumn(['valid_from', 'valid_until', 'schedule_days', 'schedule_start', 'schedule_end']);
        });
    }
};