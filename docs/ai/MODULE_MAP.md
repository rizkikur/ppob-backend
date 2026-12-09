# MODULE_MAP.md — Peta Modul Domain & Lokasi Source Code

Dokumen ini memetakan seluruh modul domain, lokasi file model, service, controller, dan view di dalam codebase:

---

## 1. Modul Domain (`app/Domain/`)

### A. Domain `Admin` (`app/Domain/Admin/`)
* **Model:**
  - `Models/Admin.php`: Akun administrator backoffice.
  - `Models/AdminAuditLog.php`: Log audit tindakan admin (immutable).
  - `Models/ApiTrafficLog.php`: Log pemantauan traffic API & latensi.
* **Service:**
  - `Services/AdminApiTrafficService.php`: Agregasi metrik KPI traffic & hourly distribution.
  - `Services/ApiTrafficSanitizer.php`: Masking data sensitif & truncating payload >64KB.
* **Controller:**
  - `Http/Controllers/Traffic/AdminApiTrafficController.php`: Controller pemantauan traffic.
  - `Http/Controllers/AuditLog/AdminAuditLogController.php`: Controller audit trail log.
  - `Http/Controllers/Auth/`: Login admin & 2FA TOTP verification.
  - `Http/Controllers/Dashboard/`: Dashboard metrik transaksi & provider.
  - `Http/Controllers/Transaction/`: Manajemen transaksi, requery, refund, struk.
  - `Http/Controllers/Finance/`: Approval deposit top-up, double-entry ledger, mutasi.
* **Commands:**
  - `Commands/PruneApiTrafficLogsCommand.php`: Pembersihan retensi 30 hari & cold storage archive.

### B. Domain `Auth` (`app/Domain/Auth/`)
* **Model:**
  - `Models/User.php`: Pengguna aplikasi mobile (member / agen).
  - `Models/UserTier.php`: Level tier pengguna (Regular, Silver, Gold).
* **Service:**
  - `Services/AuthService.php`: Logika pendaftaran & login token Sanctum.
  - `Services/OtpService.php`: Pembuatan & verifikasi kode OTP WhatsApp.
* **Drivers OTP:**
  - `Drivers/FonnteOtpDriver.php`: Integrasi WhatsApp API via Fonnte.
  - `Drivers/WaBizOtpDriver.php`: Integrasi WhatsApp Business Cloud API.

### C. Domain `Ppob` (`app/Domain/Ppob/`)
* **Model:**
  - `Models/SupplierApiLog.php`: Log percakapan outbound & callback vendor.
  - `Models/ProcessedWebhookEvent.php`: Idempotency event webhook supplier.
* **Service:**
  - `Services/PpobService.php`: Fasade eksekusi transaksi PPOB.
  - `Services/CircuitBreakerService.php`: Circuit breaker supplier dengan Laravel Cache.
  - `Services/SupplierLoggerService.php`: Helper pencatat outbound & callback supplier.
* **Drivers Gateway:**
  - `Drivers/MLinkGatewayDriver.php`: Integrasi vendor M-Link Gateway H2H JSON v1.0.

### D. Domain `Product` (`app/Domain/Product/`)
* **Model:**
  - `Models/Category.php`: Kategori produk (Pulsa, PLN, E-Money, Game, dll.).
  - `Models/Operator.php`: Biller / Operator (Telkomsel, Indosat, PLN, Dana, Ovo).
  - `Models/Product.php`: SKU produk, harga modal, harga jual tier.
  - `Models/Provider.php`: Vendor penyuplai produk (M-Link, Digiflazz).
  - `Models/ProductSupplierRoute.php`: Prioritas routing supplier per produk.

### E. Domain `Transaction` (`app/Domain/Transaction/`)
* **Model:**
  - `Models/Transaction.php`: Transaksi pembelian/pembayaran PPOB.
* **Service:**
  - `Services/TransactionService.php`: State machine transaksi, success, fail, refund.
  - `Services/TransactionTelemetryService.php`: Formatter console raw telemetri engine.
  - `Services/TransactionEventStreamer.php`: Server-Sent Events (SSE) live updates.

### F. Domain `Wallet` (`app/Domain/Wallet/`)
* **Model:**
  - `Models/Wallet.php`: Dompet saldo pengguna.
  - `Models/WalletMutation.php`: Catatan mutasi saldo (debet/kredit).
  - `Models/TopupRequest.php`: Pengajuan top-up saldo via payment gateway / admin.
* **Drivers Gateway Topup:**
  - `Drivers/MidtransGatewayDriver.php`
  - `Drivers/XenditGatewayDriver.php`
  - `Drivers/FakeGatewayDriver.php` (Mocking testing)

---

## 2. Peta View Admin Backoffice (`resources/views/admin/`)
* `layouts/app.blade.php`: Layout induk admin, sidebar navigasi, topbar, Alpine.js store.
* `traffic/index.blade.php`: Halaman API Traffic Monitoring (KPI, filter, modal detail).
* `transactions/index.blade.php`: Tabel daftar transaksi pengguna (filter, export CSV).
* `transactions/show.blade.php`: Halaman detail transaksi lengkap.
* `transactions/components/_raw_telemetry_terminal.blade.php`: Card console telemetri engine (Log Klien, Supplier, Internal).
* `audit_logs/`: Log aktivitas intervensi admin.
* `finance/`: Persetujuan topup saldo & mutasi double-entry ledger.

