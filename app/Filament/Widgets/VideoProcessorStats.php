<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use App\Models\VideoProcessor;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class VideoProcessorStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $total = VideoProcessor::query()->count();
        $active = VideoProcessor::query()->where('is_active', true);
        $activeCount = (clone $active)->count();
        $online = (clone $active)->where('is_online', true)->count();
        $offline = (clone $active)->where('is_online', false)->count();
        $url = VideoProcessorResource::getUrl('index');

        return [
            Stat::make('Total video processor', $total)
                ->description("{$activeCount} aktif")
                ->url($url),
            Stat::make('Online', $online)
                ->description('dari processor aktif')
                ->color('success')
                ->url($url),
            Stat::make('Offline', $offline)
                ->description($offline > 0 ? 'perlu dicek di lokasi' : 'semua aman')
                ->color($offline > 0 ? 'danger' : 'gray')
                ->url($url),
        ];
    }
}