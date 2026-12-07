<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_processors', function (Blueprint $table) {
            // null = belum pernah dicek
            $table->boolean('is_online')->nullable()->index()->after('is_active');
            $table->unsignedInteger('latency_ms')->nullable()->after('is_online');
            $table->string('last_check_error')->nullable()->after('latency_ms');
            $table->timestamp('last_checked_at')->nullable()->after('last_check_error');
            $table->timestamp('last_seen_at')->nullable()->after('last_checked_at');
        });
    }

    public function down(): void
    {
        Schema::table('video_processors', function (Blueprint $table) {
            $table->dropIndex(['is_online']);
            $table->dropColumn(['is_online', 'latency_ms', 'last_check_error', 'last_checked_at', 'last_seen_at']);
        });
    }
};