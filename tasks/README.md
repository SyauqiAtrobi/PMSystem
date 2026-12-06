# Task PMSystem

Pecahan kerja dari [docs/](../docs/01-requirements.md). File ini adalah **satu-satunya sumber status**. Aturan bisnis dan rancangan database tetap di `docs/`; task hanya merujuknya.

Frontend dan backend memakai nomor file yang sama mulai 04, sehingga `frontend/05` berpasangan dengan `backend/05`.

- **Frontend:** desain UI/UX, design system, layout, shared components, AJAX helper, lalu halaman modul.
- **Backend:** database, autentikasi, permission, service, endpoint, laporan, pengujian data.

## Aturan kerja

1. Status: TODO → IN PROGRESS → REVIEW → TESTING → DONE, atau BLOCKED dengan alasan.
2. Satu task per putaran: sepakati AC dan file → kerjakan → uji → review → tunggu persetujuan.
3. Label "sisi UI" berarti AC yang sama juga diuji di backend. AC dianggap lulus bila kedua sisi lulus.
4. Status tertinggi yang boleh diisi Claude adalah TESTING. DONE hanya diisi pemilik project.
5. TESTING hanya bila [docs/PROGRESS.md](../docs/PROGRESS.md) memuat nama tes, hasilnya, dan langkah browser yang dijalankan. Yang tidak diuji ditulis "belum diuji".
6. Perubahan aturan atau struktur memperbarui `docs/` dan changelog dulu.

## Urutan awal

1. **BE-101**: environment siap.
2. **FE-101 → FE-102 → BE-102 → FE-103 → FE-104**: design system, kontrak, layout, helper.
3. **FE-201 → FE-204**: komponen inti.
4. **BE-201 → BE-203, BE-301, BE-302**: autentikasi dan layanan bersama.
5. **FE-205 → FE-206**: dropzone dan UI kit. **Review desain bersama Anda di sini.**
6. **FE-301 → FE-303**: login, pengguna, pengaturan.
7. Modul 04–08: backend dulu, lalu frontend pasangannya. Terakhir 09.

BE-801 dan FE-801 (Tugas Harian) boleh dimajukan setelah modul Proyek.

## Frontend

| ID | Task | Dependensi | Status |
|---|---|---|---|
| FE-101 | [Dependensi dan konfigurasi aset](frontend/01-foundation.md) | BE-101 | DONE |
| FE-102 | [Design token dan kelas dasar](frontend/01-foundation.md) | FE-101 | DONE |
| FE-103 | [Layout dashboard, sidebar, navigasi](frontend/01-foundation.md) | FE-102 | TESTING |
| FE-104 | [AJAX helper](frontend/01-foundation.md) | FE-101; kontrak respons BE-102 | TESTING |
| FE-201 | [Modal dan konfirmasi](frontend/02-shared-components.md) | FE-102, FE-104 | TESTING |
| FE-202 | [Toast, spinner, loading, kosong, error](frontend/02-shared-components.md) | FE-102, FE-104 | TESTING |
| FE-203 | [DataTable dan pagination](frontend/02-shared-components.md) | FE-202; kontrak daftar BE-102 | TESTING |
| FE-204 | [Field form, input nominal, input password](frontend/02-shared-components.md) | FE-104 | TESTING |
| FE-205 | [Dropzone dan preview file](frontend/02-shared-components.md) | FE-104; BE-301 | TESTING |
| FE-206 | [Kartu ringkasan, tab, badge, dan halaman UI kit](frontend/02-shared-components.md) | FE-201, FE-202, FE-203, FE-204, FE-205 | TESTING |
| FE-301 | [Halaman login](frontend/03-auth-system.md) | FE-204; BE-201 | TESTING |
| FE-302 | [Pengguna dan hak akses](frontend/03-auth-system.md) | FE-206; BE-202 | TESTING |
| FE-303 | [Profil dan pengaturan](frontend/03-auth-system.md) | FE-204, FE-205; BE-202, BE-203 | TESTING |
| FE-401 | [Daftar proyek](frontend/04-project-order.md) | FE-206; BE-401 | TESTING |
| FE-402 | [Detail proyek](frontend/04-project-order.md) | FE-401 | TESTING |
| FE-403 | [Daftar pesanan](frontend/04-project-order.md) | FE-206; BE-402 | TESTING |
| FE-404 | [Form dan detail pesanan](frontend/04-project-order.md) | FE-403; BE-402, BE-403 | TESTING |
| FE-405 | [Komplain proyek](frontend/04-project-order.md) | FE-402; BE-404 | TESTING |
| FE-501 | [Pengeluaran](frontend/05-expense-shipment.md) | FE-205, FE-402; BE-501 | TESTING |
| FE-502 | [Kedatangan barang](frontend/05-expense-shipment.md) | FE-501; BE-502 | TESTING |
| FE-503 | [Retur supplier dan refund](frontend/05-expense-shipment.md) | FE-502; BE-503, BE-504 | TESTING |
| FE-601 | [Stok sisa](frontend/06-inventory.md) | FE-502; BE-601 | TESTING |
| FE-602 | [Alokasi dan penyelesaian pesanan](frontend/06-inventory.md) | FE-404, FE-601; BE-602, BE-603 | TESTING |
| FE-603 | [Retur pelanggan](frontend/06-inventory.md) | FE-503, FE-602; BE-604 | TESTING |
| FE-701 | [Report kerusakan dan kerugian](frontend/07-finance-reports.md) | FE-601; BE-701 | TESTING |
| FE-702 | [Report keuangan](frontend/07-finance-reports.md) | FE-501; BE-702 | TESTING |
| FE-703 | [Profit proyek dan penyelesaian proyek](frontend/07-finance-reports.md) | FE-602, FE-603, FE-701, FE-702; BE-703, BE-704 | TESTING |
| FE-801 | [Tugas harian](frontend/08-tasks-dashboard.md) | FE-206, FE-401; BE-801 | TESTING |
| FE-802 | [Dashboard](frontend/08-tasks-dashboard.md) | FE-703, FE-801; BE-802 | TESTING |
| FE-901 | [QA responsif, aksesibilitas, dan konsistensi](frontend/09-qa.md) | FE-302, FE-303, FE-405, FE-802 | TODO |
| FE-902 | [Build production dan User Guide](frontend/09-qa.md) | FE-901 | TODO |

