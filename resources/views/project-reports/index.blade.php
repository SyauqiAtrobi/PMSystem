@extends('layouts.dashboard')

@section('title', 'Profit Proyek')
@php
    $page = 'project-reports';
    $heading = 'Profit Proyek';
@endphp

@section('content')
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4" id="profit-summary" aria-live="polite">
        @foreach ([
            'goods_revenue' => ['Pendapatan Barang', 'fa-box-open', 'teal'],
            'shipping_revenue' => ['Ongkir Invoice', 'fa-truck', 'brand'],
            'tax_revenue' => ['Tax', 'fa-percent', 'brand'],
            'revenue' => ['Total Pendapatan', 'fa-arrow-trend-up', 'teal'],
            'purchase_cost' => ['Pengeluaran Barang + Ongkir Supp', 'fa-receipt', 'amber'],
            'goods_profit' => ['Profit Barang', 'fa-chart-line', 'brand'],
            'shipping_profit' => ['Selisih Ongkir Client', 'fa-truck-fast', 'amber'],
            'project_result' => ['Hasil Proyek', 'fa-scale-balanced', 'brand'],
        ] as $key => [$label, $icon, $tone])
            <div class="stat-card" data-tone="{{ $tone }}" data-spotlight>
                <span class="stat-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span>
                <span class="stat-label">{{ $label }}</span>
                <span class="stat-value !text-lg break-words sm:!text-xl" data-summary="{{ $key }}">—</span>
                @if ($key === 'goods_profit')
                    <span class="text-label text-muted" data-summary-margin></span>
                @endif
            </div>
        @endforeach
    </div>

    <x-data-table id="project-reports-table" :url="route('project-reports.data')" search-placeholder="Cari kode atau nama"
        :columns="[
            ['label' => 'Proyek', 'key' => 'name'],
            'Status',
            ['label' => 'Nilai Barang', 'align' => 'right'],
            ['label' => 'Ongkir', 'align' => 'right'],
            ['label' => 'Tax', 'align' => 'right'],
            ['label' => 'Pengeluaran Barang', 'align' => 'right'],
            ['label' => 'Profit Barang', 'align' => 'right'],
            ['label' => 'Selisih Ongkir', 'align' => 'right'],
            ['label' => 'Kerugian', 'align' => 'right'],
            ['label' => 'Hasil Proyek', 'align' => 'right'],
        ]" empty="Tidak ada proyek pada filter ini.">
        <x-slot:filters>
            <select data-filter="status" class="input filter" aria-label="Status">
                <option value="">Semua status</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>
            <input id="profit-from" type="date" data-filter="from" class="input filter" aria-label="Dari tanggal">
            <input id="profit-to" type="date" data-filter="to" class="input filter" aria-label="Sampai tanggal">
        </x-slot:filters>
    </x-data-table>
    <p class="order-alert mt-4" data-tone="info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Profit Barang = Nilai Barang − Pengeluaran Barang (+ ongkir supplier). Selisih Ongkir = Ongkir di Invoice − Ongkir Aktual Kurir (pengiriman final ke client). Hasil Proyek = Profit Barang + Selisih Ongkir − Kerugian.</span></p>
@endsection
