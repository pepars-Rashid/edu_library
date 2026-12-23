@props(['variant' => 'default'])

@php
    $base = 'inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium transition-colors focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2';

    $variantClass = match ($variant) {
        'secondary'   => 'border-transparent bg-secondary text-secondary-foreground',
        'destructive' => 'border-transparent bg-destructive text-white',
        'outline'     => 'text-foreground',
        default       => 'border-transparent bg-primary text-primary-foreground',
    };
@endphp

<span {{ $attributes->merge(['class' => "$base $variantClass"]) }}>
    {{ $slot }}
</span>