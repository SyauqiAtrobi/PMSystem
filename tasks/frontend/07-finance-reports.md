# Frontend 07: Kerusakan, Keuangan, Profit

Acuan: [Requirements](../../docs/01-requirements.md) FR-06, FR-07, FR-08, aturan 8.5 dan 8.6 · Roadmap P06

### FE-701 — Report kerusakan dan kerugian
- **Dependensi:** FE-601; BE-701
- **Pekerjaan:** `damage-reports/index.blade.php` dan tab Kerugian proyek: lapor dengan foto, verifikasi, tolak, batalkan.
- **Acceptance criteria:**
  - AC-DAMAGE-001 sisi UI: form Staff tanpa nominal; Admin melihat dampak sebelum verifikasi.
  - AC-DAMAGE-002 dan AC-DAMAGE-003 sisi UI: status dan nilai di tab proyek sama dengan halaman modul.
  - Barang di luar stok menampilkan peringatan agar nilai tidak dicatat dua kali.
- **Uji:** lapor dari ponsel dengan kamera.

### FE-702 — Report keuangan
- **Dependensi:** FE-501; BE-702
- **Pekerjaan:** `financial-reports/index.blade.php`: ringkasan kas, riwayat gabungan dengan label sumber, form pemasukan dan pengeluaran umum, kategori.
- **Acceptance criteria:**
  - AC-FINANCE-001 sisi UI: baris dari M03 menautkan ke sumber dan tidak dapat diubah di sini.
  - AC-FINANCE-002 sisi UI: memilih proyek pada pengeluaran mengarahkan ke form M03.
  - AC-FINANCE-003 dan AC-FINANCE-004 sisi UI: kartu ringkasan mengikuti filter yang sama dengan tabel.
- **Uji:** filter periode tanpa data; rincian sumber.

### FE-703 — Profit proyek dan penyelesaian proyek
- **Dependensi:** FE-602, FE-603, FE-701, FE-702; BE-703, BE-704
- **Pekerjaan:** `project-reports/index.blade.php`, tab Profit, aksi Selesaikan/Batalkan/Buka Kembali proyek. Susunan: Pendapatan → HPP → Profit kotor → Biaya langsung → Kerugian → Hasil proyek; arus kas dipisah.
- **Acceptance criteria:**
  - AC-AUTH-001 sisi UI: menu dan tab tidak ada tanpa izin.
  - AC-PROFIT-001, AC-PROFIT-002, AC-PROFIT-003, AC-PROFIT-004 sisi UI: estimasi terpisah dari angka diakui; angka dapat dibuka rinciannya.
  - AC-PROJECT-003 dan AC-PROJECT-004 sisi UI: daftar penghalang dapat diklik; proyek terkunci diberi penanda.
- **Uji:** simulasi 105/100 pcs dicocokkan dengan layar.
