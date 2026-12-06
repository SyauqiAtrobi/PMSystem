# Nouvity PMSystem: Arsitektur dan Database

Nomor bagian mengikuti blueprint Fase 01 dan sama di semua dokumen: [Requirements](01-requirements.md) (1–9, 16, 20) · [Arsitektur & Database](02-architecture-database.md) (10–15, 17) · [Roadmap & Testing](03-roadmap-testing.md) (18–19) · [Changelog](CHANGELOG.md).

Rancangan ini menjadi acuan migration. Perubahan struktur saat implementasi wajib diperbarui di sini dan dicatat di changelog.

## 10. Hubungan dan Dependensi Modul

```mermaid
flowchart LR
  M01[01 Proyek] --> M02[02 Pesanan]
  M01 --> M03[03 Pengeluaran]
  M03 --> M04[04 Kedatangan dan Retur]
  M02 --> M04
  M04 --> M05[05 Stok]
  M05 --> M02
  M05 --> M07[07 Kerusakan]
  M02 --> M06[06 Profit]
  M03 --> M06
  M05 --> M06
  M07 --> M06
  M03 --> M08[08 Keuangan]
  M04 --> M08
  M08 --> M06
  M01 --> M09[09 Tugas]
```

Konsekuensi: buku stok dan `loss_records` dibutuhkan sejak penerimaan/retur, jadi **fondasinya maju ke Fase 04**. Penyelesaian pesanan butuh alokasi, jadi **transisi ke Selesai baru aktif di Fase 05**.

## 11. Navigasi dan Sitemap

```
/login
/                      Dashboard
Operasional
  /projects            daftar · /projects/{id} detail bertab
  /orders              daftar · /orders/{id} detail
  /expenses            Pengeluaran
  /shipments           tab Kedatangan · Retur · Refund
  /inventory           tab Stok Umum · Stok Proyek · Riwayat
  /damage-reports      Kerusakan
  /daily-tasks         Tugas Harian
Laporan
  /project-reports     Profit Proyek
  /financial-reports   Keuangan
Sistem
  /users               Pengguna & Hak Akses · /settings · /profile
/attachments/{id}      preview/unduh terotorisasi
```
Menu tanpa izin tidak ditampilkan. Di mobile, sidebar menjadi panel geser (drawer).

## 12. Arsitektur Laravel

- Alur: Route → `auth` + `active` → Form Request → Controller tipis → Service (hanya logika multi-tabel) → Model → JSON.
- **Authorization:** permission didaftarkan sebagai Gate; Policy menangani akses per data; scope `visibleTo($user)` mencegah IDOR pada daftar. Tanpa paket tambahan.
- **Service yang dibuat:**
  - `StockService`: satu-satunya penulis lot, alokasi, dan mutasi.
  - `OrderService`: status, selesai, buka kembali, batal.
  - `PurchaseService`: pengeluaran, rincian, penerimaan.
  - `ReturnService`: retur dan refund.
  - `FinanceReportService`: satu-satunya tempat rumus bagian 8.6.
  - `AttachmentService`, `DocumentNumberService`.
- **Konkurensi:** `DB::transaction` + `lockForUpdate`, urutan kunci tetap: proyek → pesanan → lot (id naik); retry saat deadlock.
- **Double submit:** tombol nonaktif + header `X-Submission-Token` (UUID) pada semua POST, PUT, PATCH, dan DELETE, diklaim lewat `Cache::add` (cache database, 10 menit) di middleware. Token kosong atau tidak valid ditolak 422; kiriman kedua mendapat 409. Server melepas token bila proses gagal. Klien mempertahankan token sampai server menyatakan berhasil atau form di-reset. **Pengecualian:** `login.attempt` dan `logout`, karena tidak membuat catatan, mengganti sesi, dan boleh dikirim sebagai form HTML biasa; login dibatasi rate limit.
- **Form Request:** otorisasi ada di `authorize()` agar 403 muncul sebelum 422. Aturan yang bergantung pada baris terkunci (sisa stok, status, batas retur) tetap di Service. `ReasonRequest` dan `AttachmentRequest` dipakai bersama dan menolak rute yang tidak terdaftar.
- **Nominal:** controller memakai `HidesAmounts` untuk menghapus kolom nominal tanpa `amounts.view`; laporan keuangan dan profit mewajibkan `amounts.view`.
- **Uang:** hitung dengan SQL `SUM` atau `bcmath`; klien mengirim angka mentah tanpa format.
- **Frontend:** `ajax-helpers.js` berisi pembungkus `fetch`, toast, modal, konfirmasi, dan satu `DataTable` generik (cari debounce 400 ms, filter otomatis, sort header, 25/50/75/100).

