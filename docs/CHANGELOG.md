# Changelog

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
