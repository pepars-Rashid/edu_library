<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'Laravel') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- Apply theme light/dark --}}
    <script>
        (() => {
            const stored = localStorage.theme;
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (stored === 'dark' || (!stored && prefersDark)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
</head>
<body class="min-h-screen bg-background text-foreground antialiased">

    <div x-data="{ mobileOpen: false }" class="flex min-h-screen">

        {{-- Mobile backdrop --}}
        <div
            x-show="mobileOpen"
            x-transition.opacity
            x-cloak
            @click="mobileOpen = false"
            class="fixed inset-0 z-40 bg-black/50 lg:hidden"
            aria-hidden="true"
        ></div>

        {{-- Sidebar --}}
        <x-shell.sidebar />

        {{-- Main column --}}
        <div class="flex min-h-screen w-full flex-col lg:pl-64">

            {{-- Sticky topbar --}}
            <x-shell.topbar :title="$title ?? null" :description="$description ?? null">
                @isset($actions)
                    {{ $actions }}
                @endisset
            </x-layout.topbar>

            {{-- Page content --}}
            <main class="flex-1 p-4 lg:p-6">
                {{ $slot }}
            </main>

        </div>
    </div>

</body>
</html>