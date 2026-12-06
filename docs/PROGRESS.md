# Progress dan Bukti Uji

Status task ada di [tasks/README.md](../tasks/README.md). File ini memuat buktinya. Sebuah task boleh TESTING hanya bila barisnya di sini memuat nama tes, hasil, dan langkah browser yang dijalankan. DONE diisi pemilik project.

## Posisi per 3 Desember 2026

- Bagian A, B, dan C selesai dikerjakan, begitu juga perbaikan empat temuan aturan bisnis. Bagian D: modul **Pesanan**, **Pengeluaran**, **Kedatangan**, **Stok dan alokasi**, **Selesai, batal, dan buka kembali**, **Retur dan refund**, **Kerusakan**, **Keuangan**, **Profit**, **Komplain**, **Tugas**, **Dashboard**, **UI kit**, **Pengguna dan hak akses** (FE-302), serta **Profil dan pengaturan** (FE-303) selesai dan menunggu review. FE-301, FE-401, FE-402, serta fondasi dan komponen bersama (FE-103, FE-104, FE-201 sampai FE-205) serta backend BE-102 sampai BE-302 menyusul dan kini juga menunggu review.
- **TESTING:** BE-102, BE-201, BE-202, BE-203, BE-301, BE-302, FE-103, FE-104, FE-201, FE-202, FE-203, FE-204, FE-205, FE-206, FE-301, FE-302, FE-303, FE-401, FE-402, FE-403, FE-404, FE-405, FE-501, FE-502, FE-503, FE-601, FE-602, FE-603, FE-701, FE-702, FE-703, FE-801, dan FE-802. Task lain belum punya bukti browser yang lengkap.
- Kode belum di-commit. Cadangan ada di `C:\PMSystem-snapshots\`.

## Bukti tes backend

Dijalankan di `pmsystem_test` dengan `php artisan test`: 264 tes, 3073 assertion, semuanya lulus. Satu di antaranya `Tests\Unit\ExampleTest` bawaan Laravel yang tidak menguji aplikasi, dan 31 adalah set data AC-GEN-001. Saat pertama dijalankan, sebelum kode diperbaiki, 29 tes gagal. Sebagian kecil karena kesalahan pada tesnya sendiri.

Nama tes memakai ID AC, misalnya `test_ac_order_006_…`. Jalankan satu AC dengan `php artisan test --filter=ac_order_006`.

| Kelas | AC | Hasil |
|---|---|---|
| `AuthPermissionAcceptanceTest` | GEN-001, 002, 004, 005; AUTH-001..008; FILE-001, 002 | Lulus |
| `ProjectOrderAcceptanceTest` | PROJECT-001..005; COMPLAINT-001; ORDER-001..008; BR-02; BR-09 | Lulus |
| `ExpenseStockAcceptanceTest` | EXPENSE-001..006; RECEIPT-001..004; STOCK-001, 002, 004..007 | Lulus |
| `ReturnLossAcceptanceTest` | RETURN-001..007; REFUND-001, 002; DAMAGE-001..003; BR-30; penggantian pelanggan (`test_br_021_…`) | Lulus |
| `ReportTaskAcceptanceTest` | PROFIT-001..004; FINANCE-001..004; TASK-001..003; DASH-001; BR-28 | Lulus |
| `ConcurrencyAcceptanceTest` (dua proses PHP terpisah) | STOCK-003; GEN-003; AUTH-005; RECEIPT-002; batas retur pelanggan | Lulus |
| `AmountVisibilityTest`, `SubmissionTokenTest`, `FormRequestTest`, `GuestRedirectTest` | Bagian B | Lulus |

- **Simulasi 8.6:** `test_ac_profit_001_…` (sebelum retur) dan `test_ac_return_004_…` (sesudah retur).
- **BR-30 dan `stock:reconcile`:** dijalankan di akhir setiap tes pada lima kelas AC pertama, ditambah `test_br_030_…` yang mengisi semua komponen sekaligus.
- **Staff tidak menerima harga:** `test_ac_auth_004_…` dan `AmountVisibilityTest`.
- **AC-STOCK-003 diuji balik:** tanpa transaksi pada `allocate`, kedua proses mendapat 201 dan tes gagal.
- **Perbaikan empat temuan:** tes `test_br_002_locked_…`, `test_br_009_completed_…`, `test_br_021_customer_…`, `test_br_028_…`, dan `test_ac_receipt_002_two_processes_…` gagal sebelum kode diubah dan lulus sesudahnya. `test_br_021_replacement_of_untracked_…` sudah lulus sejak awal. Tes dua proses untuk retur pelanggan ditulis setelah perbaikan, jadi tidak pernah terlihat gagal.
- **Cakupan `test_br_002_…`:** 32 permintaan tulis ke proyek Selesai. Setiap penolakan harus 403 dari policy atau 422 pada kunci `project`, dan isi 11 tabel tidak berubah.
- **AC-UI-001..003:** baru diuji untuk halaman Pesanan, Pengeluaran, Kedatangan, Stok, Retur, Kerusakan, Keuangan, Profit, Komplain, Tugas, Dashboard, UI kit, Pengguna, Profil, dan Pengaturan; modul lain belum diuji.

## Bukti browser: modul Pesanan (FE-403, FE-404)

**Tes:** `OrderPageTest` (6 tes, lulus) dan `ProjectOrderAcceptanceTest` (lulus).

**Lingkungan:** browser bawaan Claude, database `pmsystem_browser`, dua akun uji. Sebagian klik dan isian dijalankan lewat skrip di halaman.

| Langkah | Lebar | Hasil |
|---|---|---|
| Buat pesanan: telepon salah, qty 0, harga kosong | 360 | Error pada field dan baris yang benar; fokus ke telepon |
| Tambah dua baris, hapus baris tengah, simpan | 360 | Total dari server Rp1.575.000; telepon menjadi +62 |
| Kode invoice ganda (AC-ORDER-007), lalu diganti | 360 | Error pada kode invoice; kiriman kedua tersimpan (1 item) |
| Ubah qty dan tambah hingga 30 item | 360 | Tersimpan; centang item lama tetap ada |
| Batal ubah | 360 | Nilai kembali ke data tersimpan |
| Status maju; mundur tanpa alasan, lalu dengan alasan | 360 | Maju; tanpa alasan tertahan; alasan tampil di riwayat |
| Checklist berhasil, dan gagal karena jaringan diputus lewat skrip | 360 | Tersimpan sekali sentuh; saat gagal kembali ke semula dengan toast |
| Dokumen: PNG, file 6 MB, file .exe, hapus | 360 | PNG tersimpan dengan pratinjau; dua lainnya ditolak; hapus berhasil |
| Daftar: cari, filter status, filter batal, kartu | 360 | Sesuai; pesanan batal diredupkan dan berlabel |
| Sort kode; klik latar modal | 768 | Urutan dan `aria-sort` berubah; modal tertutup |
| Escape pada modal pilih proyek | 360 | Tertutup; fokus kembali ke tombol |
| Staff: daftar, detail, checklist, status | 360 | Tanpa teks "Rp", tanpa form ubah; checklist dan status berjalan |
| Kondisi Retur | 360 | Tampil sebagai keterangan, bukan langkah keenam |
| Daftar, detail, dan form | 768, 1280 | Tata letak terbaca; tanpa scroll horizontal pada halaman yang diukur |

- Status batal dan Retur diisi langsung di database uji, karena tombolnya milik modul lain.
- Konsol hanya berisi 422 dari validasi yang sengaja dipicu.
- **Belum diuji:** unduh dokumen pesanan, unggah bukti kirim oleh Staff, keyboard penuh, perangkat fisik, browser selain bawaan Claude.

## Bukti browser: modul Pengeluaran (FE-501)

**Tes:** `ExpensePageTest` (5 tes, lulus) dan `ExpenseStockAcceptanceTest` (lulus). Lingkungan sama dengan modul Pesanan.

| Langkah | Lebar | Hasil |
|---|---|---|
| Simpan form kosong | 360 | Error pada nominal dan keterangan |
| Pilih item pesanan | 360 | Nama, satuan, dan qty terisi; "Saran 6 = kebutuhan 1 + cadangan 5"; qty lalu diubah |
| Rincian melebihi nominal | 360 | Ditandai sebelum simpan; server menolak |
| Nominal Rp6.300.000, rincian Rp6.000.000, dengan nota PNG | 360 | Tersimpan; biaya langsung Rp300.000; pratinjau dan unduhan nota berjalan |
| Ubah: batal, lalu tambah barang | 360 | Batal mengembalikan data; saran menyebut 6 barang yang belum datang; biaya langsung menjadi Rp250.000 |
| Unggah nota kedua, hapus | 360 | Berhasil |
| Tanpa rincian, bagian lipat tidak dibuka | 360 | Tersimpan; peringatan stok/HPP tampil |
| Batalkan tanpa alasan, lalu dengan alasan | 360 | Tertahan; lalu tampil "Dibatalkan" dan tombol ubah hilang |
| Filter periode dan pembatalan | 360 | Baris dan total ikut berubah; yang batal tidak dihitung |
| Tab Pengeluaran (masih kosong) dan Pesanan pada proyek | 360 | Daftar termuat |
| Sort nominal | 768 | Urutan sesuai |
| Daftar, detail, form ubah | 768, 1280 | Terbaca; tanpa scroll horizontal pada halaman yang diukur |

- Foto nota memakai PNG buatan skrip, bukan kamera ponsel.
- Konsol hanya berisi 422 dari validasi yang sengaja dipicu.
- **Belum diuji di browser:** akun tanpa `amounts.view`, ganti proyek saat rincian terisi.

## Bukti browser: modul Kedatangan (FE-502)

**Tes:** `ShipmentPageTest` (5 tes, lulus) dan tes `ac_receipt_*`, `ac_expense_005` (lulus). Lingkungan sama dengan modul Pesanan.

| Langkah | Akun, lebar | Hasil |
|---|---|---|
| Daftar kedatangan | Staff, 360 | Tanpa teks "Rp"; kartu terbaca |
| Buka form untuk 105 pcs | Staff, 360 | Jumlah terisi 105 dan terpilih |
| Terima 60 | Staff, 360 | Sebagian, sisa 45; pesan menyebut 0 teralokasi, 60 tersedia |
| Terima 46 | Staff, 360 | Ditolak pada field; modal tetap terbuka; toast tampil di atas modal |
| "Terima semua sisa" (45) | Staff, 360 | Lengkap; form diganti keterangan |
| Batalkan penerimaan 45 dengan alasan | Staff, 360 | Riwayat dicoret; sisa kembali 45 |
| Terima 6 barang terkait pesanan dari tab proyek, lalu batalkan | Staff, 360 | 6 teralokasi; pembatalan ditolak dengan alasannya |
| Filter "Hanya yang belum lengkap" pada tab | Staff, 360 | Barang lengkap hilang; URL tab tetap |
| Cari barang | Staff, 1280 | Sesuai |
| Daftar dan modal | Staff, 768, 1280 | Terbaca; daftar tanpa scroll horizontal |
| Batalkan pengeluaran dengan penerimaan aktif; ubah qty menjadi 59 | Super Admin, 360 | Keduanya ditolak dengan alasan; tombol hapus baris tidak ada |
| Saran qty dengan 7 barang belum datang (D-31) | Super Admin, 360 | 10 + 5 − 7 = 8 |

- Konsol hanya berisi 422 dari validasi yang sengaja dipicu.
- **Belum diuji di browser:** barang tidak jadi dikirim, barang pengganti retur, proyek terkunci, ponsel fisik.

## Bukti browser: modul Stok dan alokasi (FE-601, sebagian FE-602)

**Tes:** `InventoryPageTest` (8 tes, lulus), `test_suggestion_counts_reserve_that_has_already_arrived`, dan `ac_stock_*` (lulus). Lingkungan sama dengan modul Pesanan; isian dan klik modal sebagian besar lewat skrip di halaman.

| Langkah | Akun, lebar | Hasil |
|---|---|---|
| Pindahkan 61 dari 60 tersedia | Super Admin, 360 | Ditolak pada field Jumlah; "Pindahkan semua" lepas sendiri |
| "Pindahkan semua" (60) | Super Admin, 360 | Lot proyek 0; lot umum 60 dengan asal proyek |
| Stok manual tanpa alasan, lalu dengan alasan | Super Admin, 360 | Ditolak; lalu tersimpan |
| Penyesuaian tanpa alasan, -61, lalu -3 | Super Admin, 360 | Dua kali ditolak pada field yang benar; lalu 57 dan kerugian tercatat |
| Riwayat | Super Admin, 360 | Tautan ke pengeluaran, kerugian, dan lot pasangan; pembalik menunjuk pengeluaran asal |
| Riwayat satu lot | Super Admin 768, Staff 360 | Hanya mutasi lot itu; ada "Tampilkan semua" |
| Tab Stok pada proyek | Super Admin, 768 | Terbaca; kolom terpisah |
| Halaman Stok dan detail pesanan | Super Admin, 1280 | Terbaca; detail pesanan tanpa scroll horizontal |
| Buka modal alokasi | Super Admin, 360 | Lot bernama sama terpilih; jumlah terisi sesuai kekurangan (4) |
| Lot dikurangi dari tab kedua, lalu alokasi 4 dikirim (AC-STOCK-003) | Super Admin, 360 | Ditolak "tersedia hanya 2"; pilihan lot dan jumlah berubah menjadi 2; kiriman ulang berhasil |
| Lepas alokasi | Super Admin, 360 | Kembali 6/10 |
| Form ubah pengeluaran yang lotnya sudah dipakai | Super Admin, 360 | Harga hanya baca (dibaca dari HTML halaman, tidak dibuka di layar) |
| Butuh 1, cadangan 5, sudah diterima 6 (D-32) | Super Admin, 1280 | "Tidak perlu membeli lagi" |
| Stok, riwayat, dan modal alokasi dengan `stock.view` dan `stock.manage` | Staff, 360 | Tanpa teks "Rp"; hanya tombol Pindahkan; nota tampil tanpa tautan |

- Izin stok Staff hanya ditambahkan sementara di `pmsystem_browser`, lalu dicabut. `stock:reconcile` pada database itu konsisten.
- Konsol hanya berisi 422 dari validasi yang sengaja dipicu.
- AC-STOCK-003 diuji dengan dua tab dari satu akun; tab kedua memakai penyesuaian, bukan alokasi. Dua proses yang mengalokasikan lot yang sama diuji di `ConcurrencyAcceptanceTest`.
- **Belum diuji di browser:** filter jenis, proyek, dan tanggal pada riwayat; sort; lot proyek lain (hanya lewat tes); modal alokasi pada 768; stok manual dan penyesuaian dari tab Stok proyek; tautan sumber retur dan pemakaian; proyek terkunci; ponsel fisik.

## Bukti browser: modul Selesai, batal, dan buka kembali (FE-602, sebagian FE-402 dan FE-703)

**Tes:** `ClosingPageTest` (8 tes, lulus), `ac_order_003..006` dan `ac_project_003..004` (lulus). Lingkungan sama dengan modul Pesanan; klik dan isian sebagian besar lewat skrip di halaman.

| Langkah | Akun, lebar | Hasil |
|---|---|---|
| Pesanan Siap Kirim dengan item belum dicentang | Super Admin, 360 | Tombol Selesaikan nonaktif; penghalang menautkan ke item |
| Centang, lalu selesaikan | Super Admin, 360 | Konfirmasi menyebut 1 unit keluar dari stok; pesanan terkunci |
| Buka kembali tanpa alasan, lalu dengan alasan; selesaikan lagi | Super Admin, 360 | Tanpa alasan tertahan; kembali ke Siap Kirim; riwayat memuat alasan |
| Qty 10 menjadi 4 dengan alokasi 6 (AC-ORDER-006) | Super Admin, 360 | Konfirmasi menyebut 2 unit dilepas; hasil 4/4 |
| Batalkan pesanan beralokasi 4 | Super Admin, 360 | Konfirmasi menyebut 4 unit; tombol aksi hilang |
| Proyek dengan penghalang | Super Admin, 360 | Dua penghalang dengan tautan ke tab; tombol nonaktif |
| Terima sisa dan pindahkan semua lot dari tab proyek, lalu selesaikan | Super Admin, 360 | Proyek terkunci; penanda tampil; pesanan ikut terkunci |
| Buka kembali proyek | Super Admin, 360 lalu 768 | Status Berjalan |
| Batalkan proyek tanpa pesanan | Super Admin, 768 lalu 1280 | Dibatalkan; alasan tampil |
| Detail pesanan selesai | Super Admin, 1280 | Terbaca |
| Dua tab mengalokasikan lot yang sama (AC-STOCK-003) | Super Admin, 1280 | Tab kedua mengambil 4 dari 5; tab pertama ditolak dan jumlahnya berubah menjadi 1 |
| Ubah proyek Belum Dimulai menjadi Berjalan dari daftar proyek | Super Admin, 360 | Tersimpan; pilihan status hanya Belum Dimulai dan Berjalan |
| Hapus proyek yang punya data turunan; arsipkan proyek lain | Super Admin, 360 | Ditolak dan langsung menawarkan arsip; arsip berhasil |
| "Pindahkan semua stok" untuk dua lot dari tab Stok | Super Admin, 768 | Kedua lot menjadi 0; penghalang stok hilang |
| Daftar proyek | Super Admin, 1280 | Terbaca |
| Detail pesanan dan proyek | Staff | Tidak ada tombol aksi (HTML diperiksa lewat fetch) |

- Proyek 2 dan pesanan 101 dan 102 dibuat langsung di `pmsystem_browser`. Dua tab memakai satu akun. `stock:reconcile` pada database itu konsisten.
- **Belum diuji di browser:** penghalang alokasi kurang dan buka kembali yang ditolak karena retur (hanya lewat tes), penolakan karena data berubah di tab lain, tambah dan hapus proyek, daftar proyek sebagai Staff, pemasukan pada proyek selesai, detail pesanan pada 768, ponsel fisik.

## Bukti browser: modul Retur dan refund (FE-503, FE-603)

**Tes:** `ReturnPageTest` (13 tes, lulus) dan `ReturnLossAcceptanceTest` (lulus). Lingkungan sama dengan modul Pesanan.

| Langkah | Lebar | Hasil |
|---|---|---|
| Retur supplier: tanpa alasan, lalu qty 13 dari 12 | 360 | Error pada field masing-masing |
| Ganti penyelesaian dan "tidak jadi dikirim" | 360 | Teks dampak, batas qty, dan pilihan penyelesaian ikut berubah |
| Retur 4 × Rp10.000; batalkan refund; refund Rp40.001 | 360 | Ditolak; lalu Rp15.000 dan Rp10.000 tersimpan |
| Realisasi tanpa tanggal, lalu dengan tanggal dan bukti PNG | 360 | Tanpa tanggal ditolak; lalu Terealisasi dengan tautan bukti |
| Unggah dokumentasi; tutup retur dengan selisih | 360 | Konfirmasi menyebut Rp15.000; kerugian Rp15.000 tercatat |
| Refund Rp5.000 + Rp10.000 + Rp5.000 pada retur Rp20.000; coba Rp15.001 saat sisa Rp15.000 | 360 | Kelebihan ditolak; setelah penuh, form tambah hilang; ditutup tanpa selisih |
| Pengganti supplier: 4 dari 3, 2, batalkan, lalu 3 | 768 | Kelebihan ditolak; pembatalan lewat mutasi pembalik; stok kembali 8 |
| Barang tidak jadi dikirim, lalu retur dibatalkan | 768 | Refund ikut batal |
| Retur pelanggan dari pesanan Selesai: tiga kondisi × dua penyelesaian | 1280 | Dampak dan sisa retur tampil; pengganti keluar lalu dibatalkan; tiap retur dibatalkan dan stok kembali |
| Refund tanpa retur (kompensasi): nominal kosong, simpan, realisasi dari tab proyek | 1280 | Error pada nominal; lalu Terealisasi |
| Daftar, filter jenis, pindah tab | 360, 768 | Filter Pelanggan berisi 6 retur; tanpa scroll horizontal |
| Staff dengan izin retur dan refund, tanpa `amounts.view` | 768 | Retur dan realisasi berjalan; tanpa nominal di halaman retur dan JSON refund |
| Staff tanpa izin | 768 | `/returns` dan detail retur 403; tab proyek berisi keterangan |
| Halaman Stok sesudah kode tabnya dipindah ke fungsi bersama | 768 | Tiga tab memuat data |

- **Ditemukan dan diperbaiki:** tautan "Catat retur pelanggan" tidak membuka form karena tabel menghapus parameter URL; refund dapat diurutkan menurut nominal tanpa `amounts.view`.
- Enam kombinasi dijalankan lewat skrip di dalam iframe selebar 1270px. Izin Staff ditambahkan sementara di `pmsystem_browser`, lalu dicabut. `stock:reconcile` konsisten.
- Konsol hanya berisi 422 dan 403 yang sengaja dipicu.
- **Belum diuji di browser:** retur pelanggan dari beberapa lot, menutup retur pelanggan, realisasi refund retur pelanggan, hapus dokumentasi (hanya lewat tes), detail retur pada 1280 secara visual, keyboard penuh, ponsel fisik.

## Bukti browser: modul Kerusakan (FE-701)

**Tes:** `DamagePageTest` (10 tes, lulus) dan `ReturnLossAcceptanceTest` (lulus). Lingkungan sama dengan modul Pesanan.

| Langkah | Lebar | Hasil |
|---|---|---|
| Staff: form tanpa nominal dan tanpa "Langsung verifikasi"; kirim kosong | 360 | Error pada nama barang, qty, dan keterangan |
| Staff: pilih lot proyek, qty 9 dari 5 | 360 | Proyek terkunci ke pemilik lot; qty ditolak |
| Staff: file .exe, lalu PNG; kirim 2 rusak | 360 | .exe ditolak; laporan Dilaporkan dengan foto; tanpa teks "Rp" |
| Staff: barang di luar stok dari tab Kerugian proyek | 360 | Tersimpan tanpa nominal |
| Admin: verifikasi dari lot, lalu batalkan | 768 | Dampak "5 menjadi 3 meter, Rp20.000" tampil lebih dulu; setelah batal stok kembali |
| Admin: verifikasi barang di luar stok tanpa, lalu dengan nominal | 768 | Tanpa nominal ditolak; lalu Rp75.000; peringatan nilai ganda tampil |
| Admin: ubah penyebab | 768 | Tersimpan |
| Lapor dan langsung verifikasi barang yang teralokasi, lalu stok bebas | 1280 | Yang teralokasi ditolak dan tidak tersimpan; yang bebas Diverifikasi |
| Laporan atas barang teralokasi | 1280 | Tombol Verifikasi mati dengan penjelasan; lalu ditolak dengan alasan |
| Unggah dan hapus foto di detail | 1280 | Berhasil |
| Daftar, filter periode kosong | 1280 | Sesuai |
| Kerusakan di modul dibanding tab Kerugian proyek | 1280 | Kode, nilai, dan status 5 laporan sama |
| Batalkan refund sesudah kode konfirmasi dipindah ke fungsi bersama | 768 | Berjalan |

- `stock:reconcile` konsisten.
- **Belum diuji:** kamera pada ponsel fisik, padahal diminta FE-701; form lapor pada 768; keyboard penuh.
- **Belum diuji di browser:** laporan pada proyek terkunci (hanya lewat tes).

## Bukti browser: modul Keuangan (FE-702)

**Tes:** `FinancePageTest` (8 tes, lulus) dan `ReportTaskAcceptanceTest` (lulus). Lingkungan sama dengan modul Pesanan, sebagai Super Admin.

| Langkah | Lebar | Hasil |
|---|---|---|
| Buka daftar gabungan | 360 | 11 baris berlabel Proyek atau Refund, semuanya bertautan ke sumber tanpa tombol Ubah; tanpa geser mendatar |
| Kirim form kosong | 360 | Error pada kategori, nominal, dan keterangan |
| Pengeluaran umum dengan proyek (AC-FINANCE-002) | 360 | Isian dan tombol Simpan hilang; tautan menuju form Pengeluaran dengan `project_id` |
| Pemasukan Rp5.000.000 dengan proyek, pesanan, dan bukti PNG | 360 | Tersimpan; kartu Kas masuk naik dari Rp55.000 menjadi Rp5.055.000 |
| Ubah transaksi | 768 | Semua isian terisi, termasuk pesanan dan bukti |
| Hapus bukti, lalu ubah menjadi pengeluaran umum Rp750.000 | 768 | Bukti terhapus; proyek dan pesanan kosong; kartu mengikuti |
| Kategori: nama ganda, tambah, ubah nama, nonaktifkan | 768 | Nama ganda ditolak; yang nonaktif hilang dari form tetapi ada di filter |
| Batalkan tanpa, lalu dengan alasan | 768 | Tanpa alasan tertahan; lalu hilang dari daftar dan kartu |
| Filter sumber dan jenis, urut nominal | 1280 | Enam refund masuk, jumlahnya Rp55.000, sama dengan kartu |
| Periode tanpa data | 1280 | Pesan kosong; semua kartu Rp0 |
| Alamat sumber: refund kompensasi dan form Pengeluaran | 1280 | Refund yang benar tampil; proyek sudah terpilih. Alamat dibuka langsung, bukan lewat klik |

- `stock:reconcile` konsisten.
- Lebar 768 diperbaiki setelah percobaan pertama: kolom Aksi semula tersembunyi, jadi Jenis digabung ke Sumber dan Kategori ke Keterangan. Tampilan 360 dan modal tidak diulang sesudahnya.
- **Belum diuji di browser:** pengguna dengan `finance.view` saja dan Staff (hanya lewat tes), form pada 1280, file yang ditolak, filter proyek dan kategori, pemasukan pada proyek selesai, keyboard penuh, ponsel fisik.

## Bukti browser: modul Profit (FE-703)

**Tes:** `ProfitPageTest` (7 tes, lulus) dan `ReportTaskAcceptanceTest` (lulus). Lingkungan sama dengan modul Pesanan. Bagian penutupan proyek dari FE-703 diuji pada modul Selesai, batal, dan buka kembali.

| Langkah | Lebar | Hasil |
|---|---|---|
| Rekap semua proyek | 360 | Total sama dengan jumlah baris; tanpa geser mendatar |
| Proyek dengan pesanan 100 pcs yang belum Selesai (AC-PROFIT-002) | 360 | Pendapatan Rp0, margin "–", estimasi Rp10.000.000 di kartu terpisah |
| Simulasi 105/100 pcs, pesanan Selesai (AC-PROFIT-001) | 360 | Rp10.000.000, HPP Rp6.000.000, profit Rp4.000.000 (40%), persediaan Rp300.000 |
| Buka rincian Pendapatan dan HPP (AC-PROFIT-004) | 360 | Jumlah rincian sama dengan angkanya |
| Proyek dengan item tidak dilacak (AC-PROFIT-003) | 360 | Peringatan "1 item pesanan tidak dilacak" |
| Tab Profit dibuka langsung dari URL | 360 | Tab aktif kini tergeser ke dalam layar |
| Simulasi sesudah retur 10 pcs layak | 768 | Rp9.000.000, HPP Rp5.400.000, Rp3.600.000 (40%), persediaan Rp900.000 |
| Rekap satu hari, lalu klik proyek | 1280 | Periode ikut ke tab Profit |
| Rincian proyek dengan 17 mutasi HPP dan 4 kerugian | 1280 | Semua jumlah cocok; setiap baris punya tautan sumber |
| Arus kas dibanding halaman Keuangan dengan filter yang sama | 1280 | Sama: -Rp795.000 |
| Periode tanpa data di tab Profit | 1280 | Angka periode Rp0; estimasi tetap |
| Staff membuka `?tab=profit` (AC-AUTH-001) | 360 | Menu dan tab tidak ada, jatuh ke Ringkasan, tanpa "Rp"; kedua endpoint 403 |

- Data simulasi dibuat lewat endpoint aplikasi dengan skrip di halaman, bukan lewat form. Proyek 4 "Simulasi 8.6" ada di `pmsystem_browser`.
- `stock:reconcile` konsisten; tidak ada error konsol pada halaman Super Admin terakhir.
- **Belum diuji di browser:** rekap pada 768, filter status dan pencarian, tombol Coba lagi, peringatan selisih penelusuran, klik tautan rincian ke sumbernya, pengguna dengan `reports.profit` tetapi tanpa izin modul lain (hanya lewat tes), keyboard penuh, ponsel fisik.

## Bukti browser: modul Komplain (FE-405)

**Tes:** `ComplaintPageTest` (5 tes, lulus) dan `test_ac_complaint_001_…` (lulus). Lingkungan sama dengan modul Pesanan.

| Langkah | Lebar | Hasil |
|---|---|---|
| Kirim form kosong | Super Admin, 360 | Error pada isi komplain. Pesannya semula menyebut "Keterangan", diperbaiki dan diulang pada 1280 |
| Catat komplain dengan pesanan (AC-COMPLAINT-001) | Super Admin, 360 | Tab menjadi "Komplain (1)"; Ringkasan 1, 1 belum selesai; penghalang penutupan bertambah, tanpa muat ulang halaman |
| Ubah ke Selesai tanpa penyelesaian | Super Admin, 768 | Error pada isian Penyelesaian |
| Ubah ke Selesai dengan penyelesaian | Super Admin, 768 | Tersimpan; 0 belum selesai; penghalang komplain hilang |
| Filter status Baru; buka tab Ringkasan | Super Admin, 1280 | Daftar kosong sesuai filter; angka Ringkasan benar |
| Proyek Dibatalkan | Super Admin, 1280 | Daftar tampil tanpa form dan tombol |
| Staff | 360 | Daftar hanya baca |

- **Belum diuji di browser:** status Ditangani, pencarian, pengurutan, klik tautan pesanan, komplain tanpa pesanan, keyboard penuh, ponsel fisik.

## Bukti browser: modul Tugas (FE-801)

**Tes:** `TaskPageTest` (8 tes, lulus) dan `ac_task_001..003` di `ReportTaskAcceptanceTest` (lulus). Lingkungan sama dengan modul Pesanan; isian dan klik modal sebagian besar lewat skrip di halaman.

| Langkah | Lebar | Hasil |
|---|---|---|
| Buat tugas: kirim form kosong, lalu isi dengan deadline | Super Admin, 360 | Error pada judul dan penanggung jawab; setelah diisi, tugas tampil dengan deadline dan teks "Lewat deadline" |
| Pilih proyek tanpa Staff Uji sebagai anggota | Super Admin, 768 | Pilihan penanggung jawab hanya anggota proyek |
| Ubah tugas | Super Admin, 768 | Deadline, proyek, prioritas, dan penanggung jawab terisi kembali; perubahan tersimpan |
| Hapus tugas dengan konfirmasi | Super Admin, 768 | Hilang dari daftar, modal tertutup |
| Lebar tabel Semua Tugas | 768 | Kolom judul terlalu sempit; prioritas dipindah ke bawah judul, lalu diperiksa ulang |
| Filter proyek, pengguna, status, Dari; urut judul | Super Admin, 1280 | Daftar sesuai filter |
| Buka detail | Super Admin, 1280 | Modal punya dua scrollbar; tinggi `x-modal` diperbaiki, lalu diperiksa ulang |
| Dashboard, klik tugas | Staff, 360 | Detail tugas terbuka; tidak ada tombol buat, ubah, atau hapus |
| Dikerjakan 100%, lalu 40% | Staff, 360 | 100% ditolak pada isian; 40% tersimpan |
| Catatan kosong, lalu berisi tag HTML | Staff, 360 | Error pada isian; tag tampil sebagai teks |
| Unggah lalu hapus dokumentasi PNG | Staff, 360 | Gambar tampil; setelah dihapus daftar kosong |
| Tombol Selesaikan, lalu konfirmasi (dua sentuhan) | Staff, 360 | Progres 100% dan waktu selesai terisi; form progres hilang |
| Buka kembali tugas selesai | Super Admin, 1280 | Dikerjakan 0%, waktu selesai kosong |
| Tautan `?task=`, pindah tab, Escape | Super Admin, 1280 | Modal terbuka; daftar berganti; modal tertutup |

- **Belum diuji di browser:** filter Sampai, pencarian, urutan selain judul, paginasi lebih dari satu halaman, dokumentasi PDF, keyboard penuh, ponsel fisik. Perubahan tinggi `x-modal` hanya diperiksa pada modal detail tugas.

## Bukti browser: modul Dashboard (FE-802)

**Tes:** `DashboardPageTest` (8 tes, lulus) dan `test_ac_dash_001_…` di `ReportTaskAcceptanceTest` (lulus). Lingkungan sama dengan modul Pesanan, ditambah akun uji `adminuji` dan `staffkosong`.

| Langkah | Lebar | Hasil |
|---|---|---|
| Catat pemasukan Rp350.000.000, buka dashboard | Super Admin, 360 | Kartu dan grafik terbaca, halaman tidak melebar |
| Buka "Lihat sebagai tabel" | Super Admin, 360 | Semula tabel bergeser ke samping; diubah menjadi kartu per bulan lalu diperiksa ulang |
| Tampilan kartu dan grafik | Super Admin, 768 dan 1280 | Rapi; sumbu "Rp 400 jt" |
| Arahkan kursor ke bulan Desember | Super Admin, 1280 | Tooltip memuat ketiga angka |
| Buka tujuh kartu (dalam iframe lewat skrip) | Super Admin, 1280 | Filter terisi; jumlah baris atau total sama dengan kartu |
| Dashboard Admin (tanpa izin laporan) | Admin, 360 | Tidak ada grafik dan tidak ada "Rp" di HTML |
| Dashboard Staff | Staff, 360 | Hanya proyek dan aktivitas yang terlihat; tidak ada grafik dan "Rp" di HTML |
| Data kosong, izin nominal dan profit diberikan sementara | Staff, 360 | Semula grafik bersumbu "Rp 0,2"; diganti pesan kosong lalu diperiksa ulang. Izin sudah dicabut |

- **Belum diuji di browser:** klik tautan pada daftar Status pesanan, grafik dengan data di beberapa bulan dan nilai negatif, grafik satu seri berisi data, Admin dan Staff pada 768 dan 1280px, keyboard penuh, ponsel fisik.

## Bukti browser: UI kit (FE-206)

**Tes:** `UiKitPageTest` (3 tes, lulus): 404 di luar local, semua komponen bersama tampil, state tabel. Lingkungan sama dengan modul Pesanan, sebagai Super Admin; interaksi sebagian besar lewat skrip di halaman.

| Langkah | Lebar | Hasil |
|---|---|---|
| Buka `/ui-kit` | 360, 768, 1280 | Tidak ada scroll horizontal; bagian yang dilihat pada tiap lebar rapi |
| Kirim form kosong, lalu terisi | 1280 | Dua error terhubung ke isian, fokus ke yang pertama; tombol nonaktif saat proses |
| Isi "Rp 1.500.000" pada nominal | 1280 | Tampil Rp1.500.000, nilai kirim 1500000 |
| Tombol mata password | 1280 | Jenis isian, `aria-pressed`, dan `aria-label` berganti |
| Empat toast beruntun | 1280 | Menumpuk tanpa menutup, hilang setelah 4 detik |
| Panah kanan pada tab, lalu buka ulang dengan `?tab=rincian` | 1280 | Tab berpindah dan bertahan |
| Tabel 0, 1, 25, 26, 250 data, gagal, lambat | 1280 | Pesan kosong, tombol coba lagi, skeleton; respons lambat tidak menimpa hasil terbaru |
| Konfirmasi beralasan, kosong lalu terisi | 360 | Kosong ditahan; fokus kembali ke pemicu |
| Modal form diubah, Escape | 360 | Konfirmasi di atas modal; setelah ditutup fokus kembali ke pemicu |
| Toast saat modal terbuka | 360 | Popover toast terbuka; posisinya di atas modal tidak dilihat lewat screenshot |
| Modal besar dengan isi panjang | 360 | Isi dapat digulir, footer tetap terlihat |
| Ubah lebar halaman masuk 360 ke 1280 | 360 ke 1280 | Semula ada error JavaScript; diperbaiki lalu diperiksa ulang |

- **Belum diuji di browser:** dropzone di halaman ini (sudah diuji di modul lain), konfirmasi biasa dan bahaya, modal kecil, spinner contoh, `prefers-reduced-motion`, keyboard penuh, ponsel fisik.
- Modal milik modul (penerimaan, stok, retur, kerugian) tidak diulang di sini. FE-201 sampai FE-205 diuji lengkap pada bagian berikutnya.

## Bukti browser: Pengguna dan hak akses (FE-302)

**Tes:** `UserPageTest` (6 tes, lulus) dan AC-AUTH-005 serta AC-AUTH-008 di `AuthPermissionAcceptanceTest` (lulus). Lingkungan sama dengan modul Pesanan; pengisian form sebagian besar lewat skrip di halaman.

| Langkah | Pengguna, lebar | Hasil |
|---|---|---|
| Buka kedua tab | Super Admin; 360, 768, 1280 | Tanpa scroll horizontal halaman; tabel menjadi kartu pada 360 |
| Nonaktifkan Super Admin terakhir | Super Admin, 1280 | Ditolak dengan toast; status tetap Aktif |
| Turunkan Super Admin terakhir menjadi Staff | Super Admin, 1280 | Ditolak; pesan di bawah isian Peran dan fokus ke sana |
| Tambah pengguna: kosong, username berspasi, username terpakai, lalu benar | Super Admin, 1280 | Error di isian masing-masing; aturan username tetap terhubung; tersimpan |
| Ubah nama, atur ulang password (pendek lalu benar), nonaktifkan | Super Admin, 1280 | Tersimpan; daftar diperbarui |
| Filter status, urut nama | Super Admin, 1280 | Daftar sesuai |
| Centang dan batalkan izin Staff | Super Admin, 1280 | "Belum disimpan" muncul dan hilang |
| Beri `users.manage`, cabut `damages.report`, simpan, muat ulang | Super Admin, 1280 lalu 360 | Satu toast; centang bertahan; Super Admin penuh dan terkunci |
| Masuk dengan akun yang dinonaktifkan | uji.baru, 1280 | Ditolak dengan pesan akun nonaktif |
| Masuk sebagai Staff setelah matriks berubah | staffuji, 1280 | Menu Pengguna muncul, Kerusakan hilang dan 403; tanpa tab Hak Akses, tanpa aksi pada Super Admin, tanpa pilihan peran Super Admin |

- Izin Staff di `pmsystem_browser` dikembalikan ke bawaan. Akun uji `uji.baru` tertinggal di sana dalam keadaan nonaktif.
- **Belum diuji di browser:** sesi lain yang berakhir setelah password diatur ulang (hanya lewat tes), dialog peringatan browser saat meninggalkan halaman (hanya event-nya), masuk dengan password hasil atur ulang pada akun aktif, pencarian dan filter peran, modal password pada 360 dan 768, pengguna dengan `roles.manage` saja (hanya lewat tes), keyboard penuh, ponsel fisik.

## Bukti browser: Profil dan pengaturan (FE-303)

**Tes:** `AccountPageTest` (5 tes, lulus) dan AC-AUTH-006 di `AuthPermissionAcceptanceTest` (lulus). Lingkungan sama dengan modul Pesanan, sebagai Super Admin; pengisian form lewat skrip di halaman.

| Langkah | Lebar | Hasil |
|---|---|---|
| Buka Profil dan Pengaturan | 360, 768, 1280 (Pengaturan 1280 setelah simpan) | Rapi; pada 360 tanpa scroll horizontal (diukur) |
| Pengaturan: cadangan 101, batas unggah 0 | 1280 | Error di bawah masing-masing isian |
| Pengaturan: cadangan 9, batas 3 MB, nama "PMS Uji" | 1280 | Tersimpan; nama di menu dan judul langsung berganti |
| Buka form pengeluaran baru, pilih barang pesanan | 1280 | Saran memakai cadangan 9; batas di dropzone 3 MB |
| Kosongkan cadangan dan batas, simpan | 360 | Isian kembali ke 5 dan 5 |
| Tombol mata pada tiga password, kursor di posisi 3 | 360 | Masing-masing terpisah; isi dan kursor tetap |
| Kirim saat ketiganya terlihat, password lama salah dan konfirmasi berbeda | 360 | Kembali tersembunyi; error di isian terkait; ikon mata tidak bergeser |
| Ganti password dengan benar, ada sesi kedua lewat curl | 360 | Tersimpan, form kosong, browser tetap masuk, sesi kedua diarahkan ke login |
| Simpan nama kosong lalu benar | 360 | Error di isian; nama di menu atas langsung berganti |

- Kartu Ubah password semula memanjang mengikuti kartu Data diri pada 1280. Sudah diubah dan dilihat ulang pada 1280.
- **Belum diuji di browser:** unggah file melebihi batas baru (batas di server lewat `FormRequestTest`), halaman masuk dengan nama aplikasi lain, pengguna Staff, keyboard penuh, ponsel fisik.

## Temuan terbuka
- Batas unggah di Pengaturan (maksimal 20 MB) tidak diperiksa terhadap `upload_max_filesize` dan `post_max_size` PHP. Pastikan keduanya cukup di server production.

**Perlu keputusan**
- Mutasi Stok Manual tidak punya transaksi sumber, jadi kolom Sumber berisi "-".


Dari pembacaan kode, belum diperbaiki dan belum dibuktikan dengan tes.

**Aturan bisnis**
- Lampiran dan tugas harian belum dikunci pada proyek Selesai/Dibatalkan; docs/01 tidak menyebutnya secara khusus.
- Kode invoice masih boleh kosong (D-19).
- Parameter `sort` baru berjalan pada daftar pesanan, pengeluaran, kedatangan, stok, retur, refund, kerugian, keuangan, komplain, tugas, dan profit (hanya nama proyek; kolom angka dihitung sehingga tidak dapat diurutkan).
- Barang pengganti supplier masih dapat diterima walau retur yang sama sudah direfund penuh. Arah sebaliknya sudah ditolak.

**Database**
- Unique mutasi (`reference_type`, `reference_id`, `type`, `stock_lot_id`) dan CHECK di docs/02 tidak ada pada migration yang diperiksa. Unique itu juga bertentangan dengan siklus selesai–buka–selesai.

**Tampilan (bagian D)**
- Pada modal layar penuh di 360px ada jarak kosong kecil di bawah footer.
- Isi, tanggal, dan pesanan pada komplain tidak dapat diubah setelah dicatat, dan komplain tidak dapat dihapus; docs/01 tidak memintanya.
- Pemegang `roles.manage` selain Super Admin dapat menambah izin perannya sendiri, termasuk `users.manage`. Bawaan: hanya Super Admin yang memegangnya.
- Pemegang `users.manage` dapat mengatur ulang password dan mengganti peran akun selain Super Admin, termasuk Admin dan dirinya sendiri (mis. Staff menjadi Admin).
- Username dengan huruf besar ditolak, tidak diubah otomatis menjadi huruf kecil.
- Form sebagian besar modul lain belum terhubung ke JavaScript; yang terkirim sebagai HTML biasa ditolak karena tanpa token.
- Dialog konfirmasi tertutup saat server menolak, sehingga alasan yang diketik hilang.
- Daftar kosong karena filter memakai pesan yang sama dengan belum ada data.
- Catatan dan dokumentasi masih dapat ditambah pada tugas yang sudah Selesai; docs/01 tidak melarangnya.
- Transaksi umum yang dibatalkan hilang dari daftar Keuangan; alasannya hanya tersimpan di database dan log aktivitas.
- Filter kategori hanya mencakup transaksi umum, karena pengeluaran proyek dan refund tidak punya kategori keuangan.

## Bukti browser: Login, daftar proyek, dan detail proyek (FE-301, FE-401, FE-402)

**Tes:** `ProjectPageTest` (4 tes, lulus), `ac_auth_002/003/007` dan `ac_project_001..005` (lulus). Suite penuh 251 tes lulus. Lingkungan sama dengan modul Pesanan; sebagian isian lewat skrip di halaman, login akhir diketik dan dikirim dengan Enter.

| Langkah | Akun, lebar | Hasil |
|---|---|---|
| Akun nonaktif | tanpa login, 360 | "Akun Anda nonaktif. Hubungi Super Admin."; fokus kembali ke password |
| Username tak terdaftar dan password salah | tanpa login, 360 | Pesan identik: "Username/email atau password salah." |
| Enam percobaan gagal pada satu akun (AC-AUTH-003) | tanpa login, 360 | Percobaan keenam: "Terlalu banyak percobaan masuk. Coba lagi dalam 49 detik." |
| Atribut field login | tanpa login, 360 | `autocomplete="username"`, `autocapitalize="none"`, `type="text"`, password `current-password`, tanpa scroll horizontal |
| Ketik `SuperAdmin`, Tab, password, Enter | tanpa login, 360 | Masuk ke dashboard; huruf kapital diterima |
| Simpan form proyek kosong | Super Admin, 360 | Error pada Nama, PIC, dan Tanggal mulai; fokus ke Nama (setelah `novalidate` ditambahkan) |
| Tambah proyek target 1 Nov 2026 (AC-PROJECT-001) | Super Admin, 360 | Toast "Proyek disimpan."; modal tertutup; baris baru muncul tanpa reload dengan label "Terlambat" |
| Hapus proyek yang punya pesanan (AC-PROJECT-002) | Super Admin, 360 | Dialog berganti menjadi tawaran arsip dengan tombol "Arsipkan" |
| Buka `?tab=stok`, lalu klik tab Komplain | Super Admin, 360 | Tab sesuai URL; tabel dimuat saat dibuka; URL berubah ke `?tab=komplain`; strip tab dapat digeser, halaman tidak |
| Buka proyek non-anggota (AC-PROJECT-005) | Staff, 360 | Halaman 403 "Akses ditolak" dengan tombol kembali |
| Buka `?tab=profit` pada proyek anggota | Staff, 360 | Tab Profit, Pengeluaran, Stok, dan Retur tidak ada di HTML; tab aktif kembali ke Ringkasan; tanpa teks "Rp" |
| Daftar proyek | Staff, 360 | Tanpa tombol tambah, ubah, arsip, hapus; tanpa modal |
| Daftar dan detail proyek, tab Pesanan | Super Admin, 768 dan 1280 | Tanpa scroll horizontal |

- Konsol hanya berisi 422, 429, dan 403 dari pengujian yang sengaja dipicu.
- Password akun uji di `pmsystem_browser` diubah untuk pengujian ini; database itu hanya untuk uji.
- **Belum diuji:** tombol arsip dan aktifkan sampai selesai, ubah proyek lewat modal, kalimat tawaran arsip setelah perubahan terakhir (hanya teks), password manager sungguhan, ponsel fisik, browser selain bawaan Claude, akun Admin pada halaman detail.

## Bukti browser: Fondasi dan komponen bersama (FE-103, FE-104, FE-201 sampai FE-205)

**Tes:** `SharedComponentTest` (4 tes) dan `UiKitPageTest` (3 tes), lulus. Suite penuh 255 tes lulus. Lingkungan sama dengan modul Pesanan, memakai build produksi (`public/hot` disisihkan sementara); sebagian besar interaksi lewat skrip di halaman, Escape dan sebagian Tab dengan tombol sungguhan.

| Task | Langkah | Akun, lebar | Hasil |
|---|---|---|---|
| FE-103 | Buka dan tutup drawer: tombol, Escape, klik latar | Super Admin, 360 | Terbuka dengan fokus ke tautan pertama; tertutup oleh Escape dan klik latar; fokus kembali ke tombol menu |
| FE-103 | Tautan "Lewati ke konten" | Super Admin, 360 | Muncul saat fokus; klik memindahkan fokus ke `#main-content` |
| FE-103 | Tautan sidebar saat drawer tertutup | Super Admin, 360 dan 768 | Semula bisa difokus walau di luar layar; diperbaiki dengan `visibility: hidden`, lalu tidak bisa difokus; bisa setelah drawer dibuka. Di 1280 sidebar terlihat dan bisa difokus |
| FE-103 | Progress bar atas dengan tabel "Lambat (3 detik)" | Super Admin, 360 | Muncul setelah 150 ms, hilang saat selesai; tidak muncul untuk permintaan cepat |
| FE-103 | Lebar halaman UI kit, buat pesanan, pesanan, pengguna | 360, 768, 1280 | Tanpa scroll horizontal |
| FE-104 | `request` dengan respons 401, 403, 404, 409, 419, 422, 429, 500, jaringan putus, timeout | Super Admin, 360 | Pesan sesuai tiap kode; 401 dan 419 memicu `app:session-expired` (toast dan pengalihan ke login); 422 membawa error per field |
| FE-104 | Respons 200 berisi HTML | Super Admin, 360 | Semula dianggap berhasil (`null`); diperbaiki menjadi error "Respons server tidak dapat dibaca" |
| FE-104 | `escapeHtml('<script>alert(1)</script>')` | Super Admin, 360 | Menjadi `&lt;script&gt;…` |
| FE-201 | Modal kecil: klik latar, Escape | Super Admin, 360 | Tertutup; fokus kembali ke pemicu |
| FE-201 | Modal form saat kirim | Super Admin, 360 | Escape dan klik latar diabaikan selama tombol memuat; modal tetap terbuka |
| FE-201 | Konfirmasi biasa dan bahaya | Super Admin, 360 | Tombol primer dan bahaya sesuai; fokus di dalam dialog; fokus kembali ke pemicu |
| FE-202 | Tiga toast beruntun, disorot 4,6 detik, lalu dilepas | Super Admin, 360 | Menumpuk; yang disorot bertahan; hilang setelah dilepas; wilayah `aria-live="polite"` |
| FE-202 | Toast saat modal layar penuh terbuka | Super Admin, 360 | Terlihat di atas modal (screenshot) |
| FE-203 | 250 data | Super Admin, 1280 | "25 data per halaman", "Menampilkan 1–25 dari 250 data", `‹ 1 2 3 … 10 ›` dalam satu baris (semula `1 2 … 10`; jendela halaman diperlebar) |
| FE-203 | Halaman 3, ganti ke 50 baris, ketik lima karakter cepat | Super Admin, 1280 | Halaman 3 = 51–75; 50 baris kembali ke halaman 1; lima ketukan hanya satu permintaan |
| FE-203 | Buka URL `?page=3&per_page=25&status=250&search=1` | Super Admin, 1280 | Keadaan dipulihkan: 51–75 dari 133 data |
| FE-204 | Ketik 1234567, Left ×3, Backspace, Left, Backspace | Super Admin, 1280 | Format `Rp1.234.567`; hapus di tengah menghasilkan `Rp123.567` dengan kursor tetap di tempatnya |
| FE-204 | Tempel `Rp 1.500.000`, `1.500,50`, `1500.50`, `abc12x3` | Super Admin, 1280 | Terkirim `1500000`, `1500.50`, `1500.50`, `123` |
| FE-204 | Input telepon baru: 0812…, 812…, 62812… dengan +62; 8123 4567 dengan +65; nilai awal +60 | Super Admin, 1280 | `+6281234567890` untuk ketiganya; `+6581234567`; +60 terpilih dan sisanya terisi |
| FE-204 | Telepon tidak valid di form pesanan | Super Admin, 360 | Error di bawah baris telepon, field ditandai, fokus ke sana |
| FE-204 | Ubah pengguna dengan nomor tersimpan, ganti ke +65 | Super Admin, 360 | Nomor lama terisi (+62); perubahan tersimpan |
| FE-205 | File 6 MB, `.php`, PDF, PNG, hapus | Super Admin, 360 | 6 MB dan `.php` ditolak dengan nama file dan alasan; PNG berpratinjau; PDF punya tautan "Lihat"; hapus mengosongkan daftar dan mengembalikan fokus |
| FE-205 | Tombol "Ambil foto" | Super Admin, 360 dan 768 | Tampil di 360, tersembunyi di 768; file dari input kamera pindah ke input utama |
| FE-205 | `.php` bernama `.jpg` pada dokumen pesanan | Super Admin, 360 | Server menolak (422); file tetap terpilih; bilah progres tampil lalu tersembunyi |
| FE-205 | File 4,8 MB pada dokumen pesanan | Super Admin, 360 | Progres 0%, 85%, 100%, lalu "Memproses di server…" |
| FE-205 | PNG valid pada dokumen pesanan lalu hapus | Super Admin, 360 | "Lampiran diunggah." lalu "Lampiran dihapus." lewat jalur XHR |

