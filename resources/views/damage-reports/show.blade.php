@extends('layouts.dashboard')

@section('title', $loss->code)
@php
    $page = 'damage-show';
    $heading = $loss->code;
    $rupiah = fn ($value) => 'Rp'.number_format((float) $value, 0, ',', '.');
    $number = fn ($value) => number_format((float) $value, 0, ',', '.');
    $lot = $loss->lot;
    $available = $lot?->available() ?? 0;
    $isShort = $lot !== null && $loss->qty > $available;
    $itemName = $loss->item_name ?? $lot?->name ?? '-';
    $verifyMessage = $lot
        ? 'Verifikasi kerusakan ini? Stok '.$lot->name.' turun '.$number($loss->qty).' '.$lot->unit.($canSeeAmounts ? ' dan kerugian '.$rupiah($loss->qty * (float) $lot->unit_cost).' dicatat.' : ' dan kerugian dicatat.')
        : null;
@endphp

@section('content')
    <div id="loss-detail" class="space-y-4">
        @if ($loss->project?->isLocked())
            <p class="order-alert" data-tone="warning" role="status"><i class="fa-solid fa-lock" aria-hidden="true"></i><span>Proyek {{ strtolower($loss->project->status->label()) }}, sehingga laporan ini terkunci.</span></p>
        @endif
        @if ($loss->void_reason)
            <p class="order-alert" data-tone="danger" role="status"><i class="fa-solid fa-ban" aria-hidden="true"></i><span>{{ $loss->voided_at ? 'Dibatalkan' : 'Ditolak' }}. Alasan: {{ $loss->void_reason }}</span></p>
        @endif

        <section class="card order-hero" aria-label="Ringkasan laporan">
            <div class="order-hero-top">
                <div class="min-w-0 space-y-1.5">
                    @if ($loss->voided_at)
                        <x-status-badge tone="neutral" label="Dibatalkan" />
                    @else
                        <x-status-badge :tone="$loss->status->badge()" :label="$loss->status->label()" />
                    @endif
                    <div class="order-title">
                        <a href="{{ route('damage-reports.index') }}" class="order-back" aria-label="Kembali ke daftar kerusakan"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                        <p class="order-company">{{ $itemName }}</p>
                    </div>
                    @if ($loss->project)
                        <a class="order-project" href="{{ route('projects.show', $loss->project) }}">
                            <i class="fa-solid fa-folder-open" aria-hidden="true"></i><span class="truncate">{{ $loss->project->code }} · {{ $loss->project->name }}</span>
                        </a>
                    @else
                        <p class="order-project"><i class="fa-solid fa-folder-open" aria-hidden="true"></i><span>Tanpa proyek</span></p>
                    @endif
                </div>
                <span class="badge badge-neutral shrink-0">{{ $loss->type->label() }}</span>
            </div>

            <div class="order-stats">
                <div class="order-stat">
                    <span class="order-stat-label"><i class="fa-solid fa-cubes" aria-hidden="true"></i> Qty rusak</span>
                    <span class="order-stat-value tabular-nums">{{ $loss->qty === null ? '-' : $number($loss->qty).' '.$lot?->unit }}</span>
                </div>
                <div class="order-stat">
                    <span class="order-stat-label"><i class="fa-regular fa-calendar" aria-hidden="true"></i> Tanggal kejadian</span>
                    <span class="order-stat-value">{{ $loss->incident_date->translatedFormat('d M Y') }}</span>
                </div>
                @if ($canSeeAmounts)
                    <div class="order-stat order-stat-wide">
                        <span class="order-stat-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Nilai kerugian</span>
                        <span class="order-stat-value tabular-nums text-xl">{{ $rupiah($loss->amount) }}</span>
                    </div>
                @endif
            </div>

            <dl class="info-list">
                <div><dt>Asal barang</dt><dd>{{ $lot ? 'Lot #'.$lot->id.' · '.($lot->project?->name ?? 'stok umum') : 'Di luar stok' }}</dd></div>
                <div><dt>Penyebab</dt><dd class="break-words">{{ $loss->cause ?: '-' }}</dd></div>
                <div><dt>Pelapor</dt><dd>{{ $loss->reporter?->name ?? '-' }}</dd></div>
                <div><dt>{{ $loss->status === \App\Enums\LossStatus::Ditolak ? 'Ditolak oleh' : 'Diverifikasi oleh' }}</dt><dd>{{ $loss->verifier?->name ?? '-' }}</dd></div>
                <div><dt>Keterangan</dt><dd class="break-words whitespace-pre-line">{{ $loss->description }}</dd></div>
            </dl>

            @if ($loss->isAutomatic())
                <p class="order-alert" data-tone="info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Dibuat otomatis. Koreksi lewat sumbernya.
                    @if ($loss->stockReturn && $canOpenReturn)<a class="code-chip" href="{{ route('returns.show', $loss->stockReturn) }}">{{ $loss->stockReturn->code }}</a>@endif</span></p>
            @endif

            @if ($canReview)
                @if ($lot)
                    <p id="loss-impact" class="order-alert" data-tone="{{ $isShort ? 'warning' : 'info' }}">
                        <i class="fa-solid {{ $isShort ? 'fa-triangle-exclamation' : 'fa-circle-info' }}" aria-hidden="true"></i>
                        <span>
                            @if ($isShort)
                                Stok tersedia hanya {{ $number($available) }} {{ $lot->unit }} karena sisanya dialokasikan ke pesanan. Lepas alokasi lebih dulu.
                            @else
                                Setelah diverifikasi, stok tersedia turun dari {{ $number($available) }} menjadi {{ $number($available - $loss->qty) }} {{ $lot->unit }}{{ $canSeeAmounts ? ' dan kerugian '.$rupiah($loss->qty * (float) $lot->unit_cost).' dicatat' : '' }}.
                            @endif
                        </span>
                    </p>
                @elseif ($canSeeAmounts)
                    <form id="loss-verify-form" method="POST" action="{{ route('losses.verify', $loss) }}" data-section-form class="space-y-3" novalidate>
                        @method('PATCH')
                        <x-money-input id="verify-amount" name="amount" label="Nominal kerugian" :required="true" :value="(float) $loss->amount > 0 ? (int) round((float) $loss->amount) : null" />
                        <p class="order-alert" data-tone="warning"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>Barang di luar stok. Isi hanya nilai yang belum tercatat sebagai HPP atau pengeluaran, agar kerugian tidak dihitung dua kali.</span></p>
                    </form>
                @else
                    <p class="text-muted">Verifikasi barang di luar stok membutuhkan izin melihat nominal.</p>
                @endif
            @endif

            @if ($canReview || $canVoid || $canEdit)
                <div class="order-actions">
                    <div class="order-actions-start">
                        @if ($canReview)
                            <button type="button" class="btn btn-outline-danger" data-confirm-url="{{ route('losses.reject', $loss) }}" data-accept="Tolak laporan" data-needs-reason
                                data-message="Tolak laporan ini? Stok dan kerugian tidak berubah."><i class="fa-solid fa-ban" aria-hidden="true"></i> Tolak</button>
                        @endif
                        @if ($canVoid)
                            <button type="button" class="btn btn-outline-danger" data-confirm-url="{{ route('losses.void', $loss) }}" data-accept="Batalkan kerugian" data-needs-reason
                                data-message="Batalkan kerugian ini? {{ $lot ? $number($loss->qty).' '.$lot->unit.' kembali ke stok dan nilainya' : 'Nilainya' }} tidak dihitung lagi pada laporan."><i class="fa-solid fa-ban" aria-hidden="true"></i> Batalkan kerugian</button>
                        @endif
                    </div>
                    <div class="order-actions-end">
                        @if ($canEdit)
                            <button type="button" class="btn btn-secondary" data-loss-edit><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</button>
                        @endif
                        @if ($canReview)
                            @if ($lot)
                                <button type="button" class="btn btn-primary" data-confirm-url="{{ route('losses.verify', $loss) }}" data-safe data-accept="Verifikasi"
                                    data-message="{{ $verifyMessage }}" aria-describedby="loss-impact" @disabled($isShort)><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Verifikasi</button>
                            @elseif ($canSeeAmounts)
                                <button type="submit" form="loss-verify-form" class="btn btn-primary"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> <span data-label>Verifikasi</span></button>
                            @endif
                        @endif
                    </div>
                </div>
            @endif
        </section>

        <section class="card" aria-label="Foto">
            <div class="card-header"><span><i class="fa-solid fa-camera text-brand" aria-hidden="true"></i> Foto</span></div>
            <div class="card-body space-y-4">
                <x-attachment-list :attachments="$loss->attachments" empty="Belum ada foto." />
                @if ($canAttach)
                    <form method="POST" action="{{ route('damage-reports.attachments.store', $loss) }}" data-attachment-form class="space-y-3 border-t border-line pt-4">
                        <x-file-dropzone label="File" accept="image/jpeg,image/png,image/webp,application/pdf" :max-mb="\App\Models\Setting::uploadLimitMb()" />
                        <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-upload" aria-hidden="true"></i> <span data-label>Unggah</span></button>
                    </form>
                @endif
            </div>
        </section>
    </div>

    @if ($canEdit)
        <x-modal id="loss-edit-modal" title="Ubah keterangan">
            <form id="loss-edit-form" method="POST" action="{{ route('losses.update', $loss) }}" class="space-y-3" data-dirty-guard novalidate>
                @method('PUT')
                <x-form-field id="edit-cause" name="cause" label="Penyebab" :value="$loss->cause" />
                <x-form-field id="edit-description" name="description" label="Keterangan" type="textarea" :value="$loss->description" :required="true" />
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan perubahan</span></button>
            </form>
        </x-modal>
    @endif
@endsection
