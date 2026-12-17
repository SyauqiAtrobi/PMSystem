@extends('layouts.dashboard')

@section('title', 'Kedatangan Barang')
@php
    $page = 'shipments';
    $heading = 'Kedatangan Barang';
@endphp

@section('content')
    <div class="mb-4 grid grid-cols-2 gap-3" aria-live="polite">
        <x-stat-card label="Menunggu kedatangan" value="—" icon="fa-truck-fast" tone="amber" data-shipment-waiting />
        <x-stat-card label="Total barang" value="—" icon="fa-boxes-stacked" tone="brand" data-shipment-total />
    </div>

    <x-data-table id="shipments-table" :url="route('shipments.data')" search-placeholder="Cari barang"
        :selectable="true"
        :columns="[
            ['label' => 'Barang', 'key' => 'name'], 'Proyek', 'Penerimaan', 'Status', 'Aksi',
        ]" empty="Belum ada barang yang dibeli dengan rincian.">
        <x-slot:bulk>
            <button type="button" class="btn btn-primary btn-sm" data-shipment-bulk-receive>
                <i class="fa-solid fa-check-double" aria-hidden="true"></i> Terima semua sisa terpilih
            </button>
        </x-slot:bulk>
        <x-slot:filters>
            <select data-filter="project_id" class="input filter" aria-label="Filter proyek">
                <option value="">Semua proyek</option>
                @foreach ($projects as $project)
                    <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                @endforeach
            </select>
            <select data-filter="pending" class="input filter" aria-label="Filter kelengkapan">
                <option value="">Semua barang</option>
                <option value="1">Belum lengkap</option>
            </select>
        </x-slot:filters>
    </x-data-table>

    <x-receipt-modal :can-return="$canReturn ?? false" />
@endsection
