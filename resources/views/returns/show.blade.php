@extends('layouts.dashboard')

@section('title', $return->code)
@php
    $page = 'return-show';
    $heading = $return->code;
    $rupiah = fn ($value) => 'Rp'.number_format((float) $value, 0, ',', '.');
    $number = fn ($value) => number_format((float) $value, 0, ',', '.');
    $source = $isCustomer ? $return->orderItem : $return->expenseItem;
    $unit = $source->unit;
    $replaced = $return->replacedQty();
    $shortfall = $return->shortfall();
    $canCancel = $editable && $replaced === 0 && ! $return->refunds->contains(fn ($refund) => $refund->isRealized());
    $closeMessage = 'Tutup retur ini? Retur yang ditutup tidak dapat diubah lagi.';
    if ($shortfall > 0) {
        $closeMessage .= $canSeeAmounts
            ? ' Nilai '.$rupiah($shortfall).' yang belum dikembalikan atau diganti dicatat sebagai kerugian proyek.'
            : ' Nilai yang belum dikembalikan atau diganti dicatat sebagai kerugian proyek.';
    }
@endphp

@section('content')
    <div id="return-detail" class="space-y-4">
        @if ($return->project->isLocked())
            <p class="order-alert" data-tone="warning" role="status"><i class="fa-solid fa-lock" aria-hidden="true"></i><span>Proyek {{ strtolower($return->project->status->label()) }}, sehingga retur ini terkunci.</span></p>
        @endif

        <section class="card order-hero" aria-label="Ringkasan retur">
            <div class="order-hero-top">
                <div class="min-w-0 space-y-1.5">
                    <x-status-badge :tone="$return->status->badge()" :label="$return->status->label()" />
                    <div class="order-title">
                        <a href="{{ route('returns.index') }}" class="order-back" aria-label="Kembali ke daftar retur"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                        <p class="order-company">{{ $source->name }}</p>
                    </div>
                    <a class="order-project" href="{{ route('projects.show', $return->project) }}">
                        <i class="fa-solid fa-folder-open" aria-hidden="true"></i><span class="truncate">{{ $return->project->code }} · {{ $return->project->name }}</span>
                    </a>
                </div>
                <span class="badge badge-neutral shrink-0"><i class="fa-solid {{ $isCustomer ? 'fa-user' : 'fa-truck' }}" aria-hidden="true"></i> {{ $isCustomer ? 'Dari pelanggan' : 'Ke supplier' }}</span>
            </div>

            <div class="order-stats">
                <div class="order-stat">
                    <span class="order-stat-label"><i class="fa-solid fa-cubes" aria-hidden="true"></i> Qty</span>
                    <span class="order-stat-value tabular-nums">{{ $number($return->qty) }} {{ $unit }}</span>
                </div>
                <div class="order-stat">
                    <span class="order-stat-label"><i class="fa-regular fa-calendar" aria-hidden="true"></i> Tanggal</span>
                    <span class="order-stat-value">{{ $return->return_date->translatedFormat('d M Y') }}</span>
                </div>
                @if ($canSeeAmounts)
                    <div class="order-stat">
                        <span class="order-stat-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> {{ $isCustomer ? 'Pengurang pendapatan' : 'Nilai retur' }}</span>
                        <span class="order-stat-value tabular-nums">{{ $rupiah($isCustomer ? $return->credit_amount : $return->value()) }}</span>
                    </div>
                    <div class="order-stat">
                        <span class="order-stat-label"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Refund terealisasi</span>
                        <span class="order-stat-value tabular-nums">{{ $rupiah($return->refundedTotal()) }}</span>
                    </div>
                @endif
            </div>

            <dl class="info-list">
                <div><dt>{{ $isCustomer ? 'Pesanan' : 'Pengeluaran' }}</dt>
                    <dd>
                        @if ($isCustomer && $canOpenOrder)
                            <a class="code-chip" href="{{ route('orders.show', $source->order) }}">{{ $source->order->code }}</a>
                        @elseif (! $isCustomer && $canOpenExpense)
                            <a class="code-chip" href="{{ route('expenses.show', $source->expense) }}">{{ $source->expense->code }}</a>
                        @else
                            <span class="code-chip">{{ $isCustomer ? $source->order->code : $source->expense->code }}</span>
                        @endif
                    </dd>
                </div>
                <div><dt>Penyelesaian</dt><dd>{{ $return->resolution->label() }}</dd></div>
                <div><dt>{{ $isCustomer ? 'Kondisi' : 'Asal barang' }}</dt><dd>{{ $isCustomer ? $return->condition->label() : ($return->is_undelivered ? 'Tidak jadi dikirim' : 'Dikembalikan dari stok') }}</dd></div>
                <div><dt>Alasan</dt><dd class="break-words whitespace-pre-line">{{ $return->reason }}</dd></div>
            </dl>

            @if ($editable)
                @if ($barrier)
                    <p id="return-barrier" class="order-alert" data-tone="warning"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>{{ $barrier }}</span></p>
                @endif
                <div class="order-actions">
                    <div class="order-actions-start">
                        @if ($canCancel)
                            <button type="button" class="btn btn-outline-danger" data-confirm-url="{{ route('returns.cancel', $return) }}" data-accept="Batalkan retur" data-needs-reason
                                data-message="Batalkan retur ini? Dampak stok dibalik lewat mutasi baru dan refund yang masih diproses ikut dibatalkan."><i class="fa-solid fa-ban" aria-hidden="true"></i> Batalkan retur</button>
                        @endif
                    </div>
                    <div class="order-actions-end">
                        <button type="button" class="btn btn-secondary" data-return-edit><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</button>
                        <button type="button" class="btn btn-primary" data-confirm-url="{{ route('returns.close', $return) }}" data-accept="Tutup retur"
                            data-message="{{ $closeMessage }}" @if ($shortfall <= 0) data-safe @endif
                            @if ($barrier) disabled aria-describedby="return-barrier" @endif><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Tutup retur</button>
                    </div>
                </div>
            @endif
        </section>

        @if ($return->resolution === \App\Enums\ReturnResolution::Penggantian && ! $return->is_undelivered)
            <section class="card" aria-label="Barang pengganti">
                <div class="card-header">
                    <span><i class="fa-solid fa-repeat text-brand" aria-hidden="true"></i> Barang pengganti</span>
                    <span class="text-label font-normal text-muted tabular-nums">{{ $number($replaced) }}/{{ $number($return->qty) }} {{ $unit }}</span>
                </div>
                <div class="card-body space-y-4">
                    <ul class="divide-y divide-line">
                        @foreach ($isCustomer ? $return->replacementAllocations : $return->replacementReceipts as $row)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span class="min-w-0 break-words">
                                    @if ($isCustomer)
                                        {{ $number($row->qty) }} {{ $row->lot->unit }} · {{ $row->lot->name }} · lot #{{ $row->lot->id }}
                                        @if ($row->status !== \App\Enums\AllocationStatus::Issued)<span class="block text-label text-muted">Dibatalkan</span>@endif
                                    @else
                                        <span @class(['line-through opacity-60' => $row->voided_at !== null])>{{ $number($row->qty) }} {{ $unit }} · {{ $row->received_date->translatedFormat('d M Y') }}</span>
                                        <span class="block text-label text-muted">{{ collect([$row->receivedBy?->name, $row->notes, $row->voided_at ? 'Dibatalkan: '.$row->void_reason : null])->filter()->join(' · ') }}</span>
                                    @endif
                                </span>
                                @if ($canUndoReplacement && ($isCustomer ? $row->status === \App\Enums\AllocationStatus::Issued : $row->voided_at === null))
                                    <button type="button" class="btn btn-ghost btn-sm text-danger" aria-label="Batalkan pengganti {{ $row->qty }} {{ $unit }}" data-accept="Batalkan pengganti"
                                        @if ($isCustomer)
                                            data-confirm-url="{{ route('stock-allocations.destroy', $row) }}" data-method="DELETE"
                                            data-message="Batalkan barang pengganti ini? Barang kembali ke stok lewat mutasi pembalik."
                                        @else
                                            data-confirm-url="{{ route('goods-receipts.void', $row) }}" data-needs-reason
                                            data-message="Batalkan penerimaan pengganti ini? Stok berkurang lewat mutasi pembalik."
                                        @endif>Batalkan</button>
                                @endif
                            </li>
                        @endforeach
                        @if ($replaced === 0)
                            <li class="py-2 text-muted">Belum ada barang pengganti yang berlaku.</li>
                        @endif
                    </ul>
                    @if ($canReplace)
                        <form method="POST" data-section-form class="space-y-3 border-t border-line pt-4" novalidate
                            action="{{ $isCustomer ? route('stock-allocations.store') : route('goods-receipts.store') }}">
                            <input type="hidden" name="return_id" value="{{ $return->id }}">
                            <div class="grid gap-3 sm:grid-cols-2">
                                @if ($isCustomer)
                                    <x-form-field class="space-y-1 sm:col-span-2" id="replacement-lot" name="stock_lot_id" label="Ambil dari" type="select" :required="true"
                                        :options="$lots->isEmpty() ? ['' => 'Tidak ada stok tersedia'] : $lots->mapWithKeys(fn ($lot) => [$lot->id => $lot->name.' · lot #'.$lot->id.' · tersedia '.$lot->available().' '.$lot->unit.($lot->project_id ? ' · stok proyek' : ' · stok umum')])->all()" />
                                @else
                                    <input type="hidden" name="expense_item_id" value="{{ $return->expense_item_id }}">
                                    <x-form-field id="replacement-date" name="received_date" label="Tanggal diterima" type="date" :value="today()->toDateString()" :required="true" />
                                @endif
                                <div class="space-y-1">
                                    <label for="replacement-qty" class="label">Qty pengganti <span class="text-danger" aria-hidden="true">*</span></label>
                                    <input id="replacement-qty" name="qty" type="number" inputmode="numeric" min="1" max="{{ $replacementLeft }}" value="{{ $replacementLeft }}" class="input text-right" required>
                                </div>
                                @unless ($isCustomer)
                                    <x-form-field class="space-y-1 sm:col-span-2" id="replacement-notes" name="notes" label="Catatan" type="textarea" />
                                @endunless
                            </div>
                            <p class="text-label text-muted">{{ $isCustomer ? 'Barang langsung keluar dari stok dan menambah HPP pesanan.' : 'Barang menambah stok dengan harga lot asal, tanpa pengeluaran baru.' }}</p>
                            <button type="submit" class="btn btn-primary w-full sm:w-auto"><span data-label>{{ $isCustomer ? 'Keluarkan pengganti' : 'Terima pengganti' }}</span></button>
                        </form>
                    @endif
                </div>
            </section>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card" aria-label="Refund">
                <div class="card-header"><span><i class="fa-solid fa-hand-holding-dollar text-brand" aria-hidden="true"></i> Refund</span></div>
                <div class="card-body space-y-4">
                    <ul class="divide-y divide-line">
                        @forelse ($return->refunds as $refund)
                            <li class="space-y-2 py-2">
                                <span class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-medium">{{ $refund->code }} <span class="font-normal text-muted">· {{ $refund->direction->label() }}</span></span>
                                    <x-status-badge :tone="$refund->status->badge()" :label="$refund->status->label()" />
                                </span>
                                <span class="flex flex-wrap justify-between gap-2 text-muted">
                                    @if ($canSeeAmounts)<span class="tabular-nums text-ink">{{ $rupiah($refund->amount) }}</span>@endif
                                    @if ($refund->realized_date)<span>{{ $refund->realized_date->translatedFormat('d M Y') }}</span>@endif
                                </span>
                                @foreach ($refund->attachments as $attachment)
                                    @can('view', $attachment)
                                        <a class="link-action block" href="{{ route('attachments.show', $attachment) }}" target="_blank" rel="noopener">Lihat bukti {{ $attachment->original_name }}</a>
                                    @endcan
                                @endforeach
                                @if ($canRefunds && ! $return->project->isLocked() && $refund->status === \App\Enums\RefundStatus::Diproses)
                                    <span class="flex flex-wrap gap-1">
                                        <a class="btn btn-secondary btn-sm" href="{{ route('refunds.show', $refund) }}?edit=1"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah</a>
                                        <button type="button" class="btn btn-primary btn-sm" data-refund-realize="{{ $refund->id }}" data-direction="{{ $refund->direction->value }}"
                                            data-label="{{ $refund->code }}{{ $canSeeAmounts ? ' · '.$rupiah($refund->amount) : '' }}">Realisasikan</button>
                                        <button type="button" class="btn btn-ghost btn-sm text-danger" data-confirm-url="{{ route('refunds.cancel', $refund) }}" data-accept="Batalkan refund"
                                            data-message="Batalkan refund {{ $refund->code }}? Kas tidak berubah." aria-label="Batalkan {{ $refund->code }}">Batalkan</button>
                                    </span>
                                @endif
                            </li>
                        @empty
                            <li class="text-muted">Belum ada refund.</li>
                        @endforelse
                    </ul>
                    @if ($editable && $canRefunds && $canSeeAmounts && $refundLeft > 0)
                        <form method="POST" action="{{ route('refunds.store') }}" data-section-form class="space-y-3 border-t border-line pt-4" novalidate>
                            <input type="hidden" name="project_id" value="{{ $return->project_id }}">
                            <input type="hidden" name="return_id" value="{{ $return->id }}">
                            <input type="hidden" name="kind" value="retur">
                            <x-money-input id="refund-amount" name="amount" label="Tambah refund" :value="(int) round($refundLeft)" :required="true" :help="'Sisa yang dapat direfund '.$rupiah($refundLeft).'. Boleh bertahap.'" />
                            <x-form-field id="refund-notes" name="notes" label="Catatan" type="textarea" />
                            <button type="submit" class="btn btn-secondary"><span data-label>Tambah refund</span></button>
                        </form>
                    @endif
                </div>
            </section>

            <section class="card" aria-label="Dokumentasi">
                <div class="card-header"><span><i class="fa-solid fa-paperclip text-brand" aria-hidden="true"></i> Dokumentasi</span></div>
                <div class="card-body space-y-4">
                    <x-attachment-list :attachments="$return->attachments" empty="Belum ada dokumentasi." />
                    @if ($editable)
                        <form method="POST" action="{{ route('returns.attachments.store', $return) }}" data-attachment-form class="space-y-3 border-t border-line pt-4">
                            <x-file-dropzone label="File" :max-mb="\App\Models\Setting::uploadLimitMb()" />
                            <button type="submit" class="btn btn-secondary"><span data-label>Unggah</span></button>
                        </form>
                    @endif
                </div>
            </section>
        </div>
    </div>

    @if ($editable)
        <x-modal id="return-edit-modal" title="Ubah retur">
            <form id="return-edit-form" method="POST" action="{{ route('returns.update', $return) }}" class="space-y-3" data-dirty-guard novalidate>
                @method('PATCH')
                <x-form-field id="return-edit-date" name="return_date" label="Tanggal retur" type="date" :value="$return->return_date->toDateString()" :required="true" />
                <x-form-field id="return-edit-reason" name="reason" label="Alasan" type="textarea" :value="$return->reason" :required="true" />
                <p class="order-alert" data-tone="info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Barang, qty, kondisi, dan penyelesaian tidak dapat diubah karena memengaruhi stok. Batalkan retur lalu catat ulang bila perlu.</span></p>
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan perubahan</span></button>
            </form>
        </x-modal>
    @endif

    <x-return-modals :can-refunds="$canRefunds" :can-see-amounts="$canSeeAmounts" />
@endsection
