@extends('layouts.dashboard')

@section('title', $expense ? $expense->code : 'Pengeluaran Baru')
@php
    $page = 'expense-show';
    $heading = $expense ? $expense->code : 'Pengeluaran Baru';
    $rupiah = fn ($value) => 'Rp'.number_format((float) $value, 0, ',', '.');
    $fmtQty = fn ($value) => \App\Support\Qty::format($value);
    $currentCategory = ($expense?->category ?? \App\Enums\ExpenseCategory::Proyek)->value;
@endphp

@section('content')
    <div id="expense-detail" class="space-y-4">
        @if ($expense)
            @if ($expense->isVoided())
                <p class="order-alert" data-tone="danger" role="status"><i class="fa-solid fa-ban" aria-hidden="true"></i><span>Pengeluaran dibatalkan. Alasan: {{ $expense->void_reason }}</span></p>
            @endif
            @if ($expense->isProjectLocked())
                <p class="order-alert" data-tone="warning" role="status"><i class="fa-solid fa-lock" aria-hidden="true"></i><span>Proyek terkait sudah selesai/dibatalkan, sehingga pengeluaran ini terkunci.</span></p>
            @endif

            <section class="card order-hero" aria-label="Ringkasan pengeluaran">
                <div class="order-hero-top">
                    <div class="min-w-0 space-y-1.5">
                        <span class="flex flex-wrap items-center gap-1.5">
                            <x-status-badge :tone="($expense->category ?? \App\Enums\ExpenseCategory::Proyek)->badge()" :label="($expense->category ?? \App\Enums\ExpenseCategory::Proyek)->label()" />
                            @if ($expense->isVoided())
                                <x-status-badge tone="danger" label="Dibatalkan" />
                            @endif
                            @if ($expense->dp_percentage !== null && (float) $expense->dp_percentage > 0)
                                <x-status-badge tone="warning" :label="'DP '.$fmtQty($expense->dp_percentage).'%'" />
                            @endif
                        </span>
                        <div class="order-title">
                            <a href="{{ route('expenses.index') }}" class="order-back" aria-label="Kembali ke daftar pengeluaran"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></a>
                            <p class="order-company">{{ $expense->description }}</p>
                        </div>
                        @if ($expense->project)
                            <a class="order-project" href="{{ route('projects.show', $expense->project) }}">
                                <i class="fa-solid fa-folder-open" aria-hidden="true"></i><span class="truncate">{{ $expense->project->code }} · {{ $expense->project->name }}</span>
                            </a>
                        @else
                            <p class="order-project text-muted">
                                <i class="fa-solid fa-tag" aria-hidden="true"></i><span>{{ ($expense->category ?? \App\Enums\ExpenseCategory::Proyek)->label() }}</span>
                            </p>
                        @endif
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
                            <span class="order-stat-label"><i class="fa-solid fa-wallet" aria-hidden="true"></i> Grand Total (100%)</span>
                            <span class="order-stat-value tabular-nums text-xl">{{ $rupiah($expense->amount) }}</span>
                        </div>
                        @if ((float) ($expense->shipping_cost ?? 0) > 0)
                            <div class="order-stat">
                                <span class="order-stat-label"><i class="fa-solid fa-truck" aria-hidden="true"></i> Ongkir Supplier</span>
                                <span class="order-stat-value tabular-nums">{{ $rupiah($expense->shipping_cost) }}</span>
                            </div>
                        @endif
                        @if ((float) ($expense->discount_amount ?? 0) > 0)
                            <div class="order-stat">
                                <span class="order-stat-label"><i class="fa-solid fa-percent" aria-hidden="true"></i> Diskon</span>
                                <span class="order-stat-value tabular-nums">-{{ $rupiah($expense->discount_amount) }}</span>
                            </div>
                        @endif
                        @if ($expense->dp_amount !== null && (float) $expense->dp_amount > 0)
                            <div class="order-stat">
                                <span class="order-stat-label"><i class="fa-solid fa-money-bill-wave" aria-hidden="true"></i> DP ({{ $fmtQty($expense->dp_percentage) }}%)</span>
                                <span class="order-stat-value tabular-nums">{{ $rupiah($expense->dp_amount) }}</span>
                            </div>
                            <div class="order-stat">
                                <span class="order-stat-label"><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> Sisa Pelunasan</span>
                                <span class="order-stat-value tabular-nums">{{ $rupiah($expense->remainingBalance()) }}</span>
                            </div>
                        @endif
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
                        <p class="card-body text-muted">Tanpa rincian barang. Nominal dicatat langsung sebagai pengeluaran {{ strtolower(($expense->category ?? \App\Enums\ExpenseCategory::Proyek)->label()) }}.</p>
                    @else
                        <ul class="item-list">
                            @foreach ($expense->items as $item)
                                @php
                                    $received = $item->receivedQty();
                                    $complete = $received + 0.0001 >= (float) $item->qty;
                                @endphp
                                <li class="item-card">
                                    <div class="item-body">
                                        <div class="item-head">
                                            <div class="min-w-0">
                                                <p class="item-name">{{ $item->name }}</p>
                                                <p class="item-meta">
                                                    <span class="tabular-nums">{{ $fmtQty($item->qty) }} {{ $item->unit }}</span>
                                                    @if ($canSeeAmounts)× <span class="tabular-nums">{{ $rupiah($item->unit_price) }}</span>@endif
                                                </p>
                                            </div>
                                            @if ($canSeeAmounts)
                                                <p class="item-subtotal tabular-nums">{{ $rupiah($item->subtotal()) }}</p>
                                            @endif
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2 text-label">
                                            <x-status-badge :tone="$complete ? 'success' : ($received > 0 ? 'warning' : 'neutral')"
                                                :label="'Diterima '.$fmtQty($received).'/'.$fmtQty($item->qty)" />
                                            @if ($item->project && $item->project_id !== $expense->project_id)
                                                <span class="badge badge-info"><i class="fa-solid fa-folder-open" aria-hidden="true"></i> {{ $item->project->name }}</span>
                                            @endif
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
                        @endunless
                        <div class="space-y-1">
                            <label for="expense-category" class="label">Kategori pengeluaran <span class="text-danger" aria-hidden="true">*</span></label>
                            <select id="expense-category" name="category" class="input" data-expense-category>
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat->value }}" @selected($currentCategory === $cat->value)>{{ $cat->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-form-field name="expense_date" label="Tanggal" type="date" :value="($expense?->expense_date ?? today())->toDateString()" :required="true" />
                        <div class="sm:col-span-2" data-expense-project-wrap>
                            <x-searchable-select id="expense-project" name="project_id" label="Proyek" placeholder="Pilih proyek (kosongkan untuk non-proyek / multi proyek)">
                                <option value="">Tanpa proyek utama (Stok / R&amp;D / Kantor / Multi Proyek)</option>
                                @foreach ($projects as $project)
                                    <option value="{{ $project->id }}" @selected((string) ($expense?->project_id ?? $selectedProject ?? '') === (string) $project->id)>{{ $project->code }} · {{ $project->name }}</option>
                                @endforeach
                            </x-searchable-select>
                            <p class="mt-1 text-label text-muted" data-multi-project-hint hidden>Untuk 1 invoice yang dipakai 2+ proyek, pilih proyek pada masing-masing baris barang di bawah.</p>
                        </div>
                        <x-form-field class="space-y-1 sm:col-span-2" name="description" label="Keterangan" type="textarea" :value="$expense?->description" :required="true" />
                    </div>
                </section>

                <section class="card" aria-labelledby="expense-items-title">
                    <h2 id="expense-items-title" class="card-header"><span><i class="fa-solid fa-boxes-stacked text-brand" aria-hidden="true"></i> Rincian barang <span class="font-normal text-muted">(bisa koma, mis. 3,5 kg)</span></span></h2>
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
                                            <span class="text-label text-muted">Sudah diterima {{ $fmtQty($received) }}</span>
                                        @else
                                            <button type="button" class="btn btn-ghost btn-sm text-danger" data-item-remove aria-label="Hapus barang">
                                                <i class="fa-solid fa-trash-can" aria-hidden="true"></i> <span class="hidden sm:inline">Hapus</span>
                                            </button>
                                        @endif
                                    </div>
                                    <div class="item-edit-grid is-expense">
                                        <div class="item-col-wide" data-item-project-wrap>
                                            <label class="label" for="item-{{ $index }}-project">Proyek barang (untuk multi proyek)</label>
                                            <select id="item-{{ $index }}-project" name="items[{{ $index }}][project_id]" class="input" data-item-project>
                                                <option value="">Ikuti proyek utama / Stok umum</option>
                                                @foreach ($projects as $project)
                                                    <option value="{{ $project->id }}" @selected((string) ($item?->project_id ?? '') === (string) $project->id)>{{ $project->code }} · {{ $project->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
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
                                            <input id="item-{{ $index }}-qty" class="input text-right" type="text" inputmode="decimal" name="items[{{ $index }}][qty]" value="{{ $item ? $fmtQty($item->qty) : '1' }}" placeholder="1 atau 3,5" data-item-qty>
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
                    <div class="card-body space-y-4">
                        <button type="button" class="add-item" data-item-add><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah barang</button>

                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 border-t border-line pt-4">
                            <div data-direct-amount-wrap>
                                <x-money-input id="expense-direct-amount" name="amount" label="Nominal pengeluaran (tanpa barang)" :value="$expense && $expense->items->isEmpty() ? $expense->amount : null" :required="false" help="Otomatis dihitung bila ada rincian barang." />
                            </div>
                            <x-money-input id="expense-shipping-cost" name="shipping_cost" label="Ongkir supplier (opsional)" :value="$expense && (float) $expense->shipping_cost > 0 ? $expense->shipping_cost : null" :required="false" />
                            <x-money-input id="expense-discount-amount" name="discount_amount" label="Diskon (opsional)" :value="$expense && (float) $expense->discount_amount > 0 ? $expense->discount_amount : null" :required="false" />
                            <div class="space-y-1">
                                <label for="expense-dp-percent" class="label">DP (%) opsional</label>
                                <input id="expense-dp-percent" name="dp_percentage" type="text" inputmode="decimal" class="input text-right" value="{{ $expense?->dp_percentage ? $fmtQty($expense->dp_percentage) : '' }}" placeholder="Mis. 50">
                                <p class="text-label text-muted">Di invoice tetap 100%, DP dihitung otomatis.</p>
                            </div>
                        </div>

                        <div class="summary-rows" aria-live="polite">
                            <p><span>Total rincian barang</span><span class="tabular-nums" data-items-total>Rp0</span></p>
                            <p><span>Ongkir supplier</span><span class="tabular-nums" data-expense-shipping>Rp0</span></p>
                            <p><span>Diskon</span><span class="tabular-nums" data-expense-discount>-Rp0</span></p>
                            <p class="font-semibold text-base"><span>Grand Total (100%)</span><span class="tabular-nums" data-expense-grand>Rp0</span></p>
                            <p data-expense-dp-row hidden><span>Nominal DP (<span data-expense-dp-pct>0</span>%)</span><span class="tabular-nums font-medium" data-expense-dp-val>Rp0</span></p>
                            <p data-expense-rest-row hidden><span>Sisa pelunasan</span><span class="tabular-nums text-muted" data-expense-rest-val>Rp0</span></p>
                        </div>
                        <p class="text-label text-muted" data-no-items><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Tanpa rincian barang, isi Nominal pengeluaran atau Ongkir supplier di atas.</p>
                    </div>
                </section>

                <div class="form-bar">
                    <p class="form-bar-total"><span class="text-label text-muted">Grand Total</span> <span class="tabular-nums" data-expense-bar-total>Rp0</span></p>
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
                <x-file-dropzone name="files" label="Nota" :multiple="true" :camera="false" :max-mb="\App\Models\Setting::uploadLimitMb()" />
            </form>
            <x-slot:footer>
                <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
                <button type="submit" form="expense-upload-form" class="btn btn-primary"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i> <span data-label>Unggah</span></button>
            </x-slot:footer>
        </x-modal>
    @endif
@endsection
