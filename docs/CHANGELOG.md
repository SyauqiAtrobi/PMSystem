# Changelog

## 2026-12-02: Fase 01 selesai

- Blueprint requirement, arsitektur, database, roadmap, dan strategi pengujian disetujui.
- Keputusan D-01 sampai D-22 berlaku. D-23 (aset brand) dan D-24 (detail hosting) menunggu informasi.
- Belum ada kode aplikasi.

## 2026-12-02: Revisi frontend dan pemecahan task

- D-25: Tailwind CSS 4 dipertahankan, menggantikan Bootstrap 5.
- Roadmap dipecah menjadi task frontend dan backend di `tasks/`. Status pekerjaan kini hanya di `tasks/README.md`.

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
