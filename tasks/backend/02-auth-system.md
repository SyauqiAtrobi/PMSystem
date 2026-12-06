# Backend 02: Autentikasi, Pengguna, Pengaturan

Acuan: [Requirements](../../docs/01-requirements.md) bagian 5 · [Database](../../docs/02-architecture-database.md) bagian 15 · Roadmap P02-2, P02-3

| Method | URL | Permission |
|---|---|---|
| GET, POST | `/login` | tamu |
| POST | `/logout` | login |
| GET, PUT | `/profile`, `/profile/password` | login |
| GET | `/users` | `users.manage` atau `roles.manage` (tab mengikuti izin) |
| GET, POST, PUT | `/users/data`, `/users`, `/users/{id}` | `users.manage`; akun dan peran Super Admin hanya oleh Super Admin |
| PATCH | `/users/{id}/status`, `/users/{id}/password` | `users.manage`; akun Super Admin hanya oleh Super Admin |
| PUT | `/roles/{id}/permissions` | `roles.manage` |
| GET, PUT | `/settings` | `settings.manage` |

### BE-201 — Login dan akun aktif
- **Dependensi:** BE-102
- **Pekerjaan:** migration `roles`, `role_permissions`, kolom tambahan `users` termasuk `username` unik; login dengan satu field `login` (memuat `@` = email, selain itu username), logout, regenerasi sesi, rate limit, middleware `EnsureUserIsActive`; seeder role dan Super Admin awal dengan password dari `.env`.
- **Acceptance criteria:**
  - AC-AUTH-002: akun nonaktif ditolak, dan sesi yang berjalan berakhir pada permintaan berikutnya.
  - AC-AUTH-003: 5 kegagalan per menit dibatasi.
  - AC-AUTH-007: username dan email sama-sama berhasil; batas percobaan dihitung per akun dan IP, bukan per teks yang diketik.
- **Uji:** Feature test login, logout, rate limit, nonaktif di tengah sesi.

### BE-202 — Permission, pengguna, profil
- **Dependensi:** BE-201
- **Pekerjaan:** Enum permission sesuai matriks, Gate, akses penuh Super Admin, CRUD pengguna, ubah izin role, ubah password.
- **Acceptance criteria:**
  - AC-GEN-001: setiap endpoint tanpa izin memberi 403 tanpa data.
  - AC-AUTH-005: Super Admin aktif terakhir tidak bisa dinonaktifkan/diturunkan, termasuk lewat dua permintaan serentak.
  - AC-AUTH-008: username ganda atau berformat salah menghasilkan 422.
  - AC-AUTH-006: password lama salah menghasilkan 422.
- **Uji:** data provider matriks role × permission.

### BE-203 — Pengaturan aplikasi
- **Dependensi:** BE-202
- **Pekerjaan:** tabel `settings`; kunci terdaftar: cadangan default (5), batas unggah (5 MB), identitas aplikasi.
- **Acceptance criteria:** kunci tidak dikenal ditolak; nilai kosong kembali ke default; perubahan langsung berlaku.
- **Uji:** batas nilai dan tipe data.
