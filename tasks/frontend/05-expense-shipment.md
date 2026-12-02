# Frontend 05: Pengeluaran, Kedatangan, Retur Supplier, Refund

Acuan: [Requirements](../../docs/01-requirements.md) FR-03, FR-04, aturan 8.2 dan 8.4 · Roadmap P04

### FE-501 — Pengeluaran
- **Dependensi:** FE-205, FE-402; BE-501
- **Pekerjaan:** `expenses/index.blade.php` dan tab proyek. Form: nota, nominal, tanggal, keterangan, proyek. Bagian lipat **Rincian barang (opsional)**: item pesanan, nama, qty, harga satuan.
- **Acceptance criteria:**
  - AC-EXPENSE-001 sisi UI: pengeluaran tanpa rincian selesai tanpa membuka bagian lipat.
  - AC-EXPENSE-002 dan AC-EXPENSE-003 sisi UI: sisa nominal tampil sebagai "Biaya langsung"; kelebihan ditandai sebelum simpan.
  - AC-EXPENSE-004: saran qty terisi otomatis, dapat diubah, dan asal angkanya dijelaskan.
  - AC-EXPENSE-006 sisi UI: pembatalan meminta alasan; baris tetap terlihat sebagai "Dibatalkan".
  - Tanpa rincian, form mengingatkan bahwa barang tidak akan masuk stok atau HPP.
- **Uji:** isi form di ponsel dengan foto nota; filter periode dan totalnya.

### FE-502 — Kedatangan barang
- **Dependensi:** FE-501; BE-502
- **Pekerjaan:** `shipments/index.blade.php` tab Kedatangan dan tab proyek: qty beli, diterima, sisa, status; terima sebagian, "Terima semua", riwayat, batalkan penerimaan.
- **Acceptance criteria:**
  - AC-RECEIPT-001 dan AC-RECEIPT-002 sisi UI: sisa terisi sebagai nilai awal; kelebihan ditolak di field.
  - AC-RECEIPT-003 sisi UI: hasil menyebut jumlah teralokasi dan jumlah tersedia.
  - AC-RECEIPT-004 dan AC-EXPENSE-005 sisi UI: alasan penolakan ditampilkan.
  - Staff dapat mencatat penerimaan tanpa melihat harga.
- **Uji:** terima 60 lalu 45 dari ponsel sebagai Staff.

### FE-503 — Retur supplier dan refund
- **Dependensi:** FE-502; BE-503, BE-504
- **Pekerjaan:** tab Retur dan Refund: form retur supplier (termasuk barang tidak jadi dikirim), penyelesaian refund/penggantian, realisasi refund, dokumentasi.
- **Acceptance criteria:**
  - AC-RETURN-001, AC-RETURN-003, AC-RETURN-007 sisi UI: dampak stok dijelaskan sebelum disimpan.
  - AC-RETURN-002 sisi UI: saat ditutup, selisih kerugian ditampilkan untuk dikonfirmasi.
  - AC-REFUND-001 sisi UI: Diproses dan Terealisasi berbeda jelas; realisasi wajib bertanggal.
  - Jenis Supplier dan Pelanggan dibedakan dengan label teks.
- **Uji:** refund bertahap sampai nilai retur; coba melebihi.
