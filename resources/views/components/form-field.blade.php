@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'help' => null,
    'required' => false,
    'options' => [],
    'placeholder' => null,
])

@php
    $id = $attributes->get('id') ?? 'field-'.$name;
    $describedBy = $help !== null ? $id.'-help' : null;
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'space-y-1']) }}>
    <label for="{{ $id }}" class="label">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>

    @if ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" class="input" rows="3"
            @if ($required) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            placeholder="{{ $placeholder }}">{{ old($name, $value) }}</textarea>
    @elseif ($type === 'select')
        <select id="{{ $id }}" name="{{ $name }}" class="input"
            @if ($required) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif>
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected((string) old($name, $value) === (string) $optionValue)>
                    {{ $optionLabel }}
                </option>
            @endforeach
        </select>
    @elseif ($type === 'checkbox')
        <label class="inline-flex min-h-9 items-center gap-2">
            <input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="1" class="size-4"
                @checked(old($name, $value))>
            <span>{{ $placeholder ?? $label }}</span>
        </label>
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($name, $value) }}"
            class="input"
            @if ($required) required @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            placeholder="{{ $placeholder }}">
    @endif

    @if ($help !== null)
        <p id="{{ $id }}-help" class="text-label text-muted">{{ $help }}</p>
    @endif
</div>
