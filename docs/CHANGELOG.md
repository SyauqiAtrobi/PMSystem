# Changelog

## 2026-12-03: Bilah bawah ponsel selalu tampak

- Bilah navigasi bawah tidak lagi bersembunyi saat menggulir; perilaku sembunyi-saat-turun dihapus dari JS dan CSS.

## 2026-12-03: Banner gambar penuh dan header ponsel yang lebih ringkas

- **Dashboard:** hero berkotak diganti banner gambar yang membentang penuh dari kiri ke kanan tanpa jeda (di bawah topbar, selebar area konten). Kartu statistik dan konten utama menimpa bagian bawah gambar (`page-wrap-overlay`). Gambar berlapis gradien biru agar teks terbaca dan perlahan memperbesar. Layout menerima `@section('banner')`; judul halaman bawaan disembunyikan bila banner ada.
- **Ponsel:** tombol hamburger di header dihapus karena sudah ada tombol Menu di bilah bawah; header kini menampilkan logo dan nama aplikasi. Fokus kembali ke tombol Menu bawah saat laci ditutup.
- **Ikon Menu:** `fa-table-cells-large` (kotak-kotak menu) menggantikan ikon garis.
- **Ponsel (dashboard):** kartu uang dua kolom dan angka sedikit lebih kecil agar halaman tidak memanjang.

## 2026-12-03: Bilah navigasi bawah untuk ponsel

- **Bilah bawah:** di bawah 1024px tampil bilah tetap berisi empat tujuan utama (Dashboard, Proyek, Pesanan, Tugas Harian; bila hak akses tidak ada, diganti tujuan berikutnya) dan tombol Menu yang membuka laci navigasi yang sama dengan tombol hamburger.
- **Perilaku:** menu aktif ditandai pil biru dengan ikon melompat; bilah meluncur masuk, bersembunyi saat menggulir turun dan muncul lagi saat menggulir naik atau fokus keyboard; mendukung area aman perangkat bertakik (`viewport-fit=cover`).
- **Penyesuaian ponsel:** ruang bawah halaman ditambah agar konten tidak tertutup; tautan cepat di banner dashboard disembunyikan di layar kecil karena sudah ada bilah bawah; label kartu statistik tidak lagi tertimpa ikon.

## 2026-12-03: Redesain dashboard dengan statistik dan animasi

- **Banner sapaan:** salam sesuai jam, nama depan, ringkasan tugas terbuka, dan tautan cepat ke area yang boleh diakses; gradien biru dengan kilau bergerak dan bulatan melayang.
- **Statistik:** kartu KPI kini berikon dan berwarna per jenis; kartu uang menampilkan tren terhadap bulan lalu (kenaikan kas keluar diwarnai merah) dan kartu baru "Selisih kas bulan ini". Semua dihitung dari data yang sudah dikirim, tanpa query tambahan.
- **Status pesanan:** donat SVG yang terlukis bertahap, persentase pesanan selesai, dan batang progres per status.
- **Animasi:** angka berhitung naik saat terlihat (teks akhir identik dengan teks server, dimatikan bila gerak dikurangi), cahaya mengikuti kursor di kartu, ikon berputar saat hover, batang grafik bergradien tumbuh bergantian, linimasa aktivitas dengan titik berdenyut.
- **Komponen:** `x-stat-card` menerima `icon`, `count`, `format`, `trend`, `tone` (opsional; pemakaian lama tidak berubah).

## 2026-12-03: Toast tidak ganda dan animasi toast

- **Toast ganda:** pendengar `app:toast` kini didaftarkan sekali walau `app.js` termuat dua kali (HMR Vite di mode dev), dan animasi masuk tidak diputar ulang saat toast berikutnya membuka ulang region popover.
- **Animasi:** toast masuk meluncur dengan sedikit pantulan, ikon muncul berputar, garis hitung mundur di dasar (berhenti saat kursor di atas toast), animasi keluar, dan klik untuk menutup. Gerak dikurangi tetap dihormati.

## 2026-12-03: Latar halaman login bergaya nouvity.com

