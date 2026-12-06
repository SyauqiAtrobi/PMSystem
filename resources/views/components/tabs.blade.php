@props(['tabs' => [], 'current' => null, 'param' => 'tab'])

<div class="tabs" role="tablist" aria-label="Bagian halaman" data-tabs data-param="{{ $param }}">
    @foreach ($tabs as $key => $label)
        @php
            $isActive = ($current ?? array_key_first($tabs)) === $key;
            $url = request()->fullUrlWithQuery([$param => $key]);
        @endphp
        <a href="{{ $url }}" role="tab" class="tab-link" data-tab="{{ $key }}"
            aria-selected="{{ $isActive ? 'true' : 'false' }}" tabindex="{{ $isActive ? '0' : '-1' }}">
            {{ $label }}
        </a>
    @endforeach
</div>
