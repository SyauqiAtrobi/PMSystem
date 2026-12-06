# Backend 07: Kerusakan, Keuangan, Profit

Acuan: [Requirements](../../docs/01-requirements.md) aturan 8.5 dan 8.6 · Roadmap P06

| Method | URL | Permission |
|---|---|---|
| GET, POST | `/damage-reports`, `/damage-reports/data`, `/damage-reports/{id}`, `/damage-reports/{id}/attachments`, `/projects/{id}/losses` | `damages.report` atau `losses.manage` + proyek terlihat |
| PUT | `/damage-reports/{id}`, `/losses/{id}` | `losses.manage` + proyek terlihat |
| PATCH | `/losses/{id}/verify`, `/losses/{id}/reject`, `/losses/{id}/void` | `losses.manage` + proyek terlihat |
| GET | `/financial-reports`, `/financial-reports/data`, `/financial-reports/summary` | `finance.view` + `amounts.view` |
| POST, PUT, PATCH | `/financial-transactions`, `/financial-transactions/{id}`, `/financial-transactions/{id}/void` | `finance.manage` + proyek terlihat |
| GET, POST, PUT | `/financial-categories` | `finance.manage` |
| GET | `/project-reports`, `/project-reports/data`, `/project-reports/{project}` | `reports.profit` + `amounts.view` + proyek terlihat |
| POST | `/projects/{id}/complete`, `/projects/{id}/cancel` | `projects.manage` |
| POST | `/projects/{id}/reopen` | `projects.reopen` |

### BE-701 — Kerusakan dan kerugian
- **Dependensi:** BE-601
- **Acceptance criteria:**
  - AC-DAMAGE-001, AC-DAMAGE-002, AC-DAMAGE-003.
  - Nilai kerusakan dari lot dihitung server dan tidak dapat diisi manual.
- **Uji:** verifikasi ganda, stok yang sedang dialokasikan, Staff mengirim `amount`.

### BE-702 — Transaksi dan report keuangan
- **Dependensi:** BE-501, BE-504
- **Pekerjaan:** kategori, transaksi, `FinanceReportService` bagian kas: gabungan tiga sumber dengan pagination di SQL.
- **Acceptance criteria:**
  - AC-FINANCE-001, AC-FINANCE-002, AC-FINANCE-003, AC-FINANCE-004.
  - AC-AUTH-001 untuk `finance.view`.
- **Uji:** transaksi dibatalkan, refund belum terealisasi, batas tanggal periode. Bagian "pendapatan diakui 0" pada AC-FINANCE-003 diuji ulang pada BE-703.

### BE-703 — Laporan profit proyek
- **Dependensi:** BE-604, BE-701, BE-702
- **Pekerjaan:** seluruh rumus 8.6 di `FinanceReportService`, rekap, filter periode BR-28, rincian sumber.
- **Acceptance criteria:**
  - AC-PROFIT-001, AC-PROFIT-002, AC-PROFIT-003, AC-PROFIT-004.
  - AC-AUTH-001 untuk `reports.profit`.
  - Identitas BR-30 berlaku pada semua skenario uji.
- **Uji:** simulasi 8.6 lengkap termasuk retur; pemakaian stok umum dari proyek lain; jumlah query rekap.

### BE-704 — Penyelesaian, pembatalan, buka kembali proyek
- **Dependensi:** BE-703
- **Pekerjaan:** pemeriksaan BR-01 dan BR-03, penguncian BR-02 pada semua service penulis.
- **Acceptance criteria:**
  - AC-PROJECT-003: respons memuat daftar penghalang.
  - AC-PROJECT-004: pengeluaran ditolak, pemasukan diterima.
- **Uji:** setiap endpoint tulis terhadap proyek terkunci; penyelesaian serentak dengan pengeluaran baru.