- Login berada di tengah halaman dengan latar hitam-cokelat dan dua foto dari nouvity.com yang berganti pelan (opsi `scene` di `x-layouts.guest`). Foto dimuat langsung dari URL situs tersebut.

## 2026-12-03: Tema modern dengan animasi (semua halaman)

- **Token:** palet biru korporat dipoles (netral kebiruan), radius kontrol 8px dan kartu 12px, lima bayangan berlapis (`--shadow-xs` sampai `--shadow-lg`, `--shadow-brand`) dan cincin fokus `--ring-brand`. Semua dipusatkan di `@theme` agar dark mode nanti cukup mengganti token.
- **Komponen:** tombol utama bergradien dan terangkat saat hover, isian dengan cincin fokus, kartu dan tabel berbayangan lembut, baris tabel menyorot biru muda, navigasi samping berbentuk pil dengan indikator aktif, topbar kaca buram, tab dan dropzone bertransisi.
- **Animasi sedang:** isi halaman dan kartu statistik masuk berurutan, baris tabel muncul bergantian, modal dan toast masuk dengan gerak singkat, backdrop memudar, panel login dengan bulatan melayang pelan. Aturan `prefers-reduced-motion` mematikan semuanya.
- **Tidak berubah:** nama kelas, markup, dan perilaku JS.

## 2026-12-03: Redesain halaman login (FE-301)

- **Desktop (1024px ke atas):** tata letak dua kolom. Kiri panel merek berisi nama aplikasi, ringkasan empat area kerja, dan catatan akses; kanan form masuk.
- **Tablet dan ponsel:** satu kolom dengan kepala merek ringkas; target sentuh 44px untuk isian, kotak "Ingat saya", dan tombol.
- **Tidak berubah:** ID form, `autocomplete`, `autocapitalize`, error per field, batas percobaan, dan perilaku AJAX.
- **Layout tamu:** `x-layouts.guest` menerima `split` dan slot `aside`; halaman 403 tetap memakai tata letak terpusat.

## 2026-12-03: Fondasi dan layanan bersama backend (BE-102 sampai BE-302)

- **Error 419 dan 403:** pesan kini berbahasa Indonesia dan jelas ("Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi."); sebelumnya CSRF kedaluwarsa menampilkan pesan generik.
- **Lampiran:** file yang sudah tersimpan dibuang bila catatan database gagal dibuat atau transaksi di luarnya dibatalkan, sehingga tidak ada file yatim.
- **Tes:** `FoundationServicesTest` ditambahkan (pemetaan error, token ganda 409, pembersihan lampiran, lampiran privat, nomor dokumen lintas bulan Asia/Jakarta, seeder Super Admin).

## 2026-12-03: Fondasi dan komponen bersama (FE-103, FE-104, FE-201 sampai FE-205)

- **Input telepon:** komponen `phone-input` dengan pilihan kode negara (default +62) dipakai di pesanan, pengguna, dan profil. Server menerima nomor asing berformat E.164 (`+60123456789`); nomor tanpa kode negara tetap dianggap Indonesia.
- **Dropzone:** progres unggah (XHR), tombol hapus sebelum kirim, tautan lihat untuk PDF, tombol "Ambil foto" di ponsel, dan validasi untuk setiap file.
- **Progress bar atas:** tampil bila permintaan berjalan lebih dari 150 ms.
- **Navigasi:** drawer yang tertutup tidak lagi dapat difokus keyboard.
- **AJAX helper:** respons 200 yang bukan JSON kini menjadi error yang jelas, bukan dianggap berhasil.
- **DataTable:** halaman 1–3 selalu tampil di dekat awal dan tiga halaman terakhir di dekat akhir.
- **Tes:** `SharedComponentTest` ditambahkan; `UiKitPageTest` mencakup `phone-input`.

## 2026-12-03: Login, daftar proyek, detail proyek (FE-301, FE-401, FE-402)

