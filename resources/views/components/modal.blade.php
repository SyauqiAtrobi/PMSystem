@props(['id', 'title' => '', 'size' => 'md'])

<dialog id="{{ $id }}" class="modal" data-size="{{ $size }}" aria-labelledby="{{ $id }}-title">
    <div class="flex max-h-[calc(100vh-2rem-2px)] flex-col">
        <header class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
            <h2 id="{{ $id }}-title" class="text-base font-semibold">{{ $title }}</h2>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close aria-label="Tutup dialog">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </header>
        <div class="flex-1 overflow-y-auto px-4 py-3">
            {{ $slot }}
        </div>
        @isset($footer)
            <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-line bg-page px-4 py-3">
                {{ $footer }}
            </footer>
        @endisset
    </div>
</dialog>
