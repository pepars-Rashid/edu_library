@php($user = auth()->user())

<x-ui.dropdown>
    <x-ui.dropdown.trigger>
        <div class="flex items-center gap-2 rounded-md p-1 pr-2 hover:bg-accent">
            <x-ui.avatar :name="$user?->name ?? 'Guest'" size="sm" />
            <span class="hidden text-sm font-medium sm:inline">{{ $user?->name ?? 'Guest' }}</span>
            <x-ui.icon name="chevrons-up-down" class="size-3.5 text-muted-foreground" />
        </div>
    </x-ui.dropdown.trigger>

    <x-ui.dropdown.content align="end" class="w-56">
        <div class="px-2 py-1.5">
            <p class="text-sm font-medium">{{ $user?->name ?? 'Guest' }}</p>
            <p class="truncate text-xs text-muted-foreground">{{ $user?->email ?? '' }}</p>
        </div>
        <div class="my-1 h-px bg-border"></div>
        <x-ui.dropdown.item>Profile</x-ui.dropdown.item>
        <x-ui.dropdown.item>Settings</x-ui.dropdown.item>
        <div class="my-1 h-px bg-border"></div>
        <x-ui.dropdown.item variant="destructive">Sign out</x-ui.dropdown.item>
    </x-ui.dropdown.content>
</x-ui.dropdown>