@props([
    'name',
    'label',
    'id' => null,
    'required' => false,
    'placeholder' => 'Pilih…',
])

@php
    $id ??= 'field-'.$name;
@endphp

{{-- Select yang bisa dicari. <select> asli tetap menjadi sumber nilai agar form, fillForm, dan validasi tidak berubah. --}}
<div class="space-y-1" data-searchable data-placeholder="{{ $placeholder }}">
    <label for="{{ $id }}-trigger" class="label">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>
    <select id="{{ $id }}" name="{{ $name }}" class="sr-only" tabindex="-1" aria-hidden="true"
        data-searchable-source data-form-control @if ($required) required @endif {{ $attributes->except(['class']) }}>
        {{ $slot }}
    </select>
    <button type="button" id="{{ $id }}-trigger" class="input select-trigger" data-ss-trigger
        aria-haspopup="listbox" aria-expanded="false">
        <span class="truncate" data-ss-text></span>
        <i class="fa-solid fa-chevron-down text-label" aria-hidden="true"></i>
    </button>
</div>
