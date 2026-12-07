<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Saat development, tangkap lazy loading / atribut hilang / mass assignment diam-diam.
        Model::shouldBeStrict(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Kebijakan kata sandi: ketat di production.
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(12)->mixedCase()->numbers()->symbols()->uncompromised()
            : Password::min(8));

        // Upload media besar (video): batas upload sementara Livewire mengikuti config media.
        // Default Livewire hanya 12 MB dan berlaku 5 menit.
        config([
            'livewire.temporary_file_upload.rules' => ['required', 'file', 'max:'.(int) config('videotron.media.max_size_kb')],
            'livewire.temporary_file_upload.max_upload_time' => 30,
        ]);

        // Dipakai halaman Breeze (profil, dll.) dengan middleware can:access-admin.
        // Semua pengguna panel (admin, operator, viewer) boleh mengubah profilnya sendiri.
        Gate::define('access-admin', fn (User $user): bool => $user->hasPanelAccess());

        $this->registerAuthAuditLog();
    }

    private function registerAuthAuditLog(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill([
                    'last_login_at' => now(),
                    'last_login_ip' => request()->ip(),
                ])->saveQuietly();
            }

            Log::info('Login berhasil.', ['user_id' => $event->user->getAuthIdentifier(), 'ip' => request()->ip()]);
        });

        Event::listen(Failed::class, function (Failed $event): void {
            Log::warning('Login gagal.', [
                'email' => $event->credentials['email'] ?? null,
                'ip' => request()->ip(),
            ]);
        });

        Event::listen(Lockout::class, function (Lockout $event): void {
            Log::warning('Login dikunci karena terlalu banyak percobaan.', [
                'email' => $event->request->input('email'),
                'ip' => $event->request->ip(),
            ]);
        });
    }
}