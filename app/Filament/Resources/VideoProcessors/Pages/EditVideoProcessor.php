<?php

namespace App\Filament\Resources\VideoProcessors\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditVideoProcessor extends EditRecord
{
    use HasAdminBreadcrumbs;

    protected static string $resource = VideoProcessorResource::class;

    protected static ?string $navigationLabel = 'Ubah';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Perubahan video processor tersimpan';
    }

    /** Dashboard > Video Processor > {nama videotron} > Ubah */
    public function getBreadcrumbs(): array
    {
        $resource = static::getResource();

        return $this->withDashboardBreadcrumb([
            $resource::getUrl('index') => 'Video Processor',
            $resource::getUrl('view', ['record' => $this->getRecord()]) => $this->getRecordTitle(),
            'Ubah',
        ]);
    }
}