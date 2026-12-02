# Frontend 04: Proyek, Pesanan, Komplain

Acuan: [Requirements](../../docs/01-requirements.md) FR-01, FR-02, aturan 8.1 · Roadmap P03

### FE-401 — Daftar proyek
- **Dependensi:** FE-206; BE-401
- **Pekerjaan:** `projects/index.blade.php`: tabel kode, nama, PIC, target, status, progres; modal tambah/ubah dengan pilihan anggota; arsip dan hapus.
- **Acceptance criteria:**
  - AC-PROJECT-001: setelah simpan, toast muncul dan daftar diperbarui tanpa reload.
  - AC-PROJECT-002 sisi UI: penolakan hapus langsung menawarkan arsip.
  - Proyek melewati target ditandai dengan teks "Terlambat".
- **Uji:** login tiap role; tombol tanpa izin tidak tampil.

### FE-402 — Detail proyek
- **Dependensi:** FE-401
- **Pekerjaan:** `projects/show.blade.php`: header status dan aksi, tab bagian FR-01.3. Isi tab dimuat saat dibuka. Tab yang modulnya belum dibuat belum ditampilkan, lalu diaktifkan oleh task modul terkait.
- **Acceptance criteria:**
  - AC-PROJECT-005 sisi UI: akses ditolak menampilkan halaman 403 yang ramah.
  - Tab tanpa izin tidak ada di HTML; tab aktif dapat dibagikan lewat URL.
- **Uji:** tab di 360px dapat digeser tanpa menggeser halaman.

### FE-403 — Daftar pesanan
- **Dependensi:** FE-206; BE-402
- **Pekerjaan:** `orders/index.blade.php`: cari kode/invoice/perusahaan/PIC, filter proyek dan status, progres checklist, penanda invoice terkirim dan self-pickup.
- **Acceptance criteria:**
  - Kolom harga tidak dirender tanpa `amounts.view`.
  - Pesanan batal terlihat berbeda dan dapat difilter.
- **Uji:** kombinasi cari dan filter; tampilan kartu di mobile.

### FE-404 — Form dan detail pesanan
- **Dependensi:** FE-403; BE-402, BE-403
- **Pekerjaan:** `orders/show.blade.php` untuk buat, ubah, dan lihat: data pelanggan, baris item dinamis (manual; sumber stok diaktifkan FE-602), subtotal pratinjau, checklist, stepper status, riwayat, SPK dan bukti kirim.
- **Acceptance criteria:**
  - AC-ORDER-001 sisi UI: total setelah simpan berasal dari server.
  - AC-ORDER-002 dan AC-ORDER-007 sisi UI: error tampil pada field terkait, termasuk baris item yang tepat.
  - AC-ORDER-008: checklist tersimpan sekali sentuh, dan kembali ke semula bila gagal.
  - AC-AUTH-004 sisi UI: Staff melihat item, qty, dan notes tanpa kolom harga.
  - Retur ditampilkan sebagai kondisi khusus, bukan langkah keenam pada stepper.
- **Uji:** 1 dan 30 item; hapus baris tengah; mundur status dengan alasan.

### FE-405 — Komplain proyek
- **Dependensi:** FE-402; BE-404
- **Pekerjaan:** tab Komplain: daftar, modal catat, ubah status, penyelesaian.
- **Acceptance criteria:** AC-COMPLAINT-001 sisi UI: jumlah pada ringkasan proyek ikut berubah.
- **Uji:** selesaikan tanpa isi penyelesaian menampilkan error field.
