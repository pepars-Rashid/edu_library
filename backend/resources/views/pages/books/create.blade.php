<x-layout.app title="Add Book" description="Add a new book to the library.">
    <x-slot:actions>
        <x-ui.button variant="outline" size="sm" href="{{ route('books.index') }}">
            <x-ui.icon name="arrow-left" class="size-4" />
            Back to books
        </x-ui.button>
    </x-slot:actions>

    <div class="max-w-2xl">
        <x-ui.card>
            <form
                method="POST"
                action="#"
                onsubmit="event.preventDefault(); console.log(Object.fromEntries(new FormData(this)));"
                class="p-6 space-y-6"
            >
                @csrf

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.form-field label="Name" for="name" required class="sm:col-span-2">
                        <x-ui.input
                            id="name"
                            name="name"
                            type="text"
                            placeholder="Enter the books name"
                            value="{{ old('name') }}"
                            required
                        />
                    </x-ui.form-field>

                    <x-ui.form-field label="Category" for="category" required>
                        <x-ui.select id="category" name="category" required>
                            <option value="" disabled @selected(! old('category'))>Select a category</option>
                            @foreach (['Software', 'Fiction', 'History', 'Fantasy', 'Psychology', 'Science'] as $category)
                                <option value="{{ $category }}" @selected(old('category') === $category)>
                                    {{ $category }}
                                </option>
                            @endforeach
                        </x-ui.select>
                    </x-ui.form-field>

                    <x-ui.form-field label="Author" for="author" required>
                        <x-ui.input
                            id="author"
                            name="author"
                            type="text"
                            placeholder="e.g. Andrew Hunt"
                            value="{{ old('author') }}"
                            required
                        />
                    </x-ui.form-field>

                    <div class="w-full flex justify-between items-center gap-4">
                      <x-ui.form-field label="Copies" for="copies" required hint="How many copies are available for borrowing." class="w-full">
                          <x-ui.input
                              id="copies"
                              name="copies"
                              type="number"
                              min="0"
                              value="{{ old('copies', 1) }}"
                              required
                          />
                      </x-ui.form-field>

                      <x-ui.form-field label="Price" for="price" required hint="Price in USD." class="w-full">
                          <x-ui.input
                              id="price"
                              name="price"
                              type="number"
                              min="0"
                              step="0.01"
                              placeholder="0.00"
                              value="{{ old('price') }}"
                              required
                          />
                      </x-ui.form-field>
                    </div>

                    <x-ui.form-field label="Description" for="description" required class="sm:col-span-2" hint="A short summary of the book's content.">
                        <x-ui.textarea
                            id="description"
                            name="description"
                            rows="4"
                            placeholder="Brief description of the book..."
                            required
                        >{{ old('description') }}</x-ui.textarea>
                    </x-ui.form-field>
                </div>

                <x-ui.separator />

                <div class="flex items-center justify-end gap-2">
                    <div class="flex items-center gap-2">
                        <x-ui.button variant="outline" type="button" href="{{ route('books.index') }}">
                            Cancel
                        </x-ui.button>
                        <x-ui.button type="submit">Save book</x-ui.button>
                    </div>
                </div>
            </form>
        </x-ui.card>
    </div>
</x-layout.app>