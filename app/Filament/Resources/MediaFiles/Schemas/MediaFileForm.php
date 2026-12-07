<?php

namespace App\Filament\Resources\MediaFiles\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class MediaFileForm
{
    public static function configure(Schema $schema): Schema
    {
        $maxKb = (int) config('videotron.media.max_size_kb');

        return $schema->components([
            Section::make('File media')
                ->description('Gambar (JPG, PNG, WebP, GIF) atau video (MP4, WebM, MOV). Maksimal '.Number::fileSize($maxKb * 1024).' per file.')
                ->columnSpanFull()
                ->schema(static::fields()),
        ]);
    }

    /**
     * Field unggah media. Dipakai di Media library dan di tombol "+" pada form konten.
     *
     * @return array<int, \Filament\Schemas\Components\Component|\Filament\Forms\Components\Field>
     */
    public static function fields(): array
    {
        $maxKb = (int) config('videotron.media.max_size_kb');

        return [
            FileUpload::make('path')
                ->label('File')
                ->disk(fn (): string => (string) config('videotron.media.disk'))
                ->directory(fn (): string => (string) config('videotron.media.directory'))
                ->visibility('private')
                ->acceptedFileTypes(fn (): array => config('videotron.media.accepted_types'))
                ->maxSize($maxKb)
                ->storeFileNamesIn('original_name')
                // Nama file di server diacak: tidak bisa ditebak & tidak bentrok.
                ->getUploadedFileNameForStorageUsing(
                    fn (TemporaryUploadedFile $file): string => Str::uuid().'.'.($file->guessExtension() ?: 'bin'),
                )
                ->previewable()
                ->required()
                ->columnSpanFull(),

            TextInput::make('name')
                ->label('Nama media')
                ->placeholder('Kosongkan untuk memakai nama file')
                ->maxLength(150)
                ->columnSpanFull(),
        ];
    }
}