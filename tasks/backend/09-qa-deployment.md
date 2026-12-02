# Backend 09: QA dan Deployment

Acuan: [Testing](../../docs/03-roadmap-testing.md) bagian 19 · Roadmap P08, P09

### BE-901 — Integrasi, keamanan, performa
- **Dependensi:** BE-404, BE-802
- **Pekerjaan:** uji alur 15 langkah, konkurensi, matriks permission, IDOR, XSS, unggah, seeder 50 ribu baris, `EXPLAIN`.
- **Acceptance criteria:**
  - Seluruh AC memiliki tes yang lulus atau catatan uji manual.
  - Tidak ada bug kritis; daftar di bawah 1 detik pada data uji.
- **Uji:** dijalankan juga pada versi MySQL hosting.

### BE-902 — Deployment shared hosting
- **Dependensi:** BE-901, FE-902; informasi hosting D-24
- **Pekerjaan:** konfigurasi production, document root, storage privat, backup DB dan lampiran, cron, smoke test, `docs/05-deployment-guide.md`.
- **Acceptance criteria:**
  - `APP_DEBUG=false`; `.env` dan `storage` tidak dapat diakses dari web.
  - Backup berhasil dipulihkan pada database terpisah.
- **Uji:** smoke test login, unggah, satu siklus proyek; akses langsung ke `/.env`.
