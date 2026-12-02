# Frontend 02: Shared Components

Acuan: [Requirements](../../docs/01-requirements.md) bagian 7 · Roadmap P02-3

Semua berada di `resources/views/components/` sebagai Blade component dengan perilaku di `ajax-helpers.js`. Komponen dibuat hanya bila dipakai minimal dua modul. Tidak ada partial per fitur.

| Komponen | Fungsi | Dipakai di |
|---|---|---|
| `modal` | Form dan detail; ukuran sm/md/lg; layar penuh di mobile | Semua modul |
| `confirm` | Konfirmasi biasa/destruktif, alasan opsional | Hapus, batal, buka kembali |
| `toast` | success, error, warning, info; menumpuk | Semua modul |
| `spinner` | Indikator pada tombol dan area | Semua modul |
| `pagination` | Jumlah baris, info data, nomor halaman | Semua daftar |
| `data-table` | Toolbar cari/filter, header sort, skeleton, kosong, error | Semua daftar |
| `form-field` | Label, kontrol, bantuan, error, atribut ARIA | Semua form |
| `money-input` | **Wajib untuk semua input nominal.** Format rupiah otomatis saat diketik, mengirim angka mentah | 02, 03, 04, 05, 07, 08 |
| `password-input` | **Wajib untuk semua input password.** Tombol tampilkan/sembunyikan | Login, pengguna, profil |
| `file-dropzone` | Drag & drop, file picker, preview, hapus | 02, 03, 04, 07, 08, 09 |
| `stat-card` | Angka ringkasan dengan label | Proyek, laporan, dashboard |
| `tabs` | Tab yang tersimpan di URL | Proyek, pengiriman, stok |
| `status-badge` | Label dan warna status seragam | Semua modul |

Komponen di luar daftar brief (modal, toast, spinner, pagination): `data-table`, `form-field`, `money-input`, `password-input`, `file-dropzone`, `stat-card`, `tabs`, `status-badge`.

### FE-201 — Modal dan konfirmasi
- **Dependensi:** FE-102, FE-104
- **Pekerjaan:** `modal` dan `confirm` berbasis elemen `<dialog>` agar fokus terkunci secara native; tombol konfirmasi mendukung proses AJAX dan kolom alasan.
- **Acceptance criteria:**
  - Escape dan klik latar menutup; keduanya diabaikan saat proses berjalan.
  - Fokus kembali ke pemicu; form yang sudah diubah meminta konfirmasi sebelum ditutup.
  - Tidak ada `alert()`, `confirm()`, `prompt()` di project.
- **Uji:** keyboard penuh, konten panjang di 360px, konfirmasi di atas modal form, pencarian kode untuk fungsi bawaan.

### FE-202 — Toast, spinner, loading, kosong, error
- **Dependensi:** FE-102, FE-104
- **Pekerjaan:** toast kanan atas dengan `aria-live`, hilang setelah 4 detik, berhenti saat disorot; spinner tombol; progress bar atas; tampilan kosong dan error dengan tombol coba lagi.
- **Acceptance criteria:**
  - Tiga toast berurutan menumpuk tanpa saling menutup.
  - Toast tetap terlihat saat modal terbuka.
  - Error memberi tahu apa yang terjadi dan apa yang bisa dilakukan.
- **Uji:** pemanggilan beruntun, saat modal terbuka, `prefers-reduced-motion`.

### FE-203 — DataTable dan pagination
- **Dependensi:** FE-202; kontrak daftar BE-102
- **Pekerjaan:** satu kelas `DataTable` untuk semua daftar: cari debounce 400ms, filter otomatis, sort di header, 25/50/75/100, status tersimpan di query URL, permintaan lama dibatalkan, baris menjadi kartu di mobile.
- **Acceptance criteria:**
  - AC-GEN-004 sisi UI: format `25 data per halaman | Menampilkan 1–25 dari 250 data | [‹] [1] [2] [3] […] [10] [›]` dalam satu baris di desktop.
  - Perubahan cari/filter/jumlah baris kembali ke halaman 1; tanpa tombol "Terapkan".
  - Respons lambat tidak menimpa hasil terbaru.
  - Skeleton, kosong, dan error tersedia; header memakai `aria-sort`.
- **Uji:** 0, 1, 25, 26, 250 data; ketik cepat; jaringan lambat; tombol kembali browser.

### FE-204 — Field form, input nominal, input password
- **Dependensi:** FE-104
- **Pekerjaan:** `form-field` (text, textarea, select, tanggal, checkbox), `money-input`, dan `password-input`; keduanya juga bekerja pada baris form yang ditambahkan lewat JavaScript; input telepon dengan pilihan kode negara, default +62.
- **Acceptance criteria:**
  - Setiap field memiliki label, dan error terhubung lewat `aria-describedby`.
  - AC-UI-002: format muncul saat mengetik tanpa kursor melompat; nilai dari server langsung terformat saat form ubah dibuka.
  - AC-UI-003: tombol mata dapat dipakai dengan keyboard, memiliki `aria-label` dan `aria-pressed`, dan tidak mengirim form.
  - Tempel `Rp 1.500.000` terkirim sebagai `1500000`; nilai desimal tidak rusak.
  - Nomor `0812…` dengan +62 terkirim sebagai `+62812…`.
- **Uji:** tempel, hapus di tengah angka, keyboard mobile numerik.

### FE-205 — Dropzone dan preview file
- **Dependensi:** FE-104; BE-301
- **Pekerjaan:** pilih lewat drag & drop atau klik, preview gambar dan PDF sebelum dan sesudah simpan, progres unggah, hapus, unduh.
- **Acceptance criteria:**
  - AC-FILE-001 sisi UI: jenis/ukuran salah ditolak sebelum dikirim dengan alasan jelas.
  - Dapat dipakai hanya dengan keyboard; di mobile dapat mengambil foto kamera.
  - File terpilih tetap ada ketika validasi field lain gagal.
- **Uji:** file 6 MB, `.php` bernama `.jpg` (ditolak server), PDF, foto kamera.

### FE-206 — Kartu ringkasan, tab, badge, dan halaman UI kit
- **Dependensi:** FE-201, FE-202, FE-203, FE-204, FE-205
- **Pekerjaan:** `stat-card`, `tabs`, `status-badge`; halaman `/ui-kit` berisi semua komponen dan state untuk direview. Route hanya terdaftar pada `APP_ENV=local`.
- **File tambahan:** `resources/views/ui-kit.blade.php` **(view baru di luar blueprint, perlu persetujuan)**
- **Acceptance criteria:**
  - Seluruh komponen dan state terlihat di satu halaman.
  - `/ui-kit` memberi 404 di luar environment local.
  - Tab dapat dipindah dengan tombol panah dan bertahan saat muat ulang.
- **Uji:** review visual bersama Anda pada 360, 768, 1280px **sebelum halaman modul dibuat**.
