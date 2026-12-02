# Nouvity PMSystem: Roadmap dan Testing

Nomor bagian mengikuti blueprint Fase 01 dan sama di semua dokumen: [Requirements](01-requirements.md) (1–9, 16, 20) · [Arsitektur & Database](02-architecture-database.md) (10–15, 17) · [Roadmap & Testing](03-roadmap-testing.md) (18–19) · [Changelog](CHANGELOG.md).

## 18. Development Roadmap

Status dan rincian pekerjaan dikelola di [tasks/README.md](../tasks/README.md), satu-satunya sumber status. Satu ID = satu putaran: kontrak modul → implementasi → tes → review → persetujuan.

| ID | Pekerjaan | Dependensi | Selesai bila |
|---|---|---|---|
| P01-1 | Review blueprint, simpan ke `docs/` | – | Blueprint disetujui dan tersimpan di `docs/` |
| P02-1 | Git, Boost, MySQL, locale, DB uji, dependensi frontend (Tailwind tetap) | P01-1 | Build dan tes dasar lulus |
| P02-2 | Login, role/permission, akun, profil, seeder | P02-1 | AC-AUTH-002, 003, 005..008; AC-GEN-001 |
| P02-3 | Layout, sidebar, komponen UI, AJAX helper, respons error, pengaturan | P02-2 | AC-GEN-002..005, AC-UI-001..003 |
| P02-4 | Lampiran, nomor dokumen, log aktivitas | P02-2 | AC-FILE |
| P03-1 | Proyek dan anggota | P02 | AC-PROJECT-001, 002, 005 |
| P03-2 | Pesanan, item manual, checklist, dokumen, status s.d. Siap Kirim | P03-1 | AC-ORDER-001, 002, 007, 008; AC-AUTH-004 |
| P03-3 | Komplain | P03-2 | AC-COMPLAINT |
| P04-1 | Pengeluaran dan rincian opsional | P03-2 | AC-EXPENSE-001..004, 006 |
| P04-2 | **Fondasi buku stok** dan penerimaan | P04-1 | AC-RECEIPT, AC-EXPENSE-005 |
| P04-3 | `loss_records`, retur supplier, refund | P04-2 | AC-RETURN-001..003, 007, AC-REFUND-001 |
| P05-1 | Stok umum, pindah, manual, penyesuaian, riwayat | P04-2, P04-3 | AC-STOCK-004, 006, 007 |
| P05-2 | Alokasi; pesanan Selesai/batal/buka kembali | P05-1 | AC-STOCK-001, 002, 003, 005; AC-ORDER-003..006 |
| P05-3 | Retur pelanggan dan penggantian | P05-2, P04-3 | AC-RETURN-004..006, AC-REFUND-002 |
| P06-1 | Report kerusakan dan kerugian | P05-1 | AC-DAMAGE |
| P06-2 | Report keuangan (M08) | P04-3 | AC-FINANCE; AC-AUTH-001 (`finance.view`) |
| P06-3 | Profit proyek (M06), penyelesaian proyek | P05-3, P06-1, P06-2 | AC-PROFIT, AC-PROJECT-003, 004; AC-AUTH-001 (`reports.profit`) |
| P07-1 | Tugas harian | P03-1 | AC-TASK |
| P07-2 | Dashboard | P06-3, P07-1 | AC-DASH |
| P08-1 | Integrasi, konkurensi, keamanan, performa, UAT | P07 | Tanpa bug kritis; UAT diterima |
| P09-1 | Deployment, backup, smoke test, panduan | P08-1 | Restore teruji; serah terima |

P07-1 tidak bergantung pada stok dan boleh dimajukan setelah P03-1.

## 19. Strategi Pengujian

- **Unit:** rumus laporan, alokasi lot, transisi status.
- **Feature:** setiap AC menjadi tes PHPUnit dengan ID AC pada namanya; matriks permission diuji per role.
- **Integritas:** skenario simulasi 8.6, identitas BR-30, `stock:reconcile` tanpa selisih.
- **Konkurensi:** dua proses nyata terhadap MySQL/MariaDB untuk AC-STOCK-003 dan AC-GEN-003; tidak memakai SQLite.
- **Browser:** alur utama di 360, 768, dan 1280px; keyboard, modal, toast, unggah, konsol tanpa error.
- **Keamanan:** IDOR lampiran/proyek, XSS pada notes, mass assignment, kebocoran field harga.
- **Performa:** seeder 50 ribu baris, cek jumlah query dan `EXPLAIN`.
- **UAT:** 15 langkah alur bisnis brief bagian 6 dengan data contoh Nouvity.
