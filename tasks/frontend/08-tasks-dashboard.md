# Frontend 08: Tugas Harian dan Dashboard

Acuan: [Requirements](../../docs/01-requirements.md) FR-09, FR-10.2, aturan 8.7 · Roadmap P07

### FE-801 — Tugas harian
- **Dependensi:** FE-206, FE-401; BE-801
- **Pekerjaan:** `daily-tasks/index.blade.php`: Tugas Saya dan Semua Tugas, filter pengguna/proyek/status/periode, modal buat, detail dengan progres, catatan, dokumentasi.
- **Acceptance criteria:**
  - AC-TASK-001, AC-TASK-002, AC-TASK-003 sisi UI: Staff membuka Tugas Saya secara default dan dapat menyelesaikan tugas dalam dua sentuhan.
  - Tugas lewat deadline ditandai dengan teks.
- **Uji:** alur Staff penuh di 360px.

### FE-802 — Dashboard
- **Dependensi:** FE-703, FE-801; BE-802
- **Pekerjaan:** `dashboard/index.blade.php` sesuai izin: kartu ringkasan, ringkasan status pesanan, tugas terbuka, barang belum datang, aktivitas terbaru, grafik penjualan dan pengeluaran per bulan (satu sumbu Rupiah).
- **Acceptance criteria:**
  - AC-DASH-001 sisi UI: kartu dan grafik uang tidak dirender tanpa izin.
  - Setiap kartu menautkan ke daftar yang sudah terfilter.
  - Grafik memiliki alternatif tabel dan tetap terbaca di 360px.
- **Uji:** tiga role; data kosong; nilai ratusan juta.
