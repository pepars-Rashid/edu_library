@props(['label' => null, 'for' => null, 'error' => null, 'hint' => null, 'required' => false])

@php
    $error = $error ?? ($for && isset($errors) ? $errors->first($for) : null);
@endphp

<div {{ $attributes->merge(['class' => 'space-y-2']) }}>
    @if ($label)
        <x-ui.label :for="$for">
            {{ $label }}
            @if ($required)
                <span class="text-destructive" aria-hidden="true"> *</span>
            @endif
        </x-ui.label>
    @endif

    {{ $slot }}

    @if ($error)
        <p class="text-sm font-medium text-destructive">{{ $error }}</p>
    @elseif ($hint)
        <p class="text-xs text-muted-foreground">{{ $hint }}</p>
    @endif
</div>