## Backend

| ID | Task | Dependensi | Status |
|---|---|---|---|
| BE-101 | [Environment, Git, Boost, database](backend/01-foundation.md) | P01-1 | DONE |
| BE-102 | [Respons, error, dan pencegah kiriman ganda](backend/01-foundation.md) | BE-101 | TESTING |
| BE-201 | [Login dan akun aktif](backend/02-auth-system.md) | BE-102 | TESTING |
| BE-202 | [Permission, pengguna, profil](backend/02-auth-system.md) | BE-201 | TESTING |
| BE-203 | [Pengaturan aplikasi](backend/02-auth-system.md) | BE-202 | TESTING |
| BE-301 | [Lampiran privat](backend/03-shared-services.md) | BE-202, BE-203 | TESTING |
| BE-302 | [Nomor dokumen dan log aktivitas](backend/03-shared-services.md) | BE-202 | TESTING |
| BE-401 | [Proyek dan anggota](backend/04-project-order.md) | BE-301, BE-302 | IN PROGRESS |
| BE-402 | [Pesanan dan item](backend/04-project-order.md) | BE-401 | IN PROGRESS |
| BE-403 | [Status, checklist, dokumen](backend/04-project-order.md) | BE-402 | IN PROGRESS |
| BE-404 | [Komplain](backend/04-project-order.md) | BE-402 | IN PROGRESS |
| BE-501 | [Pengeluaran dan rincian opsional](backend/05-expense-shipment.md) | BE-402 | IN PROGRESS |
| BE-502 | [Buku stok dan penerimaan](backend/05-expense-shipment.md) | BE-501 | IN PROGRESS |
| BE-503 | [Retur supplier](backend/05-expense-shipment.md) | BE-502, BE-504 | IN PROGRESS |
| BE-504 | [Tabel retur, refund, dan kerugian](backend/05-expense-shipment.md) | BE-502 | IN PROGRESS |
| BE-601 | [Stok umum, pindah, penyesuaian](backend/06-inventory.md) | BE-502, BE-504 | IN PROGRESS |
| BE-602 | [Alokasi stok ke pesanan](backend/06-inventory.md) | BE-601 | IN PROGRESS |
| BE-603 | [Selesai, batal, buka kembali](backend/06-inventory.md) | BE-403, BE-602 | IN PROGRESS |
| BE-604 | [Retur pelanggan dan penggantian](backend/06-inventory.md) | BE-503, BE-603 | IN PROGRESS |
| BE-701 | [Kerusakan dan kerugian](backend/07-finance-reports.md) | BE-601 | IN PROGRESS |
| BE-702 | [Transaksi dan report keuangan](backend/07-finance-reports.md) | BE-501, BE-504 | IN PROGRESS |
| BE-703 | [Laporan profit proyek](backend/07-finance-reports.md) | BE-604, BE-701, BE-702 | IN PROGRESS |
| BE-704 | [Penyelesaian, pembatalan, buka kembali proyek](backend/07-finance-reports.md) | BE-703 | IN PROGRESS |
| BE-801 | [Tugas harian](backend/08-tasks-dashboard.md) | BE-401 | IN PROGRESS |
| BE-802 | [Data dashboard](backend/08-tasks-dashboard.md) | BE-703, BE-704, BE-801 | IN PROGRESS |
| BE-901 | [Integrasi, keamanan, performa](backend/09-qa-deployment.md) | BE-404, BE-802 | TODO |
| BE-902 | [Deployment shared hosting](backend/09-qa-deployment.md) | BE-901, FE-902; informasi hosting D-24 | TODO |
