{{-- Dipakai halaman Stok dan tab Stok pada proyek. Isi diatur resources/js/pages/inventory.js. --}}
@props(['projects' => [], 'project' => null, 'canManage' => false, 'canAdjust' => false])

@if ($canManage)
    <x-modal id="transfer-modal" title="Pindahkan ke stok umum">
        <form id="transfer-form" method="POST" action="{{ route('inventory.transfer') }}" class="space-y-3" data-dirty-guard novalidate>
            <input type="hidden" name="stock_lot_id">
            <div class="ship-modal-head">
                <span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-right-left"></i></span>
                <p class="min-w-0 flex-1"><span class="block font-semibold break-words" data-lot-name></span><span class="block text-label text-muted">Dari <span data-lot-project></span></span></p>
            </div>
            <dl class="ship-tiles">
                <div><dt>Tersedia</dt><dd data-lot-available></dd></div>
                <div><dt>Fisik</dt><dd data-lot-physical></dd></div>
                <div><dt>Dialokasikan</dt><dd data-lot-reserved></dd></div>
            </dl>
            <div class="space-y-1">
                <label for="transfer-qty" class="label">Jumlah <span class="text-danger" aria-hidden="true">*</span></label>
                <input id="transfer-qty" name="qty" type="number" inputmode="numeric" min="1" class="input text-right" required>
            </div>
            <label class="inline-flex min-h-11 items-center gap-2">
                <input type="checkbox" class="size-5" data-transfer-all> Pindahkan semua
            </label>
            <x-form-field id="transfer-reason" name="reason" label="Alasan" type="textarea" />
            <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-right-left" aria-hidden="true"></i> <span data-label>Pindahkan</span></button>
        </form>
    </x-modal>
@endif

@if ($canAdjust)
    <x-modal id="adjust-modal" title="Penyesuaian stok">
        <form id="adjust-form" method="POST" action="{{ route('inventory.adjust') }}" class="space-y-3" data-dirty-guard novalidate>
            <input type="hidden" name="stock_lot_id">
            <div class="ship-modal-head">
                <span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-sliders"></i></span>
                <p class="min-w-0 flex-1"><span class="block font-semibold break-words" data-lot-name></span><span class="block text-label text-muted" data-lot-project></span></p>
            </div>
            <dl class="ship-tiles">
                <div><dt>Fisik</dt><dd data-lot-physical></dd></div>
                <div><dt>Dialokasikan</dt><dd data-lot-reserved></dd></div>
                <div><dt>Tersedia</dt><dd data-lot-available></dd></div>
            </dl>
            <div class="space-y-1">
                <label for="adjust-delta" class="label">Selisih <span class="text-danger" aria-hidden="true">*</span></label>
                <input id="adjust-delta" name="delta" type="number" class="input text-right" required aria-describedby="adjust-delta-help">
                <p id="adjust-delta-help" class="text-label text-muted">Isi 3 untuk menambah, -3 untuk mengurangi. Pengurangan dicatat sebagai kerugian.</p>
            </div>
            <p class="order-alert" data-tone="info" aria-live="polite"><i class="fa-solid fa-calculator" aria-hidden="true"></i><span>Fisik setelah disesuaikan: <strong class="tabular-nums" data-adjust-result></strong></span></p>
            <x-form-field id="adjust-reason" name="reason" label="Alasan" type="textarea" :required="true" />
            <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan penyesuaian</span></button>
        </form>
    </x-modal>

    @php
        $stockCategories = ['Bahan Baku', 'Packaging', 'Aksesoris', 'Merchandise', 'Printing', 'ATK', 'Lainnya'];
        $stockUnits = ['pcs', 'pack', 'box', 'set', 'rim', 'roll', 'lembar', 'kg', 'gram', 'liter', 'meter', 'lusin', 'karton', 'unit'];
    @endphp
    <x-modal id="manual-modal" title="Tambah stok manual">
        <form id="manual-form" method="POST" action="{{ route('inventory.manual') }}" class="space-y-3" data-dirty-guard novalidate>
            <p class="order-alert" data-tone="info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Untuk stok awal atau barang tanpa nota. Barang yang dibeli dicatat lewat Pengeluaran dan Kedatangan.</span></p>
            @if ($project)
                <input type="hidden" name="project_id" value="{{ $project->id }}">
            @else
                <x-searchable-select id="manual-project" name="project_id" label="Lokasi stok" placeholder="Stok umum">
                    <option value="">Stok umum</option>
                    @foreach ($projects->reject->isLocked() as $row)
                        <option value="{{ $row->id }}">{{ $row->code }} · {{ $row->name }}</option>
                    @endforeach
                </x-searchable-select>
            @endif
            <x-form-field id="manual-name" name="name" label="Nama barang" :required="true" />
            <div class="grid grid-cols-2 gap-3">
                <x-form-field id="manual-sku" name="sku" label="SKU" placeholder="Mis. BOX-BLK-01" />
                <div class="space-y-1">
                    <label for="manual-category" class="label">Kategori</label>
                    <select id="manual-category" name="category" class="input">
                        <option value="">Pilih kategori</option>
                        @foreach ($stockCategories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label for="manual-qty" class="label">Jumlah <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="manual-qty" name="qty" type="text" inputmode="decimal" class="input text-right" placeholder="1 atau 3,5" required>
                </div>
                <div class="space-y-1">
                    <label for="manual-unit" class="label">Satuan <span class="text-danger" aria-hidden="true">*</span></label>
                    <select id="manual-unit" name="unit" class="input" required>
                        @foreach ($stockUnits as $unit)
                            <option value="{{ $unit }}" @selected($unit === 'pcs')>{{ $unit }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <x-money-input id="manual-cost" name="unit_cost" label="Harga modal per satuan (opsional)" :required="false" />
            <x-form-field id="manual-notes" name="notes" label="Keterangan (opsional)" type="textarea" :required="false" placeholder="Catatan tambahan barang" />
            <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-plus" aria-hidden="true"></i> <span data-label>Tambah stok</span></button>
        </form>
    </x-modal>
@endif