- **Detail proyek:** tab hanya ditampilkan bila akun berhak melihat isinya (sebelumnya tab tanpa izin tetap ada dengan pesan penolakan). Tab yang tidak dikenal atau tidak berizin kembali ke Ringkasan.
- **Halaman 403:** akses ke proyek atau halaman tanpa izin kini menampilkan halaman "Akses ditolak" dengan tombol kembali.
- **Form proyek:** error tampil pada field (`novalidate`), bukan bubble bawaan browser.
- **Hapus proyek:** tawaran arsip tidak lagi mengulang kalimat dari server.
- **Tes:** `ProjectPageTest` ditambahkan.


## 2026-12-03: Profil dan pengaturan (FE-303)

- **Password sendiri:** menggantinya mengakhiri sesi di perangkat lain; perangkat yang dipakai tetap masuk.
- **Semua isian password:** kembali tersembunyi saat dikirim (AC-UI-003), posisi kursor tetap, dan ikon mata tidak bergeser saat ada error.
- **Pengaturan:** isian kosong kembali ke nilai bawaan (BE-203; sebelumnya ditolak), dampak tiap pengaturan dijelaskan, dan nama aplikasi langsung berganti di layar.
- **Profil:** peran ditampilkan; nama di menu atas langsung berganti.
- **Riwayat:** perubahan profil, password (tanpa isinya), dan pengaturan dicatat.

## 2026-12-03: Pengguna dan hak akses (FE-302)

- **Pengguna:** tambah, ubah, atur ulang password, dan aktif/nonaktif kini berfungsi dari layar. Ada filter peran dan status serta urutan kolom.
- **Keamanan:** akun dan peran Super Admin hanya dapat dikelola Super Admin. Sebelumnya pemegang `users.manage` dapat mengambil alih akun Super Admin.
- **Atur ulang password:** mengakhiri sesi lain milik akun itu.
- **Hak akses:** perubahan yang belum disimpan ditandai. Halaman terbuka dengan `users.manage` atau `roles.manage`, dan tab mengikuti izin masing-masing.
- **Riwayat:** perubahan pengguna dan hak akses dicatat, tanpa password.
- **Semua form:** teks bantuan tetap terhubung ke isian saat error muncul dan hilang.

## 2026-12-03: UI kit lengkap (bagian D)

- **`/ui-kit`:** semua komponen bersama beserta state-nya dalam satu halaman, dengan data contoh yang tidak tersimpan.
- **Route:** `/ui-kit` dan `/ui-kit/data` hanya terdaftar pada `APP_ENV=local`. Sebelumnya route terdaftar di semua environment dan ditolak di controller. Jangan memakai `route:cache` hasil environment local di production.
- **Perbaikan:** halaman masuk tidak lagi memunculkan error JavaScript saat lebar layar melewati 1024px.

## 2026-12-03: UI modul Dashboard (bagian D)

- **Kartu:** setiap kartu hanya tampil bila pengguna boleh membuka daftarnya, dan menautkan ke daftar terfilter dengan jumlah yang sama. Barang belum datang kini dihitung per baris barang seperti daftar Kedatangan, sehingga barang yang tidak jadi dikirim tidak ikut.
- **Ringkasan kas:** hanya mencakup proyek yang terlihat, sama dengan laporan Keuangan. Kas mensyaratkan `finance.view`, penjualan `reports.profit`, keduanya dengan `amounts.view`. Sebelumnya `reports.profit` saja sudah membuka angka kas.
- **Grafik:** penjualan, kas masuk, dan kas keluar enam bulan, dengan tabel alternatif. Penjualan memakai dasar pendapatan yang sama dengan Profit. Jumlah query tetap.
- **Aktivitas:** memakai nama kejadian berbahasa Indonesia dan nama proyek; riwayat pesanan ikut memakai nama yang sama.
- **Pesanan:** filter status baru "Belum selesai" (`status=berjalan`).
- **Kontrak:** `GET /dashboard/data` tidak lagi memuat `can_see_amounts` dan `can_see_finance`; `tasks` dan `order_status` dapat `null`; aktivitas memuat `label` dan `project`, bukan `event`.

## 2026-12-03: UI modul Tugas (bagian D)

