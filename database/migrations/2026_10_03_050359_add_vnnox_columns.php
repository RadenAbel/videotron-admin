<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_files', function (Blueprint $table) {
            // Dibutuhkan VNNOX saat publish: MD5 file & durasi video.
            $table->string('md5', 32)->nullable()->after('checksum');
            $table->unsignedInteger('duration_ms')->nullable()->after('height');
        });

        Schema::table('video_processors', function (Blueprint $table) {
            // Player VNNOX yang terhubung dengan videotron ini.
            $table->string('vnnox_player_id', 64)->nullable()->index()->after('brand');
            $table->string('vnnox_player_name', 150)->nullable()->after('vnnox_player_id');
        });
    }

    public function down(): void
    {
        Schema::table('media_files', function (Blueprint $table) {
            $table->dropColumn(['md5', 'duration_ms']);
        });

        Schema::table('video_processors', function (Blueprint $table) {
            $table->dropIndex(['vnnox_player_id']);
            $table->dropColumn(['vnnox_player_id', 'vnnox_player_name']);
        });
    }
};