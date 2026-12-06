# Backend 06: Stok, Alokasi, Penyelesaian Pesanan

Acuan: [Requirements](../../docs/01-requirements.md) aturan 8.1, 8.3, 8.4 · Roadmap P05

| Method | URL | Permission |
|---|---|---|
| GET | `/inventory`, `/inventory/data` (`scope`, `sort`), `/inventory/movements` (`search`, `type`, `from`, `to`) | `stock.view` |
| POST | `/inventory/transfer`, `/projects/{id}/stock/transfer-all` | `stock.manage` |
| POST | `/inventory/manual`, `/inventory/adjust` | `stock.adjust` |
| POST, DELETE | `/stock-allocations` (`return_id` untuk pengganti retur pelanggan), `/stock-allocations/{id}` | `stock.manage` |
| POST | `/orders/{id}/complete` | `orders.complete` |
| POST | `/orders/{id}/reopen` | `orders.reopen` |
| POST | `/orders/{id}/cancel` | `orders.manage` |

### BE-601 — Stok umum, pindah, penyesuaian
- **Dependensi:** BE-502, BE-504
- **Acceptance criteria:**
  - AC-STOCK-004: pindah menghasilkan lot umum dengan harga dan asal yang sama.
  - AC-STOCK-006: tanpa alasan 422; penyesuaian minus membuat kerugian.
  - AC-STOCK-007: stok manual membuat satu lot dan satu mutasi.
- **Uji:** pindah melebihi tersedia, penyesuaian di bawah reserved, total nilai tetap setelah pindah.

### BE-602 — Alokasi stok ke pesanan
- **Dependensi:** BE-601
- **Pekerjaan:** alokasi dan pelepasan, saran lot terlama, urutan kunci proyek → pesanan → lot.
- **Acceptance criteria:**
  - AC-STOCK-001, AC-STOCK-002, AC-STOCK-003, AC-STOCK-005.
  - AC-ORDER-006: pengurangan qty item melepas kelebihan alokasi.
- **Uji:** dua proses nyata untuk AC-STOCK-003.

### BE-603 — Selesai, batal, buka kembali
- **Dependensi:** BE-403, BE-602
- **Pekerjaan:** `OrderService`: pemakaian stok saat Selesai, `completed_at`, pembalikan, pelepasan saat batal.
- **Acceptance criteria:**
  - AC-ORDER-003, AC-ORDER-004, AC-ORDER-005.
  - Membuka kembali pesanan dengan retur pelanggan aktif ditolak.
- **Uji:** klik Selesai serentak; siklus selesai–buka–selesai; `stock:reconcile`.

### BE-604 — Retur pelanggan dan penggantian
- **Dependensi:** BE-503, BE-603
- **Acceptance criteria:**
  - AC-RETURN-004, AC-RETURN-005, AC-RETURN-006.
  - AC-REFUND-002: realisasi refund hanya mengubah kas.
  - Status pesanan menjadi Retur dan kembali Selesai tanpa mengubah `completed_at`.
- **Uji:** tiga kondisi × dua penyelesaian, item dari beberapa lot, item tidak dilacak. Angka laporan AC-RETURN-004 diuji ulang pada BE-703.