- **Tugas Harian:** tab Tugas Saya (bawaan) dan Semua Tugas, filter, urutan, modal buat/ubah/hapus, serta detail dengan progres, catatan, dan dokumentasi.
- **Deadline:** daftar kini membaca field `deadline` dan menandai tugas terlambat dengan teks. Filter pengguna memakai `assignee_id`.
- **Progres:** Belum Dikerjakan selalu 0%, dan 100% hanya untuk Selesai. Tugas yang dibuka kembali tanpa progres mulai dari 0%.
- **Akses:** `tasks.manage` kini hanya mencakup tugas tanpa proyek atau dengan proyek yang terlihat. Sebelumnya tugas proyek mana pun dapat dibaca dan diubah. Dokumentasi tugas mengikuti aturan yang sama.
- **Log:** penghapusan tugas masuk log aktivitas.
- **Kontrak:** daftar menambah `sort`, `status=terbuka`, `priority_badge`, dan `can_update`; detail menambah label, hak aksi, dan `url` lampiran.
- **Dashboard:** tautan tugas langsung membuka detailnya.
- **Modal:** scrollbar ganda pada modal panjang dihilangkan.

## 2026-12-03: UI modul Komplain (bagian D)

- **Tab Komplain:** daftar dengan pencarian, filter status, dan urutan; modal catat dan ubah status dengan penyelesaian.
- **Ringkasan proyek:** kartu Komplain, jumlah pada tab, dan penghalang penutupan diperbarui setelah komplain disimpan.
- **Akses:** mengubah komplain kini mensyaratkan proyeknya terlihat. Sebelumnya pemilik `complaints.manage` dapat mengubah komplain proyek mana pun.
- **Log:** pencatatan dan perubahan komplain masuk log aktivitas.
- **Kontrak:** `GET /projects/{id}/complaints` kini berpaginasi dengan `meta`, `search`, `status`, dan `sort`, serta menambah `order_url` dan `creator`.

## 2026-12-03: UI modul Profit (bagian D)

- **Rekap:** total dan baris semua proyek dengan filter status dan periode yang sama.
- **Tab Profit:** susunan Pendapatan, HPP, profit kotor, biaya langsung, kerugian, hasil proyek. Angka dapat dibuka sampai ke sumbernya. Arus kas, estimasi, dan penelusuran nilai pembelian dipisah.
- **Akses:** tab Profit tidak dirender tanpa izin. Rekap dan laporan hanya untuk proyek yang terlihat; sebelumnya Staff yang diberi `reports.profit` melihat semua proyek.
- **Kinerja:** rumus 8.6 dihitung sekaligus untuk banyak proyek, sehingga jumlah query rekap tetap.
- **Tab proyek:** tab yang aktif digeser ke dalam layar; tab yang tidak dikenal jatuh ke Ringkasan.
- **Kontrak:** `GET /project-reports/data` menambah `summary`, `sort`, dan seluruh angka proyek. Rincian pada `GET /project-reports/{project}` menambah `url`, `date`, dan `type_label`; kunci kerugian `code`, `description`, dan `incident_date` menjadi `reference`, `name`, dan `date`; kunci HPP `occurred_on` menjadi `date`.

## 2026-12-03: UI modul Keuangan (bagian D)

- **Halaman:** kartu kas masuk, kas keluar, dan selisih mengikuti filter tabel; daftar gabungan dengan label dan tautan sumber.
- **Transaksi umum:** catat, ubah, batalkan dengan alasan, pesanan terkait, dan bukti. Pengeluaran yang memilih proyek diarahkan ke form Pengeluaran.
- **Kategori:** tambah, ubah nama, dan nonaktifkan. Kategori nonaktif ditolak pada transaksi baru.
- **Perbaikan:** mengubah pemasukan menjadi pengeluaran kini mengosongkan proyek dan pesanan; `order_id` yang dulu diabaikan kini disimpan dan harus milik proyek yang sama.
- **Akses:** baris, total, form, dan bukti hanya untuk proyek yang terlihat. Catat, ubah, dan batalkan masuk log aktivitas.
- **Kontrak:** `GET /financial-reports/data` menambah `summary`, `source_url`, `can_edit`, `files`, `order`, serta parameter `search`, `source`, `type`, dan `sort`; transaksi menerima `order_id` dan `file`.

## 2026-12-03: UI modul Kerusakan (bagian D)

