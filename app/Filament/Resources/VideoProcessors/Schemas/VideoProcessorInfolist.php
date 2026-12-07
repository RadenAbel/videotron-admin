<?php

namespace App\Filament\Resources\VideoProcessors\Schemas;

use App\Models\VideoProcessor;
use App\Services\Weather\BmkgWeatherService;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class VideoProcessorInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Detail video processor')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('name')->label('Nama videotron'),
                    TextEntry::make('location')->label('Lokasi')->placeholder('-'),
                    TextEntry::make('ip_address')
                        ->label('Alamat IP')
                        ->fontFamily(FontFamily::Mono)
                        ->copyable()
                        ->copyMessage('IP disalin')
                        ->placeholder('- (dikelola lewat VNNOX)'),
                    TextEntry::make('port')->label('Port')->placeholder('-'),
                    TextEntry::make('brand')
                        ->label('Merek')
                        ->formatStateUsing(fn (VideoProcessor $record): ?string => $record->brandLabel())
                        ->badge()
                        ->placeholder('-'),
                    TextEntry::make('vnnox_player_name')
                        ->label('Player VNNOX')
                        ->placeholder('Belum dihubungkan')
                        ->visible(fn (VideoProcessor $record): bool => $record->brand === 'novastar'),
                    TextEntry::make('resolution')
                        ->label('Resolusi layar')
                        ->getStateUsing(fn (VideoProcessor $record): string => $record->canvasWidth().' × '.$record->canvasHeight().' px'
                            .($record->screen_width ? '' : ' (default)')),
                    IconEntry::make('is_active')->label('Aktif')->boolean(),
                    TextEntry::make('notes')->label('Catatan')->placeholder('-')->columnSpanFull(),
                ]),

            Section::make('Cuaca saat ini')
                ->description('Sumber data: BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)')
                ->columns(2)
                ->columnSpanFull()
                ->visible(fn (VideoProcessor $record): bool => filled($record->bmkg_adm4))
                ->schema([
                    TextEntry::make('weather_summary')
                        ->label('Prakiraan')
                        ->getStateUsing(fn (VideoProcessor $record): ?string => app(BmkgWeatherService::class)->forecastFor($record)?->summary())
                        ->placeholder('Data cuaca BMKG belum bisa diambil. Coba lagi nanti.')
                        ->columnSpanFull(),
                    TextEntry::make('weather_location')
                        ->label('Wilayah')
                        ->getStateUsing(fn (VideoProcessor $record): ?string => app(BmkgWeatherService::class)->forecastFor($record)?->location)
                        ->placeholder('-'),
                    TextEntry::make('bmkg_adm4')
                        ->label('Kode wilayah')
                        ->fontFamily(FontFamily::Mono),
                ]),

            Section::make('Status koneksi')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('connectivity')
                        ->label('Status')
                        ->getStateUsing(fn (VideoProcessor $record): string => $record->connectivityStatus())
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => VideoProcessor::CONNECTIVITY_LABELS[$state] ?? $state)
                        ->color(fn (string $state): string => VideoProcessor::connectivityColor($state)),
                    TextEntry::make('check_method')
                        ->label('Metode cek')
                        ->getStateUsing(fn (VideoProcessor $record): string => $record->checkMethodLabel()),
                    TextEntry::make('latency_ms')->label('Latensi')->suffix(' ms')->placeholder('-'),
                    TextEntry::make('last_checked_at')
                        ->label('Terakhir dicek')
                        ->since()
                        ->dateTimeTooltip('d M Y H:i:s')
                        ->placeholder('Belum pernah'),
                    TextEntry::make('last_seen_at')
                        ->label('Terakhir online')
                        ->since()
                        ->dateTimeTooltip('d M Y H:i:s')
                        ->placeholder('Belum pernah'),
                    TextEntry::make('last_check_error')
                        ->label('Keterangan')
                        ->placeholder('-')
                        ->columnSpanFull(),
                ]),

            Section::make('Pengiriman konten')
                ->columns(2)
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    TextEntry::make('publish_status')
                        ->label('Status terakhir')
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => VideoProcessor::PUBLISH_STATUS_LABELS[$state] ?? 'Belum pernah dikirim')
                        ->color(fn (?string $state): string => VideoProcessor::publishStatusColor($state))
                        ->placeholder('Belum pernah dikirim'),
                    TextEntry::make('published_at')
                        ->label('Terakhir berhasil')
                        ->since()
                        ->dateTimeTooltip('d M Y H:i:s')
                        ->placeholder('-'),
                    TextEntry::make('publish_error')
                        ->label('Keterangan')
                        ->placeholder('-')
                        ->columnSpanFull(),
                ]),

            Section::make('Riwayat perubahan')
                ->columns(2)
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    TextEntry::make('creator.name')->label('Dibuat oleh')->placeholder('-'),
                    TextEntry::make('created_at')->label('Dibuat pada')->dateTime('d M Y H:i'),
                    TextEntry::make('updater.name')->label('Terakhir diubah oleh')->placeholder('-'),
                    TextEntry::make('updated_at')->label('Terakhir diubah pada')->dateTime('d M Y H:i'),
                ]),
        ]);
    }
}