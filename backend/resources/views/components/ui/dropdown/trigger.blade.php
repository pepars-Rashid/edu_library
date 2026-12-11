<button
    type="button"
    x-ref="trigger"
    @click="toggle()"
    :aria-expanded="open"
    aria-haspopup="menu"
    {{ $attributes->merge(['class' => 'inline-flex items-center']) }}
>
    {{ $slot }}
</button>