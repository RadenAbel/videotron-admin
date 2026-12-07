<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_processors', function (Blueprint $table) {
            // Sidik playlist terakhir yang berhasil dikirim; dipakai untuk kirim ulang otomatis saat jadwal berubah.
            $table->string('published_signature', 64)->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('video_processors', function (Blueprint $table) {
            $table->dropColumn('published_signature');
        });
    }
};