## 13. Struktur Project

```
app/Enums/                  status pesanan, jenis mutasi, dsb. (ganti string lepas)
app/Http/Controllers/       satu per modul
app/Http/Requests/          validasi terstruktur
app/Http/Middleware/        EnsureUserIsActive, PreventDuplicateSubmission
app/Models/  app/Policies/  app/Services/
database/migrations/  factories/  seeders/
resources/views/layouts/dashboard.blade.php
resources/views/components/ modal, confirm, toast, spinner, pagination
resources/views/<modul>/index.blade.php    satu file per modul
resources/css/app.css   resources/js/app.js   resources/js/charts.js   resources/js/ajax-helpers.js
routes/web.php   tests/Feature/  tests/Unit/   docs/
```

View di luar daftar brief yang **ikut disetujui bersama blueprint ini**: `auth/login`, `projects/show`, `orders/show`, `users/index`, `settings/index`, `profile/index`. Tidak ada partial per tab.

Dependensi frontend: `tailwindcss` dan `@tailwindcss/vite` (sudah ada), `@fortawesome/fontawesome-free` (ikon, di-host sendiri), `chart.js` (grafik dashboard). Axios tidak dipakai karena seluruh permintaan data berjalan di dalam aplikasi Laravel yang sama; AJAX memakai `fetch` bawaan browser. Tidak ada paket Composer baru untuk production; Boost hanya dev.

## 14. ERD Awal

```mermaid
erDiagram
  roles ||--o{ users : memiliki
  roles ||--o{ role_permissions : memiliki
  users ||--o{ project_members : anggota
  projects ||--o{ project_members : anggota
  projects ||--o{ orders : memiliki
  orders ||--|{ order_items : berisi
  projects ||--o{ expenses : memiliki
  expenses ||--o{ expense_items : rincian
  order_items ||--o{ expense_items : kebutuhan
  expense_items ||--o{ goods_receipts : diterima
  expense_items ||--o| stock_lots : menjadi
  stock_lots ||--o{ stock_lots : dipindah
  stock_lots ||--o{ stock_movements : mutasi
  stock_lots ||--o{ stock_allocations : dialokasikan
  order_items ||--o{ stock_allocations : memakai
  projects ||--o{ returns : memiliki
  expense_items ||--o{ returns : supplier
  stock_allocations ||--o{ returns : pelanggan
  returns ||--o{ goods_receipts : penggantian
  returns ||--o{ refunds : refund
  projects ||--o{ refunds : memiliki
  projects ||--o{ complaints : memiliki
  projects ||--o{ loss_records : kerugian
  stock_lots ||--o{ loss_records : rusak
  projects ||--o{ financial_transactions : pemasukan
  financial_categories ||--o{ financial_transactions : kategori
  projects ||--o{ daily_tasks : tugas
  users ||--o{ daily_tasks : penanggung_jawab
  daily_tasks ||--o{ task_notes : catatan
```

## 15. Database Dictionary Awal

Konvensi: PK `id` BIGINT UNSIGNED; `created_at`/`updated_at` di semua tabel; FK `RESTRICT` kecuali disebut lain; uang `DECIMAL(15,2)`; qty `INT UNSIGNED`; status `VARCHAR(30)` + Enum PHP; `?` = nullable. **Void** = `voided_at?`, `voided_by?`, `void_reason?`. FK selalu diindeks.

