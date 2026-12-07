<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_OPERATOR = 'operator';

    public const ROLE_VIEWER = 'viewer';

    public const ROLE_LABELS = [
        self::ROLE_ADMIN => 'Admin',
        self::ROLE_OPERATOR => 'Operator konten',
        self::ROLE_VIEWER => 'Viewer (lihat saja)',
    ];

    public const ROLE_DESCRIPTIONS = [
        self::ROLE_ADMIN => 'Semua akses, termasuk menambah/mengubah videotron dan mengelola pengguna.',
        self::ROLE_OPERATOR => 'Mengelola konten & media, dan mengirim ke videotron.',
        self::ROLE_VIEWER => 'Hanya melihat videotron, konten, media, dan riwayat pengiriman.',
    ];

    /**
     * role, is_admin & is_active sengaja TIDAK fillable, supaya tidak bisa
     * dinaikkan haknya lewat mass assignment (mis. form profil).
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * Nilai default di level model, sama dengan default kolom di database.
     * Tanpa ini, objek User yang baru dibuat (belum dimuat ulang dari DB)
     * tidak punya atribut is_admin/is_active, dan strict mode akan error.
     */
    protected $attributes = [
        'is_admin' => false,
        'is_active' => true,
        'role' => null,
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Kolom lama is_admin diselaraskan dengan peran.
        static::saving(function (self $user): void {
            if (! array_key_exists((string) $user->role, self::ROLE_LABELS)) {
                $user->role = null;
            }

            $user->is_admin = $user->role === self::ROLE_ADMIN;
        });
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? 'Tanpa akses';
    }

    /** Boleh masuk panel (punya peran & aktif). */
    public function hasPanelAccess(): bool
    {
        return $this->is_active && array_key_exists((string) $this->role, self::ROLE_LABELS);
    }

    public function isActiveAdmin(): bool
    {
        return $this->is_active && $this->role === self::ROLE_ADMIN;
    }

    /** Admin & operator: kelola konten, media, dan kirim ke videotron. */
    public function canManageContent(): bool
    {
        return $this->is_active && in_array($this->role, [self::ROLE_ADMIN, self::ROLE_OPERATOR], true);
    }

    /**
     * Gerbang utama panel Filament: pengguna aktif yang punya peran.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasPanelAccess();
    }
}