@props(['attachments', 'empty' => 'Belum ada dokumen.'])

<ul class="space-y-2">
    @forelse ($attachments as $attachment)
        <li class="flex items-center gap-3">
            @if (str_starts_with($attachment->mime, 'image/'))
                <img src="{{ route('attachments.show', $attachment) }}" alt="" loading="lazy" class="size-12 rounded border border-line object-cover">
            @else
                <span class="grid size-12 place-items-center rounded border border-line text-muted"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i></span>
            @endif
            <span class="min-w-0 flex-1">
                <a href="{{ route('attachments.show', $attachment) }}" target="_blank" rel="noopener" class="link-action max-w-full"><span class="truncate">{{ $attachment->original_name }}</span></a>
                <span class="block text-label text-muted">{{ $attachment->categoryLabel() }} · {{ $attachment->uploader?->name }}</span>
            </span>
            <a href="{{ route('attachments.download', $attachment) }}" class="btn btn-ghost btn-sm" aria-label="Unduh {{ $attachment->original_name }}"><i class="fa-solid fa-download" aria-hidden="true"></i></a>
            @can('delete', $attachment)
                <button type="button" class="btn btn-ghost btn-sm text-danger" data-attachment-delete="{{ $attachment->id }}" aria-label="Hapus {{ $attachment->original_name }}"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
            @endcan
        </li>
    @empty
        <li class="text-muted">{{ $empty }}</li>
    @endforelse
</ul>
