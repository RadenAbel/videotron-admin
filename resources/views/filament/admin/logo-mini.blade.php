{{-- Logo kecil yang tampil saat sidebar diciutkan menjadi rail ikon. --}}
<a
    href="{{ \App\Filament\Pages\Dashboard::getUrl() }}"
    class="vt-brand-mini"
    x-data
    x-show="! $store.sidebar.isOpen"
    x-cloak
    aria-label="Videotron Admin"
    title="Videotron Admin"
>
    <span class="vt-brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="2" y="3" width="20" height="14" rx="2" />
            <path d="M8 21h8M12 17v4" />
        </svg>
    </span>
</a>