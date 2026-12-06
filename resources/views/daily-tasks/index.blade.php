@extends('layouts.dashboard')

@section('title', 'Tugas Harian')
@php
    $page = 'daily-tasks';
    $heading = 'Tugas Harian';
    $tabs = ['saya' => 'Tugas Saya'] + ($canManage ? ['semua' => 'Semua Tugas'] : []);
    $currentTab = array_key_exists((string) request('tab'), $tabs) ? request('tab') : 'saya';
@endphp

@section('content')
    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3" aria-live="polite">
        <x-stat-card label="Belum selesai" value="—" icon="fa-list-check" tone="brand" data-task-open-count />
        <x-stat-card label="Lewat deadline" value="—" icon="fa-hourglass-end" tone="red" data-task-overdue-count />
        <x-stat-card class="col-span-2 sm:col-span-1" label="Selesai" value="—" icon="fa-circle-check" tone="teal" data-task-done-count />
    </div>

    @if ($canManage)
        <x-tabs :tabs="$tabs" :current="$currentTab" />
    @endif

    @foreach ($tabs as $tab => $label)
        <section data-tab-panel="{{ $tab }}" class="space-y-4" aria-label="{{ $label }}" @if ($tab !== $currentTab) hidden @endif>
            <x-data-table id="tasks-{{ $tab }}" :url="route('daily-tasks.data')" search-placeholder="Cari judul"
                :columns="[
                    ['label' => 'Tugas', 'key' => 'title'], ...($tab === 'semua' ? ['Penanggung jawab'] : []),
                    ['label' => 'Tanggal', 'key' => 'task_date'], ['label' => 'Deadline', 'key' => 'deadline'],
                    ['label' => 'Status', 'key' => 'progress'], 'Aksi',
                ]" empty="Tidak ada tugas.">
                <x-slot:filters>
                    @if ($tab === 'semua')
                        <select data-filter="assignee_id" class="input filter" aria-label="Penanggung jawab">
                            <option value="">Semua pengguna</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}">{{ $user->name }}</option>
                            @endforeach
                        </select>
                    @endif
                    <select data-filter="project_id" class="input filter" aria-label="Proyek">
                        <option value="">Semua proyek</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->code }} · {{ $project->name }}</option>
                        @endforeach
                    </select>
                    <select data-filter="status" class="input filter" aria-label="Status">
                        <option value="">Semua status</option>
                        <option value="terbuka">Belum selesai</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                    <input id="tasks-{{ $tab }}-from" type="date" data-filter="from" class="input filter" aria-label="Dari tanggal">
                    <input id="tasks-{{ $tab }}-to" type="date" data-filter="to" class="input filter" aria-label="Sampai tanggal">
                </x-slot:filters>
                @if ($canManage)
                    <x-slot:actions>
                        <button type="button" class="btn btn-primary" data-task-create><i class="fa-solid fa-square-plus" aria-hidden="true"></i> Buat tugas</button>
                    </x-slot:actions>
                @endif
            </x-data-table>
        </section>
    @endforeach

    <x-modal id="task-detail" title="Detail tugas">
        <div class="space-y-4">
            <div id="task-info" aria-live="polite"></div>
            <form id="task-progress-form" method="POST" class="space-y-3 border-t border-line pt-4" novalidate>
                @method('PATCH')
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-form-field id="task-status" name="status" label="Status" type="select"
                        :options="collect($statuses)->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all()" />
                    <div class="space-y-1">
                        <label for="task-progress" class="label">Progres (%)</label>
                        <input id="task-progress" name="progress" type="number" inputmode="numeric" min="0" max="100" class="input text-right">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan progres</span></button>
            </form>
            <section class="space-y-3 border-t border-line pt-4" aria-label="Catatan">
                <h3 class="ship-history-title"><i class="fa-solid fa-comment-dots" aria-hidden="true"></i> Catatan</h3>
                <ul id="task-notes" class="space-y-2"></ul>
                <form id="task-note-form" method="POST" class="space-y-3" novalidate>
                    <x-form-field id="task-note" name="note" label="Tambah catatan" type="textarea" :required="true" />
                    <button type="submit" class="btn btn-secondary w-full"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> <span data-label>Simpan catatan</span></button>
                </form>
            </section>
            <section class="space-y-3 border-t border-line pt-4" aria-label="Dokumentasi">
                <h3 class="ship-history-title"><i class="fa-solid fa-paperclip" aria-hidden="true"></i> Dokumentasi</h3>
                <ul id="task-files" class="space-y-2"></ul>
                <form id="task-file-form" method="POST" class="space-y-3" data-attachment-form novalidate>
                    <x-file-dropzone label="File" accept="image/jpeg,image/png,image/webp,application/pdf" :max-mb="\App\Models\Setting::uploadLimitMb()" />
                    <button type="submit" class="btn btn-secondary w-full"><i class="fa-solid fa-upload" aria-hidden="true"></i> <span data-label>Unggah</span></button>
                </form>
            </section>
            <div class="order-actions" data-task-manage hidden>
                <div class="order-actions-start">
                    <button type="button" class="btn btn-outline-danger" data-task-delete><i class="fa-solid fa-trash" aria-hidden="true"></i> Hapus</button>
                </div>
                <div class="order-actions-end">
                    <button type="button" class="btn btn-secondary" data-task-edit><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Ubah tugas</button>
                </div>
            </div>
        </div>
    </x-modal>

    @if ($canManage)
        <x-modal id="task-modal" title="Buat tugas">
            <form id="task-form" method="POST" action="{{ route('daily-tasks.store') }}" class="space-y-3" data-dirty-guard novalidate>
                <x-form-field id="task-title" name="title" label="Judul" :required="true" />
                <x-searchable-select id="task-project" name="project_id" label="Proyek" placeholder="Tanpa proyek">
                    <option value="">Tanpa proyek</option>
                    @foreach ($projects as $project)
                        <option value="{{ $project->id }}" data-members="{{ $project->members->pluck('id')->push($project->pic_id)->join(',') }}">{{ $project->code }} · {{ $project->name }}</option>
                    @endforeach
                </x-searchable-select>
                <div class="space-y-1">
                    <x-searchable-select id="task-assignee" name="assignee_id" label="Penanggung jawab" placeholder="Pilih pengguna" :required="true">
                        <option value="">Pilih pengguna</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </x-searchable-select>
                    <p class="text-label text-muted">Bila proyek dipilih, hanya anggota proyek yang tampil.</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-form-field id="task-date" name="task_date" label="Tanggal" type="date" :value="today()->toDateString()" :required="true" />
                    <x-form-field id="task-deadline" name="deadline" label="Deadline" type="datetime-local" />
                </div>
                <x-form-field id="task-priority" name="priority" label="Prioritas" type="select" value="normal"
                    :options="collect(\App\Enums\TaskPriority::cases())->mapWithKeys(fn ($priority) => [$priority->value => $priority->label()])->all()" />
                <x-form-field id="task-description" name="description" label="Keterangan" type="textarea" />
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan</span></button>
            </form>
        </x-modal>
    @endif
@endsection
