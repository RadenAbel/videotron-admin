<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Editor program ala ViPlex:
 *  - video_processors: resolusi layar (kanvas editor).
 *  - videotron_contents: tiap baris kini = 1 "Page" berisi beberapa widget (JSON),
 *    plus jumlah ulang (repeat_count) seperti "1times" di ViPlex.
 *
 * Konten media lama diubah otomatis menjadi Page dengan 1 widget layar penuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_processors', function (Blueprint $table) {
            $table->unsignedSmallInteger('screen_width')->nullable()->after('port');
            $table->unsignedSmallInteger('screen_height')->nullable()->after('screen_width');
        });

        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->json('widgets')->nullable()->after('stream_url');
            $table->unsignedSmallInteger('repeat_count')->default(1)->after('widgets');
        });

        $media = DB::table('media_files')->pluck('type', 'id');

        DB::table('videotron_contents')
            ->where('type', 'media')
            ->orderBy('id')
            ->each(function (object $row) use ($media): void {
                $type = $media[$row->media_file_id] ?? null;

                if ($type === null) {
                    return;
                }

                DB::table('videotron_contents')->where('id', $row->id)->update([
                    'type' => 'layout',
                    'media_file_id' => null,
                    'widgets' => json_encode([[
                        'id' => (string) Str::uuid(),
                        'type' => $type, // image | video
                        // 0 = ikut lebar/tinggi layar (diisi saat dibuka di editor)
                        'x' => 0, 'y' => 0, 'w' => 0, 'h' => 0, 'z' => 1,
                        'items' => [[
                            'media_file_id' => (int) $row->media_file_id,
                            'duration' => $row->duration_seconds ? (int) $row->duration_seconds : null,
                        ]],
                    ]]),
                ]);
            });
    }

    public function down(): void
    {
        // Page dengan widget dikembalikan ke konten media tunggal (item pertama).
        DB::table('videotron_contents')->where('type', 'layout')->orderBy('id')->each(function (object $row): void {
            $first = json_decode((string) $row->widgets, true)[0]['items'][0] ?? null;

            if (! $first) {
                DB::table('videotron_contents')->where('id', $row->id)->delete();

                return;
            }

            DB::table('videotron_contents')->where('id', $row->id)->update([
                'type' => 'media',
                'media_file_id' => $first['media_file_id'],
            ]);
        });

        Schema::table('videotron_contents', function (Blueprint $table) {
            $table->dropColumn(['widgets', 'repeat_count']);
        });

        Schema::table('video_processors', function (Blueprint $table) {
            $table->dropColumn(['screen_width', 'screen_height']);
        });
    }
};