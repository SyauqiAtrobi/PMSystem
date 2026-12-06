@props([
    'name',
    'label',
    'options' => [],
    'default' => null,
])

@php
    $default ??= array_key_first($options);
@endphp

{{-- Pilihan sedikit berbentuk tombol. Nilai disimpan di input tersembunyi agar form dan fillForm tidak berubah. --}}
<div class="space-y-1" role="group" aria-labelledby="{{ $name }}-segmented-label">
    <span id="{{ $name }}-segmented-label" class="label">{{ $label }}</span>
    <div class="seg-group" data-segmented data-default="{{ $default }}">
        <input type="hidden" name="{{ $name }}" value="{{ $default }}" data-segmented-input data-form-control>
        @foreach ($options as $value => $text)
            <button type="button" class="filter-chip" data-seg-value="{{ $value }}" aria-pressed="false">{{ $text }}</button>
        @endforeach
    </div>
</div>