- **Lapor:** form dengan lot atau barang di luar stok, foto, dan verifikasi langsung bagi pemilik `losses.manage`. Tersedia di halaman Kerusakan dan tab Kerugian proyek.
- **Detail:** dampak sebelum verifikasi, tolak, batalkan, foto, dan ubah keterangan.
- **Barang di luar stok (FR-07.1):** Staff kini dapat melapor tanpa nominal; Admin mengisi nominal saat verifikasi.
- **BR-24:** halaman Kerusakan hanya berisi jenis kerusakan. Jenis lain ada di tab Kerugian proyek.
- **Akses:** semua aksi kerugian mensyaratkan proyeknya terlihat. Daftar kerugian proyek kini membutuhkan izin kerusakan atau kerugian.
- **Aturan:** qty laporan dari lot maksimal stok fisik; laporan yang ditolak tidak dapat dibatalkan lagi.
- **Kontrak:** `POST /damage-reports/{id}/attachments` baru; laporan menerima `file` dan `verify`; `PATCH /losses/{id}/verify` menerima `amount`; daftar kerugian menambah `from`, `to`, `sort`, `unit`, `reporter`, dan paginasi pada proyek.

## 2026-12-03: UI modul Retur dan refund (bagian D)

- **Retur:** form retur supplier dan pelanggan dengan batas qty dan penjelasan dampak; halaman detail `/returns/{id}` untuk refund, barang pengganti, dokumentasi, tutup, dan batal. Tab Retur & Refund pada proyek.
- **Refund:** realisasi bertanggal dengan bukti opsional; refund tanpa retur (pembatalan, kompensasi).
- **Akses:** daftar, detail, dan semua aksi retur dan refund kini mensyaratkan proyek terlihat. Sebelumnya terbuka untuk semua proyek. Halaman Retur juga terbuka bagi pemilik `refunds.manage`.
- **Aturan:** refund ditolak pada retur yang sudah ditutup atau dibatalkan; nilai yang sudah diganti barang tidak dapat direfund lagi; barang tidak jadi dikirim hanya dapat direfund; `order_id` refund harus milik proyeknya.
- **Kontrak:** rute baru `GET /returns/{id}`, `GET /projects/{id}/returnable-items`, `POST /returns/{id}/attachments`. `PATCH /refunds/{id}/realize` menerima `file`. `shortfall` pada respons tutup retur kini sama dengan kerugian yang dicatat.

## 2026-12-03: Perbaikan temuan proyek

- **Status proyek:** `PUT /projects/{project}` menyimpan status Belum Dimulai atau Berjalan.
- **Pindahkan semua stok (BR-01):** `POST /projects/{project}/stock/transfer-all` (`stock.manage`); stok yang dialokasikan tidak ikut.
- **Daftar proyek:** tombol Ubah, Arsipkan, dan Hapus kini berfungsi dan mengikuti izin; hapus yang ditolak menawarkan arsip.

## 2026-12-03: UI modul Selesai, batal, dan buka kembali (bagian D)

- **Pesanan:** tombol Selesaikan, Buka kembali, dan Batalkan dengan konfirmasi dampak stok; daftar penghalang menautkan ke item; konfirmasi saat qty turun di bawah alokasi.
- **Proyek:** bagian Penutupan proyek dengan penghalang yang dapat diklik; penanda proyek terkunci beserta alasan pembatalan.
- **Akses:** ubah, hapus, arsip, selesaikan, batalkan, dan buka kembali proyek kini juga mensyaratkan proyek terlihat oleh pengguna.

## 2026-12-03: UI modul Stok dan alokasi (bagian D)

