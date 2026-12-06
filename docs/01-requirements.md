# Nouvity PMSystem: Requirements

Nomor bagian mengikuti blueprint Fase 01 dan sama di semua dokumen: [Requirements](01-requirements.md) (1–9, 16, 20) · [Arsitektur & Database](02-architecture-database.md) (10–15, 17) · [Roadmap & Testing](03-roadmap-testing.md) (18–19) · [Changelog](CHANGELOG.md).

Label: **[S]** disepakati, **[O]** opsional dan perlu persetujuan terpisah.

## 1. Executive Summary

- Proyek adalah pusat data. Proyek memiliki banyak pesanan, dan pesanan memiliki banyak item.
- Pengeluaran tetap sederhana: nota, nominal, tanggal, keterangan, proyek. Rincian barang bersifat **opsional**, dan hanya rincian inilah yang menjadi sumber kedatangan, stok, dan HPP. **[S]**
- Stok dicatat per **lot** (satu baris pembelian = satu harga perolehan) dengan **buku mutasi** yang tidak pernah dihapus, hanya dibalik.
- Pendapatan dan HPP diakui **bersamaan saat pesanan Selesai**. **[S]** Uang masuk/keluar adalah laporan terpisah (basis kas).
- Setiap angka keuangan punya **satu tabel sumber**. Laporan hanya membaca, tidak menyalin.
- Stack: Laravel 13, PHP 8.4, MySQL, Blade, Tailwind CSS 4. Tanpa Redis, WebSocket, worker, atau Node di production.

**Empat keputusan yang sudah Anda jawab [S]:** rincian pembelian opsional; cadangan 5 pcs per item dan dapat diubah; pengakuan saat Selesai; hosting PHP 8.4+.

## 2. Analisis Kebutuhan dan Kondisi Project (2 Desember 2026)

Kondisi `C:\xampp\htdocs\PMSystem` saat diperiksa:

| Temuan | Dampak / tindakan di Fase 02 |
|---|---|
| Skeleton Laravel 13.45 bersih; hanya `User`, 3 migration bawaan, `welcome.blade.php` | Tidak ada data atau fitur lama yang perlu dijaga |
| `composer.lock` memakai Symfony 8.2 yang butuh **PHP ≥ 8.4.1** | Cocok dengan hosting 8.4+; pastikan patch ≥ 8.4.1 |
| `.env` memakai SQLite, locale `en` | Ubah ke MySQL, `id`, dan `Asia/Jakarta` |
| Frontend Tailwind 4 | **Dipertahankan.** Tambah Font Awesome Free, Chart.js; tetap Vite. AJAX memakai `fetch` bawaan browser, bukan Axios |
| XAMPP memakai **MariaDB 10.4**, sedangkan targetnya MySQL | Hindari fitur khusus salah satu; uji ulang di hosting |
| `phpunit.xml` memakai SQLite in-memory | Pindah ke database uji MySQL/MariaDB agar lock dan constraint teruji |
| Belum ada Git; `CLAUDE.md` meminta Laravel Boost | `git init` dan instal Boost sebagai langkah pertama Fase 02 |

Masalah inti yang harus dipecahkan:
1. Nota saja tidak cukup untuk HPP, sehingga perlu rincian minimal.
2. Pembelian tidak sama dengan HPP. Barang bisa sedang di jalan, di stok, terpakai, rusak, atau diretur.
3. Refund, retur, dan kerugian rawan dihitung dua kali.
4. Staff harus bisa bekerja tanpa melihat harga.

## 3. Batasan dan Ruang Lingkup

**Wajib:** sembilan modul, autentikasi, role/permission, profil, pengaturan, dashboard, lampiran terkontrol, log aktivitas.

**Tidak dibuat:** invoice generator, payment gateway, PO/PR/approval berlapis, multi-gudang, barcode, double-entry/pajak, HRD/payroll/absensi, portal pelanggan, notifikasi email/WhatsApp, aplikasi mobile, multi-mata uang.

**Opsional, perlu persetujuan [O]:** ekspor Excel/PDF, notifikasi, master supplier, master pelanggan.

## 4. Aktor dan Role

| Aktor | Deskripsi |
|---|---|
| Super Admin | Akses penuh; mengelola akun, permission, pengaturan; membuka kembali proyek |
| Admin | Menjalankan operasional. Akses profit dan Report Keuangan diberikan per permission |
| Staff | Hanya proyek tempat ia menjadi anggota/PIC dan tugas miliknya. Tidak melihat harga |

Pelanggan dan supplier hanya menjadi data, bukan pengguna. Satu pengguna memiliki satu role.

## 5. Role and Permission Matrix [S]

✔ = default aktif, ◐ = terbatas, ○ = mati tetapi dapat diaktifkan Super Admin, ✖ = tidak.

