<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Daftar konten (playlist) per videotron
        Schema::create('videotron_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_processor_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // media | stream | weather
            $table->string('title', 150)->nullable();
            $table->foreignId('media_file_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('stream_url', 2048)->nullable();
            $table->unsignedSmallInteger('duration_seconds')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['video_processor_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('videotron_contents');
    }
};