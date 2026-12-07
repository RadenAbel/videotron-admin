{{--
    Header area konten ala shadcn (AdminCN):
    [toggle sidebar] | breadcrumb ...... [pencarian] [tema] [avatar]
    Dirender lewat render hook PAGE_START, jadi $page = halaman Filament yang aktif.
--}}
@php
    $breadcrumbs = ($page && method_exists($page, 'getBreadcrumbs')) ? $page->getBreadcrumbs() : [];
@endphp

<header class="vt-header">
    <div class="vt-header-start">
        <button
            type="button"
            class="vt-icon-btn"
            x-data
            x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()"
            aria-controls="fi-main-sidebar"
            x-bind:aria-expanded="$store.sidebar.isOpen"
            aria-label="Buka / tutup sidebar"
            title="Buka / tutup sidebar"
        >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="3" width="18" height="18" rx="2" />
                <path d="M9 3v18" />
            </svg>
        </button>

        <span class="vt-header-sep" aria-hidden="true"></span>

        @if (filled($breadcrumbs))
            <nav aria-label="Breadcrumb" class="vt-crumbs">
                <ol>
                    @foreach ($breadcrumbs as $url => $label)
                        <li @class(['vt-crumb-hide-mobile' => ! $loop->last])>
                            @unless ($loop->first)
                                <svg class="vt-crumb-sep" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m9 18 6-6-6-6" />
                                </svg>
                            @endunless

                            @if (is_string($url) && ! $loop->last)
                                <a href="{{ $url }}">{{ $label }}</a>
                            @else
                                <span @if ($loop->last) aria-current="page" @endif>{{ $label }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif
    </div>

    <div class="vt-header-end">
        @if (filament()->isGlobalSearchEnabled())
            <div class="vt-header-search">
                @livewire(\Filament\Livewire\GlobalSearch::class, key('vt-header-global-search'))
            </div>
        @endif

        <button
            type="button"
            class="vt-icon-btn"
            x-data
            x-on:click="$dispatch('theme-changed', $store.theme === 'dark' ? 'light' : 'dark')"
            aria-label="Ganti tema terang / gelap"
            title="Ganti tema terang / gelap"
        >
            <svg x-show="$store.theme !== 'dark'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
            </svg>
            <svg x-show="$store.theme === 'dark'" x-cloak viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="4" />
                <path d="M12 2v2M12 20v2m-7.07-14.93 1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32 1.41-1.41" />
            </svg>
        </button>

        @livewire(\App\Livewire\HeaderUserMenu::class, key('vt-header-user-menu'))
    </div>
</header>