| Permission | Super Admin | Admin | Staff |
|---|---|---|---|
| `users.manage`, `roles.manage`, `settings.manage` | ✔ | ✖ | ✖ |
| `projects.view` | ✔ | ✔ semua | ◐ proyek sendiri |
| `projects.manage` (buat, ubah, arsip, selesaikan) | ✔ | ✔ | ✖ |
| `projects.reopen` | ✔ | ○ | ✖ |
| `orders.view` | ✔ | ✔ | ◐ proyek sendiri, tanpa harga |
| `orders.manage` (buat, ubah, batalkan) | ✔ | ✔ | ✖ |
| `orders.progress` (checklist; status sampai Siap Kirim) | ✔ | ✔ | ◐ proyek sendiri |
| `orders.complete`, `orders.reopen` | ✔ | ✔ | ✖ |
| `complaints.manage` | ✔ | ✔ | ✖ |
| `amounts.view` (harga jual, harga beli, nominal, nota) | ✔ | ✔ | ✖ |
| `expenses.manage` (termasuk batalkan) | ✔ | ✔ | ✖ |
| `receipts.record` | ✔ | ✔ | ◐ proyek sendiri |
| `returns.manage`, `refunds.manage` | ✔ | ✔ | ✖ |
| `stock.view` | ✔ | ✔ | ○ tanpa harga |
| `stock.manage` (alokasi, pindah ke stok umum) | ✔ | ✔ | ✖ |
| `stock.adjust` (tambah manual, penyesuaian) | ✔ | ○ | ✖ |
| `damages.report` | ✔ | ✔ | ◐ proyek sendiri, tanpa nominal |
| `losses.manage` (verifikasi, kerugian lain) | ✔ | ✔ | ✖ |
| `reports.profit` (Modul 06) | ✔ | ○ | ✖ |
| `finance.view` (Modul 08) | ✔ | ○ | ✖ |
| `finance.manage` (catat pemasukan/pengeluaran umum) | ✔ | ○ | ✖ |
| `tasks.manage` (buat, tugaskan) | ✔ | ✔ | ✖ |
| `tasks.update_own` | ✔ | ✔ | ✔ |

Field harga dihapus **di server** dari respons JSON bila tidak ada `amounts.view`, bukan disembunyikan dengan CSS. Lampiran mengikuti izin data induknya; nota selalu butuh `amounts.view`.

## 6. Functional Requirements

**M01 Proyek**
- FR-01.1 Daftar, cari, filter, buat, ubah, arsip. Hapus hanya bila belum ada data turunan.
- FR-01.2 Anggota proyek (dasar akses Staff) dan PIC.
- FR-01.3 Detail bertab: Ringkasan, Pesanan, Pengeluaran, Kedatangan, Retur & Refund, Stok Sisa, Komplain, Kerugian, Profit.
- FR-01.4 Progres = item dicentang ÷ total item dari pesanan yang tidak dibatalkan.
- FR-01.5 Komplain: pesanan opsional, tanggal, isi, status (Baru, Ditangani, Selesai), penyelesaian.
- FR-01.6 Kerugian proyek (tabel yang sama dengan M07), selesaikan/batalkan/buka kembali proyek.

**M02 Pesanan & Produk**
- FR-02.1 CRUD pesanan dengan semua data wajib; nomor HP disimpan format E.164; status invoice; self-pickup.
- FR-02.2 Item manual atau dari stok; notes dan checklist per item; subtotal dan total dari backend.
- FR-02.3 Unggah, preview, unduh SPK dan bukti pengiriman.
- FR-02.4 Perubahan status, riwayat, indikator progres, pembatalan, buka kembali.
- FR-02.5 Cari kode/invoice/perusahaan/PIC; filter proyek dan status.

**M03 Pembelian & Pengeluaran**
- FR-03.1 Form: nota (drag & drop/file picker, preview), nominal, tanggal, keterangan, proyek.
- FR-03.2 Bagian lipat "Rincian barang (opsional)": nama, qty, harga satuan, item pesanan terkait. Saran qty = kebutuhan yang belum terpenuhi + cadangan − barang yang sudah dibeli tetapi belum datang, minimal 0 (D-31). Cadangan yang sudah datang ikut dikurangkan (D-32).
- FR-03.3 Riwayat, filter proyek/periode, total per proyek, ubah, batalkan, unduh nota.

**M04 Kedatangan, Retur, Refund**
- FR-04.1 Daftar barang dibeli: qty beli, diterima, sisa; status dihitung otomatis.
- FR-04.2 Catat penerimaan (boleh bertahap), checklist "terima semua", tanggal, catatan, riwayat.
- FR-04.3 Retur supplier, termasuk barang tidak jadi dikirim; penyelesaian refund atau penggantian.
- FR-04.4 Retur pelanggan: refund atau penggantian; kondisi barang layak stok, rusak, atau tidak kembali.
- FR-04.5 Refund masuk/keluar: Diproses, Terealisasi, Dibatalkan; boleh bertahap; dokumentasi.

**M05 Stok Sisa**
- FR-05.1 Daftar stok umum dan stok proyek: tersedia, dialokasikan, harga perolehan, asal proyek.
- FR-05.2 Pindahkan sisa proyek ke stok umum; alokasikan stok ke item pesanan.
- FR-05.3 Tambah manual, penyesuaian dengan alasan; riwayat masuk, keluar, dan penggunaan per proyek.

