<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    use HasAdminBreadcrumbs;

    protected static string $resource = UserResource::class;

    /** role & is_active tidak fillable: diisi lewat forceFill di sini (hanya admin yang sampai ke halaman ini). */
    protected function handleRecordCreation(array $data): Model
    {
        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        $user->forceFill([
            'role' => $data['role'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb([
            static::getResource()::getUrl('index') => 'Pengguna',
            'Tambah',
        ]);
    }
}