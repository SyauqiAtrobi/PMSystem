# Backend 08: Tugas Harian dan Dashboard

Acuan: [Requirements](../../docs/01-requirements.md) aturan 8.7 · Roadmap P07

| Method | URL | Permission |
|---|---|---|
| GET | `/daily-tasks`, `/daily-tasks/data`, `/daily-tasks/{id}` | `tasks.update_own` (milik sendiri) / `tasks.manage` (tanpa proyek atau proyek terlihat) |
| POST, PUT, DELETE | `/daily-tasks`, `/daily-tasks/{id}` | `tasks.manage` + proyek terlihat |
| PATCH, POST | `/daily-tasks/{id}/progress`, `/daily-tasks/{id}/notes`, `/daily-tasks/{id}/attachments` | `tasks.update_own` |
| GET | `/`, `/dashboard/data` | login; isi sesuai izin |

### BE-801 — Tugas harian
- **Dependensi:** BE-401
- **Acceptance criteria:**
  - AC-TASK-001, AC-TASK-002, AC-TASK-003.
  - Staff tidak dapat mengubah judul, penanggung jawab, atau deadline.
- **Uji:** penanggung jawab nonaktif atau bukan anggota proyek; buka kembali tugas.

### BE-802 — Data dashboard
- **Dependensi:** BE-703, BE-704, BE-801
- **Pekerjaan:** agregasi per izin memakai `FinanceReportService`, tanpa rumus kedua.
- **Acceptance criteria:** AC-DASH-001: JSON Staff tidak memuat data uang; angka sama dengan laporan.
- **Uji:** tiga role, aktivitas terbaru tanpa nominal, batas jumlah query.