**M06 Laporan Profit Proyek**
- FR-06.1 Per proyek: nilai pesanan, pendapatan bersih, HPP, profit kotor, margin, biaya langsung, kerugian, hasil proyek, pemasukan/pengeluaran aktual, retur, refund, nilai stok.
- FR-06.2 Rekap semua proyek, filter proyek/periode, telusur ke transaksi sumber.

**M07 Report Kerusakan**
- FR-07.1 Laporan dengan proyek opsional, barang dari lot atau teks bebas, qty, tanggal, penyebab, foto.
- FR-07.2 Alur Dilaporkan → Diverifikasi/Ditolak. Laporan Admin dapat langsung diverifikasi. Filter proyek/periode.

**M08 Report Keuangan**
- FR-08.1 Catat pemasukan (proyek/pesanan opsional) dan pengeluaran **non-proyek**, kategori, lampiran.
- FR-08.2 Riwayat gabungan M03 + refund terealisasi + transaksi M08, dengan label sumber; rekap dan filter.

**M09 Tugas Harian**
- FR-09.1 Buat/tugaskan, proyek opsional, tanggal, deadline, prioritas.
- FR-09.2 Penanggung jawab mengubah status/progres, menambah catatan dan dokumentasi; riwayat dan filter.

**Pendukung**
- FR-10.1 Login dengan **username atau email**, logout, profil, ubah password, kelola akun (nonaktifkan, bukan hapus), permission per role.
- FR-10.2 Dashboard sesuai izin. FR-10.3 Pengaturan: cadangan default, batas unggah, identitas aplikasi.

- FR-10.4 Setiap input nominal rupiah otomatis diformat saat diketik. Setiap input password memiliki tombol tampilkan/sembunyikan.

Reset password lewat email tidak termasuk; Super Admin yang mengatur ulang. **[S]**

## 7. Non-Functional Requirements

| ID | Requirement |
|---|---|
| NFR-01 Performa | Daftar < 1 detik untuk 50 ribu baris di hosting wajar; server-side pagination; tanpa N+1 |
| NFR-02 Keamanan | CSRF, policy di setiap endpoint, rate limit login, output di-escape, `$fillable` eksplisit |
| NFR-03 File | JPG, PNG, WebP, PDF; maks 5 MB (dapat diatur); cek MIME asli; nama UUID; disk privat |
| NFR-04 Integritas | `DECIMAL(15,2)`, transaksi DB, row lock, FK `RESTRICT`, transaksi dibatalkan dan bukan dihapus |
| NFR-05 UX | Mobile-first 360px ke atas, target sentuh 44px, fokus terlihat, `prefers-reduced-motion` |
| NFR-06 Hosting | Session/cache database atau file; queue `sync`; cron hanya untuk backup dan rekonsiliasi |
| NFR-07 Audit | Transaksi penting mencatat siapa, kapan, sebelum/sesudah |
| NFR-08 Lokal | UI Indonesia, `Rp10.000.000`, tanggal `d M Y`, Asia/Jakarta |

Format respons AJAX: `{ "status": "success|error", "message": "…", "data": {}, "errors": {} }` dengan HTTP 200/201/403/404/409/422/500.

## 8. Business Rules

### 8.1 Proyek dan pesanan
- BR-01 Proyek dapat Selesai bila: semua pesanan Selesai/dibatalkan; tidak ada barang belum datang; tidak ada retur, refund, atau komplain terbuka; stok proyek = 0 (sistem menawarkan "Pindahkan semua ke stok umum"). **[S]**
- BR-02 Proyek Selesai/Dibatalkan terkunci. Koreksi lewat `projects.reopen` beserta alasan. Pengecualian: **pemasukan pelanggan** tetap boleh dicatat, karena pelunasan sering terlambat. **[S]**
- BR-03 Proyek dibatalkan hanya bila semua pesanannya dibatalkan dan syarat barang/retur BR-01 terpenuhi. **[S]**
- BR-04 Status maju satu langkah: Order Baru → Design Approve → Siap Produksi → Siap Kirim → Selesai. Mundur boleh dengan alasan sebelum Selesai. **[S]**
- BR-05 Pesanan Selesai membutuhkan semua item dicentang dan item ber-stok teralokasi penuh. **[S]**
- BR-06 Item punya penanda **Lacak stok** (default ya). Jasa atau barang tanpa rincian pembelian ditandai "tidak"; HPP-nya nol dan laporan menampilkan peringatan jumlah item tanpa HPP. **[S]**
- BR-07 Retur adalah kondisi pengecualian. Status menjadi `Retur` otomatis saat ada retur pelanggan terbuka dan kembali ke `Selesai` saat ditutup. Pengakuan pendapatan memakai `completed_at`, sehingga tidak hilang karena status berubah. **[S]**
- BR-08 Pembatalan memakai `cancelled_at`, bukan status ketujuh. Alokasi dilepas; barang tetap di stok proyek. Pesanan Selesai harus dibuka kembali dulu. **[S]**
- BR-09 Membuka kembali pesanan Selesai membalik mutasi pemakaian (tanggal efektif sama dengan mutasi asal) dan mengembalikan alokasi. Ditolak bila sudah ada retur pelanggan aktif. **[S]**

