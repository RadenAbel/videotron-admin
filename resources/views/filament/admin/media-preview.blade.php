@php
    /** @var \App\Models\MediaFile $media */
    $url = $media->temporaryUrl();
@endphp

<div class="vt-media-preview">
    @if (! $url)
        <p class="vt-media-empty">Pratinjau tidak tersedia untuk file ini.</p>
    @elseif ($media->isImage())
        <img src="{{ $url }}" alt="{{ $media->name }}" class="vt-media-el">
    @else
        <video src="{{ $url }}" class="vt-media-el" controls preload="metadata" playsinline></video>
    @endif

    <dl class="vt-media-meta">
        <div><dt>Jenis</dt><dd>{{ \App\Models\MediaFile::TYPE_LABELS[$media->type] ?? $media->type }}</dd></div>
        <div><dt>Ukuran</dt><dd>{{ $media->humanSize() }}</dd></div>
        <div><dt>Resolusi</dt><dd>{{ $media->dimensions() ?? '-' }}</dd></div>
        <div><dt>MIME</dt><dd>{{ $media->mime_type ?? '-' }}</dd></div>
    </dl>
</div>