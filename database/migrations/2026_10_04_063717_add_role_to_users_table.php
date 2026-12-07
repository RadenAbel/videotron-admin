<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Peran pengguna:
 *  - admin    : semua akses, termasuk kelola videotron & pengguna
 *  - operator : kelola konten, media, dan kirim ke videotron
 *  - viewer   : hanya melihat (videotron, konten, media, riwayat)
 * null = tidak boleh masuk panel.
 *
 * Admin lama (is_admin = 1) otomatis menjadi "admin".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->nullable()->after('is_admin');
        });

        DB::table('users')->where('is_admin', true)->update(['role' => 'admin']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};