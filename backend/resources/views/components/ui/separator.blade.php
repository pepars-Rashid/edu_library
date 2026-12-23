@props(['orientation' => 'horizontal', 'decorative' => true])

@php
    $classes = $orientation === 'vertical'
        ? 'bg-border w-px h-full mr-2 ml-2'
        : 'bg-border h-px w-full mt-2 mb-2';
@endphp

<div
    @if ($decorative)
        aria-hidden="true"
    @else
        role="separator"
        aria-orientation="{{ $orientation }}"
    @endif
    {{ $attributes->merge(['class' => "shrink-0 $classes"]) }}
></div>