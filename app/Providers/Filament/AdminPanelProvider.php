<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Http\Middleware\FilamentAuthenticate;
use App\Http\Middleware\RestrictAdminIp;
use Filament\Actions\Action;
use Filament\Enums\GlobalSearchPosition;
use Filament\Enums\UserMenuPosition;
use Filament\FontProviders\GoogleFontProvider;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // Sengaja TIDAK memanggil ->login() / ->registration():
            // autentikasi sepenuhnya ditangani Breeze.
            ->brandName('Videotron Admin')
            ->brandLogo(fn () => view('filament.admin.logo'))
            ->brandLogoHeight('2.5rem')
            ->colors([
                'primary' => Color::Zinc,
                'gray' => Color::Zinc,
            ])
            ->font('Geist', provider: GoogleFontProvider::class)
            ->maxContentWidth(Width::Full)
            ->breadcrumbs(true)

            // Layout ala shadcn: sidebar setinggi layar (topbar bawaan dimatikan),
            // header sendiri di area konten (lihat render hook PAGE_START).
            ->topbar(false)
            ->userMenu(position: UserMenuPosition::Topbar)
            // Pencarian global dipindah ke header (di sebelah tombol tema), bukan di sidebar.
            ->globalSearch(position: GlobalSearchPosition::Topbar)
            // Saat ditutup, sidebar menjadi rail ikon (logo & ikon menu tetap terlihat).
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('16rem')
            ->collapsedSidebarWidth('4.5rem')
            ->collapsibleNavigationGroups()
            ->navigationGroups([
                NavigationGroup::make('Videotron'),
                NavigationGroup::make('Konten'),
                NavigationGroup::make('Pengaturan'),
            ])
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): HtmlString => new HtmlString(sprintf(
                    '<link rel="stylesheet" href="%s?v=%s">',
                    e(asset('css/admin-panel.css')),
                    @filemtime(public_path('css/admin-panel.css')) ?: '1',
                )),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_LOGO_BEFORE,
                fn () => view('filament.admin.logo-mini'),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => view('filament.admin.pwa-head'),
            )
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn () => view('filament.admin.header', ['page' => Livewire::current()]),
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->userMenuItems([
                Action::make('profil')
                    ->label('Profil & kata sandi')
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->url(fn (): string => route('profile.edit')),
            ])
            ->middleware([
                RestrictAdminIp::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                FilamentAuthenticate::class,
            ]);
    }
}