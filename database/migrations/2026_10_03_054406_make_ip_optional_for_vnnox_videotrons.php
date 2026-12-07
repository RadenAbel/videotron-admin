<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IP menjadi opsional untuk videotron yang dikelola lewat VNNOX
 * (pengiriman konten memakai playerId, bukan IP).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_processors', function (Blueprint $table) {
            $table->string('ip_address', 15)->nullable()->change();
            $table->unsignedInteger('ip_long')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('video_processors', function (Blueprint $table) {
            $table->string('ip_address', 15)->nullable(false)->change();
            $table->unsignedInteger('ip_long')->nullable(false)->change();
        });
    }
};