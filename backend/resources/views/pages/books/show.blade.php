<x-layout.app title="{{ $book['name'] }}" description="Book details">
    <x-slot:actions>
        <x-ui.button variant="outline" size="sm" href="{{ route('books.index') }}">
            <x-ui.icon name="arrow-left" class="size-4" />
            Back to books
        </x-ui.button>
    </x-slot:actions>

    <div class="flex flex-col gap-4">
        {{-- Hero card --}}
        <x-ui.card class="p-6 space-y-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="space-y-1.5">
                    <div class="flex items-center gap-2">
                        <span class="text-sm text-muted-foreground tabular-nums">#{{ $book['id'] }}</span>
                        <x-ui.badge variant="secondary">{{ $book['category'] }}</x-ui.badge>
                    </div>
                    <h1 class="text-2xl font-semibold tracking-tight">{{ $book['name'] }}</h1>
                    <p class="text-muted-foreground">by {{ $book['author'] }}</p>
                </div>
            </div>

            <x-ui.separator />

            <div class="space-y-2">
                <h2 class="text-sm font-medium text-muted-foreground">Description</h2>
                <p class="max-w-xl text-sm leading-relaxed">
                    {{ $book['description'] ?? 'No description available.' }}
                </p>
            </div>
        </x-ui.card>
        
        <div class="flex gap-4">
            <x-ui.card class="w-full p-6 space-y-1">
                <p class="text-sm font-medium text-muted-foreground">Copies available</p>
                <p class="text-3xl font-semibold tabular-nums">
                    @if ($book['copies'] <= 0)
                        <span class="text-destructive">0</span>
                    @elseif ($book['copies'] < 3)
                        <span class="text-amber-600 dark:text-amber-500">{{ $book['copies'] }}</span>
                    @else
                        {{ $book['copies'] }}
                    @endif
                </p>
                @if ($book['copies'] <= 0)
                    <p class="text-xs text-destructive">Out of stock</p>
                @elseif ($book['copies'] < 3)
                    <p class="text-xs text-amber-600 dark:text-amber-500">Low stock</p>
                @endif
            </x-ui.card>

            <x-ui.card class="w-full p-6 space-y-1">
                <p class="text-sm font-medium text-muted-foreground">Price</p>
                <p class="text-3xl font-semibold tabular-nums">
                    ${{ number_format($book['price'], 2) }}
                </p>
            </x-ui.card>
        </div>
    </div>
</x-layout.app>