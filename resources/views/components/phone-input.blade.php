@props([
    'name' => 'phone',
    'label' => 'Telepon',
    'value' => null,
    'required' => false,
    'help' => null,
])

@php
    $id = $attributes->get('id') ?? 'phone-'.$name;
    // Kode panggil => [nama negara, kode ISO untuk bendera].
    $countries = [
        '62' => ['Indonesia', 'id'], '60' => ['Malaysia', 'my'], '65' => ['Singapura', 'sg'], '66' => ['Thailand', 'th'],
        '63' => ['Filipina', 'ph'], '84' => ['Vietnam', 'vn'], '61' => ['Australia', 'au'], '81' => ['Jepang', 'jp'],
        '82' => ['Korea Selatan', 'kr'], '86' => ['Tiongkok', 'cn'], '91' => ['India', 'in'], '971' => ['Uni Emirat Arab', 'ae'],
        '966' => ['Arab Saudi', 'sa'], '44' => ['Inggris', 'gb'], '1' => ['AS/Kanada', 'us'],
    ];
    $current = (string) old($name, $value);
    $dialCode = '';

    if (str_starts_with($current, '+')) {
        foreach (array_keys($countries) as $code) {
            if (str_starts_with(substr($current, 1), (string) $code) && strlen((string) $code) > strlen($dialCode)) {
                $dialCode = (string) $code;
            }
        }
    }

    $dialCode = $dialCode === '' ? '62' : $dialCode;

    $local = str_starts_with($current, '+'.$dialCode) ? substr($current, strlen($dialCode) + 1) : $current;
@endphp

<div class="space-y-1" data-phone-field>
    <label for="{{ $id }}" class="label">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>
    <div class="phone-row" data-phone-row>
        {{-- Pemilih negara: tombol hanya bendera dan kode; daftarnya bisa dicari. --}}
        <div class="phone-country" data-searchable data-wide data-title="Kode negara" data-placeholder="+{{ $dialCode }}">
            <select class="sr-only" tabindex="-1" aria-hidden="true" data-phone-country data-searchable-source data-form-control>
                @foreach ($countries as $code => [$country, $iso])
                    <option value="{{ $code }}" data-iso="{{ $iso }}" data-short="+{{ $code }}" @selected((string) $code === $dialCode)>{{ $country }} · +{{ $code }}</option>
                @endforeach
            </select>
            <button type="button" class="input select-trigger" data-ss-trigger aria-haspopup="listbox" aria-expanded="false" aria-label="Kode negara">
                <img class="flag" alt="" width="20" height="14" data-ss-flag hidden>
                <span class="truncate" data-ss-text></span>
                <i class="fa-solid fa-chevron-down text-label" aria-hidden="true"></i>
            </button>
        </div>
        <input id="{{ $id }}" type="tel" inputmode="tel" autocomplete="tel-national" class="input min-w-0 flex-1"
            data-phone-input value="{{ $local }}" data-value="{{ $local }}"
            @if ($required) required @endif
            @if ($help) aria-describedby="{{ $id }}-help" @endif>
        <input type="hidden" name="{{ $name }}" data-phone-value value="{{ $current }}">
    </div>
    @if ($help)
        <p id="{{ $id }}-help" class="text-label text-muted">{{ $help }}</p>
    @endif
</div>
