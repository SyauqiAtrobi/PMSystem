@extends('layouts.dashboard')

@section('title', 'Pesanan')
@php
    $page = 'orders-index';
    $heading = 'Pesanan';
    $columns = array_values(array_filter([
        ['label' => 'Kode', 'key' => 'code'],
        ['label' => 'Perusahaan', 'key' => 'company_name'],
        ['label' => 'PIC', 'key' => 'pic_name'],
        'Proyek',
        ['label' => 'Status', 'key' => 'status'],
        'Checklist',
        $canSeeAmounts ? ['label' => 'Total', 'align' => 'right'] : null,
        $canCreate ? 'Aksi' : null,
    ]));
    $openProjects = $projects->filter(fn ($project) => ! $project->isLocked() && $project->archived_at === null);
@endphp

@section('content')
    <x-data-table id="orders-table" :url="route('orders.data')" search-placeholder="Cari kode, invoice, perusahaan, PIC"
        :selectable="true"
        :columns="$columns" empty="Belum ada pesanan.">
        <x-slot:bulk>
            <button type="button" class="btn btn-secondary btn-sm" data-order-bulk="advance"><i class="fa-solid fa-forward-step" aria-hidden="true"></i> Lanjut Status</button>
            <button type="button" class="btn btn-secondary btn-sm" data-order-bulk="invoice_sent"><i class="fa-solid fa-file-invoice" aria-hidden="true"></i> Tandai Invoice Terkirim</button>
            <button type="button" class="btn btn-secondary btn-sm" data-order-bulk="physical_invoice_sent"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Invoice Fisik Terkirim</button>
            <button type="button" class="btn btn-primary btn-sm" data-order-bulk-labels><i class="fa-solid fa-tag" aria-hidden="true"></i> Cetak Label Terpilih</button>
        </x-slot:bulk>
        <x-slot:actions>
            @if ($canCreate)
                <button type="button" class="btn btn-primary" data-modal-open="order-project-modal">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Buat Pesanan
                </button>
            @endif
        </x-slot:actions>
        <x-slot:filters>
            <select data-filter="project_id" class="input filter" aria-label="Filter proyek">
                <option value="">Semua proyek</option>
                @foreach ($projects as $project)
                    <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                @endforeach
            </select>
            <select data-filter="status" class="input filter" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="berjalan">Belum selesai</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>
            <select data-filter="cancelled" class="input filter" aria-label="Filter pembatalan">
                <option value="">Aktif</option>
                <option value="1">Dibatalkan</option>
                <option value="all">Semua</option>
            </select>
        </x-slot:filters>
    </x-data-table>

    @if ($canCreate)
        <x-modal id="order-project-modal" title="Buat Pesanan" size="sm">
            <p class="mb-3 text-muted">Pesanan selalu milik satu proyek.</p>
            <ul class="divide-y divide-line">
                @forelse ($openProjects as $project)
                    <li>
                        <a class="flex min-h-11 items-center justify-between gap-3 py-2 hover:underline"
                            href="{{ route('orders.create', $project) }}">
                            <span>{{ $project->name }}</span><span class="text-label text-muted">{{ $project->code }}</span>
                        </a>
                    </li>
                @empty
                    <li class="py-2">Belum ada proyek terbuka. <a class="link-action" href="{{ route('projects.index') }}">Buat proyek</a></li>
                @endforelse
            </ul>
        </x-modal>
    @endif
@endsection
