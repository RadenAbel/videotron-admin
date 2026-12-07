<?php

namespace App\Filament\Resources\VideoProcessors\Pages;

use App\Filament\Concerns\HasAdminBreadcrumbs;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use App\Jobs\CheckVideoProcessorConnectivity;
use App\Models\VideoProcessor;
use App\Services\Vnnox\VnnoxClient;
use App\Services\Vnnox\VnnoxPlayerImporter;
use Filament\Forms\Components\CheckboxList;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Resources\Pages\ListRecords;

class ListVideoProcessors extends ListRecords
{
    use HasAdminBreadcrumbs;

    protected static string $resource = VideoProcessorResource::class;

    protected static ?string $title = 'Video Processor';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkAllConnectivity')
                ->label('Cek semua koneksi')
                ->icon(Heroicon::OutlinedSignal)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Cek koneksi semua video processor?')
                ->modalDescription('Semua video processor aktif akan dicek di background. Status di tabel diperbarui otomatis.')
                ->rateLimit(3)
                ->action(function (): void {
                    $count = 0;

                    VideoProcessor::query()
                        ->where('is_active', true)
                        ->each(function (VideoProcessor $processor) use (&$count): void {
                            CheckVideoProcessorConnectivity::dispatch($processor);
                            $count++;
                        });

                    Notification::make()
                        ->info()
                        ->title('Pengecekan koneksi dijalankan')
                        ->body("{$count} video processor aktif sedang dicek di background.")
                        ->send();
                }),
            Action::make('importFromVnnox')
                ->label('Impor dari VNNOX')
                ->icon(Heroicon::OutlinedCloudArrowDown)
                ->color('gray')
                ->visible(fn (): bool => app(VnnoxClient::class)->isConfigured()
                    && (auth()->user()?->can('create', VideoProcessor::class) ?? false))
                ->modalHeading('Impor player dari VNNOX')
                ->modalDescription('Pilih player yang ingin dibuatkan data videotron. Player yang sudah terhubung tidak ditampilkan. IP diisi otomatis jika VNNOX melaporkan IP di jaringan videotron.')
                ->modalSubmitActionLabel('Impor')
                ->schema([
                    CheckboxList::make('players')
                        ->label('Player VNNOX')
                        ->options(fn (): array => collect(app(VnnoxPlayerImporter::class)->unlinkedPlayers())
                            ->mapWithKeys(fn (array $p): array => [$p['playerId'] => implode(' · ', array_filter([
                                $p['name'] ?? $p['playerId'],
                                $p['sn'] ? 'SN '.$p['sn'] : null,
                                $p['ip'] ? 'IP '.$p['ip'] : null,
                                $p['online'] ? 'Online' : 'Offline',
                            ]))])
                            ->all())
                        ->bulkToggleable()
                        ->required()
                        ->validationMessages(['required' => 'Pilih minimal satu player.']),
                ])
                ->action(function (array $data): void {
                    $result = app(VnnoxPlayerImporter::class)->import($data['players'] ?? []);
                    $count = count($result['created']);

                    Notification::make()
                        ->success()
                        ->title("{$count} videotron berhasil diimpor dari VNNOX")
                        ->body($result['skipped'] === [] ? null : count($result['skipped']).' player dilewati karena sudah terhubung atau tidak ditemukan.')
                        ->send();
                }),
            CreateAction::make()->label('Tambah IP video processor'),
        ];
    }

    /** Dashboard > Videotron > Video Processor */
    public function getBreadcrumbs(): array
    {
        return $this->withDashboardBreadcrumb([
            'Videotron',
            'Video Processor',
        ]);
    }
}