<?php

namespace App\Filament\Resources\VideoProcessors\Tables;

use App\Filament\Resources\VideoProcessors\Actions\CheckConnectivityAction;
use App\Filament\Resources\VideoProcessors\Actions\PublishContentAction;
use App\Jobs\CheckVideoProcessorConnectivity;
use App\Jobs\PublishVideotronContent;
use App\Models\VideoProcessor;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class VideoProcessorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('contents'))
            ->columns([
                TextColumn::make('name')
                    ->label('Nama videotron')
                    ->searchable()
                    ->sortable()
                    ->description(fn (VideoProcessor $record): ?string => $record->location),

                TextColumn::make('ip_address')
                    ->label('Alamat IP')
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    // Urutkan secara numerik, bukan alfabet (10.101.2.1 sebelum 10.101.10.1)
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('ip_long', $direction))
                    ->copyable()
                    ->copyMessage('IP disalin')
                    ->placeholder('- (VNNOX)'),

                TextColumn::make('port')
                    ->label('Port')
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('brand')
                    ->label('Merek')
                    ->formatStateUsing(fn (VideoProcessor $record): ?string => $record->brandLabel())
                    ->badge()
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('connectivity')
                    ->label('Koneksi')
                    ->getStateUsing(fn (VideoProcessor $record): string => $record->connectivityStatus())
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => VideoProcessor::CONNECTIVITY_LABELS[$state] ?? $state)
                    ->color(fn (string $state): string => VideoProcessor::connectivityColor($state))
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        'online' => Heroicon::OutlinedSignal,
                        'offline' => Heroicon::OutlinedSignalSlash,
                        default => Heroicon::OutlinedQuestionMarkCircle,
                    })
                    ->description(fn (VideoProcessor $record): ?string => $record->connectivitySummary())
                    ->tooltip(fn (VideoProcessor $record): ?string => $record->last_check_error),

                TextColumn::make('publish_status')
                    ->label('Pengiriman')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => VideoProcessor::PUBLISH_STATUS_LABELS[$state] ?? '-')
                    ->color(fn (?string $state): string => VideoProcessor::publishStatusColor($state))
                    ->tooltip(fn (VideoProcessor $record): ?string => $record->publish_error)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('contents_count')
                    ->label('Konten')
                    ->suffix(' item')
                    ->sortable()
                    ->toggleable(),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),

                TextColumn::make('updater.name')
                    ->label('Diubah oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Terakhir diubah')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('ip_long')
            ->filters([
                SelectFilter::make('brand')
                    ->label('Merek')
                    ->options(fn (): array => VideoProcessor::brandOptions()),

                TernaryFilter::make('is_active')
                    ->label('Status aktif'),

                TernaryFilter::make('is_online')
                    ->label('Koneksi')
                    ->trueLabel('Online')
                    ->falseLabel('Offline'),
            ])
            ->recordActions([
                Action::make('contents')
                    ->label('Konten')
                    ->icon(Heroicon::OutlinedQueueList)
                    ->iconButton()
                    ->tooltip('Kelola konten')
                    ->visible(fn (): bool => (bool) auth()->user()?->canManageContent())
                    ->url(fn (VideoProcessor $record): string => VideoProcessorResource::getUrl('contents', ['record' => $record])),
                CheckConnectivityAction::make()->iconButton()->tooltip('Cek koneksi'),
                ActionGroup::make([
                    PublishContentAction::make(),
                    ViewAction::make()->label('Detail'),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publishContent')
                        ->label('Kirim konten')
                        ->icon(Heroicon::OutlinedPaperAirplane)
                        ->color('primary')
                        ->visible(fn (): bool => (bool) auth()->user()?->canManageContent())
                        ->requiresConfirmation()
                        ->modalHeading('Kirim konten ke videotron terpilih?')
                        ->modalDescription('Tiap videotron dikirimi daftar kontennya masing-masing yang sedang terjadwal. Proses berjalan di background; hasilnya tercatat di Riwayat Pengiriman.')
                        ->modalSubmitActionLabel('Kirim')
                        ->action(function (Collection $records): void {
                            $user = auth()->user();
                            $sent = 0;

                            foreach ($records as $record) {
                                /** @var VideoProcessor $record */
                                if (! $record->is_active || ! $user->can('publish', $record)) {
                                    continue;
                                }

                                $record->markPublishQueued();
                                PublishVideotronContent::dispatch($record, 'bulk', $user->id);
                                $sent++;
                            }

                            Notification::make()
                                ->info()
                                ->title("{$sent} videotron dijadwalkan untuk dikirim")
                                ->body($sent < $records->count() ? ($records->count() - $sent).' videotron nonaktif dilewati.' : null)
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('checkConnectivity')
                        ->label('Cek koneksi')
                        ->icon(Heroicon::OutlinedSignal)
                        ->visible(fn (): bool => (bool) auth()->user()?->canManageContent())
                        ->action(function (Collection $records): void {
                            $records->each(fn (VideoProcessor $record) => CheckVideoProcessorConnectivity::dispatch($record));

                            Notification::make()
                                ->info()
                                ->title('Pengecekan koneksi dijalankan')
                                ->body($records->count().' video processor sedang dicek di background. Status di tabel diperbarui otomatis.')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ])
            // Muat ulang tabel berkala supaya status hasil pengecekan background ikut tampil.
            ->poll('15s')
            ->emptyStateHeading('Belum ada video processor')
            ->emptyStateDescription('Tambahkan IP video processor videotron pertama Anda.');
    }
}