### 8.2 Pembelian dan penerimaan
- BR-10 Nominal nota wajib > 0. Total rincian ≤ nominal; **selisihnya otomatis menjadi biaya langsung proyek** (ongkir, admin). Diskon dimasukkan sebagai harga satuan bersih. **[S]**
- BR-11 Pengeluaran tanpa rincian = seluruhnya biaya langsung. **[S]**
- BR-12 Cadangan = saran per item dari pengaturan (awal 5), bukan batas. **[S]**
- BR-13 Total diterima ≤ qty beli. Kelebihan kiriman dicatat dengan mengoreksi pembelian. Hanya yang diterima masuk stok. **[S]**
- BR-14 Barang yang terkait item pesanan otomatis dialokasikan saat diterima, sampai kebutuhan item terpenuhi; sisanya tersedia di stok proyek. **[S]**
- BR-15 Baris yang sudah diterima: nama/keterangan boleh diubah; qty tidak boleh di bawah yang diterima; harga terkunci bila lot sudah terpakai, dipindah, diretur, atau rusak. Pengeluaran yang punya penerimaan aktif tidak dapat dibatalkan. **[S]**

### 8.3 Stok
- BR-16 Harga perolehan memakai **identifikasi lot**: tiap lot membawa harga belinya. Sistem menyarankan lot terlama dulu. **[S]**
- BR-17 `tersedia = on_hand − reserved`; keduanya tidak pernah negatif. Alokasi mengurangi *tersedia*; **stok fisik dan HPP bergerak saat pesanan Selesai**. **[S]**
- BR-18 Lot proyek hanya dipakai proyek itu. Proyek lain memakainya setelah dipindah ke stok umum; HPP lalu dibebankan ke proyek pemakai. **[S]**
- BR-19 Pemindahan ke stok umum dilakukan manual kapan saja atas jumlah tersedia, dan wajib sebelum proyek Selesai. **[S]**
- BR-20 Mutasi tidak diubah atau dihapus; koreksi lewat mutasi pembalik. Penyesuaian minus otomatis membuat kerugian jenis Penyesuaian. **[S]**

### 8.4 Retur dan refund

| Kejadian | Stok | Pendapatan/HPP | Kas | Kerugian |
|---|---|---|---|---|
| Retur supplier dibuat | Keluar dari lot | – | – | – |
| Barang tidak jadi dikirim | – (sisa kedatangan berkurang) | – | – | – |
| Penggantian dari supplier | Masuk, harga lot sama | – | – | – |
| Refund supplier terealisasi | – | – | Masuk | – |
| Retur supplier ditutup dengan kekurangan | – | – | – | Selisih otomatis |
| Retur pelanggan, layak stok | Masuk ke lot asal | Pendapatan turun (jika refund); HPP turun | – | – |
| Retur pelanggan, rusak | Masuk lalu keluar rusak | Sama seperti di atas | – | Sebesar nilai perolehan |
| Retur pelanggan, tidak kembali | – | Pendapatan turun; HPP tetap | – | – |
| Penggantian ke pelanggan | Keluar dari lot | HPP bertambah; pendapatan tetap | – | – |
| Refund pelanggan terealisasi | – | – (sudah turun saat retur) | Keluar | – |
| Refund DP pesanan batal | – | – | Keluar | – |
| Kompensasi komplain | – | – | Keluar saat realisasi | Dibuat saat kompensasi dicatat |

- BR-21 Retur dan refund adalah dua catatan. **Retur memengaruhi laba/stok; refund hanya memengaruhi kas**, dan hanya saat Terealisasi. **[S]**
- BR-22 Retur pelanggan hanya untuk pesanan yang sudah Selesai. Qty ≤ terjual − sudah diretur. Nilai pengurang pendapatan ≤ qty × harga jual. **[S]**
- BR-23 Total refund ≤ nilai retur. Kelebihan dari supplier dicatat sebagai pemasukan lain di M08. **[S]**

### 8.5 Kerugian dan kerusakan
- BR-24 Satu tabel `loss_records` untuk semua jenis: kerusakan, selisih retur, kompensasi, penyesuaian, lainnya. M07 hanya menampilkan jenis kerusakan. **[S]**
- BR-25 Kerusakan dari lot: nilai = qty × harga lot (otomatis), stok turun saat diverifikasi. Barang di luar lot: nominal manual, hanya untuk nilai yang **belum** tercatat sebagai HPP atau pengeluaran. **[S]**
- BR-26 Pembelian pengganti dicatat sebagai pembelian biasa, bukan ditambahkan lagi ke nilai kerugian. **[S]**

### 8.6 Keuangan

