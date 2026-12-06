@extends('layouts.dashboard')

@section('title', 'UI Kit')
@php
    $page = 'ui-kit';
    $heading = 'UI Kit';
    $subheading = 'Komponen bersama beserta state-nya. Semua data di halaman ini contoh dan tidak tersimpan.';
    $tones = ['success' => 'Sukses', 'warning' => 'Peringatan', 'danger' => 'Bahaya', 'info' => 'Info', 'neutral' => 'Netral'];
    $tabs = ['ringkasan' => 'Ringkasan', 'rincian' => 'Rincian', 'riwayat' => 'Riwayat'];
    $currentTab = array_key_exists((string) request('tab'), $tabs) ? request('tab') : 'ringkasan';
    $chart = ['Kas masuk' => ['#0d9488', [120000000, 90000000, 350000000]], 'Kas keluar' => ['#d97706', [80000000, 110000000, 95000000]]];
@endphp

@section('breadcrumb')
    <a href="{{ route('dashboard') }}" class="link-action">Dashboard</a><span aria-hidden="true">/</span><span>UI Kit</span>
@endsection

@section('actions')
    <button type="button" class="btn btn-secondary">Aksi halaman</button>
@endsection

@section('content')
    <section class="card" aria-labelledby="kit-color">
        <h2 id="kit-color" class="card-header">Warna dan teks</h2>
        <div class="card-body space-y-3">
            <div class="grid grid-cols-2 gap-2 text-label sm:grid-cols-4">
                <span class="rounded bg-brand p-3 text-white">brand</span>
                <span class="rounded bg-brand-dark p-3 text-white">brand-dark</span>
                <span class="rounded bg-brand-soft p-3">brand-soft</span>
                <span class="rounded border border-line bg-page p-3">page</span>
                <span class="rounded bg-success-soft p-3 text-success">success</span>
                <span class="rounded bg-warning-soft p-3 text-warning">warning</span>
                <span class="rounded bg-danger-soft p-3 text-danger">danger</span>
                <span class="rounded bg-info-soft p-3 text-info">info</span>
            </div>
            <p>Isi 14px. <span class="text-muted">Teks sekunder.</span> <a href="#kit-color" class="link-action">Tautan</a></p>
            <p class="text-label text-muted">Label 12px</p>
            <p class="tabular-nums">Angka: Rp1.234.567.890</p>
        </div>
    </section>

    <section class="card" aria-labelledby="kit-button">
        <h2 id="kit-button" class="card-header">Tombol</h2>
        <div class="card-body space-y-3">
            @foreach (['Normal' => [], 'Nonaktif' => ['disabled' => true], 'Memuat' => ['disabled' => true, 'data-loading' => 'true', 'aria-busy' => 'true']] as $state => $extra)
                <p class="label">{{ $state }}</p>
                <div class="flex flex-wrap gap-2">
                    @foreach (['primary' => 'Utama', 'secondary' => 'Sekunder', 'danger' => 'Bahaya', 'ghost' => 'Polos'] as $variant => $label)
                        <button type="button" {{ (new \Illuminate\View\ComponentAttributeBag($extra))->merge(['class' => 'btn btn-'.$variant]) }}><span data-label>{{ $label }}</span></button>
                    @endforeach
                </div>
            @endforeach
            <p class="label">Ukuran kecil, ikon, dan spinner 2 detik</p>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-secondary btn-sm">Kecil</button>
                <button type="button" class="btn btn-primary"><i class="fa-solid fa-plus" aria-hidden="true"></i> Dengan ikon</button>
                <button type="button" class="btn btn-ghost" aria-label="Hapus contoh"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-primary" data-kit-loading><span data-label>Coba spinner</span></button>
            </div>
        </div>
    </section>

    <section class="card" aria-labelledby="kit-badge">
        <h2 id="kit-badge" class="card-header">Badge dan tahapan</h2>
        <div class="card-body space-y-4">
            <div class="flex flex-wrap gap-2">
                @foreach ($tones as $tone => $label)
                    <x-status-badge :tone="$tone" :label="$label" />
                @endforeach
            </div>
            <ol class="stepper">
                <li data-state="done">Order Baru</li>
                <li data-state="current" aria-current="step">Siap Produksi</li>
                <li data-state="todo">Selesai</li>
            </ol>
        </div>
    </section>

    <section class="space-y-3" aria-labelledby="kit-card">
        <h2 id="kit-card" class="font-semibold">Kartu</h2>
        <div class="grid gap-3 sm:grid-cols-3">
            <x-stat-card label="Angka saja" value="128" />
            <x-stat-card label="Dengan catatan" value="Rp350.000.000" note="Termasuk refund supplier" />
            <x-stat-card label="Dengan tautan" value="12" href="#kit-card" />
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="card">
                <div class="card-header">Judul kartu</div>
                <div class="card-body">Isi kartu</div>
                <div class="card-footer"><button type="button" class="btn btn-secondary btn-sm">Aksi</button></div>
            </div>
            <div class="card card-flat"><div class="card-body">Kartu datar</div></div>
        </div>
    </section>

    <section class="card" aria-labelledby="kit-tabs">
        <h2 id="kit-tabs" class="card-header">Tab</h2>
        <div class="card-body">
            <x-tabs :tabs="$tabs" :current="$currentTab" />
            @foreach ($tabs as $key => $label)
                <p data-kit-panel="{{ $key }}" @if ($key !== $currentTab) hidden @endif>Isi tab {{ $label }}.</p>
            @endforeach
        </div>
    </section>

    <section class="card" aria-labelledby="kit-form-title">
        <h2 id="kit-form-title" class="card-header">Form</h2>
        <form id="kit-form" class="card-body space-y-3" data-kit-form novalidate>
            <div class="grid gap-3 sm:grid-cols-2">
                <div data-kit-required><x-form-field id="kit-text" name="text" label="Teks wajib" :required="true" help="Kosongkan lalu kirim untuk melihat error." /></div>
                <x-form-field id="kit-select" name="select" label="Pilihan" type="select" :options="['a' => 'Pilihan A', 'b' => 'Pilihan B']" />
                <x-form-field id="kit-date" name="date" label="Tanggal" type="date" />
                <x-form-field id="kit-check" name="check" label="Centang" type="checkbox" placeholder="Setuju" />
                <div data-kit-required><x-money-input id="kit-money" name="money" label="Nominal wajib" :required="true" help="Coba tempel Rp 1.500.000." /></div>
                <x-money-input id="kit-money-filled" name="money_filled" label="Nominal dari server" value="1500000.00" />
                <x-money-input id="kit-money-readonly" name="money_readonly" label="Nominal hanya baca" value="275000" :readonly="true" />
                <x-phone-input id="kit-phone" name="phone" label="Telepon" value="+60123456789" help="Pilih kode negara. 0812… dengan +62 terkirim sebagai +62812…" />
                <x-searchable-select id="kit-searchable" name="searchable" label="Select yang bisa dicari" placeholder="Pilih nama">
                    <option value="">Tanpa pilihan</option>
                    <option value="1">Budi Santoso</option>
                    <option value="2">Rina Wulandari</option>
                    <option value="3">Siti Aminah</option>
                </x-searchable-select>
                <x-segmented name="segmented" label="Pilihan tombol" :options="['a' => 'Pilihan A', 'b' => 'Pilihan B']" />
                <div class="space-y-1 sm:col-span-2">
                    <span class="label">Chip filter</span>
                    <x-filter-chips name="kit_chip" label="Contoh filter" :options="['' => 'Semua', 'a' => 'Satu', 'b' => 'Dua']" />
                </div>
                <x-password-input id="kit-password" name="password" label="Password" autocomplete="off" />
                <div class="space-y-1">
                    <label for="kit-disabled" class="label">Nonaktif</label>
                    <input id="kit-disabled" class="input" value="Tidak dapat diubah" disabled>
                </div>
                <div class="space-y-1">
                    <label for="kit-error" class="label">Contoh error</label>
                    <input id="kit-error" class="input" value="salah" aria-invalid="true" aria-describedby="kit-error-text">
                    <p id="kit-error-text" class="form-error">Format tidak valid.</p>
                </div>
            </div>
            <x-form-field id="kit-textarea" name="textarea" label="Teks panjang" type="textarea" />
            <button type="submit" class="btn btn-primary"><span data-label>Kirim contoh</span></button>
        </form>
    </section>

    <section class="card" aria-labelledby="kit-file">
        <h2 id="kit-file" class="card-header">File</h2>
        <div class="card-body space-y-4">
            <x-file-dropzone label="Pilih file" accept="image/jpeg,image/png,image/webp,application/pdf" :max-mb="\App\Models\Setting::uploadLimitMb()" />
            <p class="label">Daftar berisi (file contoh, tautannya tidak berfungsi)</p>
            <x-attachment-list :attachments="$attachments" />
            <p class="label">Daftar kosong</p>
            <x-attachment-list :attachments="[]" />
        </div>
    </section>

    <section class="card" aria-labelledby="kit-feedback">
        <h2 id="kit-feedback" class="card-header">Toast, konfirmasi, dan modal</h2>
        <div class="card-body space-y-3">
            <div class="flex flex-wrap gap-2">
                @foreach (['success' => 'Sukses', 'error' => 'Error', 'warning' => 'Peringatan', 'info' => 'Info'] as $tone => $label)
                    <button type="button" class="btn btn-secondary" data-kit-toast="{{ $tone }}">Toast {{ $label }}</button>
                @endforeach
                <button type="button" class="btn btn-secondary" data-kit-toasts>Empat toast</button>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-secondary" data-kit-confirm="safe">Konfirmasi biasa</button>
                <button type="button" class="btn btn-secondary" data-kit-confirm="danger">Konfirmasi bahaya</button>
                <button type="button" class="btn btn-secondary" data-kit-confirm="reason">Konfirmasi beralasan</button>
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach (['sm' => 'kecil', 'md' => 'sedang', 'lg' => 'besar'] as $size => $label)
                    <button type="button" class="btn btn-secondary" data-modal-open="kit-modal-{{ $size }}">Modal {{ $label }}</button>
                @endforeach
            </div>
        </div>
    </section>

    <section class="card" aria-labelledby="kit-chart">
        <h2 id="kit-chart" class="card-header">Grafik</h2>
        <div class="card-body">
            <div class="relative h-64">
                <canvas data-chart data-chart-type="bar" role="img" aria-label="Grafik contoh kas masuk dan kas keluar tiga bulan."
                    data-chart-labels="{{ json_encode(['Okt 2026', 'Nov 2026', 'Des 2026']) }}"
                    data-chart-series="{{ collect($chart)->map(fn ($item, $label) => ['label' => $label, 'color' => $item[0], 'data' => $item[1]])->values()->toJson() }}"></canvas>
            </div>
        </div>
    </section>

    <section class="space-y-3" aria-labelledby="kit-table-title">
        <h2 id="kit-table-title" class="font-semibold">Tabel data</h2>
        <x-data-table id="kit-table" :url="route('ui-kit.data')" search-placeholder="Cari barang"
            :columns="[['label' => 'Nomor', 'key' => 'number', 'align' => 'right'], 'Barang', ['label' => 'Nominal', 'align' => 'right'], 'Status']"
            empty="Tidak ada barang.">
            <x-slot:filters>
                <select data-filter="status" class="input sm:!w-auto" aria-label="State tabel">
                    <option value="">250 data</option>
                    @foreach (['0' => 'Kosong', '1' => '1 data', '25' => '25 data', '26' => '26 data', 'lambat' => 'Lambat (3 detik)', 'gagal' => 'Gagal'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </x-slot:filters>
            <x-slot:actions>
                <button type="button" class="btn btn-secondary" data-refresh>Muat ulang</button>
            </x-slot:actions>
        </x-data-table>
        <p class="label">Skeleton</p>
        <div class="card p-4" aria-hidden="true"><span class="skeleton"></span><span class="skeleton"></span></div>
    </section>

    <x-modal id="kit-modal-sm" title="Modal kecil" size="sm">
        <p>Isi singkat.</p>
        <x-slot:footer><button type="button" class="btn btn-secondary" data-modal-close>Tutup</button></x-slot:footer>
    </x-modal>

    <x-modal id="kit-modal-md" title="Modal form">
        <form class="space-y-3" data-kit-form data-dirty-guard novalidate>
            <p class="text-muted">Ubah isian lalu tutup untuk melihat konfirmasi.</p>
            <div data-kit-required><x-form-field id="kit-modal-name" name="name" label="Nama" :required="true" /></div>
            <button type="submit" class="btn btn-primary"><span data-label>Kirim contoh</span></button>
            <button type="button" class="btn btn-secondary" data-kit-toast="info">Toast di atas modal</button>
        </form>
    </x-modal>

    <x-modal id="kit-modal-lg" title="Modal besar dengan isi panjang" size="lg">
        @for ($index = 1; $index <= 30; $index++)
            <p class="py-2">Baris isi ke-{{ $index }}.</p>
        @endfor
        <x-slot:footer><button type="button" class="btn btn-secondary" data-modal-close>Tutup</button></x-slot:footer>
    </x-modal>
@endsection
