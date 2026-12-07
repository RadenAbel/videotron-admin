<?php

namespace App\Filament\Resources\VideoProcessors;

use App\Filament\Resources\VideoProcessors\Pages\CreateVideoProcessor;
use App\Filament\Resources\VideoProcessors\Pages\EditVideoProcessor;
use App\Filament\Resources\VideoProcessors\Pages\ListVideoProcessors;
use App\Filament\Resources\VideoProcessors\Pages\ViewVideoProcessor;
use App\Filament\Resources\VideoProcessors\Pages\ManageVideoProcessorContents;
use App\Filament\Resources\VideoProcessors\Schemas\VideoProcessorForm;
use App\Filament\Resources\VideoProcessors\Schemas\VideoProcessorInfolist;
use App\Filament\Resources\VideoProcessors\Tables\VideoProcessorsTable;
use App\Models\VideoProcessor;
use BackedEnum;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class VideoProcessorResource extends Resource
{
    protected static ?string $model = VideoProcessor::class;

    protected static ?string $slug = 'video-processors';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static string|UnitEnum|null $navigationGroup = 'Videotron';

    protected static ?string $navigationLabel = 'Video Processor';

    protected static ?string $modelLabel = 'video processor';

    protected static ?string $pluralModelLabel = 'video processor';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 1;

    /** Tab Detail · Ubah · Konten di atas halaman tiap videotron. */
    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    public static function form(Schema $schema): Schema
    {
        return VideoProcessorForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return VideoProcessorInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VideoProcessorsTable::configure($table);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'ip_address', 'location'];
    }

    public static function getGlobalSearchResultDetails($record): array
    {
        return [
            'IP' => $record->ip_address,
            'Lokasi' => $record->location ?? '-',
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::query()->count();
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([
            ViewVideoProcessor::class,
            EditVideoProcessor::class,
            ManageVideoProcessorContents::class,
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVideoProcessors::route('/'),
            'create' => CreateVideoProcessor::route('/create'),
            'view' => ViewVideoProcessor::route('/{record}'),
            'edit' => EditVideoProcessor::route('/{record}/edit'),
            'contents' => ManageVideoProcessorContents::route('/{record}/contents'),
        ];
    }
}