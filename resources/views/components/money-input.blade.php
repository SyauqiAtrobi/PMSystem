@props([
    'name',
    'label' => 'Nominal',
    'value' => null,
    'required' => false,
    'readonly' => false,
    'help' => null,
])

@php
    $id = $attributes->get('id') ?? 'money-'.$name;
@endphp

<div class="space-y-1">
    <label for="{{ $id }}" class="label">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>
    <input id="{{ $id }}" type="text" inputmode="numeric" autocomplete="off"
        class="input input-money" data-money-input
        data-value="{{ old($name, $value) }}"
        value="{{ old($name, $value) }}"
        @if ($required) required @endif
        @if ($readonly) readonly @endif
        @if ($help) aria-describedby="{{ $id }}-help" @endif>
    <input type="hidden" name="{{ $name }}" data-money-value value="{{ old($name, $value) }}">
    @if ($help)
        <p id="{{ $id }}-help" class="text-label text-muted">{{ $help }}</p>
    @endif
</div>