```
Nilai pesanan        = Σ qty × harga jual pesanan yang tidak dibatalkan
Pendapatan bersih    = Σ pesanan Selesai − Σ pengurang pendapatan dari retur pelanggan
HPP                  = Σ mutasi pemakaian − Σ retur pelanggan yang kembali − pembalikan
Profit kotor         = Pendapatan bersih − HPP
Margin               = Profit kotor ÷ Pendapatan bersih × 100%   ("–" bila pendapatan 0)
Biaya langsung       = Σ (nominal pengeluaran − Σ rincian barangnya)
Hasil proyek         = Profit kotor − Biaya langsung − Kerugian terverifikasi
Pemasukan aktual     = pemasukan M08 + refund supplier terealisasi
Pengeluaran aktual   = pengeluaran M03 + pengeluaran umum M08 + refund pelanggan terealisasi
Selisih kas          = Pemasukan aktual − Pengeluaran aktual
Nilai persediaan     = Σ on_hand × harga lot
```

- BR-27 Profit kotor mengikuti rumus brief. "Hasil proyek" ditampilkan di bawahnya agar biaya jasa/ongkir dan kerugian tetap terlihat. **[S]**
- BR-28 Tanggal periode: pendapatan = tanggal selesai; HPP = tanggal efektif mutasi; retur = tanggal retur; biaya = tanggal nota; kas = tanggal realisasi. **[S]**
- BR-29 **Satu sumber:** pengeluaran proyek hanya di `expenses`; pengeluaran umum dan pemasukan hanya di `financial_transactions`; refund hanya di `refunds`. Pengeluaran M08 yang memilih proyek diarahkan ke form M03 dan ditolak server bila dipaksa. **[S]**
- BR-30 Identitas rekonsiliasi per baris pembelian: `qty × harga = belum datang + persediaan + HPP bersih + kerugian + retur dalam proses + refund terealisasi ± penyesuaian`. Dijadikan tes otomatis. **[S]**

Simulasi: beli 105 × Rp60.000, terima 105, alokasi 100, Selesai → pendapatan Rp10.000.000, HPP Rp6.000.000, profit Rp4.000.000 (40%), stok 5 pcs = Rp300.000. Bila 10 pcs layak lalu diretur dengan refund: pendapatan Rp9.000.000, HPP Rp5.400.000, profit Rp3.600.000 (40%), stok 15 pcs = Rp900.000.

### 8.7 Tugas
- BR-31 Staff hanya mengubah status/progres/catatan tugasnya. Selesai = progres 100% dan mengisi `completed_at`; dapat dibuka kembali oleh pemberi tugas. **[S]**

## 9. User Flow dan Workflow

```mermaid
flowchart TD
  A[Buat proyek] --> B[Tambah pesanan dan item]
  B --> C{Sumber item}
  C -->|Stok| D[Alokasi dari stok umum]
  C -->|Manual| E[Catat pengeluaran: nota dan nominal]
  E --> F{Ada rincian barang?}
  F -->|Tidak| G[Biaya langsung]
  F -->|Ya| H[Menunggu kedatangan]
  H --> I[Terima sebagian atau lengkap]
  I --> J[Lot stok proyek]
  J --> K[Alokasi ke item]
  D --> L[Checklist dan status pesanan]
  K --> L
  L --> M[Pesanan Selesai: pendapatan dan HPP diakui]
  J --> N[Sisa dipindah ke stok umum]
  M --> O[Laporan profit]
  G --> O
  N --> P[Proyek Selesai]
  O --> P
  I -.-> Q[Retur supplier atau rusak]
  M -.-> R[Retur pelanggan]
```

```mermaid
stateDiagram-v2
  [*] --> OrderBaru
  OrderBaru --> DesignApprove
  DesignApprove --> SiapProduksi
  SiapProduksi --> SiapKirim
  SiapKirim --> Selesai
  Selesai --> Retur: retur pelanggan dibuka
  Retur --> Selesai: retur ditutup
  Selesai --> SiapKirim: buka kembali
```

**Flow Staff:** login → Tugas Saya → buka proyek → centang item / catat kedatangan / lapor kerusakan → unggah foto.

## 16. Acceptance Criteria

Setiap endpoint juga tunduk pada **AC umum**:
- AC-GEN-001 Given pengguna tanpa izin, When memanggil endpoint langsung, Then 403 tanpa data.
- AC-GEN-002 Given input tidak valid, When disimpan, Then 422, pesan per field, isian dipertahankan, dan data tidak berubah.
- AC-GEN-003 Given form sama terkirim dua kali, When keduanya diproses, Then hanya satu catatan tersimpan.
- AC-GEN-004 Given daftar 250 data, When membuka halaman 1 dengan 25/halaman, Then tampil "1–25 dari 250"; `per_page` selain 25/50/75/100 ditolak.
- AC-GEN-005 Given kegagalan di tengah proses multi-tabel, When terjadi, Then semuanya di-rollback dan pesan umum tampil.

