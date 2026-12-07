<?php

namespace App\Filament\Resources\VideoProcessors\Actions;

use App\Models\VideoProcessor;
use App\Services\Connectivity\ConnectivityChecker;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Aksi "Cek koneksi" untuk satu video processor (langsung, bukan via queue).
 * Dipakai di baris tabel dan di halaman detail.
 */
class CheckConnectivityAction
{
    public static function make(): Action
    {
        return Action::make('checkConnectivity')
            ->label('Cek koneksi')
            ->icon(Heroicon::OutlinedSignal)
            ->color('gray')
            ->authorize('checkConnectivity')
            ->rateLimit(10)
            ->action(function (VideoProcessor $record): void {
                $result = app(ConnectivityChecker::class)->check($record);
                $record->recordConnectivity($result);

                if ($result->online) {
                    Notification::make()
                        ->success()
                        ->title("{$record->name} online")
                        ->body("Terhubung lewat {$result->methodLabel()} dalam {$result->latencyMs} ms.")
                        ->send();

                    return;
                }

                Notification::make()
                    ->danger()
                    ->title("{$record->name} tidak dapat dihubungi")
                    ->body($result->error)
                    ->send();
            });
    }
}