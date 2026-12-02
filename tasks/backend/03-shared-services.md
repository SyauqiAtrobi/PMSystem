# Backend 03: Layanan Bersama

Acuan: [Arsitektur](../../docs/02-architecture-database.md) bagian 12 · Roadmap P02-4

| Method | URL | Permission |
|---|---|---|
| GET | `/attachments/{id}`, `/attachments/{id}/download` | mengikuti data induk |
| DELETE | `/attachments/{id}` | izin ubah data induk |

### BE-301 — Lampiran privat
- **Dependensi:** BE-202, BE-203
- **Pekerjaan:** tabel `attachments`, `AttachmentService` (cek MIME asli, ekstensi, ukuran, nama UUID, disk privat), akses lewat Policy induk, header `nosniff`. File dibersihkan bila transaksi database gagal.
- **Acceptance criteria:**
  - AC-FILE-001: `.php` bernama `.jpg` dan file di atas batas ditolak.
  - AC-FILE-002: tanpa akses induk 403; nota selalu butuh `amounts.view`.
  - File tidak dapat dibuka lewat URL publik.
- **Uji:** unggah palsu, tebak ID, rollback tanpa file yatim. Uji induk memakai model sementara sampai modul tersedia.

### BE-302 — Nomor dokumen dan log aktivitas
- **Dependensi:** BE-202
- **Pekerjaan:** `document_sequences` dengan lock (`PRJ-2612-0001`), `activity_logs`, penyaringan nilai uang tanpa `amounts.view`.
- **Acceptance criteria:**
  - Dua transaksi serentak tidak menghasilkan nomor sama.
  - Log mencatat pelaku, waktu, sebelum/sesudah; password tidak pernah tercatat.
- **Uji:** konkurensi dua proses; pergantian bulan Asia/Jakarta.