- **Saran qty (D-32):** cadangan yang sudah datang ikut dikurangkan. Respons saran menambah `reserve_covered`.
- **Stok:** tab Stok Umum, Stok Proyek, dan Riwayat; pindah, stok manual, dan penyesuaian dari halaman Stok serta tab Stok proyek.
- **Alokasi:** detail pesanan menampilkan kebutuhan terpenuhi, alokasi per lot, tombol Alokasikan dan Lepas.
- **Akses:** data stok, riwayat, pindah, stok manual, penyesuaian, dan lepas alokasi dibatasi ke stok umum dan proyek yang terlihat. Sebelumnya stok semua proyek terbuka bagi pemilik izin stok.
- **Kontrak:** `GET /inventory/data` menambah `scope=project`, `sort`, `can_transfer`, dan `can_adjust`. `GET /inventory/movements` menambah `search`, `from`, `to`; `reference` kini objek `{label, url}`. Error selisih penyesuaian memakai kunci `delta`.
- **Jejak:** pindah stok dan penyesuaian kurang menyimpan transaksi sumber; pelepasan alokasi masuk activity log.

## 2026-12-02: UI modul Kedatangan dan saran qty (bagian D)

- **Saran qty (D-31):** dikurangi barang yang sudah dibeli tetapi belum datang, minimal 0.
- **Kedatangan:** terima sebagian atau semua, riwayat, dan pembatalan dari halaman Kedatangan serta tab proyek.
- **Kontrak:** `GET /shipments/data` menambah `undelivered`, `status_label`, `status_badge`, `expense_url`, `locked`, dan `sort` (`name`, `qty`); urutan bawaan terbaru dulu. Filter `pending` kini hanya berisi barang yang masih ditunggu. Pesan `POST /goods-receipts` menyebut jumlah teralokasi dan tersedia.

## 2026-12-02: UI modul Pengeluaran (bagian D)

- **Halaman:** `GET /expenses/create` untuk form baru; detail untuk ubah, batalkan, dan nota; tab Pesanan dan Pengeluaran pada proyek kini memuat data.
- **Kontrak:** `POST /expenses` menerima `file` (nota) dalam transaksi yang sama. `GET /expenses/data` menerima `sort` (`code`, `expense_date`, `amount`) dan mengembalikan `summary`. Saran pembelian menambah `need` dan `incoming`.
- **Akses:** daftar, simpan, ubah, batalkan, saran, dan hapus nota dibatasi ke proyek yang terlihat.
- **BR-13/15:** qty tidak boleh di bawah jumlah diterima ditambah barang yang diretur karena tidak dikirim.

## 2026-12-02: UI modul Pesanan (bagian D)

- **Pesanan:** buat, ubah, status maju/mundur, checklist, dan dokumen dapat dipakai dari layar sesuai izin. `invoice_sent` menandai invoice terkirim; catatan dapat dikosongkan; membuat pesanan lewat halaman juga membutuhkan `amounts.view`.
- **Daftar:** `GET /orders/data` menerima `sort` (`code`, `company_name`, `pic_name`, `status`; awalan `-` untuk menurun).
- **Komponen bersama:** header sort, kartu di bawah 768px, skeleton, input nominal, toast di top layer, modal yang menjaga isian, error field untuk baris item, dan pratinjau gambar.
- **Bahasa:** pesan validasi Indonesia di `resources/lang`.
- **Bug diperbaiki:** harga dari server terbaca 100 kali lipat; menyimpan ulang pesanan mengganti itemnya; riwayat menampilkan "Status menjadi -".

## 2026-12-02: Perbaikan empat temuan sebelum bagian D

- **Penggantian pelanggan:** `POST /stock-allocations` menerima `return_id`. Barang langsung keluar dari lot dan HPP bertambah; pendapatan tetap. `DELETE /stock-allocations/{id}` membatalkannya selama retur masih terbuka. Retur penggantian untuk item berstok baru dapat ditutup setelah semua pengganti keluar, dan tidak dapat dibatalkan selama ada pengganti aktif.
- **Pesanan Selesai:** `PUT /orders/{id}` ditolak 422 sampai pesanan dibuka kembali.
- **BR-02:** semua perubahan pesanan, pengeluaran, penerimaan, stok proyek, retur, refund, kerugian, dan komplain lewat `Project::writable`, yang mengunci baris proyek lalu menolak proyek Selesai/Dibatalkan. Pemasukan pelanggan dan stok umum tetap boleh.
- **BR-28:** filter periode laporan profit memakai tanggal tiap kejadian, termasuk rinciannya. `GET /project-reports/{id}` menerima `from` dan `to`. Semua proyek tetap tampil; nilai pesanan, estimasi, dan persediaan adalah posisi saat ini.
- **Permintaan serentak:** dua penerimaan atau dua retur pelanggan serentak dapat memakai sisa yang sudah usang. Kunci proyek kini menjadi pernyataan pertama dalam transaksi.
- Refund yang terkait retur selalu dicatat pada proyek retur itu.

