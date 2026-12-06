@props([
    'name',
    'label',
    'autocomplete' => 'current-password',
    'required' => false,
    'help' => null,
    'icon' => null,
])

@php
    $id = $attributes->get('id') ?? 'password-'.$name;
@endphp

<div class="space-y-1">
    <label for="{{ $id }}" class="label">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>
    <div @class(['input-password', 'input-icon' => $icon])>
        @if ($icon)
            <i class="{{ $icon }}" aria-hidden="true"></i>
        @endif
        <input id="{{ $id }}" type="password" name="{{ $name }}" class="input"
            autocomplete="{{ $autocomplete }}" autocapitalize="none" spellcheck="false"
            @if ($required) required @endif
            @if ($help) aria-describedby="{{ $id }}-help" @endif>
        <button type="button" class="input-password-toggle" data-password-toggle
            aria-label="Tampilkan password" aria-pressed="false" aria-controls="{{ $id }}">
            <i class="fa-solid fa-eye" aria-hidden="true"></i>
        </button>
    </div>
    @if ($help)
        <p id="{{ $id }}-help" class="text-label text-muted">{{ $help }}</p>
    @endif
</div>