| Tabel dan tujuan | Kolom | Unique, index, integritas |
|---|---|---|
| **roles** – role | `name` V50, `label` V100 | U `name` |
| **role_permissions** – izin per role | `role_id` FK cascade, `permission` V60 | U (`role_id`,`permission`); daftar permission dikunci di Enum |
| **users** – akun (kolom tambahan) | `username` V50, `role_id` FK, `phone?` V20, `is_active` BOOL d.1 | U `username`, U `email`; keduanya wajib dan disimpan huruf kecil; username hanya huruf, angka, titik, garis bawah, strip; Super Admin aktif terakhir tidak bisa dinonaktifkan |
| **settings** – pengaturan | `key` V100, `value?` TEXT | U `key` |
| **document_sequences** – nomor dokumen | `prefix` V10, `period` CHAR4, `last_number` INT d.0 | U (`prefix`,`period`); dikunci saat dipakai |
| **projects** – pusat data | `code` V30, `name` V150, `description?` TEXT, `pic_id` FK users, `start_date` DATE, `target_date?` DATE, `status` d.`belum_dimulai`, `notes?` TEXT, `completed_at?`, `archived_at?`, `created_by` FK | U `code`; I `status`,`target_date`; target ≥ mulai |
| **project_members** – akses Staff | `project_id` FK cascade, `user_id` FK | U (`project_id`,`user_id`) |
| **orders** – pesanan | `project_id` FK, `code` V30, `invoice_code` V50, `invoice_sent_at?`, `company_name` V150, `pic_name` V100, `phone` V20, `shipping_address` TEXT, `notes?` TEXT, `is_self_pickup` BOOL d.0, `status` d.`order_baru`, `completed_at?`, `cancelled_at?`, `cancel_reason?`, `created_by` FK | U `code`, U `invoice_code`; I (`project_id`,`status`),`completed_at`,`company_name`,`pic_name` |
| **order_items** – produk | `order_id` FK, `source` (`manual`/`stok`), `name` V150, `unit` V20 d.`pcs`, `qty`, `unit_price`, `tracks_stock` BOOL d.1, `notes?`, `checked_at?`, `checked_by?` FK | CHECK qty>0, harga ≥0; subtotal dihitung, tidak disimpan |
| **expenses** – pengeluaran proyek | `code` V30, `project_id` FK, `expense_date` DATE, `amount`, `description` TEXT, `created_by` FK, Void | U `code`; I (`project_id`,`expense_date`); CHECK amount>0 |
| **expense_items** – rincian barang | `expense_id` FK, `order_item_id?` FK, `name` V150, `unit` V20, `qty`, `unit_price` | CHECK qty>0; Σ ≤ nominal; item pesanan harus dari proyek yang sama |
| **goods_receipts** – penerimaan | `expense_item_id` FK, `return_id?` FK (penggantian), `qty`, `received_date` DATE, `notes?`, `received_by` FK, Void | I `received_date`; batas BR-13 |
| **stock_lots** – barang per harga | `expense_item_id?` FK, `source_lot_id?` FK, `origin_project_id?` FK, `project_id?` FK (null = stok umum), `name` V150, `unit` V20, `unit_cost`, `qty_on_hand` d.0, `qty_reserved` d.0, `created_by` FK | U `expense_item_id`; I (`project_id`,`name`); CHECK `qty_reserved ≤ qty_on_hand` |
| **stock_allocations** – pemakaian pesanan | `stock_lot_id` FK, `order_item_id` FK, `return_id?` FK (pengganti), `qty`, `status` (`reserved`,`issued`,`released`,`reversed`), `created_by` FK | I (`order_item_id`,`status`); alokasi aktif non-pengganti ≤ qty item |
| **stock_movements** – buku mutasi | `stock_lot_id` FK, `type`, `qty` INT bertanda, `unit_cost`, `project_id?` FK (penanggung), `order_item_id?` FK, `reference_type?`, `reference_id?`, `reversal_of_id?` FK, `occurred_on` DATE, `notes?`, `created_by` FK | U (`reference_type`,`reference_id`,`type`,`stock_lot_id`), U `reversal_of_id`; I (`project_id`,`type`,`occurred_on`); append-only |
| **returns** – retur satu barang | `code` V30, `type` (`supplier`/`pelanggan`), `project_id` FK, `expense_item_id?` FK, `stock_lot_id?` FK, `order_item_id?` FK, `stock_allocation_id?` FK, `is_undelivered` BOOL d.0, `qty`, `unit_cost?`, `credit_amount` d.0, `resolution` (`refund`/`penggantian`), `condition?` (`layak_stok`,`rusak`,`tidak_kembali`), `reason` TEXT, `return_date` DATE, `status` (`diproses`,`selesai`,`dibatalkan`), `closed_at?`, `created_by` FK | U `code`; I (`project_id`,`type`,`status`),`return_date`; supplier wajib `expense_item_id`, pelanggan wajib `order_item_id` |
| **refunds** – uang kembali | `code` V30, `project_id` FK, `return_id?` FK, `order_id?` FK, `kind` (`retur`,`pembatalan`,`kompensasi`), `direction` (`masuk`/`keluar`), `amount`, `status` (`diproses`,`terealisasi`,`dibatalkan`), `realized_date?` DATE, `notes?`, `created_by` FK | U `code`; I (`status`,`realized_date`); CHECK amount>0; terealisasi wajib bertanggal |
| **complaints** – komplain | `project_id` FK, `order_id?` FK, `complaint_date` DATE, `description` TEXT, `status` d.`baru`, `resolution?` TEXT, `created_by` FK | I (`project_id`,`status`) |
| **loss_records** – semua kerugian | `code` V30, `type`, `project_id?` FK, `stock_lot_id?` FK, `return_id?` FK, `refund_id?` FK, `complaint_id?` FK, `item_name?` V150, `qty?`, `amount` d.0, `incident_date` DATE, `cause?` V150, `description` TEXT, `status` (`dilaporkan`,`diverifikasi`,`ditolak`), `reported_by` FK, `verified_by?` FK, `verified_at?`, Void | U `code`, U (`type`,`return_id`), U `refund_id`; I (`project_id`,`status`,`incident_date`) |
| **financial_categories** | `name` V100, `type` (`masuk`/`keluar`), `is_active` d.1 | U (`name`,`type`) |
| **financial_transactions** – pemasukan dan pengeluaran umum | `code` V30, `type`, `category_id` FK, `project_id?` FK, `order_id?` FK, `transaction_date` DATE, `amount`, `description` TEXT, `created_by` FK, Void | U `code`; I (`type`,`transaction_date`),`project_id`; CHECK amount>0; `keluar` ⇒ `project_id` null |
| **daily_tasks** – tugas | `title` V150, `description?` TEXT, `assignee_id` FK, `project_id?` FK, `task_date` DATE, `deadline?` DATETIME, `priority` d.`normal`, `status` d.`belum_dikerjakan`, `progress` TINYINT d.0, `completed_at?`, `created_by` FK, `deleted_at?` | I (`assignee_id`,`status`,`task_date`),`project_id`; progres 0–100 |
| **task_notes** – catatan kerja | `daily_task_id` FK cascade, `user_id` FK, `note` TEXT | – |
| **attachments** – semua lampiran | `attachable_type`, `attachable_id`, `category` V30 (`spk`,`bukti_kirim`,`nota`,…), `disk_path` V255, `original_name` V255, `mime` V100, `size` INT, `uploaded_by` FK, `deleted_at?` | U `disk_path`; I morph + `category` |
| **activity_logs** – riwayat dan status | `user_id?` FK, `project_id?` FK, `subject_type`, `subject_id`, `event` V50, `changes?` JSON, `created_at` | I morph, (`project_id`,`created_at`); kolom nominal disaring tanpa `amounts.view` |

