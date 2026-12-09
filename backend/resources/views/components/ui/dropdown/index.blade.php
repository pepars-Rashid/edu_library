@props(['align' => 'end'])

<div
    x-data="{
        open: false,
        toggle() { this.open = !this.open },
        close() { this.open = false },
    }"
    @keydown.escape.window="close()"
    @click.outside="close()"
    {{ $attributes->merge(['class' => 'relative inline-block']) }}
>
    {{ $slot }}
</div>