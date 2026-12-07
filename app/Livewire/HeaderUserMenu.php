<?php

namespace App\Livewire;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Livewire\Concerns\HasUserMenu;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Menu user (avatar + dropdown) untuk header custom.
 *
 * Komponen <x-filament-panels::user-menu /> memanggil $this->getUserMenuItems(),
 * yang hanya tersedia lewat trait HasUserMenu. Karena itu menu dibungkus dalam
 * komponen Livewire sendiri, sama seperti Topbar bawaan Filament.
 */
class HeaderUserMenu extends Component implements HasActions, HasSchemas
{
    use HasUserMenu;
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[On('refresh-topbar')]
    public function refresh(): void
    {
    }

    public function render(): View
    {
        return view('livewire.header-user-menu');
    }
}