- Konsol: 422, 429, dan 403 yang sengaja dipicu, serta satu `TypeError` dari skrip uji yang mengirim Escape ke `document`; penanganan tab diberi pengaman.
- **Belum diuji:** `prefers-reduced-motion` (hanya ada aturan CSS-nya), keyboard penuh (tombol Tab dari alat uji tidak konsisten sampai ke halaman), pemilih berkas dan kamera pada ponsel fisik, pengunggahan banyak berkas (`multiple`), tombol kembali browser (daftar memakai `replaceState`, jadi kembali meninggalkan halaman), browser selain bawaan Claude.
- Password akun uji di `pmsystem_browser` sama dengan yang dipakai pada bukti FE-301; telepon `adminuji` dikembalikan ke nilai semula.

## Bukti: fondasi dan layanan bersama backend (BE-102, BE-201, BE-202, BE-203, BE-301, BE-302)

**Tes:** `FoundationServicesTest` (9 tes baru), ditambah tes lama yang sudah memuat AC masing-masing. Suite penuh 264 tes lulus, dua proses PHP nyata untuk konkurensi tetap di `ConcurrencyAcceptanceTest`.

| Task | AC | Tes | Hasil |
|---|---|---|---|
| BE-102 | Pemetaan 401, 403, 404, 409, 419, 422, 500 | `test_every_error_status_is_json_with_a_message_and_without_internals`, `test_second_submission_with_same_token_is_409_and_creates_one_record` | Lulus. Tiap kode berupa JSON berpesan Indonesia tanpa `trace` atau nama berkas |
| BE-102 | AC-GEN-002, 003, 004, 005 | `ac_gen_002`, `ac_gen_004`, `ac_gen_005`, `SubmissionTokenTest`, `ConcurrencyAcceptanceTest` (GEN-003) | Lulus |
| BE-102 | 500 tercatat satu kali di log tanpa bocor ke klien | `test_server_error_is_logged_once_without_leaking_to_the_client` | Lulus |
| BE-201 | AC-AUTH-002, 003, 007 | `ac_auth_002`, `ac_auth_003`, `ac_auth_007` | Lulus |
| BE-201 | Seeder Super Admin awal, password dari `.env`, dapat diulang | `test_seeder_creates_the_initial_super_admin_with_the_env_password_and_is_repeatable` | Lulus; menjalankan ulang tidak menggandakan akun dan mengaktifkan kembali akun |
| BE-202 | AC-GEN-001 (matriks), AUTH-005, 006, 008 | `ac_gen_001_*` (31 set data), `ac_auth_005`, `ac_auth_006`, `ac_auth_008`, `ConcurrencyAcceptanceTest` (AUTH-005) | Lulus |
| BE-203 | Kunci tidak dikenal ditolak, kosong kembali ke bawaan, batas nilai | `FormRequestTest`, `AccountPageTest` | Lulus |
| BE-301 | AC-FILE-001, 002 | `ac_file_001`, `ac_file_002` | Lulus |
| BE-301 | File dibuang bila catatan gagal dibuat | `test_attachment_file_is_removed_when_its_record_cannot_be_created` | Lulus. Semula gagal: file tertinggal |
| BE-301 | File dibuang bila transaksi di luarnya dibatalkan | `test_attachment_file_is_removed_when_the_surrounding_transaction_rolls_back` | Lulus. Diuji balik: tanpa `DB::afterRollBack` tes gagal |
| BE-301 | Privat, `nosniff`, tidak dapat dibuka lewat URL publik, tebakan ID | `test_attachment_is_private_nosniff_and_not_served_from_a_public_url`, `test_guessing_attachment_ids_without_access_never_reveals_the_file` | Lulus |
| BE-302 | Nomor mengikuti bulan Asia/Jakarta dan mulai ulang tiap bulan | `test_document_numbers_follow_the_jakarta_month_and_restart_each_month` | Lulus (16:30 UTC 31 Jan menjadi 2601, 17:30 UTC menjadi 2602) |
| BE-302 | Dua transaksi serentak tanpa nomor ganda | `ConcurrencyAcceptanceTest` (dua proses) | Lulus |
| BE-302 | Log memuat pelaku, waktu, sebelum/sesudah; password tidak pernah tercatat; nilai uang tidak tampil | `UserPageTest`, `AccountPageTest`, `DashboardPageTest::test_activity_has_labels_without_amounts_and_respects_visibility` | Lulus |

