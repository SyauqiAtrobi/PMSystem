@extends('layouts.dashboard')

@section('title', $order ? $order->code : 'Pesanan Baru')
@php
    $page = 'order-show';
    $heading = $order ? $order->code : 'Pesanan Baru';
    // Halaman detail memuat konteksnya sendiri di dalam kartu; header cukup kode pesanan.
    $subheading = $order ? null : 'Untuk proyek '.$project->name;
    $rupiah = fn ($value) => 'Rp'.number_format((float) $value, 0, ',', '.');
    $fmtQty = fn ($value) => \App\Support\Qty::format($value);
    $paymentPresets = ['DP 50%', 'TOP 7', 'TOP 30', 'Full Amount'];
    $currentPayment = $order?->payment_terms ?? '';
    $isCustomPayment = $currentPayment !== '' && ! in_array($currentPayment, $paymentPresets, true);
@endphp

@section('content')
    <div id="order-detail" class="space-y-4">
        @if ($order)
        @php
            $pipeline = \App\Enums\OrderStatus::pipeline();
            $isReturn = $order->status === \App\Enums\OrderStatus::Retur;
            $position = $isReturn ? count($pipeline) : array_search($order->status, $pipeline, true);
            $next = $order->status->next();
            $previous = $order->status->previous();
            $checked = $order->items->filter->isChecked()->count();
            $itemCount = $order->items->count();
            $percent = $itemCount > 0 ? (int) round($checked / $itemCount * 100) : 0;
            $goodsTotal = $order->goodsTotal();
            $shippingCost = (float) ($order->shipping_cost ?? 0);
            $subtotal = $order->subtotalAmount();
            $taxAmount = $order->computedTaxAmount();
            $total = $order->total();
            $stockUnits = $fmtQty($order->items->flatMap->allocations->sum('qty'));
            $canFinish = $canComplete && $next === \App\Enums\OrderStatus::Selesai;
            $canManageDeliveries = ($canEdit || $canProgress) && ! $order->isCancelled() && ! $project->isLocked();
        @endphp

            @if ($order->isCancelled())
                <p class="order-alert" data-tone="danger" role="status"><i class="fa-solid fa-ban" aria-hidden="true"></i><span>Pesanan dibatalkan. Alasan: {{ $order->cancel_reason }}</span></p>
            @endif
            @if ($project->isLocked())
                <p class="order-alert" data-tone="warning" role="status"><i class="fa-solid fa-lock" aria-hidden="true"></i><span>Proyek {{ strtolower($project->status->label()) }}, sehingga pesanan ini terkunci.</span></p>
            @endif

            <section class="card order-hero" aria-label="Ringkasan pesanan">
                <div class="order-hero-top">
                    <div class="min-w-0 space-y-1.5">
                        <span class="flex flex-wrap items-center gap-1.5">
                            <x-status-badge :tone="$order->status->badge()" :label="$order->status->label()" />
                            @if ($order->invoice_sent_at)<x-status-badge tone="success" label="Invoice terkirim" />@endif
                            @if ($order->physical_invoice_required)
                                <x-status-badge :tone="$order->physical_invoice_sent ? 'success' : 'warning'" :label="$order->physical_invoice_sent ? 'Invoice fisik terkirim' : 'Perlu kirim invoice fisik'" />
                            @endif
                            @if ($order->issue_bupot)<x-status-badge tone="info" label="Terbit Bupot" />@endif
                            @if ($order->is_self_pickup)<x-status-badge tone="info" label="Ambil sendiri" />@endif
                        </span>
                        <div class="order-title">
                            <a href="{{ route('orders.index') }}" class="order-back" aria-label="Kembali ke daftar pesanan"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                            <p class="order-company">{{ $order->company_name }}</p>
                        </div>
                        <a class="order-project" href="{{ route('projects.show', $project) }}">
                            <i class="fa-solid fa-folder-open" aria-hidden="true"></i><span class="truncate">{{ $project->code }} · {{ $project->name }}</span>
                        </a>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                        <a href="{{ route('orders.print.spk', $order) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                            <i class="fa-solid fa-print" aria-hidden="true"></i> Cetak SPK
                        </a>
                        <a href="{{ route('orders.print.label', $order) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                            <i class="fa-solid fa-tag" aria-hidden="true"></i> Cetak Label
                        </a>
                        @if ($canEdit)
                            <button type="button" class="btn btn-secondary btn-sm" data-order-edit>
                                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah
                            </button>
                        @endif
                    </div>
                </div>

                <div class="order-stats">
                    <div class="order-stat order-stat-wide">
                        <span class="order-stat-label"><i class="fa-solid fa-list-check" aria-hidden="true"></i> Checklist</span>
                        <span class="order-stat-value" aria-live="polite"><span data-checked-count>{{ $checked }}</span>/{{ $itemCount }} item</span>
                        <span class="progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}"
                            data-done="{{ $percent >= 100 }}" style="--v: {{ $percent }}%"><span></span></span>
                    </div>
                    @if ($canSeeAmounts)
                        <div class="order-stat">
                            <span class="order-stat-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Total</span>
                            <span class="order-stat-value tabular-nums">{{ $rupiah($total) }}</span>
                        </div>
                    @endif
                    <div class="order-stat">
                        <span class="order-stat-label"><i class="fa-regular fa-calendar" aria-hidden="true"></i> Dibuat</span>
                        <span class="order-stat-value">{{ $order->created_at->translatedFormat('d M Y') }}</span>
                    </div>
                </div>

                <ol class="step-track" aria-label="Tahap pesanan">
                    @foreach ($pipeline as $index => $step)
                        @php $state = $index < $position || ($order->isCompleted() && ! $isReturn) ? 'done' : ($index === $position ? 'current' : 'todo'); @endphp
                        <li data-state="{{ $state }}" @if ($index === $position) aria-current="step" @endif>
                            <span class="step-dot" aria-hidden="true">@if ($state === 'done')<i class="fa-solid fa-check"></i>@else{{ $index + 1 }}@endif</span>
                            <span class="step-name">{{ $step->label() }}</span>
                        </li>
                    @endforeach
                </ol>

                @if ($isReturn)
                    <p class="order-alert" data-tone="danger"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i><span>Pesanan selesai dan memiliki retur pelanggan yang masih diproses.</span></p>
                @endif
                @if ($order->isCompleted())
                    <p class="text-label text-muted"><i class="fa-solid fa-circle-check text-success" aria-hidden="true"></i> Diselesaikan {{ $order->completed_at->translatedFormat('d M Y H:i') }}.</p>
                @endif
                @if ($barriers !== [] && $canComplete)
                    <div id="order-barriers" class="order-alert block" data-tone="warning">
                        <p class="font-semibold"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Belum dapat diselesaikan ({{ count($barriers) }})</p>
                        <ul class="mt-1 max-h-60 overflow-y-auto">
                            @foreach ($barriers as $barrier)
                                <li><a class="link-action inline-flex min-h-11 items-center md:min-h-8" href="#item-{{ $barrier['item_id'] }}">{{ $barrier['message'] }}</a></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($canProgress || $canFinish || $canCancel || $canReopen || $canReturn)
                    <div class="order-actions">
                        <div class="order-actions-start">
                            @if ($canCancel)
                                <button type="button" class="btn btn-outline-danger" data-order-action="cancel" data-accept="Batalkan pesanan" data-needs-reason
                                    data-message="Batalkan pesanan ini? {{ $stockUnits }} unit yang dialokasikan dilepas dan kembali tersedia di stok. Pembatalan tidak dapat diurungkan."><i class="fa-solid fa-ban" aria-hidden="true"></i> Batalkan pesanan</button>
                            @endif
                        </div>
                        <div class="order-actions-end">
                            @if ($canReturn)
                                <a class="btn btn-secondary" href="{{ route('returns.index', ['project_id' => $project->id, 'create' => 'pelanggan']) }}"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Catat retur pelanggan</a>
                            @endif
                            @if ($canReopen && ! $hasActiveReturn)
                                <button type="button" class="btn btn-secondary" data-order-action="reopen" data-accept="Buka kembali" data-needs-reason
                                    data-message="Buka kembali pesanan ini? {{ $stockUnits }} unit yang sudah keluar kembali ke stok dan tetap dialokasikan ke pesanan ini. Pendapatan dan HPP dibatalkan sampai diselesaikan lagi."><i class="fa-solid fa-lock-open" aria-hidden="true"></i> Buka kembali</button>
                            @endif
                            @if ($canProgress && $previous)
                                <button type="button" class="btn btn-secondary" data-order-status="{{ $previous->value }}"
                                    data-reason="Mundurkan status ke {{ $previous->label() }}?"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Mundur ke {{ $previous->label() }}</button>
                            @endif
                            @if ($canFinish)
                                <button type="button" class="btn btn-primary" data-order-action="complete" data-accept="Selesaikan pesanan"
                                    data-message="Selesaikan pesanan ini? {{ $stockUnits }} unit yang dialokasikan keluar dari stok, dan pendapatan diakui hari ini. Pesanan lalu terkunci."
                                    @if ($barriers !== []) disabled aria-describedby="order-barriers" @endif><i class="fa-solid fa-flag-checkered" aria-hidden="true"></i> Selesaikan pesanan</button>
                            @endif
                            @if ($canProgress && $next && $next !== \App\Enums\OrderStatus::Selesai)
                                <button type="button" class="btn btn-primary" data-order-status="{{ $next->value }}">
                                    <span data-label>Lanjut ke {{ $next->label() }}</span> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                </button>
                            @endif
                        </div>
                    </div>
                @endif
                @if ($canReopen && $hasActiveReturn)
                    <p class="text-label text-muted">Pesanan tidak dapat dibuka kembali karena memiliki retur pelanggan.</p>
                @endif
            </section>

            <div class="order-layout">
                <section class="card order-main" aria-label="Item pesanan">
                    <div class="card-header">
                        <span><i class="fa-solid fa-box-open text-brand" aria-hidden="true"></i> Item pesanan</span>
                        <span class="text-label font-normal text-muted">{{ $itemCount }} item</span>
                    </div>
                    <ul class="item-list">
                        @foreach ($order->items as $item)
                            @php
                                $allocated = $item->allocations->sum('qty');
                                $short = max(0, $item->qty - $allocated);
                            @endphp
                            <li id="item-{{ $item->id }}" class="item-card scroll-mt-20" data-checked="{{ $item->isChecked() ? 'true' : 'false' }}">
                                <label class="item-check">
                                    <input type="checkbox" data-item-check="{{ $item->id }}" aria-label="Centang {{ $item->name }}"
                                        @checked($item->isChecked()) @disabled(! $canProgress)>
                                </label>
                                <div class="item-body">
                                    <div class="item-head">
                                        <div class="min-w-0">
                                            <p class="item-name">{{ $item->name }}</p>
                                            <p class="item-meta">
                                                <span class="tabular-nums">{{ $fmtQty($item->qty) }} {{ $item->unit }}</span>
                                                @if ($canSeeAmounts && (float) $item->unit_price > 0)× <span class="tabular-nums">{{ $rupiah($item->unit_price) }}</span>@endif
                                            </p>
                                        </div>
                                        @if ($canSeeAmounts && (float) $item->unit_price > 0)
                                            <p class="item-subtotal tabular-nums">{{ $rupiah($item->subtotal()) }}</p>
                                        @endif
                                    </div>

                                    @if ($item->notes)
                                        <p class="item-note"><i class="fa-regular fa-note-sticky" aria-hidden="true"></i> {{ $item->notes }}</p>
                                    @endif

                                    @if ($item->isChecked())
                                        <p class="text-label text-muted"><i class="fa-solid fa-circle-check text-success" aria-hidden="true"></i> {{ trim($item->checkedBy?->name.' · '.$item->checked_at->translatedFormat('d M Y H:i'), ' ·') }}</p>
                                    @endif

                                    @if ($canSeeStock)
                                        <div class="item-stock">
                                            @if ($item->tracks_stock)
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="text-label font-medium"><i class="fa-solid fa-warehouse text-muted" aria-hidden="true"></i> Stok <span class="tabular-nums">{{ number_format($allocated, 0, ',', '.') }}/{{ number_format($item->qty, 0, ',', '.') }}</span></span>
                                                    <x-status-badge :tone="$short === 0 ? 'success' : 'warning'" :label="$short === 0 ? 'Cukup' : 'Kurang '.number_format($short, 0, ',', '.')" />
                                                    @if ($canAllocate && $short > 0)
                                                        <button type="button" class="btn btn-secondary btn-sm ml-auto" data-allocate="{{ $item->id }}"
                                                            aria-label="Alokasikan stok untuk {{ $item->name }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> <span data-label>Alokasikan</span></button>
                                                    @endif
                                                </div>
                                                @foreach ($item->allocations as $allocation)
                                                    <p class="item-alloc">
                                                        <span class="min-w-0">{{ number_format($allocation->qty, 0, ',', '.') }} {{ $allocation->lot->unit }} · {{ $allocation->lot->name }} · lot #{{ $allocation->lot->id }}</span>
                                                        @if ($canAllocate && $allocation->status === \App\Enums\AllocationStatus::Reserved)
                                                            <button type="button" class="btn btn-ghost btn-sm text-danger" data-allocation-release="{{ $allocation->id }}"
                                                                aria-label="Lepas alokasi {{ $allocation->qty }} {{ $allocation->lot->name }}">Lepas</button>
                                                        @endif
                                                    </p>
                                                @endforeach
                                            @else
                                                <p class="text-label text-muted"><i class="fa-solid fa-warehouse" aria-hidden="true"></i> Tidak pakai stok</p>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @if ($canSeeAmounts)
                        <div class="card-footer flex-col items-stretch gap-1.5">
                            @if ($order->package_price !== null && (float) $order->package_price > 0)
                                <div class="flex justify-between text-label text-muted">
                                    <span>Harga 1 paket ({{ $fmtQty($order->package_qty ?: 1) }} × {{ $rupiah($order->package_price) }})</span>
                                    <span class="tabular-nums">{{ $rupiah($goodsTotal) }}</span>
                                </div>
                            @elseif ($shippingCost > 0 || $taxAmount > 0)
                                <div class="flex justify-between text-label text-muted">
                                    <span>Nilai barang</span>
                                    <span class="tabular-nums">{{ $rupiah($goodsTotal) }}</span>
                                </div>
                            @endif
                            @if ($shippingCost > 0)
                                <div class="flex justify-between text-label text-muted">
                                    <span>Ongkir</span>
                                    <span class="tabular-nums">{{ $rupiah($shippingCost) }}</span>
                                </div>
                            @endif
                            @if ($taxAmount > 0 || (float) $order->tax_percent > 0)
                                <div class="flex justify-between text-label text-muted">
                                    <span>Subtotal</span>
                                    <span class="tabular-nums">{{ $rupiah($subtotal) }}</span>
                                </div>
                                <div class="flex justify-between text-label text-muted">
                                    <span>Tax ({{ $fmtQty($order->tax_percent) }}%)</span>
                                    <span class="tabular-nums">{{ $rupiah($taxAmount) }}</span>
                                </div>
                            @endif
                            <div class="order-total"><span>Grand Total</span> <span class="tabular-nums">{{ $rupiah($total) }}</span></div>
                        </div>
                    @endif
                </section>

                <aside class="order-side">
                    <section class="card" aria-label="Data pelanggan">
                        <div class="card-header"><span><i class="fa-solid fa-address-card text-brand" aria-hidden="true"></i> Data pelanggan</span></div>
                        <dl class="info-list">
                            @foreach ([
                                ['fa-building', 'Perusahaan', $order->company_name, null],
                                ['fa-user', 'PIC', $order->pic_name, null],
                                ['fa-phone', 'Telepon', $order->phone, $order->phone ? 'tel:'.preg_replace('/[^\d+]/', '', $order->phone) : null],
                                ['fa-file-invoice', 'Kode invoice', $order->invoice_code, null],
                                ['fa-credit-card', 'Cara pembayaran', $order->payment_terms, null],
                                ['fa-truck', 'Opsi kurir', $order->is_self_pickup ? 'Ambil sendiri' : $order->courier_option, null],
                                ['fa-envelope-open-text', 'Invoice fisik', $order->physical_invoice_required ? ($order->physical_invoice_sent ? 'Perlu dikirim · Sudah dikirim' : 'Perlu dikirim · Belum dikirim') : 'Tidak perlu dikirim', null],
                                ['fa-file-shield', 'Terbit Bupot', $order->issue_bupot ? 'Ya' : 'Tidak', null],
                                ['fa-location-dot', 'Alamat kirim', $order->shipping_address, null],
                                ['fa-note-sticky', 'Catatan', $order->notes, null],
                            ] as [$icon, $term, $value, $link])
                                <div>
                                    <dt><i class="fa-solid {{ $icon }}" aria-hidden="true"></i> {{ $term }}</dt>
                                    <dd class="break-words whitespace-pre-line">@if ($value && $link)<a class="link-action" href="{{ $link }}">{{ $value }}</a>@else{{ $value ?: '-' }}@endif</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>

                    <section class="card" aria-label="Detail pengiriman">
                        <div class="card-header">
                            <span><i class="fa-solid fa-truck-fast text-brand" aria-hidden="true"></i> Detail pengiriman ({{ $order->deliveries->count() }})</span>
                            @if ($canManageDeliveries)
                                <button type="button" class="btn btn-secondary btn-sm" data-delivery-add>
                                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah kirim
                                </button>
                            @endif
                        </div>
                        <div class="card-body space-y-3">
                            @forelse ($order->deliveries as $index => $delivery)
                                <div class="rounded-lg border border-line bg-page p-3 space-y-2">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="font-semibold">#{{ $index + 1 }} · {{ $delivery->courier_name }}</p>
                                            <p class="text-label text-muted">
                                                {{ $delivery->shipped_date ? $delivery->shipped_date->translatedFormat('d M Y') : 'Tanggal belum diisi' }}
                                            </p>
                                        </div>
                                        @if ($canManageDeliveries)
                                            @php
                                                $deliveryPayload = [
                                                    'id' => $delivery->id,
                                                    'courier_name' => $delivery->courier_name,
                                                    'tracking_number' => $delivery->tracking_number,
                                                    'shipped_date' => $delivery->shipped_date?->toDateString(),
                                                    'customer_shipping_cost' => $canSeeAmounts ? (float) $delivery->customer_shipping_cost : null,
                                                    'actual_shipping_cost' => $canSeeAmounts ? (float) $delivery->actual_shipping_cost : null,
                                                    'notes' => $delivery->notes,
                                                ];
                                            @endphp
                                            <div class="flex items-center gap-1 shrink-0">
                                                <button type="button" class="btn btn-ghost btn-sm" data-delivery-edit
                                                    data-delivery="{{ json_encode($deliveryPayload) }}" aria-label="Ubah pengiriman"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i></button>
                                                <button type="button" class="btn btn-ghost btn-sm text-danger" data-delivery-delete="{{ $delivery->id }}" aria-label="Hapus pengiriman"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
                                            </div>
                                        @endif
                                    </div>
                                    @if ($delivery->tracking_number)
                                        <p class="text-label">
                                            <span class="text-muted">Resi / Tracking:</span>
                                            @if (str_starts_with($delivery->tracking_number, 'http://') || str_starts_with($delivery->tracking_number, 'https://'))
                                                <a href="{{ $delivery->tracking_number }}" target="_blank" rel="noopener" class="link-action break-all">{{ $delivery->tracking_number }}</a>
                                            @else
                                                <span class="font-medium break-all">{{ $delivery->tracking_number }}</span>
                                            @endif
                                        </p>
                                    @endif
                                    @if ($canSeeAmounts)
                                        <div class="grid grid-cols-2 gap-2 text-label">
                                            <div><span class="block text-muted">Ongkir cust</span><span class="font-medium tabular-nums">{{ $rupiah($delivery->customer_shipping_cost) }}</span></div>
                                            <div><span class="block text-muted">Ongkir asli kurir</span><span class="font-medium tabular-nums">{{ $rupiah($delivery->actual_shipping_cost) }}</span></div>
                                        </div>
                                    @endif
                                    @if ($delivery->notes)
                                        <p class="text-label text-muted whitespace-pre-line">{{ $delivery->notes }}</p>
                                    @endif
                                    @if ($delivery->attachments->isNotEmpty())
                                        <div class="pt-1">
                                            <x-attachment-list :attachments="$delivery->attachments" />
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <p class="text-muted">Belum ada detail pengiriman ke client.</p>
                            @endforelse
                        </div>
                    </section>

                    <section class="card" aria-label="Dokumen">
                        <div class="card-header">
                            <span><i class="fa-solid fa-paperclip text-brand" aria-hidden="true"></i> SPK dan bukti kirim</span>
                            @if ($canAttach)
                                <button type="button" class="btn btn-secondary btn-sm" data-upload-open>
                                    <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> Unggah
                                </button>
                            @endif
                        </div>
                        <div class="card-body">
                            <x-attachment-list :attachments="$attachments" />
                        </div>
                    </section>

                    <section class="card" aria-label="Riwayat">
                        <div class="card-header"><span><i class="fa-solid fa-clock-rotate-left text-brand" aria-hidden="true"></i> Riwayat</span></div>
                        <ol class="timeline card-body">
                            @forelse ($history as $log)
                                <li>
                                    <p class="font-medium">{{ $log->label() }}</p>
                                    <p class="text-label text-muted">{{ $log->user?->name ?? 'Sistem' }} · <time>{{ $log->created_at->translatedFormat('d M Y H:i') }}</time></p>
                                    @if (! empty($log->changes['reason']))<p class="text-label text-muted">Alasan: {{ $log->changes['reason'] }}</p>@endif
                                </li>
                            @empty
                                <li class="text-muted">Belum ada riwayat.</li>
                            @endforelse
                        </ol>
                    </section>
                </aside>
            </div>

        @endif

        @if ($canEdit)
            <form id="order-form" method="POST" action="{{ $order ? route('orders.update', $order) : route('orders.store') }}"
                class="order-form scroll-mt-16" data-dirty-guard @if ($order) hidden @endif novalidate>
                @if ($order)
                    @method('PUT')
                @else
                    <input type="hidden" name="project_id" value="{{ $project->id }}">
                @endif

                @if ($order)
                    <div class="order-form-title">
                        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                        <h2>Ubah pesanan</h2>
                    </div>
                @endif

                <section class="card" aria-labelledby="order-customer-title">
                    <h2 id="order-customer-title" class="card-header"><span><i class="fa-solid fa-address-card text-brand" aria-hidden="true"></i> Data pelanggan</span></h2>
                    <div class="card-body space-y-4">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-form-field name="company_name" label="Perusahaan" :value="$order?->company_name" :required="true" />
                            <x-form-field name="pic_name" label="PIC" :value="$order?->pic_name" :required="true" />
                            <x-phone-input name="phone" label="Telepon" :value="$order?->phone" :required="true" help="Awalan 0 dibuang otomatis." />
                            <x-form-field name="invoice_code" label="Kode invoice" :value="$order?->invoice_code" :help="$order ? null : 'Kosongkan untuk nomor otomatis.'" />
                            <x-form-field name="code" label="Kode pesanan" :value="$order?->code" :help="$order ? 'Dapat diubah bila kode pesanan belum sesuai atau lupa diisi.' : 'Kosongkan untuk nomor otomatis.'" />
                            <x-form-field name="courier_option" label="Opsi kurir" :value="$order?->courier_option" placeholder="Mis. Lalamove, JNE, Deliveree, Kurir Internal" />
                            <x-form-field class="space-y-1 sm:col-span-2" name="shipping_address" label="Alamat kirim" type="textarea" :value="$order?->shipping_address" :required="true" />
                            <x-form-field class="space-y-1 sm:col-span-2" name="notes" label="Catatan" type="textarea" :value="$order?->notes" />
                        </div>

                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ([
                                'is_self_pickup' => ['fa-person-walking-luggage', 'Ambil sendiri', 'Pelanggan mengambil pesanan sendiri', $order?->is_self_pickup],
                                'invoice_sent' => ['fa-file-invoice', 'Invoice sudah dikirim', 'Tandai bila invoice telah diterima pelanggan', $order?->invoice_sent_at !== null],
                                'physical_invoice_required' => ['fa-envelope-open-text', 'Invoice fisik perlu dikirim', 'Centang bila pelanggan meminta invoice fisik', $order?->physical_invoice_required],
                                'physical_invoice_sent' => ['fa-paper-plane', 'Invoice fisik sudah dikirim', 'Tandai bila invoice fisik sudah dikirimkan', $order?->physical_invoice_sent],
                                'issue_bupot' => ['fa-file-shield', 'Terbit Bupot', 'Centang bila transaksi menerbitkan bukti potong', $order?->issue_bupot],
                            ] as $name => [$icon, $title, $hint, $value])
                                <label class="toggle-card">
                                    <input type="hidden" name="{{ $name }}" value="0">
                                    <input type="checkbox" name="{{ $name }}" value="1" @checked($value)>
                                    <span class="toggle-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-medium">{{ $title }}</span>
                                        <span class="block text-label text-muted">{{ $hint }}</span>
                                    </span>
                                    <span class="toggle-switch" aria-hidden="true"></span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section class="card" aria-labelledby="order-items-title">
                    <h2 id="order-items-title" class="card-header"><span><i class="fa-solid fa-box-open text-brand" aria-hidden="true"></i> Item pesanan</span></h2>
                    {{-- Baris item yang ada, lalu satu baris kosong sebagai template untuk "Tambah item". --}}
                    @foreach (['items' => $order ? $order->items->all() : [null], 'template' => ['__INDEX__' => null]] as $part => $rows)
                        <{{ $part === 'items' ? 'div' : 'template' }} id="order-{{ $part === 'items' ? 'items' : 'item-template' }}" class="item-edit-list">
                            @foreach ($rows as $index => $item)
                                <div class="item-edit" data-item-row="{{ $index }}" data-allocated="{{ $item?->allocations->sum('qty') ?? 0 }}" role="group" aria-label="Item pesanan">
                                    @if ($item)<input type="hidden" name="items[{{ $index }}][id]" value="{{ $item->id }}">@endif
                                    <div class="item-edit-head">
                                        <span class="item-edit-title"></span>
                                        <button type="button" class="btn btn-ghost btn-sm text-danger" data-item-remove aria-label="Hapus item">
                                            <i class="fa-solid fa-trash-can" aria-hidden="true"></i> <span class="hidden sm:inline">Hapus</span>
                                        </button>
                                    </div>
                                    <div class="item-edit-grid">
                                        <div class="item-col-name">
                                            <label class="label" for="item-{{ $index }}-name">Nama item <span class="text-danger" aria-hidden="true">*</span></label>
                                            <input id="item-{{ $index }}-name" class="input" name="items[{{ $index }}][name]" value="{{ $item?->name }}" data-item-name>
                                        </div>
                                        <div>
                                            <label class="label" for="item-{{ $index }}-qty">Qty <span class="text-danger" aria-hidden="true">*</span></label>
                                            <input id="item-{{ $index }}-qty" class="input text-right" type="text" inputmode="decimal" name="items[{{ $index }}][qty]" value="{{ $item ? $fmtQty($item->qty) : '1' }}" data-item-qty>
                                        </div>
                                        <div>
                                            <label class="label" for="item-{{ $index }}-unit">Satuan</label>
                                            <input id="item-{{ $index }}-unit" class="input" name="items[{{ $index }}][unit]" value="{{ $item?->unit ?? 'pcs' }}">
                                        </div>
                                        <div class="item-col-price">
                                            <x-money-input id="item-{{ $index }}-price" name="items[{{ $index }}][unit_price]" label="Harga satuan (opsional)" :value="$item && (float) $item->unit_price > 0 ? $item->unit_price : null" :required="false" />
                                        </div>
                                        <div class="item-col-notes">
                                            <label class="label" for="item-{{ $index }}-notes">Catatan item</label>
                                            <input id="item-{{ $index }}-notes" class="input" name="items[{{ $index }}][notes]" value="{{ $item?->notes }}">
                                        </div>
                                    </div>
                                    <div class="item-edit-foot">
                                        <label class="chip-check">
                                            <input type="hidden" name="items[{{ $index }}][tracks_stock]" value="0">
                                            <input type="checkbox" name="items[{{ $index }}][tracks_stock]" value="1" @checked($item?->tracks_stock ?? true)>
                                            <i class="fa-solid fa-warehouse text-muted" aria-hidden="true"></i> Pakai stok
                                        </label>
                                        <p class="item-edit-subtotal">Subtotal <span class="tabular-nums" data-item-subtotal>Rp0</span></p>
                                    </div>
                                </div>
                            @endforeach
                        </{{ $part === 'items' ? 'div' : 'template' }}>
                    @endforeach
                    <div class="card-body">
                        <button type="button" class="add-item" data-item-add><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah item</button>
                    </div>
                </section>

                <section class="card" aria-labelledby="order-pricing-title">
                    <h2 id="order-pricing-title" class="card-header"><span><i class="fa-solid fa-calculator text-brand" aria-hidden="true"></i> Ringkasan Harga, Pajak &amp; Pembayaran</span></h2>
                    <div class="card-body space-y-4">
                        <p class="text-label text-muted">Isi <strong>Total 1 paket</strong> dan <strong>Qty paket</strong> bila pesanan menggunakan harga paket. Kosongkan bila memakai harga per item.</p>
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <x-money-input id="order-package-price" name="package_price" label="Total 1 paket (opsional)" :value="$order?->package_price" :required="false" />
                            <div class="space-y-1">
                                <label for="order-package-qty" class="label">Qty paket</label>
                                <input id="order-package-qty" name="package_qty" type="text" inputmode="decimal" class="input text-right" value="{{ $order?->package_qty ? $fmtQty($order->package_qty) : '' }}" placeholder="1">
                            </div>
                            <x-money-input id="order-shipping-cost" name="shipping_cost" label="Ongkir (dibayar cust)" :value="$order && (float) $order->shipping_cost > 0 ? $order->shipping_cost : null" :required="false" />
                            <div class="space-y-1">
                                <label for="order-tax-percent" class="label">Tax (%)</label>
                                <input id="order-tax-percent" name="tax_percent" type="text" inputmode="decimal" class="input text-right" value="{{ $order && (float) $order->tax_percent > 0 ? $fmtQty($order->tax_percent) : '' }}" placeholder="0">
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <label for="order-payment-preset" class="label">Cara pembayaran</label>
                                <select id="order-payment-preset" class="input" data-payment-preset>
                                    <option value="">Pilih cara pembayaran</option>
                                    @foreach ($paymentPresets as $preset)
                                        <option value="{{ $preset }}" @selected($currentPayment === $preset)>{{ $preset }}</option>
                                    @endforeach
                                    <option value="__other__" @selected($isCustomPayment)>Other (input manual)</option>
                                </select>
                            </div>
                            <div class="space-y-1" data-payment-custom-wrap @unless ($isCustomPayment) hidden @endunless>
                                <label for="order-payment-custom" class="label">Cara pembayaran lainnya</label>
                                <input id="order-payment-custom" class="input" placeholder="Mis. DP 30%, TOP 14, Termin 3x" value="{{ $isCustomPayment ? $currentPayment : '' }}" data-payment-custom>
                            </div>
                            <input type="hidden" name="payment_terms" value="{{ $currentPayment }}" data-payment-value>
                        </div>

                        <div class="summary-rows" aria-live="polite">
                            <p><span>Nilai barang</span><span class="tabular-nums" data-order-goods>Rp0</span></p>
                            <p><span>Ongkir</span><span class="tabular-nums" data-order-shipping>Rp0</span></p>
                            <p><span>Subtotal</span><span class="tabular-nums" data-order-subtotal>Rp0</span></p>
                            <p><span>Tax</span><span class="tabular-nums" data-order-tax>Rp0</span></p>
                            <p class="font-semibold"><span>Grand Total</span><span class="tabular-nums" data-order-grand>Rp0</span></p>
                        </div>
                    </div>
                </section>

                <div class="form-bar">
                    <p class="form-bar-total"><span class="text-label text-muted">Grand Total</span> <span class="tabular-nums" data-order-total>Rp0</span></p>
                    <div class="form-bar-actions">
                        @if ($order)
                            <button type="button" class="btn btn-secondary" data-order-edit-cancel>Batal</button>
                        @else
                            <a href="{{ route('orders.index') }}" class="btn btn-secondary">Batal</a>
                        @endif
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan</span></button>
                    </div>
                </div>
            </form>
        @endif
    </div>

    @if ($order && $canAttach)
        <x-modal id="order-upload-modal" title="Unggah dokumen" size="md">
            <form id="order-upload-form" method="POST" action="{{ route('orders.attachments.store', $order) }}" class="space-y-4" novalidate>
                <x-segmented name="category" label="Jenis dokumen" :options="['spk' => 'SPK', 'bukti_kirim' => 'Bukti Kirim', 'lainnya' => 'Lainnya']" />
                <div data-upload-label hidden>
                    <x-form-field name="label" label="Nama dokumen" placeholder="Mis. Surat jalan, Berita acara" :required="true" />
                </div>
                <x-file-dropzone name="files" label="File (bisa pilih beberapa gambar/file sekaligus)" :multiple="true" :camera="false" :max-mb="\App\Models\Setting::uploadLimitMb()" />
            </form>
            <x-slot:footer>
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" form="order-upload-form" class="btn btn-primary"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> <span data-label>Unggah</span></button>
            </x-slot:footer>
        </x-modal>
    @endif

    @if ($order && $canManageDeliveries)
        <x-modal id="delivery-modal" title="Detail pengiriman" size="md">
            <form id="delivery-form" method="POST" action="{{ route('orders.deliveries.store', $order) }}" class="space-y-3" data-dirty-guard novalidate>
                <x-form-field id="delivery-courier" name="courier_name" label="Nama kurir" placeholder="Mis. Lalamove, JNE, Deliveree, Kurir Internal" :required="true" />
                <x-form-field id="delivery-tracking" name="tracking_number" label="Resi / Tracking link" placeholder="Nomor resi atau tautan pelacakan" />
                <x-form-field id="delivery-date" name="shipped_date" label="Tanggal kirim" type="date" :value="today()->toDateString()" />
                @if ($canSeeAmounts)
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-money-input id="delivery-cust-cost" name="customer_shipping_cost" label="Biaya ongkir (dibayar cust)" :required="false" />
                        <x-money-input id="delivery-actual-cost" name="actual_shipping_cost" label="Nominal asli ongkir" :required="false" />
                    </div>
                @endif
                <x-form-field id="delivery-notes" name="notes" label="Catatan pengiriman" type="textarea" />
                <x-file-dropzone name="files" label="Bukti pengiriman (bisa beberapa file)" :multiple="true" :camera="false" :max-mb="\App\Models\Setting::uploadLimitMb()" />
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan pengiriman</span></button>
            </form>
        </x-modal>
    @endif

    @if ($order && $canAllocate)
        <x-modal id="allocate-modal" title="Alokasikan stok">
            <form id="allocate-form" method="POST" action="{{ route('stock-allocations.store') }}" class="space-y-3" data-dirty-guard novalidate>
                <input type="hidden" name="order_item_id">
                <p aria-live="polite"><span class="font-semibold break-words" data-allocate-name></span>
                    <span class="block text-muted" data-allocate-need></span></p>
                <div class="space-y-1">
                    <x-searchable-select id="allocate-lot" name="stock_lot_id" label="Ambil dari" placeholder="Pilih lot" :required="true" />
                    <p id="allocate-lot-help" class="text-label text-muted">Stok proyek ini dan stok umum, lot terlama di atas.</p>
                </div>
                <div class="space-y-1">
                    <label for="allocate-qty" class="label">Jumlah <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="allocate-qty" name="qty" type="number" inputmode="numeric" min="1" class="input text-right" required>
                </div>
                <button type="submit" class="btn btn-primary w-full sm:w-auto"><span data-label>Alokasikan</span></button>
            </form>
        </x-modal>
    @endif
@endsection
