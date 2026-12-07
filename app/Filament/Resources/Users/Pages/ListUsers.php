<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    use HasAdminBreadcrumbs;

    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Pengguna';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah pengguna')];
    }

    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb(['Pengguna']);
    }
}