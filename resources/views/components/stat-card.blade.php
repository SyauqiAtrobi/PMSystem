@props(['label', 'value', 'note' => null, 'href' => null, 'icon' => null, 'count' => null, 'format' => 'int', 'trend' => null, 'tone' => 'brand'])

@php
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if ($href) href="{{ $href }}" @endif
    @if ($icon) data-tone="{{ $tone }}" data-spotlight @endif
    {{ $attributes->merge(['class' => 'stat-card' . ($href ? ' hover:border-brand' : '')]) }}>
    @if ($icon)
        <span class="stat-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span>
    @endif
    <span class="stat-label">{{ $label }}</span>
    <span class="stat-value" @if ($count !== null) data-count="{{ $count }}" data-count-format="{{ $format }}" @endif>{{ $value }}</span>
    @if ($trend)
        <span class="stat-trend" data-dir="{{ $trend['dir'] }}" @if (! empty($trend['invert'])) data-invert @endif>
            <i class="fa-solid {{ ['up' => 'fa-arrow-trend-up', 'down' => 'fa-arrow-trend-down', 'flat' => 'fa-minus'][$trend['dir']] }}" aria-hidden="true"></i>
            {{ $trend['text'] }}
        </span>
    @endif
    @if ($note)
        <span class="text-label text-muted">{{ $note }}</span>
    @endif
</{{ $tag }}>
