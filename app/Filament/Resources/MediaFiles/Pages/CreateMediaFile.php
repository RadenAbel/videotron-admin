<?php

namespace App\Filament\Resources\MediaFiles\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\MediaFiles\MediaFileResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMediaFile extends CreateRecord
{
    use HasAdminBreadcrumbs;

    protected static string $resource = MediaFileResource::class;

    protected static ?string $title = 'Unggah media';

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Media berhasil diunggah';
    }

    /** Dashboard > Media library > Unggah */
    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb([
            static::getResource()::getUrl('index') => 'Media library',
            'Unggah',
        ]);
    }
}