@props([
    // Format: [['label' => 'Dashboard', 'url' => '...'], ['label' => 'Profil']]
    // Item terakhir (tanpa url) dianggap halaman aktif.
    'items' => [],
])

<nav aria-label="Breadcrumb" {{ $attributes->merge(['class' => 'mb-2']) }}>
    <ol class="flex flex-wrap items-center gap-1 text-sm text-gray-500">
        @foreach ($items as $item)
            <li class="flex items-center gap-1">
                @if (! $loop->first)
                    <svg class="h-4 w-4 text-gray-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                    </svg>
                @endif

                @if (! empty($item['url']) && ! $loop->last)
                    <a href="{{ $item['url'] }}" class="hover:text-gray-700 hover:underline">{{ $item['label'] }}</a>
                @else
                    <span class="font-medium text-gray-700" @if ($loop->last) aria-current="page" @endif>{{ $item['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>