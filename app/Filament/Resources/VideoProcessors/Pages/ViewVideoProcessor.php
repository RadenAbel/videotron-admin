<?php

namespace App\Filament\Resources\VideoProcessors\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\VideoProcessors\Actions\CheckConnectivityAction;
use App\Filament\Resources\VideoProcessors\Actions\PublishContentAction;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewVideoProcessor extends ViewRecord
{
    use HasAdminBreadcrumbs;

    protected static string $resource = VideoProcessorResource::class;

    protected static ?string $navigationLabel = 'Detail';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInformationCircle;

    protected function getHeaderActions(): array
    {
        return [
            PublishContentAction::make(),
            CheckConnectivityAction::make(),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }

    /** Dashboard > Video Processor > {nama videotron} */
    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb([
            static::getResource()::getUrl('index') => 'Video Processor',
            $this->getRecordTitle(),
        ]);
    }
}