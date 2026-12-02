# Frontend 06: Stok, Alokasi, Retur Pelanggan

Acuan: [Requirements](../../docs/01-requirements.md) FR-05, aturan 8.3 dan 8.4 · Roadmap P05

### FE-601 — Stok sisa
- **Dependensi:** FE-502; BE-601
- **Pekerjaan:** `inventory/index.blade.php` tab Stok Umum, Stok Proyek, Riwayat, serta tab Stok Sisa di proyek. Aksi: pindah ke stok umum, tambah manual, penyesuaian.
- **Acceptance criteria:**
  - Kolom Fisik, Dialokasikan, Tersedia selalu dibedakan.
  - AC-STOCK-004 sisi UI: tersedia "Pindahkan semua"; asal proyek terlihat setelahnya.
  - AC-STOCK-006 dan AC-STOCK-007 sisi UI: alasan wajib; tombol hanya bagi `stock.adjust`.
  - Riwayat menautkan ke transaksi sumber.
- **Uji:** pengguna tanpa `amounts.view` tidak melihat harga perolehan.

### FE-602 — Alokasi dan penyelesaian pesanan
- **Dependensi:** FE-404, FE-601; BE-602, BE-603
- **Pekerjaan:** pada detail pesanan: pilih item dari stok, pemilih lot (terlama dulu), indikator kebutuhan terpenuhi, aksi Selesaikan, Batalkan, Buka Kembali.
- **Acceptance criteria:**
  - AC-STOCK-001, AC-STOCK-002, AC-STOCK-003, AC-STOCK-005 sisi UI: tersedia diperbarui; penolakan karena pengguna lain memuat angka terbaru.
  - AC-ORDER-003 sisi UI: daftar penghalang menautkan ke item yang kurang.
  - AC-ORDER-004, AC-ORDER-005, AC-ORDER-006 sisi UI: konfirmasi menyebut dampak pada stok.
- **Uji:** dua browser mengalokasikan lot yang sama.

### FE-603 — Retur pelanggan
- **Dependensi:** FE-503, FE-602; BE-604
- **Pekerjaan:** form retur dari pesanan Selesai: item, qty, kondisi, penyelesaian, nilai pengurang, barang pengganti.
- **Acceptance criteria:**
  - AC-RETURN-004, AC-RETURN-005, AC-RETURN-006 sisi UI: sisa yang dapat diretur terlihat; dampak tiap kondisi dijelaskan.
  - AC-REFUND-002 sisi UI: realisasi refund menyatakan hanya kas yang berubah.
- **Uji:** tiga kondisi × dua penyelesaian.
