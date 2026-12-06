{{-- Dipakai halaman Kerusakan dan tab Kerugian pada proyek. Isi diatur resources/js/pages/losses.js. --}}
@props(['projects' => [], 'project' => null, 'lots' => [], 'canManage' => false, 'canSeeAmounts' => false])

<x-modal id="loss-modal" title="Lapor kerusakan">
    <form id="loss-form" method="POST" action="{{ $project ? route('projects.losses.store', $project) : route('damage-reports.store') }}" class="space-y-3" data-dirty-guard novalidate>
        <div class="space-y-1">
            <x-searchable-select id="loss-lot" name="stock_lot_id" label="Barang" placeholder="Barang di luar stok" aria-describedby="loss-lot-help">
                <option value="">Barang di luar stok</option>
                @foreach ($lots as $lot)
                    <option value="{{ $lot->id }}" data-physical="{{ $lot->qty_on_hand }}" data-unit="{{ $lot->unit }}" data-project="{{ $lot->project_id }}">{{ $lot->name }} · lot #{{ $lot->id }} · {{ $lot->project?->name ?? 'stok umum' }}</option>
                @endforeach
            </x-searchable-select>
            <p id="loss-lot-help" class="text-label text-muted" data-loss-lot-help aria-live="polite"></p>
        </div>
        <div class="space-y-3" data-loss-outside>
            <x-form-field id="loss-item" name="item_name" label="Nama barang" :required="true" />
            @if ($canSeeAmounts)
                <x-money-input id="loss-amount" name="amount" label="Nominal kerugian" help="Boleh kosong, lalu diisi saat verifikasi." />
                <p class="order-alert" data-tone="warning"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><span>Isi hanya nilai yang belum tercatat sebagai HPP atau pengeluaran, agar kerugian tidak dihitung dua kali.</span></p>
            @endif
        </div>
        @unless ($project)
            <x-searchable-select id="loss-project" name="project_id" label="Proyek" placeholder="Tanpa proyek">
                <option value="">Tanpa proyek</option>
                @foreach (collect($projects)->reject(fn ($row) => $row->isLocked()) as $row)
                    <option value="{{ $row->id }}">{{ $row->code }} · {{ $row->name }}</option>
                @endforeach
            </x-searchable-select>
        @endunless
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="space-y-1">
                <label for="loss-qty" class="label">Qty rusak <span class="text-danger" aria-hidden="true">*</span></label>
                <input id="loss-qty" name="qty" type="number" inputmode="numeric" min="1" class="input text-right" required>
            </div>
            <x-form-field id="loss-date" name="incident_date" label="Tanggal kejadian" type="date" :value="today()->toDateString()" :required="true" />
        </div>
        <x-form-field id="loss-cause" name="cause" label="Penyebab" />
        <x-form-field id="loss-description" name="description" label="Keterangan" type="textarea" :required="true" />
        <x-file-dropzone label="Foto" accept="image/jpeg,image/png,image/webp,application/pdf" :max-mb="\App\Models\Setting::uploadLimitMb()" />
        @if ($canManage)
            <label class="inline-flex min-h-11 items-center gap-2">
                <input type="checkbox" name="verify" value="1" class="size-5"> Langsung verifikasi
            </label>
        @endif
        <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> <span data-label>Kirim laporan</span></button>
    </form>
</x-modal>
