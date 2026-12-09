@props([
    'src'   => null,
    'name'  => '',
    'alt'   => null,
    'size'  => 'default',
])

@php
    // Size map — matches shadcn's avatar sizes (default 40px, sm 32px, lg 48px)
    $sizeClass = match ($size) {
        'sm'      => 'size-8 text-xs',
        'lg'      => 'size-12 text-base',
        default   => 'size-10 text-sm',
    };

    // Derive initials: "Ada Lovelace" -> "AL", "Ada" -> "A", "" -> "?"
    $initials = collect(explode(' ', trim($name)))
        ->filter()
        ->map(fn ($part) => mb_substr($part, 0, 1))
        ->take(2)
        ->implode('');
    $initials = $initials !== '' ? mb_strtoupper($initials) : '?';

    $altText = $alt ?? $name;
@endphp

<span
    {{ $attributes->merge([
        'class' => "relative inline-flex shrink-0 overflow-hidden rounded-full $sizeClass",
    ]) }}
>
    @if ($src)
        <img
            src="{{ $src }}"
            alt="{{ $altText }}"
            class="aspect-square h-full w-full object-cover"
            onerror="this.style.display='none'; this.nextElementSibling.style.display='inline-flex';"
        >
        {{-- Fallback shown only if the image fails to load --}}
        <span
            style="display:none;"
            class="h-full w-full items-center justify-center rounded-full bg-muted font-medium text-muted-foreground"
        >
            {{ $initials }}
        </span>
    @else
        <span class="flex h-full w-full items-center justify-center rounded-full bg-muted font-medium text-muted-foreground">
            {{ $initials }}
        </span>
    @endif
</span>