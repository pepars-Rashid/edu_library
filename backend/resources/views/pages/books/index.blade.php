<x-layout.app title="Dashboard" description="Overview of your workspace.">
    <x-slot:actions>
        
    </x-slot:actions>

    <x-ui.card>
        <x-data-table.toolbar>
            <div class="w-full flex justify-between">
                <div class="relative w-full max-w-sm">
                    <x-ui.icon name="search" class="absolute left-2.5 top-1/2 -translate-y-1/2 size-4 text-muted-foreground" />
                    <x-ui.input placeholder="Search by title, author, or category..." class="pl-8" />
                </div>
                <x-ui.button size="sm" href="{{ route('books.create') }}">
                    <x-ui.icon name="plus" class="size-4" />
                    Add book
                </x-ui.button>
            </div>
        </x-data-table.toolbar>

        <x-ui.table>
            <x-ui.table.header>
                <x-ui.table.row>
                    <x-ui.table.head class="w-[1%]">#</x-ui.table.head>
                    <x-ui.table.head>Title</x-ui.table.head>
                    <x-ui.table.head>Category</x-ui.table.head>
                    <x-ui.table.head>Author</x-ui.table.head>
                    <x-ui.table.head class="text-right">Copies</x-ui.table.head>
                    <x-ui.table.head class="text-right">Price</x-ui.table.head>
                    <x-ui.table.head class="w-[1%]"></x-ui.table.head>
                </x-ui.table.row>
            </x-ui.table.header>
            <x-ui.table.body>
                @forelse ($books as $book)
                    <x-ui.table.row>
                        <x-ui.table.cell class="text-muted-foreground tabular-nums">
                            {{ $book['id'] }}
                        </x-ui.table.cell>

                        <x-ui.table.cell class="font-medium">
                            <a href="{{ route('books.show', $book['id']) }}" class="hover:underline">
                                {{ $book['name'] }}
                            </a>
                        </x-ui.table.cell>

                        <x-ui.table.cell>
                            <x-ui.badge variant="secondary">{{ $book['category'] }}</x-ui.badge>
                        </x-ui.table.cell>

                        <x-ui.table.cell class="text-muted-foreground">
                            {{ $book['author'] }}
                        </x-ui.table.cell>

                        <x-ui.table.cell class="text-right tabular-nums">
                            @if ($book['copies'] <= 0)
                                <span class="text-destructive">Out of stock</span>
                            @elseif ($book['copies'] < 3)
                                <span class="font-medium text-amber-600 dark:text-amber-500">{{ $book['copies'] }}</span>
                            @else
                                {{ $book['copies'] }}
                            @endif
                        </x-ui.table.cell>

                        <x-ui.table.cell class="text-right tabular-nums">
                            ${{ number_format($book['price'], 2) }}
                        </x-ui.table.cell>

                        <x-ui.table.cell class="text-right">
                            <x-data-table.row-actions :edit-url="'#'" :delete-url="'#'" />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-data-table.empty-state
                        colspan="7"
                        title="No books found"
                        description="Add your first book to get started."
                        icon="book-open"
                    />
                @endforelse
            </x-ui.table.body>
        </x-ui.table>
    </x-ui.card>
</x-layout.app>