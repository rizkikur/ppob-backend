# Panduan navigasi FillBill PPOB

Mulai dari [aturan kerja](AGENTS.md), lalu pilih referensi sesuai tugas. Untuk mengonfirmasi perilaku, telusuri route, middleware dan validasi, service, penyimpanan atau integrasi, lalu test terkait.

| Yang ingin dipahami | Referensi | Titik masuk kode |
| --- | --- | --- |
| Produk, akun, OTP, dan PIN | [Peta modul](MODULE_MAP.md), [keamanan](SECURITY_RULES.md) | `routes/api/{auth,security,products,home}.php` |
| Inquiry, pembelian, pembayaran, dan refund | [Alur transaksi](TRANSACTION_FLOW.md) | `routes/api/{inquiry,transactions,webhooks}.php`, `TransactionService`, `ProcessTransactionJob` |
| Wallet, top-up, dan ledger | [Skema data](DATABASE_SCHEMA.md), [konvensi](CODING_CONVENTION.md) | `routes/api/wallet.php`, `WalletService`, `TopupService` |
| API partner dan webhook keluar | [Kontrak API](API_REFERENCE.md), [middleware](MIDDLEWARE_MAP.md) | `routes/partner.php`, domain `Partner`, `TransactionService::createForPartner` |
| Admin, dashboard, dan live updates | [Arsitektur admin](../admin-web-architecture.md), [peta modul](MODULE_MAP.md) | `routes/admin.php`, domain `Admin`, `resources/views/admin/` |
| Supplier, antrean, dan rekonsiliasi | [Profil QA lokal dan staging M-Link](../STAGING.md), [integrasi M-Link](../supplier-mlink-integration.md) | Domain `Ppob`, `MLinkDevSeeder`, `config/queue.php`, `routes/console.php` |
| Pengujian klien dan data dummy | [Sandbox FillBill](../SANDBOX.md) | `SandboxSeeder`, `SandboxDriver`, `config/ppob.php` |
| Kesiapan production dan performa | [Audit awal](PRODUCTION_REVIEW.md) | Temuan, batas verifikasi, dan langkah pengukuran |

[Gambaran produk](PROJECT_OVERVIEW.md) memuat sasaran desain. [Changelog](CHANGELOG.md) dan [task specs](../task-specs/) memberi konteks historis. Untuk detail kontrak, cocokkan [OpenAPI](../openapi.yaml) dengan routes, request, resource, dan feature test. Untuk skema aktual, cek migrasi sesuai driver database.

`bootstrap/app.php` mendaftarkan API. `routes/api.php` memuat route domain dan partner di jalur tanpa prefix versi serta di bawah `/api/v1`. `routes/web.php` memuat web dan admin. Prefix admin mengikuti konfigurasi.