| ID | Given | When | Then |
|---|---|---|---|
| AC-AUTH-001 | Staff tanpa `reports.profit`/`finance.view` | Membuka laporan atau endpoint-nya | 403, tanpa data keuangan |
| AC-AUTH-002 | Akun nonaktif | Login atau sesi masih berjalan | Ditolak/dikeluarkan dengan pesan jelas |
| AC-AUTH-003 | 5 login gagal dalam 1 menit | Mencoba lagi | Dibatasi sementara |
| AC-AUTH-004 | Staff membuka pesanan | JSON diterima | Tidak memuat field harga |
| AC-AUTH-005 | Hanya satu Super Admin aktif | Ia dinonaktifkan/diturunkan | Ditolak |
| AC-AUTH-006 | Password lama salah | Ubah password | Ditolak pada field terkait |
| AC-AUTH-007 | Akun aktif dengan username dan email | Login dengan salah satunya, huruf besar/kecil bebas | Keduanya berhasil; percobaan gagal lewat username dan email dihitung bersama |
| AC-AUTH-008 | Username sudah dipakai, memuat `@`, atau memuat spasi | Akun disimpan | 422 pada field username |
| AC-PROJECT-001 | Admin berizin | Simpan proyek valid | Tersimpan, toast, daftar diperbarui tanpa reload |
| AC-PROJECT-002 | Proyek memiliki pesanan | Dihapus | Ditolak; opsi arsip ditawarkan |
| AC-PROJECT-003 | Masih ada barang belum datang | Diselesaikan | Ditolak dengan daftar penghalang |
| AC-PROJECT-004 | Proyek Selesai | Tambah pengeluaran / tambah pemasukan | Pengeluaran ditolak; pemasukan diterima |
| AC-PROJECT-005 | Staff bukan anggota | Membuka URL proyek | 403 dan tidak muncul di daftar |
| AC-COMPLAINT-001 | Proyek berjalan | Komplain dicatat lalu diselesaikan | Status, penyelesaian, dan jumlah di ringkasan berubah |
| AC-ORDER-001 | Item 100 × Rp100.000 | Disimpan dengan total palsu dari klien | Total server Rp10.000.000 |
| AC-ORDER-002 | Nomor `+62812…` / `abc` | Disimpan | Pertama diterima; kedua 422 |
| AC-ORDER-003 | Item belum dicentang atau alokasi kurang | Diselesaikan | Ditolak; item disebutkan |
| AC-ORDER-004 | Pesanan punya alokasi 3 | Dibatalkan | Alokasi dilepas, tersedia +3, riwayat tercatat |
| AC-ORDER-005 | Pesanan Selesai tanpa retur | Dibuka kembali lalu diselesaikan lagi | Pendapatan dan HPP tetap terhitung sekali |
| AC-ORDER-006 | Qty item dikurangi 100 → 90 dengan alokasi 100 | Disimpan | 10 dilepas otomatis |
| AC-ORDER-007 | Kode order/invoice sudah dipakai | Disimpan | 422 pada field terkait |
| AC-ORDER-008 | Item dicentang Staff anggota | Disimpan | Progres berubah; pelaku dan waktu tercatat |
| AC-FILE-001 | File `.php` berganti nama `.jpg`, atau > 5 MB | Diunggah | Ditolak |
| AC-FILE-002 | Pengguna tanpa akses induk | Membuka `/attachments/{id}` | 403 |
| AC-EXPENSE-001 | Nota, nominal, tanggal, keterangan valid | Disimpan | Terhubung proyek, total bertambah sekali, muncul di M08 |
| AC-EXPENSE-002 | Nominal Rp6.350.000, rincian Rp6.300.000 | Disimpan | Biaya langsung Rp50.000 |
| AC-EXPENSE-003 | Rincian > nominal | Disimpan | 422 |
| AC-EXPENSE-004 | Kebutuhan item 100, cadangan 5 | Item dipilih pada rincian | Saran 105 dan dapat diubah |
| AC-EXPENSE-005 | Sudah ada penerimaan aktif | Dibatalkan | Ditolak |
| AC-EXPENSE-006 | Belum ada penerimaan | Dibatalkan dengan alasan | Tetap tersimpan, keluar dari total |
| AC-RECEIPT-001 | Dibeli 105 | Terima 60 lalu 45 | Sebagian → Lengkap; stok +60, +45 |
| AC-RECEIPT-002 | Sisa 45 | Terima 46 | 422; stok tetap |
| AC-RECEIPT-003 | Terkait item butuh 100 | Terima 105 | 100 teralokasi, 5 tersedia |
| AC-RECEIPT-004 | Penerimaan salah, barang belum terpakai | Dibatalkan | Mutasi pembalik dibuat; stok turun |
| AC-RETURN-001 | Tersedia 5 | Retur supplier 3 | Stok 2; kas belum berubah |
| AC-RETURN-002 | Retur senilai Rp180.000, refund cair Rp150.000 | Retur ditutup | Kas +Rp150.000; kerugian Rp30.000 satu kali |
| AC-RETURN-003 | Retur supplier 3 dengan penggantian | Terima 3 pengganti | Stok +3 dengan harga lot; tanpa pengeluaran baru |
| AC-RETURN-004 | 10 dari 100 diretur pelanggan, layak, refund | Dicatat | Angka sama dengan simulasi 8.6; status Retur |
| AC-RETURN-005 | Seperti di atas, tetapi rusak | Dicatat | Tidak menambah stok; kerugian Rp600.000 |
| AC-RETURN-006 | Sudah diretur 95 dari 100 | Retur 6 lagi | 422 |
| AC-RETURN-007 | Belum datang 5, supplier gagal kirim | Catat barang tidak dikirim 5 | Sisa kedatangan 0; stok tetap |
| AC-REFUND-001 | Refund Diproses | Laporan kas dibuka | Tidak dihitung sampai Terealisasi |
| AC-REFUND-002 | Retur pelanggan sudah mengurangi pendapatan | Refund terealisasi | Hanya kas berubah |
| AC-STOCK-001 | Stok umum 5 | Alokasi 3 ke proyek baru | Reserved 3, tersedia 2, on hand 5 |
| AC-STOCK-002 | Tersedia 5 | Alokasi 6 | 422; data tetap |
| AC-STOCK-003 | Tersedia 5 | Dua pengguna serentak mengalokasikan 4 | Satu berhasil, satu ditolak |
| AC-STOCK-004 | Sisa proyek 5 @Rp60.000 | Dipindah ke stok umum | Lot umum 5, harga dan asal proyek sama |
| AC-STOCK-005 | Lot milik proyek A | Dipakai proyek B | Ditolak sebelum dipindah |
| AC-STOCK-006 | `stock.adjust`, penyesuaian −1 | Disimpan tanpa / dengan alasan | 422 / mutasi dan kerugian tercatat |
| AC-STOCK-007 | Pengguna ber-`stock.adjust` | Tambah stok manual 10 | Lot umum baru dan satu mutasi masuk |
| AC-DAMAGE-001 | Staff melaporkan 2 rusak dari lot | Sebelum / sesudah verifikasi | Belum berdampak / stok −2, kerugian 2 × harga lot |
| AC-DAMAGE-002 | Kerusakan terverifikasi | Laporan proyek dibuka | Kerugian muncul tepat satu kali |
| AC-DAMAGE-003 | Laporan ditolak atau dibatalkan | Laporan dibuka | Tidak dihitung; stok pulih bila pernah berkurang |
| AC-PROFIT-001 | Pendapatan Rp10 jt, HPP Rp6 jt, stok Rp300 rb | Laporan dibuka | Profit Rp4 jt, margin 40% |
| AC-PROFIT-002 | Belum ada pesanan Selesai | Laporan dibuka | Pendapatan 0, margin "–", estimasi terpisah |
| AC-PROFIT-003 | Ada item tidak dilacak | Laporan dibuka | Peringatan jumlah item tanpa HPP |
| AC-PROFIT-004 | Angka pada laporan | Diklik | Rincian berjumlah sama persis |
| AC-FINANCE-001 | Pengeluaran M03 Rp1 jt | Rekap M08 dibuka | Muncul sekali, label sumber "Proyek" |
| AC-FINANCE-002 | Pengeluaran M08 dengan `project_id` | Dikirim ke server | 422 dan diarahkan ke M03 |
| AC-FINANCE-003 | DP Rp5 jt, pesanan belum Selesai | Laporan dibuka | Kas Rp5 jt; pendapatan diakui 0 |
| AC-FINANCE-004 | Filter kategori/proyek/periode | Diterapkan | Daftar dan total memakai filter yang sama |
| AC-TASK-001 | Admin menugaskan Staff | Disimpan | Muncul di Tugas Saya |
| AC-TASK-002 | Staff lain | Mengubah tugas itu | 403 |
| AC-TASK-003 | Penanggung jawab menandai Selesai dan mengunggah foto | Disimpan | Progres 100%, waktu dan dokumentasi tercatat |
| AC-DASH-001 | Staff / Super Admin | Membuka dashboard | Tanpa data uang / angka sama dengan laporan |
| AC-UI-001 | Lebar 360px | Membuka setiap modul | Tabel menjadi kartu; tanpa scroll horizontal halaman |
| AC-UI-002 | Input nominal mana pun | Mengetik atau menempel `1500000` | Tampil `Rp1.500.000`; server menerima `1500000` |
| AC-UI-003 | Input password mana pun | Tombol mata ditekan | Password tampil/tersembunyi; isi dan posisi kursor tetap; kembali tersembunyi saat dikirim |

