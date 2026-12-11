@props(['href', 'icon', 'active' => false])

<a
    href="{{ $href }}"
    @class([
        'group flex h-9 items-center gap-2.5 rounded-md px-2.5 text-sm transition-colors',
        'bg-sidebar-primary text-sidebar-primary-foreground font-medium'   => $active,
        'text-sidebar-foreground/80 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground' => ! $active,
    ])
>
    <x-ui.icon :name="$icon" class="size-4" />
    <span>{{ $slot }}</span>
</a>