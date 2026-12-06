@props([
    'name',
    'label',
    'options' => [],
    'toggle' => false,
    'counted' => [],
])

{{-- Filter berbentuk chip. Nilai disimpan di input tersembunyi ber-atribut data-filter agar dibaca DataTable. --}}
<div class="chip-group" role="group" aria-label="{{ $label }}" data-chip-group @if ($toggle) data-chip-toggle @endif>
    <input type="hidden" data-filter="{{ $name }}" value="">
    @foreach ($options as $value => $text)
        <button type="button" class="filter-chip" data-chip-value="{{ $value }}" aria-pressed="false">
            <span>{{ $text }}</span>
            @if (in_array((string) $value, array_map('strval', $counted), true))
                <span class="chip-count" data-chip-count>0</span>
            @endif
        </button>
    @endforeach
</div>