## 2026-12-02: Tes backend per AC (bagian C)

- Tes per AC ditambahkan, termasuk dua proses nyata untuk AC-STOCK-003, AC-GEN-003, dan AC-AUTH-005. Rinciannya di `docs/PROGRESS.md`.
- **Regresi bagian B dipulihkan:** pembatalan transaksi keuangan tidak menyimpan apa pun, dan catatan tugas error 500, karena isi kedua aksi terhapus saat validasi dipindah ke Form Request.
- **Stok:** operasi `StockService` berjalan dalam transaksi dengan kunci baris; pengurangan qty item hanya melepas kelebihannya; penerimaan yang sudah dibatalkan tidak dapat dibatalkan lagi; `stock:reconcile` hanya menghitung alokasi `reserved`; koreksi harga pembelian ikut mengubah harga lot yang belum terpakai.
- **Pesanan:** siklus selesai–buka–selesai dapat berulang, dan pembalik memakai tanggal mutasi asal. Pesanan dengan retur pelanggan yang tidak dibatalkan tidak dapat dibuka kembali. Kode pesanan dapat diisi dan harus unik.
- **Retur:** `POST /goods-receipts` menerima `return_id` untuk barang pengganti; pengganti tidak mengurangi sisa kedatangan. Kekurangan saat retur supplier ditutup menjadi kerugian, juga untuk penggantian dan barang tidak dikirim. Retur pelanggan memakai lot yang masih cukup, satu lot per retur. Retur dengan refund terealisasi atau pengganti tidak dapat dibatalkan.
- **Kerugian:** kerugian otomatis (retur, refund, penyesuaian) dikoreksi lewat sumbernya; kerugian yang dibatalkan tidak dapat diverifikasi lagi.
- **Laporan:** identitas BR-30 dihitung per baris pembelian; rincian pendapatan dan HPP berjumlah sama dengan angkanya; daftar dan ringkasan kas memakai query serta filter yang sama, termasuk kategori.
- **Akses:** kedatangan dan laporan kerusakan dibatasi ke proyek yang terlihat; daftar lot pada pesanan membutuhkan `stock.view`; batas login dihitung per akun; pemeriksaan Super Admin terakhir aman dari permintaan serentak.
- **Tugas:** Selesai selalu 100%; hanya pengguna dengan `tasks.manage` yang dapat membukanya kembali (BR-31).
- **Lainnya:** nomor dokumen aman dari permintaan serentak; error 500 dicatat satu kali.

## 2026-12-02: Koreksi status dan perbaikan dasar (bagian A dan B)

- Status dikoreksi: 51 task yang tercatat DONE/REVIEW tanpa bukti uji kembali ke IN PROGRESS. Claude paling tinggi mengisi TESTING; DONE milik pemilik project. Bukti uji dicatat di `docs/PROGRESS.md`.
- Nominal dihapus di server tanpa `amounts.view` pada halaman kerusakan dan pengeluaran, JSON pengeluaran, kedatangan, stok, riwayat stok, stok pesanan, retur, refund, dan kerugian, serta pesan error retur/refund.
- Laporan keuangan dan profit kini membutuhkan `amounts.view` selain `finance.view` atau `reports.profit`, karena seluruh isinya nominal (D-16).
- `X-Submission-Token` (UUID) wajib untuk semua POST, PUT, PATCH, dan DELETE; kosong atau tidak valid ditolak 422, kiriman ulang 409. Pengecualian: `login.attempt` dan `logout`.
- Validasi dipindah ke `app/Http/Requests`; otorisasi berjalan sebelum validasi. Aturan yang ikut ditegakkan: nominal maksimal dua desimal tanpa format rupiah, kode invoice unik (AC-ORDER-007), pengeluaran umum tidak boleh memilih proyek (AC-FINANCE-002), parameter daftar divalidasi `ListRequest`.
- Bug diperbaiki: relasi `StockReturn::refunds` dan `Order::returns` memakai kolom yang tidak ada (daftar retur, retur refund, dan detail pesanan error 500); pengaturan selalu menolak form karena `_token` dan `_method`.
- `ExampleTest` fitur diganti `GuestRedirectTest`. `TestCase` menolak berjalan selain di `pmsystem_test`.

