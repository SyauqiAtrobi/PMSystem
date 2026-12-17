@extends('layouts.dashboard')

@section('title', 'Stok')
@php
    $page = 'inventory';
    $heading = 'Stok';
    $right = fn (string $label, ?string $key = null) => ['label' => $label, 'key' => $key, 'align' => 'right'];
    $amounts = $canSeeAmounts ? [$right('Harga modal'), $right('Nilai')] : [];
    $actions = $canManage || $canAdjust ? ['Aksi'] : [];
    $quantities = [$right('Fisik', 'qty_on_hand'), $right('Dialokasikan', 'qty_reserved'), $right('Tersedia')];
    $current = in_array(request('tab'), ['project', 'movements'], true) ? request('tab') : 'general';
@endphp

@section('content')
    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3" aria-live="polite" data-stock-summary @if ($current === 'movements') hidden @endif>
        <x-stat-card label="Jumlah lot" value="—" icon="fa-boxes-stacked" tone="brand" data-stock-lots />
        <x-stat-card label="Qty tersedia" value="—" icon="fa-box-open" tone="teal" data-stock-available />
        @if ($canSeeAmounts)
            <x-stat-card class="col-span-2 sm:col-span-1" label="Nilai persediaan" value="—" icon="fa-wallet" tone="amber" data-stock-value />
        @endif
    </div>

    <x-tabs :tabs="['general' => 'Stok Umum', 'project' => 'Stok Proyek', 'movements' => 'Riwayat']" :current="$current" />

    @php
        $stockCategories = ['Bahan Baku', 'Packaging', 'Aksesoris', 'Merchandise', 'Printing', 'ATK', 'Lainnya'];
    @endphp
    @foreach (['general' => 'Asal proyek', 'project' => 'Proyek'] as $tab => $projectColumn)
        <section data-tab-panel="{{ $tab }}" class="mt-4" @if ($current !== $tab) hidden @endif>
            <x-data-table id="stock-{{ $tab }}" :url="route('inventory.data')" search-placeholder="Cari nama barang, SKU, kategori"
                :columns="[['label' => 'Barang', 'key' => 'name'], ['label' => 'SKU', 'key' => 'sku'], ['label' => 'Kategori', 'key' => 'category'], $projectColumn, ...$quantities, ...$amounts, ...$actions]"
                :empty="$tab === 'general' ? 'Belum ada stok umum.' : 'Belum ada stok proyek.'">
                <x-slot:filters>
                    @if ($tab === 'project')
                        <select data-filter="project_id" class="input filter" aria-label="Filter proyek">
                            <option value="">Semua proyek</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                            @endforeach
                        </select>
                    @endif
                    <select data-filter="category" class="input filter" aria-label="Filter kategori">
                        <option value="">Semua kategori</option>
                        @foreach ($stockCategories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                    <select data-filter="available" class="input filter" aria-label="Filter ketersediaan">
                        <option value="">Semua stok</option>
                        <option value="1">Hanya tersedia</option>
                    </select>
                </x-slot:filters>
                @if ($canAdjust)
                    <x-slot:actions>
                        <button type="button" class="btn btn-primary" data-stock-manual><i class="fa-solid fa-plus" aria-hidden="true"></i> Stok manual</button>
                    </x-slot:actions>
                @endif
            </x-data-table>
        </section>
    @endforeach

    <section data-tab-panel="movements" class="mt-4 space-y-3" @if ($current !== 'movements') hidden @endif>
        @if ($lot)
            <p class="order-alert items-center justify-between" data-tone="info" data-lot-filter>
                <span><i class="fa-solid fa-filter" aria-hidden="true"></i> Riwayat lot #{{ $lot->id }}: <strong>{{ $lot->name }}</strong></span>
                <a class="link-action" href="{{ route('inventory.index', ['tab' => 'movements']) }}">Tampilkan semua</a>
            </p>
        @endif
        <x-data-table id="movements-table" :url="route('inventory.movements')" search-placeholder="Cari barang atau catatan"
            :columns="['Tanggal', 'Jenis', 'Barang', $right('Qty'), ...($canSeeAmounts ? [$right('Nilai')] : []), 'Proyek', 'Sumber', 'Oleh']"
            empty="Belum ada riwayat stok.">
            <x-slot:filters>
                <select data-filter="type" class="input filter" aria-label="Filter jenis">
                    <option value="">Semua jenis</option>
                    @foreach ($movementTypes as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </select>
                <select data-filter="project_id" class="input filter" aria-label="Filter proyek">
                    <option value="">Semua proyek</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                    @endforeach
                </select>
                @foreach (['from' => 'Dari tanggal', 'to' => 'Sampai tanggal'] as $name => $label)
                    <input id="movement-{{ $name }}" type="date" class="input filter" data-filter="{{ $name }}" aria-label="{{ $label }}">
                @endforeach
            </x-slot:filters>
        </x-data-table>
    </section>

    <x-stock-modals :projects="$projects" :can-manage="$canManage" :can-adjust="$canAdjust" />
@endsection