## 20. Daftar Keputusan

Blueprint disetujui pada 2 Desember 2026 tanpa catatan perubahan, sehingga semua rekomendasi berlaku. D-23 dan D-24 masih menunggu informasi.

| # | Pertanyaan | Keputusan / rekomendasi | Konsekuensi |
|---|---|---|---|
| D-01 | 5 pcs per produk/proyek? | **[S]** Per item | Tiga item dapat disarankan 15 pcs cadangan |
| D-02 | Dapat diubah? | **[S]** Ya, default dan per pembelian | – |
| D-03 | Jumlah dan harga beli? | **[S]** Rincian opsional | Tanpa rincian = tanpa HPP |
| D-04 | Kapan sisa ke stok umum? | **[S]** Manual, wajib sebelum proyek Selesai | Satu klik tambahan, asal barang jelas |
| D-05 | Kapan stok berkurang? | **[S]** Tersedia saat alokasi, fisik saat Selesai | Barang terkirim masih on hand sampai status Selesai |
| D-06 | Harga berbeda? | **[S]** Per lot, saran terlama dulu | Lebih akurat daripada rata-rata |
| D-07 | Batal setelah alokasi? | **[S]** Alokasi dilepas otomatis | Barang tetap di stok proyek |
| D-08 | Diterima sebagian? | **[S]** Boleh bertahap | Hanya yang diterima menjadi stok |
| D-09 | Retur/refund/penggantian? | **[S]** Tabel 8.4 | Retur dan refund dua catatan |
| D-10 | Kerusakan? | **[S]** Berdampak setelah verifikasi | Laporan Staff perlu dicek Admin |
| D-11 | Pendapatan terealisasi? | **[S]** Saat pesanan Selesai | Profit berjalan hanya estimasi |
| D-12 | Penjualan vs pemasukan? | **[S]** Pembayaran dicatat di M08 | Admin pencatat pembayaran butuh `finance.manage` |
| D-13 | Profit dengan stok sisa? | **[S]** Stok tidak masuk HPP | Sesuai simulasi |
| D-14 | Kerugian ganda? | **[S]** Satu tabel kerugian | – |
| D-15 | Ubah setelah proyek selesai? | **[S]** Buka kembali dengan alasan | Pemasukan tetap boleh |
| D-16 | Akses keuangan? | **[S]** Tiga lapis: `amounts`, `reports`, `finance` | Admin default tidak melihat profit |
| D-17 | Duplikasi M03–M08? | **[S]** Satu sumber per transaksi | Pengeluaran proyek selalu lewat M03 |
| D-18 | Biaya jasa (sablon, cetak, ongkir) masuk HPP? | **[S]** Tidak; ditampilkan sebagai biaya langsung | **Perlu perhatian:** profit kotor tampak lebih tinggi bila biaya jasa besar; lihat juga "Hasil proyek" |
| D-19 | Kode invoice wajib sejak awal? | **[S]** Ya, sesuai brief, dan unik | Pesanan tanpa invoice belum bisa disimpan |
| D-20 | Format kode | **[S]** Otomatis `PRJ-2612-0001`; kode order dapat diganti saat dibuat | – |
| D-21 | Satuan pecahan (meter, kg)? | **[S]** Tidak, qty bilangan bulat | Jika perlu, qty harus DECIMAL sejak awal |
| D-22 | Satu nota untuk banyak proyek? | **[S]** Dicatat terpisah per proyek | Nota diunggah lebih dari sekali |
| D-23 | Logo dan warna Nouvity | Menunggu aset | Warna netral sementara, satu variabel CSS |
| D-24 | Detail hosting: versi MySQL, SSH, cron, document root | Menunggu info | Diperlukan paling lambat P09-1, idealnya P02-1 |