**Temuan dan perbaikan**
- **419:** respons CSRF kedaluwarsa membawa pesan generik "Permintaan tidak dapat diproses.", karena Laravel mengubah `TokenMismatchException` menjadi `HttpException` sebelum handler khususnya berjalan. Kini bernada "Sesi kedaluwarsa…". Pesan bawaan 403 dan 429 yang berbahasa Inggris juga dipetakan ke bahasa Indonesia (`bootstrap/app.php`).
- **Lampiran yatim:** `AttachmentService` menyimpan file sebelum catatan dibuat dan tidak membersihkannya bila catatan atau transaksi di luarnya gagal. Kini dibersihkan di kedua kasus.

**Bukti browser terkait** (dari bagian lain di dokumen ini): login, nonaktif, dan rate limit (FE-301); pengguna dan hak akses (FE-302); profil dan pengaturan (FE-303); unggah, tolak, dan hapus dokumen pesanan, termasuk `.php` bernama `.jpg` (FE-205); kode `PRJ-2612-0002` terbentuk saat membuat proyek (FE-401).

- **Belum diuji:** MySQL versi hosting (uji dijalankan di MariaDB lokal), unggahan file besar pada batas `post_max_size`, pemulihan file yatim bila proses PHP mati di tengah transaksi (hanya exception yang tertangani), `Content-Disposition` dengan nama file berisi karakter khusus.

