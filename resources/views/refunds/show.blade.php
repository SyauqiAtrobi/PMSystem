@extends('layouts.dashboard')

@section('title', $refund->code)
@php
    $page = 'refund-show';
    $heading = $refund->code;
    $rupiah = fn ($value) => 'Rp'.number_format((float) $value, 0, ',', '.');
    $isIn = $refund->direction === \App\Enums\RefundDirection::Masuk;
@endphp

@section('content')
    <div id="refund-detail" class="space-y-4">
        @if ($refund->project->isLocked())
            <p class="order-alert" data-tone="warning" role="status"><i class="fa-solid fa-lock" aria-hidden="true"></i><span>Proyek {{ strtolower($refund->project->status->label()) }}, sehingga refund ini terkunci.</span></p>
        @endif

        <section class="card order-hero" aria-label="Ringkasan refund">
            <div class="order-hero-top">
                <div class="min-w-0 space-y-1.5">
                    <x-status-badge :tone="$refund->status->badge()" :label="$refund->status->label()" />
                    <div class="order-title">
                        <a href="{{ route('returns.index', ['tab' => 'refunds']) }}" class="order-back" aria-label="Kembali ke daftar refund"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                        <p class="order-company">{{ $refund->code }}</p>
                    </div>
                    <a class="order-project" href="{{ route('projects.show', $refund->project) }}">
                        <i class="fa-solid fa-folder-open" aria-hidden="true"></i><span class="truncate">{{ $refund->project->code }} · {{ $refund->project->name }}</span>
                    </a>
                </div>
                <span class="refund-dir shrink-0" data-dir="{{ $refund->direction->value }}"><i class="fa-solid {{ $isIn ? 'fa-arrow-down' : 'fa-arrow-up' }}" aria-hidden="true"></i> {{ $refund->direction->label() }}</span>
            </div>

            <div class="order-stats">
                @if ($canSeeAmounts)
                    <div class="order-stat order-stat-wide">
                        <span class="order-stat-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Nominal</span>
                        <span class="order-stat-value tabular-nums text-xl" data-refund-amount>{{ $rupiah($refund->amount) }}</span>
                    </div>
                @endif
                <div class="order-stat">
                    <span class="order-stat-label"><i class="fa-solid fa-tag" aria-hidden="true"></i> Jenis</span>
                    <span class="order-stat-value">{{ $refund->kind->label() }}</span>
                </div>
                <div class="order-stat">
                    <span class="order-stat-label"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i> Realisasi</span>
                    <span class="order-stat-value">{{ $refund->realized_date?->translatedFormat('d M Y') ?? 'Belum' }}</span>
                </div>
            </div>

            <dl class="info-list">
                @if ($refund->stockReturn)
                    <div><dt>Retur</dt>
                        <dd>
                            @if ($canOpenReturn)
                                <a class="code-chip" href="{{ route('returns.show', $refund->stockReturn) }}">{{ $refund->stockReturn->code }}</a>
                            @else
                                <span class="code-chip">{{ $refund->stockReturn->code }}</span>
                            @endif
                        </dd>
                    </div>
                @endif
                <div><dt>Catatan</dt><dd class="break-words whitespace-pre-line" data-refund-notes>{{ $refund->notes ?: '-' }}</dd></div>
                <div><dt>Dicatat oleh</dt><dd>{{ $refund->creator?->name ?? '-' }} · {{ $refund->created_at->translatedFormat('d M Y') }}</dd></div>
            </dl>

            @if ($actionable)
                <div class="order-actions">
                    <div class="order-actions-start">
                        <button type="button" class="btn btn-outline-danger" data-confirm-url="{{ route('refunds.cancel', $refund) }}" data-accept="Batalkan refund"
                            data-message="Batalkan refund {{ $refund->code }}? Kas tidak berubah."><i class="fa-solid fa-ban" aria-hidden="true"></i> Batalkan</button>
                    </div>
                    <div class="order-actions-end">
                        <button type="button" class="btn btn-secondary" data-refund-edit><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</button>
                        <button type="button" class="btn btn-primary" data-refund-realize="{{ $refund->id }}" data-direction="{{ $refund->direction->value }}"
                            data-label="{{ $refund->code }}{{ $canSeeAmounts ? ' · '.$rupiah($refund->amount) : '' }}"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Realisasikan</button>
                    </div>
                </div>
            @endif
        </section>

        <section class="card" aria-label="Bukti">
            <div class="card-header"><span><i class="fa-solid fa-paperclip text-brand" aria-hidden="true"></i> Bukti transfer</span></div>
            <div class="card-body">
                <x-attachment-list :attachments="$refund->attachments" empty="Belum ada bukti. Bukti diunggah saat refund direalisasikan." />
            </div>
        </section>
    </div>

    @if ($actionable)
        <x-modal id="refund-edit-modal" title="Ubah refund">
            <form id="refund-edit-form" method="POST" action="{{ route('refunds.update', $refund) }}" class="space-y-3" data-dirty-guard novalidate>
                @method('PATCH')
                @if ($canSeeAmounts)
                    <x-money-input id="refund-edit-amount" name="amount" label="Nominal" :value="(int) round((float) $refund->amount)" :required="true"
                        :help="$refund->stockReturn ? 'Total refund tidak boleh melebihi nilai retur.' : null" />
                @endif
                <x-form-field id="refund-edit-notes" name="notes" label="Catatan" type="textarea" :value="$refund->notes" />
                @if ($refund->kind === \App\Enums\RefundKind::Kompensasi)
                    <p class="order-alert" data-tone="info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Kerugian kompensasi dari refund ini ikut disesuaikan.</span></p>
                @endif
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan perubahan</span></button>
            </form>
        </x-modal>
    @endif

    <x-return-modals :can-refunds="true" :can-see-amounts="$canSeeAmounts" />
@endsection
