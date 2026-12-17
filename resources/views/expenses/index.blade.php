@extends('layouts.dashboard')

@section('title', 'Pengeluaran')
@php
    $page = 'expenses-index';
    $heading = 'Pengeluaran';
    $columns = array_values(array_filter([
        ['label' => 'Kode', 'key' => 'code'],
        ['label' => 'Tanggal', 'key' => 'expense_date'],
        'Proyek',
        'Nama Item',
        'Keterangan',
        'Rincian',
        $canSeeAmounts ? ['label' => 'Biaya langsung', 'align' => 'right'] : null,
        $canSeeAmounts ? ['label' => 'Nominal', 'key' => 'amount', 'align' => 'right'] : null,
        $canSeeAmounts ? 'Aksi' : null,
    ]));
@endphp

@section('content')
    @if ($canSeeAmounts)
        <div class="mb-4 grid grid-cols-2 gap-3" aria-live="polite">
            <x-stat-card label="Total aktif" value="—" icon="fa-wallet" tone="brand" data-expense-total />
            <x-stat-card label="Biaya langsung" value="—" icon="fa-receipt" tone="amber" data-expense-direct />
        </div>
    @endif

    <x-data-table id="expenses-table" :url="route('expenses.data')" search-placeholder="Cari kode, barang, keterangan, atau nominal"
        :columns="$columns" empty="Belum ada pengeluaran.">
        <x-slot:actions>
            @if ($canSeeAmounts)
                <a href="{{ route('expenses.create') }}" class="btn btn-primary">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Pengeluaran
                </a>
            @endif
        </x-slot:actions>
        <x-slot:filters>
            <select data-filter="project_id" class="input filter" aria-label="Filter proyek">
                <option value="">Semua proyek</option>
                <option value="general">Tanpa proyek (Stok / R&amp;D / Kantor)</option>
                @foreach ($projects as $project)
                    <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                @endforeach
            </select>
            <select data-filter="category" class="input filter" aria-label="Filter kategori">
                <option value="">Semua kategori</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                @endforeach
            </select>
            <input type="date" data-filter="from" class="input filter" aria-label="Dari tanggal">
            <input type="date" data-filter="to" class="input filter" aria-label="Sampai tanggal">
            <select data-filter="voided" class="input filter" aria-label="Filter pembatalan">
                <option value="">Aktif</option>
                <option value="1">Dibatalkan</option>
                <option value="all">Semua</option>
            </select>
        </x-slot:filters>
    </x-data-table>
@endsection
