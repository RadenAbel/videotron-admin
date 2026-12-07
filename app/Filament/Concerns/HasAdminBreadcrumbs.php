<?php

namespace App\Filament\Concerns;

use App\Filament\Pages\Dashboard;

/**
 * Breadcrumb seragam untuk semua halaman panel:
 * Dashboard > ... > halaman aktif.
 *
 * Format Filament: [url => label] untuk item yang bisa diklik,
 * [label] (key numerik) untuk item terakhir / non-link.
 */
trait HasAdminBreadcrumbs
{
    /**
     * @param  array<string|int, string>  $trail
     * @return array<string|int, string>
     */
    protected function withDashboardBreadcrumb(array $trail): array
    {
        return [Dashboard::getUrl() => 'Dashboard'] + $trail;
    }
}