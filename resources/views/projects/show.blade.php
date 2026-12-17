@extends('layouts.dashboard')

@section('title', $project->name)
@php
    $page = 'project-show';
    $heading = $project->name;
    $subheading = $project->code . ' · ' . $project->status->label();
    $breadcrumb = '<a href="' . route('projects.index') . '" class="link-action">Proyek</a><span aria-hidden="true">/</span><span>' . e($project->code) . '</span>';
@endphp

@php
    $tabs = array_filter([
        'ringkasan' => 'Ringkasan',
        'pesanan' => $canOrders ? 'Pesanan' . ($counts['orders'] ? ' (' . $counts['orders'] . ')' : '') : null,
        'pengeluaran' => $canExpenses ? 'Pengeluaran' . ($counts['expenses'] ? ' (' . $counts['expenses'] . ')' : '') : null,
        'kedatangan' => $canReceipts ? 'Kedatangan' : null,
        'stok' => $canStock ? 'Stok' : null,
        'retur' => ($canReturns || $canRefunds) ? 'Retur & Refund' . ($counts['returns'] ? ' (' . $counts['returns'] . ')' : '') : null,
        'komplain' => 'Komplain' . ($counts['complaints'] ? ' (' . $counts['complaints'] . ')' : ''),
        'kerugian' => $canLosses ? 'Kerugian' : null,
        'profit' => $canProfit ? 'Profit' : null,
    ]);
    $currentTab = array_key_exists((string) request('tab'), $tabs) ? request('tab') : 'ringkasan';
@endphp

