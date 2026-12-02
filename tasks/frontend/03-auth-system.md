# Frontend 03: Login, Pengguna, Pengaturan

Acuan: [Requirements](../../docs/01-requirements.md) bagian 5 dan FR-10 · Roadmap P02-2, P02-3

### FE-301 — Halaman login
- **Dependensi:** FE-204; BE-201
- **Pekerjaan:** `auth/login.blade.php` dengan satu field "Username atau email", `password-input`, dan ingat saya.
- **Acceptance criteria:**
  - AC-AUTH-002 dan AC-AUTH-003 sisi UI: akun nonaktif dan batas percobaan mendapat pesan yang jelas.
  - Pesan gagal tidak mengungkap apakah username atau email terdaftar.
  - AC-AUTH-007 sisi UI: field memakai `autocomplete="username"`, tanpa validasi format email, tanpa kapital otomatis di mobile.
- **Uji:** Enter untuk kirim, password manager, 360px.

### FE-302 — Pengguna dan hak akses
- **Dependensi:** FE-206; BE-202
- **Pekerjaan:** `users/index.blade.php` dengan tab Pengguna (tabel, modal form dengan username dan email, nonaktifkan, atur ulang password) dan tab Hak Akses (matriks permission per role, dikelompokkan per modul).
- **Acceptance criteria:**
  - AC-AUTH-005 sisi UI: penolakan Super Admin terakhir tampil jelas.
  - AC-AUTH-008 sisi UI: aturan username dijelaskan di bawah field, error tampil di field itu.
  - Permission Super Admin tampil penuh dan terkunci; perubahan belum tersimpan ditandai.
- **Uji:** simpan matriks, muat ulang, login sebagai role terkait.

### FE-303 — Profil dan pengaturan
- **Dependensi:** FE-204, FE-205; BE-202, BE-203
- **Pekerjaan:** `profile/index.blade.php` (data diri, ubah password) dan `settings/index.blade.php` (cadangan default, batas unggah, identitas aplikasi).
- **Acceptance criteria:**
  - AC-UI-003 berlaku pada password lama, baru, dan konfirmasi secara terpisah.
  - AC-AUTH-006 sisi UI: error password lama muncul pada field-nya.
  - Setiap pengaturan menjelaskan dampaknya dalam satu kalimat.
- **Uji:** simpan valid dan tidak valid; nilai baru terbaca di form pengeluaran.