**Jenis mutasi:** `receipt`, `manual_in`, `transfer_out`, `transfer_in`, `issue`, `customer_return`, `supplier_return`, `damage`, `adjustment`, `reversal`.

**Alasan menyimpan `qty_on_hand` dan `qty_reserved`:** dibutuhkan sebagai baris yang dikunci dan untuk CHECK anti-negatif. Keduanya diubah dalam transaksi yang sama dengan mutasi dan diperiksa perintah `stock:reconcile`. Total uang lain tidak disimpan.

## 17. Edge Case dan Risiko Teknis

| Kasus / risiko | Penanganan |
|---|---|
| Pembelian tambahan | Pengeluaran baru = lot baru; satu item boleh memakai banyak lot |
| Barang sama dengan harga berbeda | Harga per lot, tidak dirata-ratakan |
| Barang rusak/diretur sedang dialokasikan | Lepas alokasi dulu; pesan menyebut pesanannya |
| Retur setelah proyek Selesai | Buka kembali proyek, catat retur, selesaikan lagi |
| Nota satu untuk beberapa proyek | Catat per proyek dengan nominal bagiannya; lampiran boleh diunggah ulang (lihat keputusan D-22) |
| Admin lupa mengisi rincian barang | Form memberi peringatan; item tidak bisa Selesai sebelum teralokasi atau ditandai tidak dilacak |
| Laporan periode lama berubah karena koreksi | Riwayat aktivitas; tutup buku tidak dibuat di v1 |
| Nama barang tidak seragam tanpa master | Saran otomatis dari nama yang pernah dipakai |
| Perbedaan MariaDB lokal dan MySQL hosting | SQL portabel; migrasi dan tes inti dijalankan di versi hosting |
| Batas unggah/eksekusi hosting | Maks 5 MB; validasi klien dan server; cek `upload_max_filesize` |
| Document root tidak bisa diarahkan ke `public` | Kode di luar `public_html`, hanya isi `public` yang disajikan |
| Kehilangan data | Backup harian DB dan lampiran ke lokasi lain; uji restore |
