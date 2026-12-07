<?php

namespace App\Filament\Resources\MediaFiles\Tables;

use App\Models\MediaFile;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MediaFilesTable
{
    public static function configure(Table $table): Table
    {
        $deleteWarning = 'Item di daftar konten videotron yang memakai media ini ikut terhapus.';

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('contents'))
            ->columns([
                ImageColumn::make('thumbnail')
                    ->label('')
                    ->getStateUsing(fn (MediaFile $record): ?string => $record->isImage() ? $record->path : null)
                    ->disk(fn (): string => (string) config('videotron.media.disk'))
                    ->visibility('private')
                    ->square()
                    ->imageHeight(48),

                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable()
                    ->description(fn (MediaFile $record): ?string => $record->original_name),

                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => MediaFile::TYPE_LABELS[$state] ?? $state)
                    ->icon(fn (string $state): Heroicon => $state === MediaFile::TYPE_VIDEO ? Heroicon::OutlinedFilm : Heroicon::OutlinedPhoto)
                    ->color(fn (string $state): string => $state === MediaFile::TYPE_VIDEO ? 'info' : 'gray'),

                TextColumn::make('size')
                    ->label('Ukuran')
                    ->formatStateUsing(fn (MediaFile $record): string => $record->humanSize())
                    ->sortable(),

                TextColumn::make('duration_ms')
                    ->label('Durasi')
                    ->formatStateUsing(fn (MediaFile $record): ?string => $record->humanDuration())
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('dimensions')
                    ->label('Resolusi')
                    ->getStateUsing(fn (MediaFile $record): ?string => $record->dimensions())
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('contents_count')
                    ->label('Dipakai di')
                    ->suffix(' playlist')
                    ->sortable(),

                TextColumn::make('uploader.name')
                    ->label('Diunggah oleh')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Diunggah')
                    ->since()
                    ->dateTimeTooltip('d M Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('type')
                    ->label('Jenis')
                    ->options(MediaFile::TYPE_LABELS),
            ])
            ->recordActions([
                Action::make('preview')
                    ->label('Pratinjau')
                    ->icon(Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip('Pratinjau')
                    ->modalHeading(fn (MediaFile $record): string => $record->name)
                    ->modalContent(fn (MediaFile $record) => view('filament.admin.media-preview', ['media' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalWidth('4xl'),
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make()->modalDescription($deleteWarning),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->modalDescription($deleteWarning),
                ]),
            ])
            ->emptyStateHeading('Belum ada media')
            ->emptyStateDescription('Unggah gambar atau video untuk ditayangkan di videotron.');
    }
}