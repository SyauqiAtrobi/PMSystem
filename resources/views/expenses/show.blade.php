@extends('layouts.dashboard')

@section('title', $expense ? $expense->code : 'Pengeluaran Baru')
@php
    $page = 'expense-show';
    $heading = $expense ? $expense->code : 'Pengeluaran Baru';
    // Konteks pengeluaran tampil di dalam kartu ringkasan; header cukup kodenya.
    $rupiah = fn ($value) => 'Rp'.number_format((float) $value, 0, ',', '.');
@endphp

@section('content')
    <div id="expense-detail" class="space-y-4">
        @if ($expense)
            @if ($expense->isVoided())
                <p class="order-alert" data-tone="danger" role="status"><i class="fa-solid fa-ban" aria-hidden="true"></i><span>Pengeluaran dibatalkan. Alasan: {{ $expense->void_reason }}</span></p>
            @endif
            @if ($expense->project->isLocked())
                <p class="order-alert" data-tone="warning" role="status"><i class="fa-solid fa-lock" aria-hidden="true"></i><span>Proyek {{ strtolower($expense->project->status->label()) }}, sehingga pengeluaran ini terkunci.</span></p>
            @endif

            <section class="card order-hero" aria-label="Ringkasan pengeluaran">
                <div class="order-hero-top">
                    <div class="min-w-0 space-y-1.5">
                        @if ($expense->isVoided())
                            <x-status-badge tone="danger" label="Dibatalkan" />
                        @endif
                        <div class="order-title">
                            <a href="{{ route('expenses.index') }}" class="order-back" aria-label="Kembali ke daftar pengeluaran"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                            <p class="order-company">{{ $expense->description }}</p>
                        </div>
                        <a class="order-project" href="{{ route('projects.show', $expense->project) }}">
                            <i class="fa-solid fa-folder-open" aria-hidden="true"></i><span class="truncate">{{ $expense->project->code }} · {{ $expense->project->name }}</span>
                        </a>
                    </div>
                    @if ($canEdit)
                        <button type="button" class="btn btn-secondary btn-sm shrink-0" data-expense-edit>
                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah
                        </button>
                    @endif
                </div>

                <div class="order-stats">
                    @if ($canSeeAmounts)
                        <div class="order-stat order-stat-wide">
                            <span class="order-stat-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Nominal nota</span>
                            <span class="order-stat-value tabular-nums text-xl">{{ $rupiah($expense->amount) }}</span>
                        </div>
                        <div class="order-stat">
                            <span class="order-stat-label"><i class="fa-solid fa-receipt" aria-hidden="true"></i> Biaya langsung</span>
                            <span class="order-stat-value tabular-nums">{{ $rupiah($expense->directCost()) }}</span>
                        </div>
                    @endif
                    <div class="order-stat">
                        <span class="order-stat-label"><i class="fa-regular fa-calendar" aria-hidden="true"></i> Tanggal</span>
                        <span class="order-stat-value">{{ $expense->expense_date->translatedFormat('d M Y') }}</span>
                    </div>
                </div>

                @if ($canManage && ! $expense->isVoided())
                    <div class="order-actions">
                        <div class="order-actions-start">
                            <button type="button" class="btn btn-outline-danger" data-expense-void="{{ route('expenses.void', $expense) }}">
                                <i class="fa-solid fa-ban" aria-hidden="true"></i> Batalkan pengeluaran
                            </button>
                        </div>
                    </div>
                @endif
            </section>

            <div class="order-layout">
                <section class="card order-main" aria-label="Rincian barang">
                    <div class="card-header">
                        <span><i class="fa-solid fa-boxes-stacked text-brand" aria-hidden="true"></i> Rincian barang</span>
                        <span class="text-label font-normal text-muted">{{ $expense->items->count() }} barang</span>
                    </div>
                    @if ($expense->items->isEmpty())
                        <p class="card-body text-muted">Tanpa rincian. Seluruh nominal menjadi biaya langsung; barang tidak masuk stok atau HPP.</p>
                    @else
                        <ul class="item-list">
                            @foreach ($expense->items as $item)
                                @php
                                    $received = $item->receivedQty();
                                    $complete = $received >= $item->qty;
                                @endphp
                                <li class="item-card">
                                    <div class="item-body">
                                        <div class="item-head">
                                            <div class="min-w-0">
                                                <p class="item-name">{{ $item->name }}</p>
                                                <p class="item-meta">
                                                    <span class="tabular-nums">{{ number_format($item->qty, 0, ',', '.') }} {{ $item->unit }}</span>
                                                    @if ($canSeeAmounts)× <span class="tabular-nums">{{ $rupiah($item->unit_price) }}</span>@endif
                                                </p>
                                            </div>
                                            @if ($canSeeAmounts)
                                                <p class="item-subtotal tabular-nums">{{ $rupiah($item->subtotal()) }}</p>
                                            @endif
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2 text-label">
                                            <x-status-badge :tone="$complete ? 'success' : ($received > 0 ? 'warning' : 'neutral')"
                                                :label="'Diterima '.number_format($received, 0, ',', '.').'/'.number_format($item->qty, 0, ',', '.')" />
                                            @if ($item->orderItem)
                                                <span class="text-muted"><i class="fa-solid fa-link" aria-hidden="true"></i> {{ $item->orderItem->order->code }} · {{ $item->orderItem->name }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <aside class="order-side">
                    <section class="card" aria-label="Nota">
                        <div class="card-header">
                            <span><i class="fa-solid fa-paperclip text-brand" aria-hidden="true"></i> Nota</span>
                            @if ($canManage && $canSeeAmounts)
                                <button type="button" class="btn btn-secondary btn-sm" data-upload-open>
                                    <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> Unggah
                                </button>
                            @endif
                        </div>
                        <div class="card-body">
                            @if ($canSeeAmounts)
                                <x-attachment-list :attachments="$attachments" empty="Belum ada nota." />
                            @else
                                <p class="text-muted">Nota hanya terlihat oleh pengguna yang boleh melihat nominal.</p>
                            @endif
                        </div>
                    </section>
                </aside>
            </div>
        @endif

        @if ($canEdit)
            <form id="expense-form" method="POST" action="{{ $expense ? route('expenses.update', $expense) : route('expenses.store') }}"
                class="order-form scroll-mt-16" data-dirty-guard @if ($expense) data-project="{{ $expense->project_id }}" hidden @endif novalidate>
                @if ($expense)
                    @method('PUT')
                    <div class="order-form-title">
                        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                        <h2>Ubah pengeluaran</h2>
                    </div>
                @endif

                <section class="card" aria-labelledby="expense-data-title">
                    <h2 id="expense-data-title" class="card-header"><span><i class="fa-solid fa-receipt text-brand" aria-hidden="true"></i> Data pengeluaran</span></h2>
                    <div class="card-body grid gap-3 sm:grid-cols-2">
                        @unless ($expense)
                            <div class="sm:col-span-2">
                                <x-file-dropzone label="Nota" :camera="false" :max-mb="\App\Models\Setting::uploadLimitMb()" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-searchable-select id="expense-project" name="project_id" label="Proyek" placeholder="Pilih proyek" :required="true">
                                    <option value="">Pilih proyek</option>
                                    @foreach ($projects as $project)
                                        <option value="{{ $project->id }}" @selected((string) $selectedProject === (string) $project->id)>{{ $project->code }} · {{ $project->name }}</option>
                                    @endforeach
                                </x-searchable-select>
                            </div>
                        @endunless
                        <x-money-input name="amount" label="Nominal nota" :value="$expense?->amount" :required="true" />
                        <x-form-field name="expense_date" label="Tanggal" type="date" :value="($expense?->expense_date ?? today())->toDateString()" :required="true" />
                        <x-form-field class="space-y-1 sm:col-span-2" name="description" label="Keterangan" type="textarea" :value="$expense?->description" :required="true" />
                    </div>
                </section>

                <section class="card" aria-labelledby="expense-items-title">
                    <h2 id="expense-items-title" class="card-header"><span><i class="fa-solid fa-boxes-stacked text-brand" aria-hidden="true"></i> Rincian barang <span class="font-normal text-muted">(opsional)</span></span></h2>
                    {{-- Baris yang ada, lalu satu baris kosong sebagai template untuk "Tambah barang". --}}
                    @foreach (['items' => $expense ? $expense->items->all() : [], 'template' => ['__INDEX__' => null]] as $part => $rows)
                        <{{ $part === 'items' ? 'div' : 'template' }} id="expense-{{ $part === 'items' ? 'items' : 'item-template' }}" class="item-edit-list">
                            @foreach ($rows as $index => $item)
                                @php
                                    $received = $item?->receivedQty() ?? 0;
                                    $priceLocked = $item?->isPriceLocked() ?? false;
                                @endphp
                                <div class="item-edit" data-item-row="{{ $index }}" role="group" aria-label="Rincian barang">
                                    @if ($item)<input type="hidden" name="items[{{ $index }}][id]" value="{{ $item->id }}">@endif
                                    <div class="item-edit-head">
                                        <span class="item-edit-title"></span>
                                        @if ($received > 0)
                                            <span class="text-label text-muted">Sudah diterima {{ $received }}</span>
                                        @else
                                            <button type="button" class="btn btn-ghost btn-sm text-danger" data-item-remove aria-label="Hapus barang">
                                                <i class="fa-solid fa-trash-can" aria-hidden="true"></i> <span class="hidden sm:inline">Hapus</span>
                                            </button>
                                        @endif
                                    </div>
                                    <div class="item-edit-grid is-expense">
                                        <div class="item-col-wide">
                                            <x-searchable-select id="item-{{ $index }}-order" name="items[{{ $index }}][order_item_id]" label="Item pesanan" placeholder="Tidak terkait pesanan" data-item-order>
                                                <option value="">Tidak terkait pesanan</option>
                                                @if ($item?->orderItem)
                                                    <option value="{{ $item->order_item_id }}" selected>{{ $item->orderItem->order->code }} · {{ $item->orderItem->name }}</option>
                                                @endif
                                            </x-searchable-select>
                                        </div>
                                        <div class="item-col-wide">
                                            <label class="label" for="item-{{ $index }}-name">Nama barang <span class="text-danger" aria-hidden="true">*</span></label>
                                            <input id="item-{{ $index }}-name" class="input" name="items[{{ $index }}][name]" value="{{ $item?->name }}" data-item-name>
                                        </div>
                                        <div>
                                            <label class="label" for="item-{{ $index }}-qty">Qty <span class="text-danger" aria-hidden="true">*</span></label>
                                            <input id="item-{{ $index }}-qty" class="input text-right" type="number" inputmode="numeric" min="1" name="items[{{ $index }}][qty]" value="{{ $item?->qty ?? 1 }}" data-item-qty>
                                        </div>
                                        <div>
                                            <label class="label" for="item-{{ $index }}-unit">Satuan</label>
                                            <input id="item-{{ $index }}-unit" class="input" name="items[{{ $index }}][unit]" value="{{ $item?->unit ?? 'pcs' }}" data-item-unit>
                                        </div>
                                        <div class="item-col-price">
                                            <x-money-input id="item-{{ $index }}-price" name="items[{{ $index }}][unit_price]" label="Harga satuan" :value="$item?->unit_price" :required="true"
                                                :readonly="$priceLocked" :help="$priceLocked ? 'Terkunci karena stoknya sudah dipakai.' : null" />
                                        </div>
                                    </div>
                                    <p class="item-edit-note" data-item-suggestion aria-live="polite" hidden></p>
                                    <div class="item-edit-foot">
                                        <span></span>
                                        <p class="item-edit-subtotal">Subtotal <span class="tabular-nums" data-item-subtotal>Rp0</span></p>
                                    </div>
                                </div>
                            @endforeach
                        </{{ $part === 'items' ? 'div' : 'template' }}>
                    @endforeach
                    <div class="card-body space-y-3">
                        <button type="button" class="add-item" data-item-add><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah barang</button>
                        <div class="summary-rows" aria-live="polite">
                            <p><span>Total rincian</span><span class="tabular-nums" data-items-total>Rp0</span></p>
                            <p class="font-semibold"><span data-direct-label>Biaya langsung</span><span class="tabular-nums" data-direct-cost>Rp0</span></p>
                        </div>
                        <p class="text-label text-warning" data-no-items><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Tanpa rincian, barang tidak masuk stok atau HPP. Seluruh nominal menjadi biaya langsung.</p>
                    </div>
                </section>

                <div class="form-bar form-bar-end">
                    <div class="form-bar-actions">
                        @if ($expense)
                            <button type="button" class="btn btn-secondary" data-expense-edit-cancel>Batal</button>
                        @else
                            <a href="{{ route('expenses.index') }}" class="btn btn-secondary">Batal</a>
                        @endif
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan</span></button>
                    </div>
                </div>
            </form>
        @endif
    </div>

    @if ($expense && $canManage && $canSeeAmounts)
        <x-modal id="expense-upload-modal" title="Unggah nota" size="md">
            <form id="expense-upload-form" method="POST" action="{{ route('expenses.attachments.store', $expense) }}" novalidate>
                <x-file-dropzone label="Nota" :camera="false" :max-mb="\App\Models\Setting::uploadLimitMb()" />
            </form>
            <x-slot:footer>
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" form="expense-upload-form" class="btn btn-primary"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> <span data-label>Unggah</span></button>
            </x-slot:footer>
        </x-modal>
    @endif
@endsection
