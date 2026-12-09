@props(['label'])

<div>
    <p class="mb-1 px-2.5 text-[0.7rem] font-medium uppercase tracking-wider text-sidebar-foreground/60">
        {{ $label }}
    </p>
    <div class="flex flex-col gap-0.5">
        {{ $slot }}
    </div>
</div>