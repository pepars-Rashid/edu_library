@props([])

<h3 {{ $attributes->merge(['class' => 'text-base font-semibold leading-none tracking-tight']) }}>
    {{ $slot }}
</h3>