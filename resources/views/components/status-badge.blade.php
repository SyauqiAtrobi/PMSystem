@props(['tone' => 'neutral', 'label'])

<span {{ $attributes->merge(['class' => 'badge badge-'.$tone]) }}>{{ $label }}</span>
