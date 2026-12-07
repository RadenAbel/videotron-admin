<?php

namespace App\Filament\Resources\PublishLogs\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\PublishLogs\PublishLogResource;
use Filament\Resources\Pages\ListRecords;

class ListPublishLogs extends ListRecords
{
    use HasAdminBreadcrumbs;

    protected static string $resource = PublishLogResource::class;

    protected static ?string $title = 'Riwayat Pengiriman';

    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb(['Riwayat Pengiriman']);
    }
}