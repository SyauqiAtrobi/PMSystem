@extends('layouts.dashboard')

@section('title', 'Pengaturan')
@section('page', 'settings')
@section('heading', 'Pengaturan Aplikasi')

@section('content')
    <form id="settings-form" action="{{ route('settings.update') }}" method="POST" class="max-w-3xl space-y-4" novalidate>
        @csrf
        @method('PUT')

        <div class="order-alert" data-tone="info">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <span>Isian yang dikosongkan kembali ke nilai bawaan.</span>
        </div>

        <div class="card">
            <div class="card-body space-y-5">
                <div class="flex items-start gap-3">
                    <span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-signature"></i></span>
                    <div class="min-w-0 flex-1 space-y-1">
                        <label for="app_name" class="label">Nama aplikasi</label>
                        <input id="app_name" name="app_name" class="input" maxlength="100" aria-describedby="app_name-help"
                            value="{{ $settings['app_name'] }}">
                        <p id="app_name-help" class="text-label text-muted">Tampil di judul halaman, menu samping, dan halaman masuk.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3">
                    <span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-boxes-stacked"></i></span>
                    <div class="min-w-0 flex-1 space-y-1">
                        <label for="stock_reserve" class="label">Cadangan stok default</label>
                        <input id="stock_reserve" name="stock_reserve" type="number" min="0" max="100" class="input"
                            aria-describedby="stock_reserve-help" value="{{ $settings['stock_reserve'] }}">
                        <p id="stock_reserve-help" class="text-label text-muted">Ditambahkan ke saran jumlah beli tiap barang; jumlahnya tetap boleh diubah. 0 sampai 100, bawaan {{ \App\Models\Setting::DEFAULT_STOCK_RESERVE }}.</p>
                    </div>
                </div>

                <div class="flex items-start gap-3">
                    <span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-cloud-arrow-up"></i></span>
                    <div class="min-w-0 flex-1 space-y-1">
                        <label for="upload_limit_mb" class="label">Batas unggah file (MB)</label>
                        <input id="upload_limit_mb" name="upload_limit_mb" type="number" min="1" max="20" class="input"
                            aria-describedby="upload_limit_mb-help" value="{{ $settings['upload_limit_mb'] }}">
                        <p id="upload_limit_mb-help" class="text-label text-muted">File yang lebih besar ditolak di semua unggahan; file lama tidak terpengaruh. 1 sampai 20, bawaan {{ \App\Models\Setting::DEFAULT_UPLOAD_LIMIT_MB }}.</p>
                    </div>
                </div>
            </div>

            <div class="card-footer flex justify-end">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan pengaturan</span></button>
            </div>
        </div>
    </form>
@endsection
