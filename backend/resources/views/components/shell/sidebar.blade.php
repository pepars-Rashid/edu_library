<aside
    :class="mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
    class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-sidebar-border bg-sidebar text-sidebar-foreground transition-transform duration-200"
>
    {{-- Logo --}}
    <div class="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border px-4">
        <x-ui.icon name="brain" class="size-5" />
        <span class="flex-1 text-sm font-semibold tracking-tight">Edu Library</span>
        <button
            type="button"
            @click="mobileOpen = false"
            class="inline-flex size-8 items-center justify-center rounded-md hover:bg-sidebar-accent lg:hidden"
            aria-label="Close sidebar"
        >
            <x-ui.icon name="x" class="size-4" />
        </button>
    </div>

    {{-- Nav --}}
    <nav class="flex-1 space-y-4 overflow-y-auto p-3">
        @foreach (config('nav', []) as $group)
            <x-shell.sidebar-group :label="$group['label']">
                @foreach ($group['items'] as $item)
                    <x-shell.sidebar-link
                        :href="route($item['route'])"
                        :icon="$item['icon']"
                        :active="request()->routeIs($item['route'].'*')"
                    >
                        {{ $item['label'] }}
                    </x-layout.sidebar-link>
                @endforeach
            </x-layout.sidebar-group>
        @endforeach
    </nav>

    {{-- Footer --}}
    <div class="border-t border-sidebar-border p-3">
        <x-shell.sidebar-link
            :href="'#'"
            icon="settings"
            :active="false"
        >
            Settings
        </x-layout.sidebar-link>
    </div>
</aside>