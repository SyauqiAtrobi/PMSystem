@extends('layouts.dashboard')

@section('title', 'Profit Proyek')
@php
    $page = 'project-reports';
    $heading = 'Profit Proyek';
@endphp

@section('content')
    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-3" id="profit-summary" aria-live="polite">
        @foreach ([
            'revenue' => ['Pendapatan', 'fa-arrow-trend-up', 'teal'],
            'hpp' => ['HPP', 'fa-boxes-stacked', 'amber'],
            'gross_profit' => ['Profit kotor', 'fa-chart-line', 'brand'],
            'direct_cost' => ['Biaya langsung', 'fa-receipt', 'amber'],
            'losses' => ['Kerugian', 'fa-triangle-exclamation', 'red'],
            'project_result' => ['Hasil proyek', 'fa-scale-balanced', 'brand'],
        ] as $key => [$label, $icon, $tone])
            <div class="stat-card" data-tone="{{ $tone }}" data-spotlight>
                <span class="stat-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span>
                <span class="stat-label">{{ $label }}</span>
                <span class="stat-value !text-lg break-words sm:!text-2xl" data-summary="{{ $key }}">—</span>
                @if ($key === 'gross_profit')
                    <span class="text-label text-muted" data-summary-margin></span>
                @endif
            </div>
        @endforeach
    </div>

    <x-data-table id="project-reports-table" :url="route('project-reports.data')" search-placeholder="Cari kode atau nama"
        :columns="[
            ['label' => 'Proyek', 'key' => 'name'], 'Status', ['label' => 'Pendapatan', 'align' => 'right'], ['label' => 'HPP', 'align' => 'right'],
            ['label' => 'Profit kotor', 'align' => 'right'], ['label' => 'Biaya langsung', 'align' => 'right'],
            ['label' => 'Kerugian', 'align' => 'right'], ['label' => 'Hasil proyek', 'align' => 'right'],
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
    <p class="order-alert mt-4" data-tone="info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Periode memakai tanggal tiap kejadian: pesanan selesai, pemakaian stok, retur, nota, dan kerugian. Buka proyek untuk melihat rincian angka.</span></p>
@endsection
