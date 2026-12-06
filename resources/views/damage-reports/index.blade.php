@extends('layouts.dashboard')

@section('title', 'Kerusakan')
@php
    $page = 'damage-reports';
    $heading = 'Kerusakan';
@endphp

@section('content')
    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3" aria-live="polite">
        <x-stat-card label="Total laporan" value="—" icon="fa-triangle-exclamation" tone="brand" data-loss-total />
        <x-stat-card label="Menunggu verifikasi" value="—" icon="fa-hourglass-half" tone="amber" data-loss-waiting />
        @if ($canSeeAmounts)
            <x-stat-card class="col-span-2 sm:col-span-1" label="Kerugian terverifikasi" value="—" icon="fa-wallet" tone="red" data-loss-verified />
        @endif
    </div>

    <x-data-table id="damage-reports-table" :url="route('damage-reports.data')" search-placeholder="Cari kode atau barang"
        :columns="[
            ['label' => 'Kode', 'key' => 'code'], ['label' => 'Tanggal', 'key' => 'incident_date'], 'Proyek', 'Barang',
            ['label' => 'Qty', 'key' => 'qty', 'align' => 'right'],
            ...($canSeeAmounts ? [['label' => 'Nilai', 'key' => 'amount', 'align' => 'right']] : []), 'Pelapor', 'Status', 'Aksi',
        ]" empty="Belum ada kerusakan.">
        <x-slot:filters>
            <select data-filter="project_id" class="input filter" aria-label="Proyek">
                <option value="">Semua proyek</option>
                @foreach ($projects as $project)
                    <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                @endforeach
            </select>
            <select data-filter="status" class="input filter" aria-label="Status">
                <option value="">Semua status</option>
                @foreach (\App\Enums\LossStatus::cases() as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>
            <input id="loss-from" type="date" data-filter="from" class="input filter" aria-label="Dari tanggal">
            <input id="loss-to" type="date" data-filter="to" class="input filter" aria-label="Sampai tanggal">
        </x-slot:filters>
        <x-slot:actions>
            <button type="button" class="btn btn-primary" data-loss-create><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Lapor kerusakan</button>
        </x-slot:actions>
    </x-data-table>

    <x-loss-modal :projects="$projects" :lots="$lots" :can-manage="$canManage" :can-see-amounts="$canSeeAmounts" />
@endsection
