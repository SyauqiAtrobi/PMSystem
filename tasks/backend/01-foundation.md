# Backend 01: Fondasi Project

Acuan: [Arsitektur](../../docs/02-architecture-database.md) bagian 12–13 · Roadmap P02-1, P02-3

## Kontrak dengan frontend

**Respons:** `{ "status": "success|error", "message": "…", "data": {}, "errors": {} }`

**Daftar:** `GET /<modul>/data` dengan `page`, `per_page` (25/50/75/100), `search`, `sort`, `direction`, dan filter modul. `data` berisi `items` dan `meta` (`current_page`, `last_page`, `per_page`, `total`, `from`, `to`). Kolom `sort` memakai daftar yang diizinkan.

**Tulis data:** header `X-CSRF-TOKEN` dan `X-Submission-Token` (wajib, UUID; kecuali login dan logout). Uang dikirim sebagai string angka (`"1500000"` atau `"1500000.50"`); format rupiah hanya di tampilan dan ditolak server, tanggal `Y-m-d`.

**Halaman:** `GET /<modul>` selalu HTML; data JSON memakai URL terpisah agar tombol kembali browser tidak menampilkan JSON.

### BE-101 — Environment, Git, Boost, database
- **Dependensi:** P01-1
- **Pekerjaan:** `git init` dan commit awal; instal Laravel Boost sesuai `CLAUDE.md`; database `pmsystem` dan `pmsystem_test`; locale `id`, timezone `Asia/Jakarta`, queue `sync`; `phpunit.xml` memakai database uji MySQL/MariaDB.
- **File:** `.env`, `.env.example`, `config/app.php`, `phpunit.xml`, `composer.json`
- **Acceptance criteria:**
  - Migrasi bawaan dan tes dasar lulus pada MariaDB lokal.
  - `.env` tidak masuk Git; tes tidak pernah menyentuh `pmsystem`.
- **Uji:** `php artisan migrate`, `php artisan test`, `git status`.

### BE-102 — Respons, error, dan pencegah kiriman ganda
- **Dependensi:** BE-101
- **Pekerjaan:** helper respons JSON, pemetaan exception (401, 403, 404, 409, 419, 422, 500), validasi daftar bersama, middleware `PreventDuplicateSubmission` (token per pengguna, dilepas bila gagal).
- **File:** `bootstrap/app.php`, `app/Http/Controllers/Controller.php`, `app/Http/Middleware/`
- **Acceptance criteria:**
  - AC-GEN-002: 422 per field dan data tidak berubah.
  - AC-GEN-003: kiriman serentak bertoken sama menghasilkan satu catatan; yang kedua 409.
  - AC-GEN-004: `per_page` selain 25/50/75/100 ditolak.
  - AC-GEN-005: error 500 tidak memuat stack trace dan tercatat di log.
- **Uji:** Feature test tiap kode; uji dua proses nyata untuk AC-GEN-003.
