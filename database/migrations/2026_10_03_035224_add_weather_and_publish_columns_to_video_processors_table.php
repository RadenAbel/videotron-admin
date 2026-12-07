<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_processors', function (Blueprint $table) {
            // Kode wilayah kelurahan/desa (adm4) untuk cuaca BMKG, mis. 31.71.03.1001
            $table->string('bmkg_adm4', 13)->nullable()->after('location');

            // Status pengiriman konten ke controller
            $table->string('publish_status', 20)->nullable()->after('last_seen_at');
            $table->timestamp('published_at')->nullable()->after('publish_status');
            $table->string('publish_error')->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('video_processors', function (Blueprint $table) {
            $table->dropColumn(['bmkg_adm4', 'publish_status', 'published_at', 'publish_error']);
        });
    }
};