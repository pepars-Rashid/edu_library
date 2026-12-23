{{-- resources/views/components/ui/button.blade.php --}}
@props([
    'variant' => 'default',
    'size'    => 'default',
    'as'      => 'button',
])

@php
    // Base — shadcn button.tsx (Tailwind v4 flavor) + aria-disabled:*
    // so links (which can't use :disabled) can be styled disabled too.
    $base = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium transition-all outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:opacity-50 aria-disabled:pointer-events-none aria-disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*="size-"])]:size-4 [&_svg]:shrink-0 aria-invalid:ring-destructive/20 aria-invalid:border-destructive';

    $variantClass = match ($variant) {
        'default'     => 'bg-primary text-primary-foreground shadow-xs hover:bg-primary/90',
        'destructive' => 'bg-destructive text-white shadow-xs hover:bg-destructive/90 focus-visible:ring-destructive/20',
        'outline'     => 'border bg-background shadow-xs hover:bg-accent hover:text-accent-foreground',
        'secondary'   => 'bg-secondary text-secondary-foreground shadow-xs hover:bg-secondary/80',
        'ghost'       => 'hover:bg-accent hover:text-accent-foreground',
        'link'        => 'text-primary underline-offset-4 hover:underline',
        default       => 'bg-primary text-primary-foreground shadow-xs hover:bg-primary/90',
    };

    $sizeClass = match ($size) {
        'sm'    => 'h-8 rounded-md gap-1.5 px-3 text-xs',
        'lg'    => 'h-10 rounded-md px-6',
        'icon'  => 'size-9',
        default => 'h-9 px-4 py-2',
    };

    // If the caller passes an href, render as <a> unless they forced a different tag.
    $tag = $attributes->has('href') && $as === 'button' ? 'a' : $as;

    // <a> has no valid `type` attribute — strip it if it's there.
    $attrs = $tag === 'a' ? $attributes->except('type') : $attributes;
@endphp

<{{ $tag }}
    @if ($tag === 'button' && ! $attributes->has('type'))
        type="button"
    @endif
    {{ $attrs->merge(['class' => "$base $variantClass $sizeClass"]) }}
>
    {{ $slot }}
</{{ $tag }}>