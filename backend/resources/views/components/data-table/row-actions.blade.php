@props(['editUrl' => null, 'deleteUrl' => null])

<x-ui.dropdown>
    <x-ui.dropdown.trigger>
        <x-ui.button variant="ghost" size="icon">
            <x-ui.icon name="more-horizontal" class="size-4" />
        </x-ui.button>
    </x-ui.dropdown.trigger>
    <x-ui.dropdown.content align="end">
        @if ($editUrl)
            <x-ui.dropdown.item :href="$editUrl">Edit</x-ui.dropdown.item>
        @endif
        @if ($deleteUrl)
            <x-ui.dropdown.separator />
            <x-ui.dropdown.item variant="destructive">Delete</x-ui.dropdown.item>
        @endif
    </x-ui.dropdown.content>
</x-ui.dropdown>