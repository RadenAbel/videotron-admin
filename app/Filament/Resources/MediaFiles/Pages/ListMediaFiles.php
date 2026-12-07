<?php

namespace App\Filament\Resources\MediaFiles\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\MediaFiles\MediaFileResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMediaFiles extends ListRecords
{
    use HasAdminBreadcrumbs;

    protected static string $resource = MediaFileResource::class;

    protected static ?string $title = 'Media library';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Unggah media'),
        ];
    }

    /** Dashboard > Konten > Media library */
    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb(['Konten', 'Media library']);
    }
}