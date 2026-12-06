# Backend 04: Proyek, Pesanan, Komplain

Acuan: [Requirements](../../docs/01-requirements.md) aturan 8.1 · [Database](../../docs/02-architecture-database.md) bagian 15 · Roadmap P03

| Method | URL | Permission |
|---|---|---|
| GET | `/projects`, `/projects/data`, `/projects/{id}` | `projects.view` |
| POST, PUT, DELETE | `/projects`, `/projects/{id}` | `projects.manage` |
| PATCH | `/projects/{id}/archive` | `projects.manage` |
| GET | `/orders`, `/orders/data` (`sort`), `/orders/{id}` | `orders.view` |
| POST, PUT | `/orders`, `/orders/{id}` (`invoice_sent` opsional) | `orders.manage` |
| PATCH | `/orders/{id}/status`, `/order-items/{id}/check` | `orders.progress` |
| POST | `/orders/{id}/attachments` | `orders.manage` atau `orders.progress` (bukti kirim) |
| GET, POST, PUT | `/projects/{id}/complaints`, `/complaints/{id}` | `projects.view` / `complaints.manage` + proyek terlihat |

### BE-401 — Proyek dan anggota
- **Dependensi:** BE-301, BE-302
- **Pekerjaan:** `projects`, `project_members`, Policy, scope `visibleTo`, progres dihitung lewat query.
- **Acceptance criteria:**
  - AC-PROJECT-001: proyek valid tersimpan dengan kode unik.
  - AC-PROJECT-002: proyek dengan data turunan tidak dapat dihapus.
  - AC-PROJECT-005: Staff bukan anggota/PIC mendapat 403 dan proyek tidak muncul di daftar.
- **Uji:** IDOR, target sebelum mulai, jumlah query daftar.

### BE-402 — Pesanan dan item
- **Dependensi:** BE-401
- **Pekerjaan:** `orders`, `order_items`; simpan pesanan dan item dalam satu transaksi; normalisasi telepon E.164; total lewat SQL; resource tanpa field harga untuk yang tidak berizin.
- **Acceptance criteria:**
  - AC-ORDER-001: total dari klien diabaikan.
  - AC-ORDER-002 dan AC-ORDER-007: telepon tidak valid dan kode ganda menghasilkan 422.
  - AC-AUTH-004: JSON untuk Staff tidak memuat field harga sama sekali.
- **Uji:** item milik pesanan lain pada payload, rollback bila satu item gagal.

### BE-403 — Status, checklist, dokumen
- **Dependensi:** BE-402
- **Pekerjaan:** transisi sampai Siap Kirim, mundur dengan alasan, riwayat, checklist, SPK dan bukti kirim. Transisi ke Selesai **ditolak** sampai BE-603 selesai.
- **Acceptance criteria:**
  - AC-ORDER-008: checklist mencatat pelaku dan waktu.
  - Lompat status ditolak; mundur tanpa alasan 422.
- **Uji:** Unit test semua pasangan transisi.

### BE-404 — Komplain
- **Dependensi:** BE-402
- **Acceptance criteria:** AC-COMPLAINT-001; pesanan harus dari proyek yang sama; status Selesai wajib berisi penyelesaian.
- **Uji:** Feature test alur dan permission.
