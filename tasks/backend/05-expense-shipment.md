# Backend 05: Pengeluaran, Penerimaan, Retur Supplier, Refund

Acuan: [Requirements](../../docs/01-requirements.md) aturan 8.2–8.5 · Roadmap P04

| Method | URL | Permission |
|---|---|---|
| GET, POST, PUT | `/expenses`, `/expenses/create`, `/expenses/data` (`sort`, `summary`), `/expenses/{id}` | `expenses.manage` |
| PATCH | `/expenses/{id}/void` | `expenses.manage` |
| GET | `/order-items/{id}/purchase-suggestion` | `expenses.manage` |
| GET | `/shipments`, `/shipments/data` (`pending`, `sort`), `/expense-items/{id}/receipts` | `receipts.record` |
| POST, PATCH | `/goods-receipts`, `/goods-receipts/{id}/void` | `receipts.record` |
| GET, POST, PATCH | `/returns/data`, `/returns`, `/returns/{id}`, `/returns/{id}/attachments`, `/returns/{id}/close`, `/returns/{id}/cancel`, `/projects/{id}/returnable-items` | `returns.manage` + proyek terlihat |
| GET, POST, PATCH | `/refunds/data`, `/refunds`, `/refunds/{id}/realize`, `/refunds/{id}/cancel` | `refunds.manage` + proyek terlihat |

### BE-501 — Pengeluaran dan rincian opsional
- **Dependensi:** BE-402
- **Pekerjaan:** `expenses`, `expense_items`, `PurchaseService`; saran qty = kebutuhan belum terpenuhi + cadangan.
- **Acceptance criteria:**
  - AC-EXPENSE-001: tersimpan sekali dan terhubung proyek.
  - AC-EXPENSE-002 dan AC-EXPENSE-003: selisih menjadi biaya langsung; rincian melebihi nominal 422.
  - AC-EXPENSE-004: kebutuhan 100 menghasilkan saran 105.
  - AC-EXPENSE-006: pembatalan beralasan keluar dari total tetapi tetap tersimpan.
- **Uji:** pembulatan harga satuan, item pesanan dari proyek lain.

### BE-502 — Buku stok dan penerimaan
- **Dependensi:** BE-501
- **Pekerjaan:** `stock_lots`, `stock_allocations`, `stock_movements`, `goods_receipts`; `StockService` sebagai satu-satunya penulis stok; CHECK dan unique; alokasi otomatis; pembalik; perintah `stock:reconcile`.
- **Acceptance criteria:**
  - AC-RECEIPT-001, AC-RECEIPT-002, AC-RECEIPT-003, AC-RECEIPT-004.
  - AC-EXPENSE-005: pengeluaran dengan penerimaan aktif tidak dapat dibatalkan.
  - Harga dan qty terkunci sesuai BR-15; mutasi tidak dapat diubah atau dihapus.
- **Uji:** dua penerimaan serentak atas sisa yang sama; `stock:reconcile` tanpa selisih.

### BE-503 — Retur supplier
- **Dependensi:** BE-502, BE-504
- **Pekerjaan:** `ReturnService`: retur, barang tidak dikirim, penggantian, penutupan dengan selisih.
- **Acceptance criteria:**
  - AC-RETURN-001, AC-RETURN-002, AC-RETURN-003, AC-RETURN-007.
  - Retur dengan refund Diproses tidak dapat ditutup.
- **Uji:** penutupan ganda hanya membuat satu kerugian; identitas BR-30.

### BE-504 — Tabel retur, refund, dan kerugian
- **Dependensi:** BE-502
- **Pekerjaan:** migration `returns`, `refunds`, `loss_records`; siklus refund Diproses → Terealisasi/Dibatalkan; jenis retur, pembatalan, kompensasi.
- **Acceptance criteria:**
  - AC-REFUND-001: refund Diproses tidak masuk kas.
  - Total refund aktif ≤ nilai retur; kompensasi membuat satu kerugian.
- **Uji:** realisasi tanpa tanggal, refund bertahap, dua realisasi serentak.
