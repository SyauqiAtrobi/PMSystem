@extends('layouts.dashboard')

@section('title', 'Proyek')
@php
    $page = 'projects-index';
    $heading = 'Proyek';
@endphp

@section('content')
    <x-data-table id="projects-table" :url="route('projects.data')" search-placeholder="Cari kode atau nama"
        :selectable="$canManage"
        :columns="['Kode', 'Nama', 'PIC', 'Target', 'Status', 'Progres', ...($canManage ? ['Aksi'] : [])]" empty="Belum ada proyek.">
        @if ($canManage)
            <x-slot:bulk>
                <button type="button" class="btn btn-secondary btn-sm" data-project-bulk="berjalan"><i class="fa-solid fa-play" aria-hidden="true"></i> Tandai Berjalan</button>
                <button type="button" class="btn btn-secondary btn-sm" data-project-bulk="archive"><i class="fa-solid fa-box-archive" aria-hidden="true"></i> Arsipkan</button>
                <button type="button" class="btn btn-secondary btn-sm" data-project-bulk="unarchive"><i class="fa-solid fa-box-open" aria-hidden="true"></i> Aktifkan</button>
                <button type="button" class="btn btn-outline-danger btn-sm" data-project-bulk="delete"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Hapus</button>
            </x-slot:bulk>
            <x-slot:actions>
                <button type="button" class="btn btn-primary" data-project-create>
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Proyek
                </button>
            </x-slot:actions>
        @endif
        <x-slot:chips>
            <div class="chip-rows">
                <x-filter-chips name="status" label="Filter status" :toggle="true" :counted="['belum_dimulai', 'berjalan', 'dibatalkan']"
                    :options="collect($statuses)->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all()" />
                <span class="chip-divider" aria-hidden="true"></span>
                <x-filter-chips name="archived" label="Filter arsip" :counted="['', '1']"
                    :options="['' => 'Aktif', '1' => 'Diarsipkan', 'all' => 'Semua']" />
            </div>
        </x-slot:chips>
    </x-data-table>

    @if ($canManage)
    <x-modal id="project-modal" title="Proyek" size="lg">
        <form id="project-form" method="POST" action="{{ route('projects.store') }}" class="space-y-5" data-dirty-guard novalidate>
            @csrf

            <fieldset class="form-section">
                <legend class="form-section-title"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Informasi dasar</legend>
                <x-form-field name="name" label="Nama proyek" :required="true" />
                <div class="space-y-1">
                    <label for="description" class="label">Deskripsi</label>
                    <textarea id="description" name="description" class="input" rows="2"></textarea>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend class="form-section-title"><i class="fa-regular fa-calendar" aria-hidden="true"></i> Penanggung jawab &amp; jadwal</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-searchable-select name="pic_id" label="PIC" placeholder="Pilih PIC">
                        <option value="">Tanpa PIC</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </x-searchable-select>
                    <x-segmented name="status" label="Status"
                        :options="collect($editableStatuses)->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all()" />
                    <x-form-field name="start_date" label="Mulai" type="date" />
                    <x-form-field name="target_date" label="Target" type="date" />
                </div>
            </fieldset>

            <fieldset class="form-section relative">
                <legend class="form-section-title"><i class="fa-solid fa-users" aria-hidden="true"></i> Anggota tim</legend>
                <div class="member-search input-icon">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" class="input" placeholder="Cari" aria-label="Cari anggota tim" autocomplete="off"
                        data-member-search data-form-control>
                </div>
                <div class="chip-grid">
                    @foreach ($users as $user)
                        <label class="chip-check">
                            <input type="checkbox" name="members[]" value="{{ $user->id }}">
                            <span class="avatar" aria-hidden="true">{{ \Illuminate\Support\Str::of($user->name)->explode(' ')->take(2)->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('') }}</span>
                            <span class="truncate">{{ $user->name }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="text-label text-muted" data-member-empty hidden>Tidak ada anggota yang cocok.</p>
            </fieldset>

            <fieldset class="form-section">
                <legend class="form-section-title"><i class="fa-regular fa-note-sticky" aria-hidden="true"></i> Catatan</legend>
                <textarea id="notes" name="notes" class="input" rows="2" aria-label="Catatan"></textarea>
            </fieldset>
        </form>
        <x-slot:footer>
            <button type="button" class="btn btn-secondary" data-modal-close>Batal</button>
            <button type="submit" form="project-form" class="btn btn-primary"><span data-label>Simpan</span></button>
        </x-slot:footer>
    </x-modal>
    @endif
@endsection
