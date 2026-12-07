<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Dashboard';

    /** Dashboard > Ringkasan */
    public function getBreadcrumbs(): array
    {
        return [
            static::getUrl() => 'Dashboard',
            'Ringkasan',
        ];
    }
}