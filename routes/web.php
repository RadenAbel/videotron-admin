<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Aplikasi ini murni web admin: halaman depan langsung ke dashboard
// (tamu otomatis diarahkan ke login oleh middleware auth).
Route::redirect('/', '/dashboard');

// Breeze mengarahkan ke route "dashboard" setelah login -> teruskan ke panel Filament.
Route::get('/dashboard', fn () => redirect()->route('filament.admin.pages.dashboard'))
    ->middleware(['auth', 'can:access-admin'])
    ->name('dashboard');

Route::middleware(['auth', 'can:access-admin'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Route hapus akun Breeze sengaja dihilangkan: admin tidak boleh
    // menghapus akunnya sendiri dari UI.
});

require __DIR__.'/auth.php';