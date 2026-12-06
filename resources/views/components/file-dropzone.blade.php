@props([
    'name' => 'file',
    'label' => 'Lampiran',
    'accept' => '.jpg,.jpeg,.png,.webp,.pdf',
    'maxMb' => 5,
    'multiple' => false,
    'camera' => true,
])

@php
    $acceptsImages = $accept === '' || str_contains($accept, 'image/') || preg_match('/\.(jpe?g|png|webp)/', $accept) === 1;
@endphp

<div class="space-y-2" data-dropzone data-max-mb="{{ $maxMb }}" data-accept="{{ $accept }}">
    <span class="label">{{ $label }}</span>
    <label class="dropzone" tabindex="0" data-dropzone-label>
        <i class="fa-solid fa-cloud-arrow-up text-lg text-muted" aria-hidden="true"></i>
        <span class="font-medium">Tarik file ke sini atau pilih file</span>
        <span class="text-label text-muted">JPG, PNG, WebP, atau PDF. Maksimal {{ $maxMb }} MB.</span>
        <input type="file" name="{{ $name }}{{ $multiple ? '[]' : '' }}" class="sr-only" data-dropzone-input
            @if ($accept) accept="{{ $accept }}" @endif
            @if ($multiple) multiple @endif>
    </label>
    @if ($acceptsImages && $camera)
        <label class="btn btn-secondary btn-sm md:hidden">
            <i class="fa-solid fa-camera" aria-hidden="true"></i> Ambil foto
            <input type="file" accept="image/*" capture="environment" class="sr-only" data-dropzone-camera>
        </label>
    @endif
    <ul class="space-y-1 text-label" data-dropzone-list></ul>
    <div class="space-y-1" data-dropzone-progress hidden>
        <progress class="h-1.5 w-full" max="100" value="0" aria-label="Progres unggah"></progress>
        <p class="text-label text-muted" role="status" data-dropzone-progress-text>Mengunggah 0%</p>
    </div>
</div>
