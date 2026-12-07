<?php

namespace App\Filament\Resources\VideoProcessors\Actions;

use App\Jobs\PublishVideotronContent;
use App\Models\VideoProcessor;
use App\Services\Publishing\PublisherManager;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Aksi "Kirim ke videotron": kirim daftar konten ke controller lewat queue.
 */
class PublishContentAction
{
    public static function make(): Action
    {
        return Action::make('publishContent')
            ->label('Kirim ke videotron')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->authorize('publish')
            ->rateLimit(5)
            ->requiresConfirmation()
            ->modalHeading(fn (VideoProcessor $record): string => "Kirim konten ke {$record->name}?")
            ->modalDescription(fn (VideoProcessor $record): string => app(PublisherManager::class)->supports($record)
                ? 'Semua konten aktif yang sedang terjadwal akan dikirim ke controller. Proses berjalan di background.'
                : 'Perhatian: driver untuk merek '.($record->brandLabel() ?? 'ini').' belum tersedia, jadi pengiriman akan ditandai "Belum didukung".')
            ->modalSubmitActionLabel('Kirim')
            ->action(function (VideoProcessor $record): void {
                $record->markPublishQueued();
                PublishVideotronContent::dispatch($record, 'manual', auth()->id());

                Notification::make()
                    ->info()
                    ->title('Pengiriman dijadwalkan')
                    ->body("Konten untuk {$record->name} sedang dikirim di background. Status diperbarui otomatis.")
                    ->send();
            });
    }
}