## Bukti browser: redesain login (FE-301)

**Tes:** suite penuh 264 tes lulus (termasuk `test_login_form_is_password_manager_friendly`). Diperiksa di server dev port 8000 (database `pmsystem`, Vite dev); akun asli tidak dipakai, hanya username fiktif.

| Langkah | Lebar | Hasil |
|---|---|---|
| Buka `/login` | 1280 | Dua kolom: panel merek di kiri, form di kanan; terbaca |
| Buka `/login` | 360 | Kepala merek ringkas, satu kolom; isian, kotak ingat saya, dan tombol masing-masing 44px; tanpa scroll horizontal |
| Kirim username fiktif dan password salah | 768 | Panel merek tersembunyi; error di bawah field, field ditandai, fokus ke password; tanpa scroll horizontal |

- **Catatan dev:** di Vite dev toast sempat tampil dua kali karena `app.js` dimuat dua kali (plain dan `?t=`) setelah banyak edit; build produksi tidak mengalaminya (satu toast pada uji port 8099). Restart `npm run dev` menghilangkannya.
- **Belum diuji:** login berhasil pada tampilan baru di port 8000 (kredensial database dev tidak diketahui; alurnya sama dengan yang sudah diuji di FE-301), 1024px, ponsel fisik, dan password manager sungguhan.

## Bukti browser: tema modern dan animasi

- Login di port 8000 pada 1280px dan lebar panel sempit: gradien tombol, bayangan kartu, radius 12px, dan animasi masuk (`rise-in`, `drift`) terbaca lewat computed style; tanpa error konsol baru.
- Belum diuji: halaman dalam (dashboard, tabel, modal, toast) secara visual setelah login, `prefers-reduced-motion` di browser, ponsel fisik.

## Bukti: redesain dashboard

- `DashboardPageTest` (8 tes) lulus, termasuk izin uang/pesanan, kesamaan angka kartu dengan daftar, dan jumlah query tidak bertambah.
- Browser (HTML dashboard dirender dari tes dengan data uji, 1280px): banner, 8 kartu, grafik, donat, dan linimasa tampil; teks angka akhir sama dengan teks server.
- Belum diuji: login nyata di dashboard, ponsel, dan `prefers-reduced-motion` di browser.
