<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal tayang jadi BANYAK slot per konten (seperti ViPlex):
 *   schedules = [
 *     {"start": "08:00:00", "end": "15:00:00", "days": [0,1,2,3,4,5,6]},
 *     {"start": "16:00:00", "end": "21:00:00", "days": [1,2,3,4,5]},
 *   ]
 * null / [] = tayang sepanjang hari setiap hari.
 *
 * Jadwal lama (schedule_days + schedule_start/end) dipindah jadi slot pertama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->json('schedules')->nullable()->after('valid_until');
        });

        DB::table('videotron_contents')
            ->where(fn ($q) => $q->whereNotNull('schedule_days')
                ->orWhereNotNull('schedule_start')
                ->orWhereNotNull('schedule_end'))
            ->orderBy('id')
            ->each(function (object $row): void {
                $days = json_decode((string) $row->schedule_days, true);

                DB::table('videotron_contents')->where('id', $row->id)->update([
                    'schedules' => json_encode([[
                        'start' => $row->schedule_start,
                        'end' => $row->schedule_end,
                        'days' => is_array($days) && $days !== [] ? array_map('intval', $days) : [0, 1, 2, 3, 4, 5, 6],
                    ]]),
                ]);
            });

        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->dropColumn(['schedule_days', 'schedule_start', 'schedule_end']);
        });
    }

    public function down(): void
    {
        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->json('schedule_days')->nullable()->after('valid_until');
            $table->time('schedule_start')->nullable()->after('schedule_days');
            $table->time('schedule_end')->nullable()->after('schedule_start');
        });

        // Hanya slot pertama yang bisa dikembalikan ke format lama.
        DB::table('videotron_contents')->whereNotNull('schedules')->orderBy('id')->each(function (object $row): void {
            $first = json_decode((string) $row->schedules, true)[0] ?? null;

            if (is_array($first)) {
                DB::table('videotron_contents')->where('id', $row->id)->update([
                    'schedule_days' => json_encode($first['days'] ?? null),
                    'schedule_start' => $first['start'] ?? null,
                    'schedule_end' => $first['end'] ?? null,
                ]);
            }
        });

        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->dropColumn('schedules');
        });
    }
};