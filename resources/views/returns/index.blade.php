@extends('layouts.dashboard')

@section('title', 'Retur & Refund')
@php
    $page = 'returns';
    $heading = 'Retur & Refund';
    $tabs = array_filter(['returns' => $canReturns ? 'Retur' : null, 'refunds' => $canRefunds ? 'Refund' : null]);
    $currentTab = array_key_exists((string) request('tab'), $tabs) ? request('tab') : array_key_first($tabs);
@endphp

@section('content')
    <x-tabs :tabs="$tabs" :current="$currentTab" />

    @if ($canReturns)
        <section data-tab-panel="returns" class="space-y-4" @if ($currentTab !== 'returns') hidden @endif>
            <x-data-table id="returns-table" :url="route('returns.data')" search-placeholder="Cari kode"
                :columns="[
                    ['label' => 'Kode', 'key' => 'code'], ['label' => 'Tanggal', 'key' => 'return_date'], 'Jenis', 'Proyek', 'Barang',
                    ['label' => 'Qty', 'key' => 'qty', 'align' => 'right'], 'Penyelesaian',
                    ...($canSeeAmounts ? [['label' => 'Nilai', 'align' => 'right']] : []), 'Status', 'Aksi',
                ]" empty="Belum ada retur.">
                <x-slot:filters>
                    <select data-filter="type" class="input filter" aria-label="Jenis retur">
                        <option value="">Semua jenis</option>
                        <option value="supplier">Supplier</option>
                        <option value="pelanggan">Pelanggan</option>
                    </select>
                    <select data-filter="project_id" class="input filter" aria-label="Proyek">
                        <option value="">Semua proyek</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                        @endforeach
                    </select>
                    <select data-filter="status" class="input filter" aria-label="Status retur">
                        <option value="">Semua status</option>
                        <option value="diproses">Diproses</option>
                        <option value="selesai">Selesai</option>
                        <option value="dibatalkan">Dibatalkan</option>
                    </select>
                </x-slot:filters>
                <x-slot:actions>
                    <button type="button" class="btn btn-primary" data-return-create="supplier"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Catat retur</button>
                </x-slot:actions>
            </x-data-table>
        </section>
    @endif

    @if ($canRefunds)
        <section data-tab-panel="refunds" class="space-y-4" @if ($currentTab !== 'refunds') hidden @endif>
            <x-data-table id="refunds-table" :url="route('refunds.data')" search-placeholder="Cari kode"
                :columns="[
                    ['label' => 'Kode', 'key' => 'code'], 'Proyek', 'Retur', 'Jenis', 'Arah',
                    ...($canSeeAmounts ? [['label' => 'Nominal', 'key' => 'amount', 'align' => 'right']] : []), 'Status', 'Aksi',
                ]" empty="Belum ada refund.">
                <x-slot:filters>
                    <select data-filter="project_id" class="input filter" aria-label="Proyek">
                        <option value="">Semua proyek</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                        @endforeach
                    </select>
                    <select data-filter="status" class="input filter" aria-label="Status refund">
                        <option value="">Semua status</option>
                        <option value="diproses">Diproses</option>
                        <option value="terealisasi">Terealisasi</option>
                        <option value="dibatalkan">Dibatalkan</option>
                    </select>
                    <select data-filter="direction" class="input filter" aria-label="Arah refund">
                        <option value="">Semua arah</option>
                        <option value="masuk">Masuk</option>
                        <option value="keluar">Keluar</option>
                    </select>
                </x-slot:filters>
                @if ($canSeeAmounts)
                    <x-slot:actions>
                        <button type="button" class="btn btn-secondary" data-refund-create><i class="fa-solid fa-hand-holding-dollar" aria-hidden="true"></i> Refund tanpa retur</button>
                    </x-slot:actions>
                @endif
            </x-data-table>
        </section>
    @endif

    <x-return-modals :projects="$projects" :can-returns="$canReturns" :can-refunds="$canRefunds" :can-see-amounts="$canSeeAmounts" />
@endsection