## 2026-12-02: Fase 01 selesai

- Blueprint requirement, arsitektur, database, roadmap, dan strategi pengujian disetujui.
- Keputusan D-01 sampai D-22 berlaku. D-23 (aset brand) dan D-24 (detail hosting) menunggu informasi.
- Belum ada kode aplikasi.

## 2026-12-02: Revisi frontend dan pemecahan task

- D-25: Tailwind CSS 4 dipertahankan, menggantikan Bootstrap 5.
- Roadmap dipecah menjadi task frontend dan backend di `tasks/`. Status pekerjaan kini hanya di `tasks/README.md`.

## 2026-12-02: FE-102 design token dan kelas dasar

- Token di `@theme`: warna merek (`brand`, sementara `#1D4ED8` sampai D-23), lima warna status beserta latar lembutnya, netral, tipografi 12/14/20px, radius 6–8px, dan gerak 150–200ms yang dimatikan pada `prefers-reduced-motion`.
- Kelas bersama di `@layer components`: `.btn` (primary, secondary, danger, ghost, sm, keadaan `data-loading` dengan spinner tanpa mengubah lebar), `.input` (error, money, password), `.badge` lima varian, `.card` (header/body/footer/flat), `.table-data` (wrapper gulir, baris genap, angka rata kanan), `.label`, `.form-error`, `.link-action`.
- Kontras teks terukur 5,15:1 sampai 17,26:1; focus ring 2px memakai warna merek (merah pada input tidak valid) dengan offset 2px, dan target sentuh 44px di bawah 768px.
- Mengganti token `brand` mengubah tombol, tautan, dan focus ring tanpa menyentuh view; halaman uji sementara sudah dihapus.

## 2026-12-02: FE-101 dependensi dan konfigurasi aset

- Font Awesome Free 7.3.1 (solid + regular, tanpa brands) dan Chart.js 4.6.2 terpasang sebagai dependency; font dan ikon di-host sendiri lewat Vite.
- `app.css` memindai `resources/views` dan `resources/js` selain view pagination dan hasil kompilasi Blade.
- Chart.js dimuat dinamis dari `resources/js/charts.js` hanya bila halaman memiliki `[data-chart]`; hasil build memisahkannya menjadi chunk sendiri (174,58 kB, 60,89 kB gzip).
- Tidak ada Bootstrap maupun CDN di bundel; seluruh request halaman berasal dari origin sendiri.

## 2026-12-02: BE-101 fondasi project

- Laravel Boost v2.11 terpasang (dev) beserta guidelines `AGENTS.md`/`CLAUDE.md` dan konfigurasi MCP.
- Database `pmsystem` dan `pmsystem_test` (utf8mb4/utf8mb4_unicode_ci) di MariaDB lokal; `.env` memakai MySQL, bukan SQLite.
- Timezone `Asia/Jakarta`, locale `id`, faker `id_ID`, queue `sync`.
- `phpunit.xml` memakai `pmsystem_test`, sehingga tes tidak pernah menyentuh database kerja.
- `composer.json` menuntut `php: ^8.4.1` sesuai target hosting.
- D-30: AJAX memakai `fetch` bawaan browser, bukan Axios; `ajax-helpers.js` wajib menangani `response.ok`, timeout, pembatalan request, dan error JSON. FE-101 dan FE-104 diperbarui.

## 2026-12-02: Revisi ikon, login, dan input

- D-26 Font Awesome; D-27 login username atau email; D-28 format rupiah otomatis; D-29 tampilkan/sembunyikan password.
- AC baru: AC-AUTH-007, AC-AUTH-008, AC-UI-002, AC-UI-003. Komponen baru: `password-input`.
