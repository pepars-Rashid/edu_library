@props(['title' => null, 'description' => null])

<header class="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-3 border-b border-border bg-background/95 px-4 backdrop-blur supports-[backdrop-filter]:bg-background/60 lg:px-6">

    {{-- Mobile trigger --}}
    <button
        type="button"
        @click="mobileOpen = true"
        class="inline-flex size-9 items-center justify-center rounded-md hover:bg-accent hover:text-accent-foreground lg:hidden"
        aria-label="Open sidebar"
    >
        <x-ui.icon name="menu" class="size-5" />
    </button>

    {{-- Page identity --}}
    <div class="min-w-0 flex-1">
        @if ($title)
            <h1 class="truncate text-sm font-semibold tracking-tight">{{ $title }}</h1>
        @endif
        @if ($description)
            <p class="truncate text-xs text-muted-foreground">{{ $description }}</p>
        @endif
    </div>

    {{-- Right side --}}
    <div class="flex items-center gap-2">
        {{ $slot }}
        <x-shell.theme-toggle />
        <x-shell.user-menu />
    </div>
</header>