@section('content')
    <div data-project-id="{{ $project->id }}">
        <x-tabs :tabs="$tabs" :current="$currentTab" />

        @if ($project->isLocked())
            <p class="card mb-4 flex-row items-start gap-3 border-warning bg-warning-soft p-3 text-warning" role="status">
                <i class="fa-solid fa-lock mt-0.5" aria-hidden="true"></i>
                <span>
                    Proyek {{ strtolower($project->status->label()) }} dan terkunci. Pemasukan pelanggan tetap dapat dicatat.
                    @if ($cancelReason) Alasan: {{ $cancelReason }} @endif
                </span>
            </p>
        @endif

        <section data-tab-panel="ringkasan" class="space-y-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <x-stat-card label="Status" :value="$project->status->label()" icon="fa-flag" />
                <x-stat-card label="PIC" :value="$project->pic?->name ?? '-'" icon="fa-user-tie" tone="teal" />
                <x-stat-card label="Target" :value="$project->target_date?->format('d M Y') ?? '-'" icon="fa-calendar-day" tone="amber" />
                <x-stat-card label="Pesanan" :value="$counts['orders']" icon="fa-cart-shopping" tone="violet" />
                <x-stat-card label="Komplain" :value="$counts['complaints']" :note="$counts['open_complaints'].' belum selesai'" icon="fa-triangle-exclamation" :tone="$counts['open_complaints'] > 0 ? 'red' : 'teal'" data-complaint-count="{{ $counts['complaints'] }}" />
            </div>
            @if ($project->description)
                <section class="card" aria-label="Deskripsi proyek">
                    <h2 class="card-header"><span><i class="fa-regular fa-file-lines mr-2 text-muted" aria-hidden="true"></i>Deskripsi</span></h2>
                    <div class="card-body whitespace-pre-line break-words">{{ $project->description }}</div>
                </section>
            @endif
            @if ($canClose || $canReopen)
                <section class="card" aria-label="Penutupan proyek">
                    <h2 class="card-header">Penutupan proyek</h2>
                    <div class="card-body space-y-3">
                        @if ($barriers !== [])
                            <div id="project-barriers">
                                <p class="font-semibold text-warning">Belum dapat ditutup ({{ count($barriers) }})</p>
                                <ul>
                                    @foreach ($barriers as $barrier)
                                        <li><a class="link-action inline-flex min-h-11 items-center md:min-h-8" href="{{ match ($barrier['section']) {
                                            'orders' => route('projects.show', [$project, 'tab' => 'pesanan']),
                                            'shipments' => route('projects.show', [$project, 'tab' => 'kedatangan']),
                                            'stock' => route('projects.show', [$project, 'tab' => 'stok']),
                                            'complaints' => route('projects.show', [$project, 'tab' => 'komplain']),
                                            'returns' => route('returns.index', ['project_id' => $project->id]),
                                            'refunds' => route('returns.index', ['tab' => 'refunds', 'project_id' => $project->id]),
                                        } }}">{{ $barrier['message'] }}</a></li>
                                    @endforeach
                                </ul>
                            </div>
                        @elseif ($canClose)
                            <p class="text-muted">Tidak ada pesanan, barang, retur, refund, komplain, atau stok yang tertunda.</p>
                        @endif
                        @if ($canClose && $counts['orders'] > 0)
                            <p class="text-muted">Proyek hanya dapat dibatalkan bila semua pesanannya dibatalkan. Belum dibatalkan: {{ $counts['orders'] }}.</p>
                        @endif
                        <div class="flex flex-wrap gap-2">
                            @if ($canStockManage && in_array('stock', array_column($barriers, 'section'), true))
                                <button type="button" class="btn btn-secondary" data-project-action="stock/transfer-all" data-accept="Pindahkan semua"
                                    data-message="Pindahkan semua stok proyek yang tersedia ke stok umum? Stok yang masih dialokasikan ke pesanan tidak ikut.">Pindahkan semua stok</button>
                            @endif
                            @if ($canClose)
                                <button type="button" class="btn btn-primary" data-project-action="complete" data-accept="Selesaikan proyek"
                                    data-message="Selesaikan proyek ini? Semua data proyek terkunci, kecuali pemasukan pelanggan."
                                    @if ($barriers !== []) disabled aria-describedby="project-barriers" @endif>Selesaikan proyek</button>
                                <button type="button" class="btn btn-ghost text-danger" data-project-action="cancel" data-accept="Batalkan proyek" data-needs-reason
                                    data-message="Batalkan proyek ini? Semua data proyek terkunci, kecuali pemasukan pelanggan."
                                    @disabled($barriers !== [] || $counts['orders'] > 0)>Batalkan proyek</button>
                            @endif
                            @if ($canReopen)
                                <button type="button" class="btn btn-secondary" data-project-action="reopen" data-accept="Buka kembali" data-needs-reason
                                    data-message="Buka kembali proyek ini? Statusnya menjadi Berjalan dan datanya dapat diubah lagi.">Buka kembali proyek</button>
                            @endif
                        </div>
                    </div>
                </section>
            @endif
        </section>

        <section data-tab-panel="pesanan" class="space-y-4" hidden>
            @if ($canOrders)
                <x-data-table id="project-orders" :url="route('orders.data')" search-placeholder="Cari kode, invoice, perusahaan, PIC"
                    :columns="array_values(array_filter([
                        ['label' => 'Kode', 'key' => 'code'], ['label' => 'Perusahaan', 'key' => 'company_name'], 'PIC', 'Status', 'Checklist',
                        $canSeeAmounts ? ['label' => 'Total', 'align' => 'right'] : null,
                    ]))" empty="Belum ada pesanan.">
                    <x-slot:actions>
                        @if ($canCreateOrder)
                            <a href="{{ route('orders.create', $project) }}" class="btn btn-primary"><i class="fa-solid fa-plus" aria-hidden="true"></i> Buat Pesanan</a>
                        @endif
                    </x-slot:actions>
                </x-data-table>
            @else
                <p class="text-muted">Anda tidak memiliki izin melihat pesanan.</p>
            @endif
        </section>

        <section data-tab-panel="pengeluaran" class="space-y-4" hidden>
            @if ($canExpenses)
                <x-data-table id="project-expenses" :url="route('expenses.data')" search-placeholder="Cari kode, barang, keterangan, atau nominal"
                    :columns="array_values(array_filter([
                        ['label' => 'Kode', 'key' => 'code'], ['label' => 'Tanggal', 'key' => 'expense_date'], 'Nama Item', 'Keterangan', 'Rincian',
                        $canSeeAmounts ? ['label' => 'Biaya langsung', 'align' => 'right'] : null,
                        $canSeeAmounts ? ['label' => 'Nominal', 'key' => 'amount', 'align' => 'right'] : null,
                    ]))" empty="Belum ada pengeluaran.">
                    <x-slot:actions>
                        @if ($canSeeAmounts && ! $project->isLocked())
                            <a href="{{ route('expenses.create', ['project_id' => $project->id]) }}" class="btn btn-primary"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Pengeluaran</a>
                        @endif
                    </x-slot:actions>
                </x-data-table>
                @if ($canSeeAmounts)
                    <p class="text-right font-semibold" aria-live="polite" data-expense-summary></p>
                @endif
            @else
                <p class="text-muted">Anda tidak memiliki izin melihat pengeluaran.</p>
            @endif
        </section>

        <section data-tab-panel="kedatangan" class="space-y-4" hidden>
            @if ($canReceipts)
                <x-data-table id="project-shipments" :url="route('shipments.data')" search-placeholder="Cari barang"
                    :selectable="true"
                    :columns="[
            ['label' => 'Barang', 'key' => 'name'], 'Penerimaan', 'Status', 'Aksi',
        ]" empty="Belum ada barang yang dibeli dengan rincian.">
                    <x-slot:bulk>
                        <button type="button" class="btn btn-primary btn-sm" data-shipment-bulk-receive>
                            <i class="fa-solid fa-check-double" aria-hidden="true"></i> Terima semua sisa terpilih
                        </button>
                    </x-slot:bulk>
                    <x-slot:filters>
                        <select data-filter="pending" class="input filter" aria-label="Filter kelengkapan">
                <option value="">Semua barang</option>
                <option value="1">Belum lengkap</option>
            </select>
                    </x-slot:filters>
                </x-data-table>
                <x-receipt-modal :can-return="$canReturns" />
            @else
                <p class="text-muted">Anda tidak memiliki izin mencatat kedatangan.</p>
            @endif
        </section>

        <section data-tab-panel="stok" class="space-y-4" hidden>
            @if ($canStock)
                <x-data-table id="project-stock" :url="route('inventory.data')" search-placeholder="Cari nama barang"
                    :columns="[
                        ['label' => 'Barang', 'key' => 'name'],
                        ['label' => 'Fisik', 'key' => 'qty_on_hand', 'align' => 'right'],
                        ['label' => 'Dialokasikan', 'key' => 'qty_reserved', 'align' => 'right'],
                        ['label' => 'Tersedia', 'align' => 'right'],
                        ...($canSeeAmounts ? [['label' => 'Harga modal', 'align' => 'right'], ['label' => 'Nilai', 'align' => 'right']] : []),
                        ...($canStockManage || $canStockAdjust ? ['Aksi'] : []),
                    ]" empty="Belum ada stok pada proyek ini.">
                    <x-slot:filters>
                        <select data-filter="available" class="input filter" aria-label="Filter ketersediaan">
                        <option value="">Semua stok</option>
                        <option value="1">Hanya tersedia</option>
                    </select>
                    </x-slot:filters>
                    <x-slot:actions>
                        @if ($canStockManage && in_array('stock', array_column($barriers, 'section'), true))
                            <button type="button" class="btn btn-secondary" data-project-action="stock/transfer-all" data-accept="Pindahkan semua"
                                data-message="Pindahkan semua stok proyek yang tersedia ke stok umum? Stok yang masih dialokasikan ke pesanan tidak ikut.">Pindahkan semua stok</button>
                        @endif
                        @if ($canStockAdjust)
                            <button type="button" class="btn btn-primary" data-stock-manual><i class="fa-solid fa-plus" aria-hidden="true"></i> Stok manual</button>
                        @endif
                    </x-slot:actions>
                </x-data-table>
                <x-stock-modals :project="$project" :can-manage="$canStockManage" :can-adjust="$canStockAdjust" />
            @else
                <p class="text-muted">Anda tidak memiliki izin melihat stok.</p>
            @endif
        </section>

        <section data-tab-panel="retur" class="space-y-6" hidden>
            @if ($canReturns)
                <x-data-table id="project-returns" :url="route('returns.data')" search-placeholder="Cari kode retur"
                    :columns="[
                        ['label' => 'Kode', 'key' => 'code'], ['label' => 'Tanggal', 'key' => 'return_date'], 'Jenis', 'Barang',
                        ['label' => 'Qty', 'key' => 'qty', 'align' => 'right'], 'Penyelesaian',
                        ...($canSeeAmounts ? [['label' => 'Nilai', 'align' => 'right']] : []), 'Status',
                    ]" empty="Belum ada retur pada proyek ini.">
                    @unless ($project->isLocked())
                        <x-slot:actions>
                            <button type="button" class="btn btn-primary" data-return-create="supplier"><i class="fa-solid fa-plus" aria-hidden="true"></i> Catat retur</button>
                        </x-slot:actions>
                    @endunless
                </x-data-table>
            @endif
            @if ($canRefunds)
                <x-data-table id="project-refunds" :url="route('refunds.data')" search-placeholder="Cari kode refund"
                    :columns="[
                        ['label' => 'Kode', 'key' => 'code'], 'Retur', 'Jenis', 'Arah',
                        ...($canSeeAmounts ? [['label' => 'Nominal', 'key' => 'amount', 'align' => 'right']] : []), 'Status', 'Aksi',
                    ]" empty="Belum ada refund pada proyek ini.">
                    @if ($canSeeAmounts && ! $project->isLocked())
                        <x-slot:actions>
                            <button type="button" class="btn btn-secondary" data-refund-create>Refund tanpa retur</button>
                        </x-slot:actions>
                    @endif
                </x-data-table>
            @endif
            @if ($canReturns || $canRefunds)
                <x-return-modals :projects="[$project]" :can-returns="$canReturns" :can-refunds="$canRefunds" :can-see-amounts="$canSeeAmounts" />
            @else
                <p class="text-muted">Anda tidak memiliki izin mengelola retur dan refund.</p>
            @endif
        </section>

        <section data-tab-panel="komplain" class="space-y-4" hidden>
            <x-data-table id="project-complaints" :url="route('projects.complaints.index', $project)" search-placeholder="Cari isi, penyelesaian, atau pesanan"
                :columns="[
                    ['label' => 'Tanggal', 'key' => 'complaint_date'], 'Pesanan', 'Isi komplain', ['label' => 'Status', 'key' => 'status'], 'Penyelesaian',
                    ...($canComplaints ? ['Aksi'] : []),
                ]" empty="Tidak ada komplain.">
                <x-slot:filters>
                    <select data-filter="status" class="input sm:!w-auto" aria-label="Status komplain">
                        <option value="">Semua status</option>
                        <option value="baru">Baru</option>
                        <option value="ditangani">Ditangani</option>
                        <option value="selesai">Selesai</option>
                    </select>
                </x-slot:filters>
                @if ($canComplaints)
                    <x-slot:actions>
                        <button type="button" class="btn btn-primary" data-complaint-create><i class="fa-solid fa-plus" aria-hidden="true"></i> Catat komplain</button>
                    </x-slot:actions>
                @endif
            </x-data-table>
            @if ($canComplaints)
                <x-modal id="complaint-modal" title="Catat komplain">
                    <form id="complaint-form" method="POST" action="{{ route('projects.complaints.store', $project) }}" class="space-y-3" data-dirty-guard novalidate>
                        <div class="space-y-3" data-complaint-new>
                            <x-form-field id="complaint-order" name="order_id" label="Pesanan" type="select" :options="['' => 'Tanpa pesanan'] + $complaintOrders->all()" />
                            <x-form-field id="complaint-date" name="complaint_date" label="Tanggal" type="date" :value="today()->toDateString()" :required="true" />
                            <x-form-field id="complaint-description" name="description" label="Isi komplain" type="textarea" :required="true" />
                        </div>
                        <p class="break-words whitespace-pre-line" data-complaint-text hidden></p>
                        <x-form-field id="complaint-status" name="status" label="Status" type="select" :options="['baru' => 'Baru', 'ditangani' => 'Ditangani', 'selesai' => 'Selesai']" />
                        <x-form-field id="complaint-resolution" name="resolution" label="Penyelesaian" type="textarea" help="Wajib diisi bila status Selesai." />
                        <button type="submit" class="btn btn-primary w-full sm:w-auto"><span data-label>Simpan</span></button>
                    </form>
                </x-modal>
            @endif
        </section>

        <section data-tab-panel="kerugian" class="space-y-4" hidden>
            @if ($canLosses)
                <x-data-table id="project-losses" :url="route('projects.losses.index', $project)" search-placeholder="Cari kode atau barang"
                    :columns="[
                        ['label' => 'Kode', 'key' => 'code'], ['label' => 'Tanggal', 'key' => 'incident_date'], 'Jenis', 'Barang',
                        ['label' => 'Qty', 'key' => 'qty', 'align' => 'right'],
                        ...($canSeeAmounts ? [['label' => 'Nilai', 'key' => 'amount', 'align' => 'right']] : []), 'Status',
                    ]" empty="Belum ada kerugian pada proyek ini.">
                    @unless ($project->isLocked())
                        <x-slot:actions>
                            <button type="button" class="btn btn-primary" data-loss-create><i class="fa-solid fa-plus" aria-hidden="true"></i> Lapor kerusakan</button>
                        </x-slot:actions>
                    @endunless
                </x-data-table>
                @unless ($project->isLocked())
                    <x-loss-modal :project="$project" :lots="$damageLots" :can-manage="$canManageLosses" :can-see-amounts="$canSeeAmounts" />
                @endunless
            @else
                <p class="text-muted">Anda tidak memiliki izin melihat kerugian.</p>
            @endif
        </section>

        @if ($canProfit)
            <section data-tab-panel="profit" class="space-y-4" hidden>
                <div class="flex flex-wrap items-end gap-2">
                    <div>
                        <label for="profit-from" class="label">Dari</label>
                        <input id="profit-from" type="date" class="input" data-profit-period>
                    </div>
                    <div>
                        <label for="profit-to" class="label">Sampai</label>
                        <input id="profit-to" type="date" class="input" data-profit-period>
                    </div>
                </div>
                <div id="profit-content" class="space-y-4" aria-live="polite"
                    data-finance-url="{{ $canFinance ? route('financial-reports.index', ['project_id' => $project->id]) : '' }}"></div>
            </section>
        @endif
    </div>
@endsection