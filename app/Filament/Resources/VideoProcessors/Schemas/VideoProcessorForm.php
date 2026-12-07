<?php

namespace App\Filament\Resources\VideoProcessors\Schemas;

use App\Models\VideoProcessor;
use App\Rules\VideotronIp;
use App\Services\Vnnox\VnnoxClient;
use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Throwable;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VideoProcessorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi videotron')
                ->description('Identitas dan lokasi videotron yang dikendalikan oleh video processor ini.')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label('Nama videotron')
                        ->placeholder('Contoh: Videotron Simpang Lima sisi utara')
                        ->required()
                        ->maxLength(100),

                    TextInput::make('location')
                        ->label('Lokasi')
                        ->placeholder('Alamat atau titik lokasi')
                        ->maxLength(150),

                    TextInput::make('bmkg_adm4')
                        ->label('Kode wilayah BMKG (adm4)')
                        ->placeholder('31.71.03.1001')
                        ->maxLength(13)
                        ->regex(VideoProcessor::ADM4_PATTERN)
                        ->validationMessages([
                            'regex' => 'Format kode wilayah: 2.2.2.4 digit, contoh 31.71.03.1001.',
                        ])
                        ->helperText('Kode kelurahan/desa lokasi videotron. Dipakai untuk konten cuaca BMKG.'),

                    Select::make('brand')
                        ->label('Merek video processor')
                        ->options(fn (): array => VideoProcessor::brandOptions())
                        ->native(false)
                        ->live()
                        ->in(fn (): array => array_keys(VideoProcessor::brandOptions())),

                    TextInput::make('screen_width')
                        ->label('Lebar layar (px)')
                        ->integer()
                        ->minValue(16)
                        ->maxValue(16384)
                        ->placeholder((string) config('videotron.default_screen.width'))
                        ->helperText('Resolusi videotron, dipakai sebagai ukuran kanvas editor konten.'),

                    TextInput::make('screen_height')
                        ->label('Tinggi layar (px)')
                        ->integer()
                        ->minValue(16)
                        ->maxValue(16384)
                        ->placeholder((string) config('videotron.default_screen.height')),

                    Toggle::make('is_active')
                        ->label('Aktif')
                        ->helperText('Nonaktifkan jika videotron sedang maintenance / tidak dipakai.')
                        ->default(true)
                        ->inline(false),
                ]),

            Section::make('Jaringan')
                ->description('Alamat IP video processor di jaringan videotron.')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('ip_address')
                        ->label('Alamat IP')
                        ->placeholder('10.101.1.20')
                        ->helperText(fn (): string => 'Harus berada di jaringan '.config('videotron.allowed_network').'. Boleh kosong jika videotron sudah terhubung ke player VNNOX.')
                        ->required(fn (Get $get): bool => blank($get('vnnox_player_id')))
                        ->maxLength(15)
                        ->autocomplete(false)
                        ->rule(new VideotronIp())
                        ->unique(ignoreRecord: true)
                        ->validationMessages([
                            'unique' => 'Alamat IP ini sudah terdaftar pada video processor lain.',
                        ]),

                    TextInput::make('port')
                        ->label('Port')
                        ->placeholder('Opsional')
                        ->helperText('Jika diisi, cek koneksi memakai port ini. Jika kosong, memakai ping.')
                        ->integer()
                        ->minValue(1)
                        ->maxValue(65535),
                ]),

            Section::make('Integrasi VNNOX')
                ->description('Hubungkan videotron ini dengan player-nya di VNNOX agar konten bisa dikirim langsung.')
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => $get('brand') === 'novastar')
                ->schema([
                    Select::make('vnnox_player_id')
                        ->label('Player VNNOX')
                        ->placeholder('Pilih player')
                        ->options(fn (): array => static::vnnoxPlayerOptions())
                        ->getOptionLabelUsing(fn (?string $value, ?VideoProcessor $record): ?string => $record?->vnnox_player_name ?? $value)
                        ->searchable()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('vnnox_player_name', static::vnnoxPlayerName($state)))
                        ->helperText(fn (): string => app(VnnoxClient::class)->isConfigured()
                            ? 'Daftar diambil dari akun VNNOX (nama · SN · IP · status). Cocokkan dengan player di VNNOX.'
                            : 'Integrasi VNNOX belum dikonfigurasi. Isi VNNOX_BASE_URL, VNNOX_APP_KEY, dan VNNOX_APP_SECRET di .env.'),

                    Hidden::make('vnnox_player_name'),
                ]),

            Section::make('Catatan')
                ->columnSpanFull()
                ->collapsible()
                ->schema([
                    Textarea::make('notes')
                        ->hiddenLabel()
                        ->placeholder('Catatan tambahan, mis. ukuran layar, resolusi, kontak teknisi')
                        ->rows(3)
                        ->maxLength(1000),
                ]),
        ]);
    }

    /** Nama tetap player (tanpa status online) untuk disimpan. */
    public static function vnnoxPlayerName(?string $playerId): ?string
    {
        if (blank($playerId)) {
            return null;
        }

        try {
            foreach (app(VnnoxClient::class)->players() as $player) {
                if ($player['playerId'] === $playerId) {
                    return mb_substr(implode(' · ', array_filter([
                        $player['name'] ?? $playerId,
                        $player['sn'] ? 'SN '.$player['sn'] : null,
                    ])), 0, 150);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return null;
    }

    /** @return array<string, string> playerId => label */
    public static function vnnoxPlayerOptions(): array
    {
        $client = app(VnnoxClient::class);

        if (! $client->isConfigured()) {
            return [];
        }

        try {
            $options = [];

            foreach ($client->players() as $player) {
                $options[$player['playerId']] = implode(' · ', array_filter([
                    $player['name'] ?? $player['playerId'],
                    $player['sn'] ? 'SN '.$player['sn'] : null,
                    $player['ip'] ? 'IP '.$player['ip'] : null,
                    $player['online'] ? 'Online' : 'Offline',
                ]));
            }

            return $options;
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }
}