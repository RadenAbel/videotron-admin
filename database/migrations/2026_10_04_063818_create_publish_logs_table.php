<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Riwayat pengiriman konten ke videotron. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publish_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_processor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('trigger', 10);            // manual | bulk | copy | auto
            $table->string('status', 12);             // running | success | failed | unsupported
            $table->text('message')->nullable();
            $table->unsignedSmallInteger('page_count')->default(0);
            $table->json('pages')->nullable();        // ringkasan isi yang dikirim
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['video_processor_id', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publish_logs');
    }
};