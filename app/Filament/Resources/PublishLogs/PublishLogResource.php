<?php

namespace App\Filament\Resources\PublishLogs;

use App\Filament\Resources\PublishLogs\Pages\ListPublishLogs;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use App\Models\PublishLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use UnitEnum;

/** Riwayat pengiriman konten ke videotron (hanya baca). */
class PublishLogResource extends Resource
{
    protected static ?string $model = PublishLog::class;

    protected static ?string $slug = 'publish-logs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Videotron';

    protected static ?string $navigationLabel = 'Riwayat Pengiriman';

    protected static ?string $modelLabel = 'riwayat pengiriman';

    protected static ?string $pluralModelLabel = 'riwayat pengiriman';

    protected static ?int $navigationSort = 3;

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('videoProcessor.name')->label('Videotron'),
                    TextEntry::make('status')
                        ->label('Status')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => PublishLog::STATUS_LABELS[$state] ?? $state)
                        ->color(fn (string $state): string => PublishLog::STATUS_COLORS[$state] ?? 'gray'),
                    TextEntry::make('trigger')->label('Pemicu')->formatStateUsing(fn (string $state): string => PublishLog::TRIGGER_LABELS[$state] ?? $state),
                    TextEntry::make('user.name')->label('Oleh')->placeholder('Sistem'),
                    TextEntry::make('started_at')->label('Mulai')->dateTime('d M Y H:i:s'),
                    TextEntry::make('duration')
                        ->label('Lama proses')
                        ->getStateUsing(fn (PublishLog $record): ?string => ($s = $record->durationSeconds()) !== null ? "{$s} detik" : null)
                        ->placeholder('-'),
                    TextEntry::make('message')->label('Keterangan')->placeholder('-')->columnSpanFull(),
                ]),

            Section::make('Isi yang dikirim')
                ->columnSpanFull()
                ->schema([
                    RepeatableEntry::make('pages')
                        ->hiddenLabel()
                        ->columns(3)
                        ->schema([
                            TextEntry::make('title')->label('Page'),
                            TextEntry::make('widgets')
                                ->label('Isi')
                                ->formatStateUsing(fn ($state): string => is_array($state) ? implode(', ', $state) : (string) $state)
                                ->placeholder('-'),
                            TextEntry::make('duration')->label('Durasi')->suffix(' detik')->placeholder('-'),
                        ])
                        ->placeholder('Tidak ada page yang dikirim.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['videoProcessor', 'user']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i')
                    ->description(fn (PublishLog $record): string => $record->created_at->diffForHumans())
                    ->sortable(),

                TextColumn::make('videoProcessor.name')
                    ->label('Videotron')
                    ->searchable()
                    ->url(fn (PublishLog $record): ?string => $record->videoProcessor
                        ? VideoProcessorResource::getUrl('view', ['record' => $record->videoProcessor])
                        : null),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PublishLog::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state): string => PublishLog::STATUS_COLORS[$state] ?? 'gray'),

                TextColumn::make('trigger')
                    ->label('Pemicu')
                    ->formatStateUsing(fn (string $state): string => PublishLog::TRIGGER_LABELS[$state] ?? $state)
                    ->description(fn (PublishLog $record): string => $record->user?->name ?? 'Sistem'),

                TextColumn::make('page_count')
                    ->label('Page')
                    ->suffix(' page')
                    ->alignCenter(),

                TextColumn::make('message')
                    ->label('Keterangan')
                    ->formatStateUsing(fn (?string $state): ?string => $state ? Str::limit($state, 80) : null)
                    ->tooltip(fn (PublishLog $record): ?string => $record->message)
                    ->placeholder('-')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('video_processor_id')
                    ->label('Videotron')
                    ->relationship('videoProcessor', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')->label('Status')->options(PublishLog::STATUS_LABELS),
                SelectFilter::make('trigger')->label('Pemicu')->options(PublishLog::TRIGGER_LABELS),
                Filter::make('tanggal')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal')->native(false),
                        DatePicker::make('until')->label('Sampai tanggal')->native(false),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make()->label('Detail')->modalHeading('Detail pengiriman'),
            ])
            // Status "sedang dikirim" ikut diperbarui.
            ->poll('15s')
            ->emptyStateHeading('Belum ada riwayat pengiriman')
            ->emptyStateDescription('Setiap kali konten dikirim ke videotron, catatannya muncul di sini.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPublishLogs::route('/'),
        ];
    }
}