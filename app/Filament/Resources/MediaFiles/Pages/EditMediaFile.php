<?php

namespace App\Filament\Resources\MediaFiles\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\MediaFiles\MediaFileResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMediaFile extends EditRecord
{
    use HasAdminBreadcrumbs;

    protected static string $resource = MediaFileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->modalDescription('Item di daftar konten videotron yang memakai media ini ikut terhapus.'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    /** Dashboard > Media library > {nama} > Ubah */
    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb([
            static::getResource()::getUrl('index') => 'Media library',
            $this->getRecordTitle(),
            'Ubah',
        ]);
    }
}