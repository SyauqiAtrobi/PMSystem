@extends('layouts.dashboard')

@section('title', 'Keuangan')
@php
    $page = 'finance';
    $heading = 'Laporan Keuangan';
    $formProjects = $projects->whereNull('archived_at')->mapWithKeys(fn ($project) => [$project->id => $project->code.' · '.$project->name]);
@endphp

@section('content')
    <div class="mb-4 grid gap-3 sm:grid-cols-3" id="finance-summary" aria-live="polite">
        @foreach ([
            'income' => ['Kas masuk', 'fa-arrow-down', 'teal'],
            'expense' => ['Kas keluar', 'fa-arrow-up', 'red'],
            'net' => ['Selisih kas', 'fa-scale-balanced', 'brand'],
        ] as $key => [$label, $icon, $tone])
            <div class="stat-card" data-tone="{{ $tone }}" data-spotlight>
                <span class="stat-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span>
                <span class="stat-label">{{ $label }}</span>
                <span class="stat-value" data-summary="{{ $key }}">—</span>
                <span class="text-label text-muted" data-summary-note="{{ $key }}"></span>
            </div>
        @endforeach
    </div>

    <x-data-table id="finance-table" :url="route('financial-reports.data')" search-placeholder="Cari kode atau keterangan"
        :columns="[
            ['label' => 'Kode', 'key' => 'code'], ['label' => 'Tanggal', 'key' => 'date'], 'Sumber', 'Proyek', 'Keterangan',
            ['label' => 'Nominal', 'key' => 'amount', 'align' => 'right'], ...($canManage ? ['Aksi'] : []),
        ]" empty="Tidak ada transaksi pada filter ini.">
        <x-slot:filters>
            <select data-filter="project_id" class="input filter" aria-label="Proyek">
                <option value="">Semua proyek</option>
                @foreach ($projects as $project)
                    <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                @endforeach
            </select>
            <select data-filter="source" class="input filter" aria-label="Sumber">
                <option value="">Semua sumber</option>
                <option value="proyek">Proyek</option>
                <option value="umum">Transaksi Umum</option>
                <option value="refund">Refund</option>
            </select>
            <select data-filter="type" class="input filter" aria-label="Jenis">
                <option value="">Masuk dan keluar</option>
                <option value="masuk">Masuk</option>
                <option value="keluar">Keluar</option>
            </select>
            <select data-filter="category_id" class="input filter" aria-label="Kategori">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }} ({{ $category->type->label() }})</option>
                @endforeach
            </select>
            <input id="finance-from" type="date" data-filter="from" class="input filter" aria-label="Dari tanggal">
            <input id="finance-to" type="date" data-filter="to" class="input filter" aria-label="Sampai tanggal">
        </x-slot:filters>
        @if ($canManage)
            <x-slot:actions>
                <button type="button" class="btn btn-secondary" data-category-open><i class="fa-solid fa-tags" aria-hidden="true"></i> Kategori</button>
                <button type="button" class="btn btn-primary" data-finance-create><i class="fa-solid fa-receipt" aria-hidden="true"></i> Catat transaksi</button>
            </x-slot:actions>
        @endif
    </x-data-table>

    @if ($canManage)
        <x-modal id="finance-modal" title="Catat transaksi">
            <form id="finance-form" method="POST" action="{{ route('financial-transactions.store') }}" class="space-y-3" data-dirty-guard novalidate>
                <x-form-field id="finance-type" name="type" label="Jenis" type="select" :required="true"
                    :options="['masuk' => 'Pemasukan', 'keluar' => 'Pengeluaran umum']" />
                <x-searchable-select id="finance-project" name="project_id" label="Proyek" placeholder="Tanpa proyek">
                    <option value="">Tanpa proyek</option>
                    @foreach ($formProjects as $value => $text)
                        <option value="{{ $value }}">{{ $text }}</option>
                    @endforeach
                </x-searchable-select>
                <div class="order-alert flex-col" data-tone="warning" data-finance-redirect role="status" hidden>
                    <p><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Pengeluaran proyek dicatat lewat modul Pengeluaran, agar tidak tercatat dua kali.</p>
                    @if ($canRecordExpense)
                        <a class="btn btn-secondary" href="{{ route('expenses.create') }}">Buka form Pengeluaran</a>
                    @endif
                </div>
                <div class="space-y-3" data-finance-fields>
                    <div data-finance-order>
                        <x-searchable-select id="finance-order" name="order_id" label="Pesanan" placeholder="Tanpa pesanan">
                            <option value="">Tanpa pesanan</option>
                            @foreach ($orders as $order)
                                <option value="{{ $order->id }}" data-project="{{ $order->project_id }}">{{ $order->code }}</option>
                            @endforeach
                        </x-searchable-select>
                    </div>
                    <x-searchable-select id="finance-category" name="category_id" label="Kategori" placeholder="Pilih kategori" :required="true" />
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-form-field id="finance-date" name="transaction_date" label="Tanggal" type="date" :value="today()->toDateString()" :required="true" />
                        <x-money-input id="finance-amount" name="amount" label="Nominal" :required="true" />
                    </div>
                    <x-form-field id="finance-description" name="description" label="Keterangan" type="textarea" :required="true" />
                    <ul class="space-y-1" data-finance-files></ul>
                    <x-file-dropzone label="Bukti" accept="image/jpeg,image/png,image/webp,application/pdf" :max-mb="\App\Models\Setting::uploadLimitMb()" />
                    <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan</span></button>
                </div>
            </form>
        </x-modal>

        <x-modal id="category-modal" title="Kategori keuangan">
            <form id="category-form" method="POST" action="{{ route('financial-categories.store') }}" class="space-y-3 border-b border-line pb-4" novalidate>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-form-field id="category-name" name="name" label="Nama kategori baru" :required="true" />
                    <x-form-field id="category-type" name="type" label="Jenis" type="select" :required="true"
                        :options="['masuk' => 'Pemasukan', 'keluar' => 'Pengeluaran umum']" />
                </div>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus" aria-hidden="true"></i> <span data-label>Tambah</span></button>
            </form>
            <p class="order-alert my-3" data-tone="info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Kategori nonaktif tidak dapat dipilih pada transaksi baru, tetapi riwayatnya tetap ada.</span></p>
            <div id="category-list" class="space-y-3" data-url="{{ route('financial-categories.index') }}"></div>
        </x-modal>
    @endif
@endsection