Keputusan yang paling mahal bila diubah setelah Fase 03–05: **D-05, D-16, D-18, D-21**.

### Revisi setelah persetujuan

| # | Tanggal | Keputusan | Konsekuensi |
|---|---|---|---|
| D-25 | 2026-12-02 | **[S]** Frontend memakai Tailwind CSS 4, menggantikan Bootstrap 5 pada brief | Modal, dropdown, tab, dan sidebar mobile memakai JavaScript sendiri karena tidak ada JS Bootstrap. Browser minimal: Chrome 111, Safari 16.4, Firefox 128 |
| D-26 | 2026-12-02 | **[S]** Ikon memakai Font Awesome Free | Menggantikan Bootstrap Icons; di-host sendiri, tanpa CDN |
| D-27 | 2026-12-02 | **[S]** Login dengan username atau email | Setiap akun wajib memiliki keduanya; username unik dan tidak boleh memuat `@` agar tidak tertukar dengan email |
| D-28 | 2026-12-02 | **[S]** Semua input nominal otomatis berformat rupiah | Lewat `money-input`; database dan server tetap memakai angka mentah |
| D-29 | 2026-12-02 | **[S]** Semua input password memiliki tampilkan/sembunyikan | Lewat `password-input` |
| D-30 | 2026-12-02 | **[S]** AJAX memakai `fetch` bawaan browser, bukan Axios | `ajax-helpers.js` wajib menangani `response.ok`, timeout, pembatalan request, dan error JSON; tidak ada instance Axios di project |
| D-31 | 2026-12-02 | **[S]** Saran qty dikurangi barang yang sudah dibeli tetapi belum datang | Mencegah pembelian ganda; minimal 0 dan tetap dapat diubah |
| D-32 | 2026-12-03 | **[S]** Cadangan yang sudah datang ikut dikurangkan dari saran qty | Butuh 100, cadangan 5, sudah diterima 105: saran 0 |
