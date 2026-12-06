{{-- Dipakai halaman Kedatangan dan tab Kedatangan pada proyek. Isi diatur resources/js/pages/shipments.js. --}}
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
        <p class="order-alert" data-receipt-closed hidden></p>
        <form id="receipt-form" method="POST" action="{{ route('goods-receipts.store') }}" class="space-y-3" data-dirty-guard novalidate>
            <input type="hidden" name="expense_item_id">
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="space-y-1">
                    <label for="receipt-qty" class="label">Jumlah diterima <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="receipt-qty" name="qty" type="number" inputmode="numeric" min="1" class="input text-right" required>
                </div>
                <x-form-field name="received_date" label="Tanggal" type="date" :value="today()->toDateString()" :required="true" />
            </div>
            <label class="inline-flex min-h-11 items-center gap-2">
                <input type="checkbox" class="size-5" data-receipt-all> Terima semua sisa
            </label>
            <x-form-field name="notes" label="Catatan" type="textarea" />
            <button type="submit" class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> <span data-label>Simpan penerimaan</span></button>
        </form>
        <section class="ship-history" aria-label="Riwayat penerimaan">
            <h3 class="ship-history-title"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Riwayat</h3>
            <ul data-receipt-history aria-live="polite"></ul>
        </section>
    </div>
</x-modal>
