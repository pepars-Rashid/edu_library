@props(['colspan' => 1, 'title' => 'No results', 'description' => null, 'icon' => 'search'])

<tr>
    <td colspan="{{ $colspan }}" class="p-12 text-center">
        <div class="flex flex-col items-center gap-3">
            <div class="flex size-10 items-center justify-center rounded-full bg-muted">
                <x-ui.icon :name="$icon" class="size-5 text-muted-foreground" />
            </div>
            <div>
                <p class="text-sm font-medium">{{ $title }}</p>
                @if ($description)
                    <p class="mt-1 text-xs text-muted-foreground">{{ $description }}</p>
                @endif
            </div>
        </div>
    </td>
</tr>