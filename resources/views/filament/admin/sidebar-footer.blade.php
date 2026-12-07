<div class="vt-sidebar-footer" x-data x-show="$store.sidebar.isOpen" x-cloak>
    <div class="vt-net-card">
        <span class="vt-net-dot" aria-hidden="true"></span>
        <div class="vt-net-body">
            <p class="vt-net-title">Jaringan videotron</p>
            <p class="vt-net-value">{{ config('videotron.allowed_network') }}</p>
        </div>
    </div>
</div>