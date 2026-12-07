<?php

namespace App\Filament\Resources\VideoProcessors\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use Filament\Resources\Pages\CreateRecord;

class CreateVideoProcessor extends CreateRecord
{
    use HasAdminBreadcrumbs;

    protected static string $resource = VideoProcessorResource::class;

    protected static ?string $title = 'Tambah IP video processor';

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Video processor berhasil ditambahkan';
    }

    /** Dashboard > Video Processor > Tambah */
    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb([
            static::getResource()::getUrl('index') => 'Video Processor',
            'Tambah',
        ]);
    }
}