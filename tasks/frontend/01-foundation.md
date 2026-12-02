# Frontend 01: Fondasi dan Design System

Acuan: [Requirements](../../docs/01-requirements.md) bagian 7 · [Arsitektur](../../docs/02-architecture-database.md) bagian 11–13 · Roadmap P02-1, P02-3

## Arah desain

Alat kerja harian: padat, tenang, cepat dipindai. Angka dan status harus terbaca dulu, dekorasi belakangan.

| Aspek | Ketentuan |
|---|---|
| Warna | Netral + satu warna merek dalam token `brand`. Nilai sementara sampai aset D-23 tersedia |
| Warna status | `success`, `warning`, `danger`, `info`, `neutral`; selalu disertai teks, tidak mengandalkan warna saja |
| Tipografi | Instrument Sans (sudah dikonfigurasi di Vite). Isi 14px, label 12px, judul halaman 20px. Angka memakai `tabular-nums` dan rata kanan |
| Kepadatan | Kontrol 36px di desktop, target sentuh 44px di mobile; jarak kelipatan 4px |
| Bentuk | Radius 6–8px, garis tipis; shadow hanya untuk modal, dropdown, toast. Tanpa gradient |
| Gerak | 150–250ms, `cubic-bezier`; mati pada `prefers-reduced-motion` |
| Mode | Terang saja pada v1 |

### FE-101 — Dependensi dan konfigurasi aset
- **Dependensi:** BE-101
- **Pekerjaan:** pertahankan Tailwind 4; tambah `@fortawesome/fontawesome-free` (ikon, hanya gaya yang dipakai), `chart.js`. AJAX memakai `fetch` bawaan browser, tanpa Axios (D-30). Pastikan `@source` di `app.css` mencakup Blade dan JS project. Chart.js dimuat hanya di halaman yang membutuhkannya.
- **File:** `package.json`, `vite.config.js`, `resources/css/app.css`, `resources/js/app.js`
- **Acceptance criteria:**
  - `npm run build` berhasil dan hasilnya berjalan tanpa Node.
  - Tidak ada CSS atau JS Bootstrap di bundle, dan tidak ada CDN saat halaman dibuka.
  - Ikon Font Awesome tampil dari aset sendiri; ikon dekoratif memakai `aria-hidden`, tombol ikon memiliki `aria-label`.
- **Uji:** build, buka halaman dengan server PHP saja, periksa tab Network.

### FE-102 — Design token dan kelas dasar
- **Dependensi:** FE-101
- **Pekerjaan:** token warna, font, radius di `@theme`. Kelas bersama di `@layer components`: `.btn`, `.input`, `.badge`, `.card`, `.table-data`, beserta variannya. Kelas ini dipakai oleh Blade **dan** baris yang dirender JavaScript, sehingga gaya tidak ditulis dua kali.
- **File:** `resources/css/app.css`
- **Acceptance criteria:**
  - Mengganti token `brand` mengubah seluruh UI tanpa mengedit view.
  - Kontras teks minimal 4,5:1 dan semua kontrol punya focus ring terlihat.
  - Tidak ada `style="..."` inline di Blade.
- **Uji:** ganti token sementara; periksa kontras tiap varian badge dan tombol.

### FE-103 — Layout dashboard, sidebar, navigasi
- **Dependensi:** FE-102
- **Pekerjaan:** `layouts/dashboard.blade.php` berisi sidebar, topbar, breadcrumb, judul halaman, area aksi, menu pengguna, dan progress bar atas. Sidebar mengikuti sitemap bagian 11, menyembunyikan menu tanpa izin, menandai menu aktif, dan menjadi drawer di bawah 1024px.
- **File:** `resources/views/layouts/dashboard.blade.php`, `resources/js/app.js`
- **Acceptance criteria:**
  - AC-UI-001 untuk kerangka halaman: tidak ada scroll horizontal pada 360px.
  - Drawer tertutup dengan Escape dan klik latar; fokus kembali ke tombol menu.
  - Tersedia tautan "Lewati ke konten" dan navigasi penuh dengan keyboard.
- **Uji:** 360, 768, 1280px; Tab, Shift+Tab, Escape.

### FE-104 — AJAX helper
- **Dependensi:** FE-101; kontrak respons BE-102
- **Pekerjaan:** satu pembungkus `fetch` dengan CSRF dan `Accept: application/json`, memeriksa `response.ok`, timeout dan pembatalan lewat `AbortController`, serta error JSON yang tidak valid (D-30); penanganan 401, 403, 404, 409, 419, 422, 500, dan jaringan putus. Helper `submitForm` mengelola tombol loading, token `X-Submission-Token`, error per field, dan pemulihan di `finally`. Helper format Rupiah, tanggal, angka, serta `escapeHtml`.
- **File:** `resources/js/ajax-helpers.js`
- **Acceptance criteria:**
  - AC-GEN-002 sisi UI: pesan 422 muncul di field terkait, isian bertahan, fokus pindah ke field salah pertama.
  - AC-GEN-003 sisi UI: tombol nonaktif selama proses; percobaan ulang setelah gagal tetap bisa.
  - Sesi habis (401/419) memberi pesan dan jalan ke login, bukan error mentah.
  - Data pengguna yang dirender JavaScript selalu di-escape.
- **Uji:** simulasi setiap kode HTTP; isi `<script>` pada notes.
