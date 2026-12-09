@props(['variant' => 'default', 'href' => null, 'disabled' => false])

@php
    $base = 'relative flex w-full cursor-default select-none items-center gap-2 rounded-sm px-2 py-1.5 text-left text-sm outline-none transition-colors focus:bg-accent focus:text-accent-foreground disabled:pointer-events-none disabled:opacity-50 [&_svg]:size-4 [&_svg]:shrink-0';

    $variantClass = match ($variant) {
        'destructive' => 'text-destructive focus:bg-destructive/10 focus:text-destructive',
        default       => '',
    };

    $cls = trim("$base $variantClass");
@endphp

@if ($href && ! $disabled)
    <a href="{{ $href }}" role="menuitem" {{ $attributes->merge(['class' => $cls]) }}>
        {{ $slot }}
    </a>
@else
    <button type="button" role="menuitem" @disabled($disabled) {{ $attributes->merge(['class' => $cls]) }}>
        {{ $slot }}
    </button>
@endif