{{-- Dipakai halaman Kedatangan dan tab Kedatangan pada proyek. Isi diatur resources/js/pages/shipments.js. --}}
@props(['canReturn' => true])

<x-modal id="receipt-modal" title="Kedatangan barang">
    <div class="space-y-4">
        <div class="ship-modal-head">
            <span class="ship-icon" aria-hidden="true"><i class="fa-solid fa-box"></i></span>
            <p class="min-w-0 flex-1 font-semibold break-words" data-receipt-name></p>
        </div>
        <dl class="ship-tiles">
            <div><dt>Dibeli</dt><dd data-receipt-bought></dd></div>
            <div><dt>Diterima</dt><dd data-receipt-received></dd></div>
            <div><dt>Sisa</dt><dd data-receipt-remaining></dd></div>
        </dl>

        <div class="flex flex-wrap gap-2" data-receipt-mode-tabs>
            <button type="button" class="btn btn-sm btn-primary" data-receipt-tab="receive">
                <i class="fa-solid fa-box-open" aria-hidden="true"></i> Catat Penerimaan
            </button>
            @if ($canReturn)
                <button type="button" class="btn btn-sm btn-secondary" data-receipt-tab="return" data-receipt-return-tab>
                    <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Retur / Refund
                </button>
            @endif
        </div>

        <div data-receipt-panel="receive" class="space-y-3">
            <p class="order-alert" data-receipt-closed hidden></p>
            <p class="order-alert" data-tone="info" data-receipt-editing-banner hidden>
                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                <span class="flex-1">Sedang mengubah penerimaan.</span>
                <button type="button" class="btn btn-ghost btn-sm" data-receipt-edit-cancel>Batal ubah</button>
            </p>
            <form id="receipt-form" method="POST" action="{{ route('goods-receipts.store') }}" class="space-y-3" data-dirty-guard novalidate>
                <input type="hidden" name="expense_item_id">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="space-y-1">
                        <label for="receipt-qty" class="label">Jumlah diterima <span class="text-danger" aria-hidden="true">*</span></label>
                        <input id="receipt-qty" name="qty" type="text" inputmode="decimal" class="input text-right" required>
                    </div>
                    <x-form-field name="received_date" label="Tanggal" type="date" :value="today()->toDateString()" :required="true" />
                </div>
                <label class="inline-flex min-h-11 items-center gap-2" data-receipt-all-wrap>
                    <input type="checkbox" class="size-5" data-receipt-all> Terima semua sisa
                </label>
                <x-form-field name="notes" label="Catatan" type="textarea" />
                <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan penerimaan</span></button>
            </form>
        </div>

        @if ($canReturn)
            <div data-receipt-panel="return" class="space-y-3" hidden>
                <form id="receipt-return-form" method="POST" action="{{ route('returns.store') }}" class="space-y-3" data-dirty-guard novalidate>
                    <input type="hidden" name="type" value="supplier">
                    <input type="hidden" name="expense_item_id">
                    <div class="space-y-1">
                        <label for="receipt-return-undelivered" class="label">Kondisi barang</label>
                        <select id="receipt-return-undelivered" name="is_undelivered" class="input" data-return-undelivered>
                            <option value="1">Belum diterima / Tidak dikirim supplier (ambil dari sisa)</option>
                            <option value="0">Sudah diterima / Barang cacat (ambil dari stok tersedia)</option>
                        </select>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="space-y-1">
                            <label for="receipt-return-qty" class="label">Qty retur <span class="text-danger" aria-hidden="true">*</span></label>
                            <input id="receipt-return-qty" name="qty" type="text" inputmode="decimal" class="input text-right" required>
                        </div>
                        <div class="space-y-1">
                            <label for="receipt-return-resolution" class="label">Penyelesaian <span class="text-danger" aria-hidden="true">*</span></label>
                            <select id="receipt-return-resolution" name="resolution" class="input">
                                <option value="refund">Refund dana</option>
                                <option value="penggantian">Penggantian barang</option>
                            </select>
                        </div>
                    </div>
                    <x-form-field id="receipt-return-date" name="return_date" label="Tanggal retur" type="date" :value="today()->toDateString()" :required="true" />
                    <x-form-field id="receipt-return-reason" name="reason" label="Alasan retur / refund" type="textarea" :required="true" placeholder="Mis. Barang rusak, salah warna, stok supplier kosong" />
                    <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> <span data-label>Simpan Retur / Refund</span></button>
                </form>
            </div>
        @endif

        <section class="ship-history" aria-label="Riwayat penerimaan">
            <h3 class="ship-history-title"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Riwayat</h3>
            <ul data-receipt-history aria-live="polite"></ul>
        </section>
    </div>
</x-modal>
