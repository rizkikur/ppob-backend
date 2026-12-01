# CHANGELOG.md — Riwayat Arsitektur & Perubahan Fitur

Seluruh catatan pembaruan, perbaikan keamanan, dan evolusi arsitektur pada platform FillBill PPOB:

---

## [Unreleased / Versi Terkini] - 2026-11-30

### Dioptimalkan (Performance)
* **SQLite WAL & Local Session/Cache Tuning:**
  - `config/database.php`: Konfigurasi koneksi `sqlite` mengaktifkan default `journal_mode => 'WAL'`, `busy_timeout => 5000`, dan `synchronous => 'NORMAL'` (via `DB_JOURNAL_MODE`, `DB_BUSY_TIMEOUT`, `DB_SYNCHRONOUS`) untuk mencegah lock contention saat request konkuren.
  - `.env` local: Memindahkan `SESSION_DRIVER=file` dan `CACHE_STORE=file` agar tidak menulis ke file SQLite pada setiap request navigasi/AJAX.
* **Dashboard & Metrics Query Optimization (`TransactionMetricService`):**
  - Mengubah fallback `getSummaryMetrics()` dari `whereDate('created_at', ...)` + 5 query terpisah menjadi 1 query agregat `selectRaw` menggunakan `whereBetween('created_at', [startOfDay, endOfDay])` agar memanfaatkan index `created_at`.
* **Admin Dropdown Caching, Reusable Alpine `ajaxTable`, & `simplePaginate`:**
  - `resources/js/app.js`: Mendaftarkan komponen global `Alpine.data('ajaxTable', ...)` dengan `fetch()`, `AbortController`, `destroy()` lifecycle hook, dan re-init tree otomatis (`Alpine.destroyTree` / `Alpine.initTree`).
  - `AdminTransactionController::index()` & `AdminProductController::index()` men-cache daftar master dropdown (`providers`, `partners`, `categories`, `operators`) sebagai primitive array selama 300 detik (kompatibel dengan `serializable_classes => false` di `config/cache.php`) lalu memetakannya ke objek untuk Blade.
  - `AdminProductManagementService::filterProducts()`, `AdminApiTrafficService::getPaginatedLogs()`, `AdminUserManagementService::getUsersWithMetrics()`, dan `AdminFinanceService` (`getTopupRequests`, `getLedgerMutations`) beralih ke `simplePaginate()` untuk menghilangkan query `COUNT(*)` ekstra.
  - `AdminProductController::index()` mendukung response partial AJAX (`admin.products.components._product_table`) dengan debounce search 300ms dan swap tabel tanpa reload halaman penuh di `resources/views/admin/products/index.blade.php`.
* **Seamless Navigation Abort Guard (`admin/layouts/app.blade.php`):**
  - Menambahkan `AbortController` pada engine `window.Seamless` agar *prefetch on hover* yang belum selesai otomatis dibatalkan saat user mengklik menu, mencegah antrean di PHP CLI server single-process.

### Ditambahkan (Added)
* **Nomor Favorit Mobile:** tabel `favorites` dengan unique constraint per pengguna/layanan/provider/nomor, CRUD Sanctum pada `/api/v1/favorites`, dan spesifikasi Swagger/OpenAPI diperbarui.

* **API Traffic Monitoring Engine:**
  - Tabel `api_traffic_logs` dengan indexing composite untuk pemantauan traffic HTTP incoming secara real-time.
  - Middleware `RecordApiTrafficMiddleware` dengan resolusi identitas klien (`mobile_user`, `b2b_partner`, `vendor_callback`, `public_guest`), penghitungan durasi (ms), dan propagasi `X-Request-Id`.
  - Service `ApiTrafficSanitizer` untuk recursive masking data sensitif (PIN, Password, OTP, Token, Bearer) dan proteksi payload >64KB anti-OOM.
  - Penulisan log traffic API dijadwalkan setelah respons. Middleware menyiapkan dan menyaring payload selama request.
  - Admin Backoffice Dashboard di `/office/traffic-monitoring` lengkap dengan 5 kartu KPI, multi-parameter filter bar, dan modal JSON inspector dengan copy to clipboard.
* **Cold Storage Archiving Sebelum Prune Database:**
  - Pembaruan command `php artisan ppob:traffic:prune {--days=30}`.
  - Data log yang melewati batas 30 hari secara otomatis diekspor ke file arsip bulanan berformat JSON Lines (`storage/logs/traffic/traffic-archive-YYYY-MM.log.jsonl`) sebelum baris SQL-nya dihapus.
  - Menjaga database tetap ramping dan kencang selamanya, sekaligus menjamin data historis aman seumur hidup.
* **Outbound Supplier & Webhook Callback Logger:**
  - Tabel `supplier_api_logs` dan Model `SupplierApiLog`.
  - Service `SupplierLoggerService` untuk mencatat percakapan saat server menembak vendor upstream (`OUTBOUND`) dan saat menerima webhook status (`INCOMING_CALLBACK`).
  - Terintegrasi langsung pada `MLinkGatewayDriver` dan `WebhookController`.
* **Raw Engine Telemetry pada Detail Transaksi:**
  - Service `TransactionTelemetryService` yang mengonstruksi 3 stream telemetri: Log Klien (`[IN ]` dan `[OUT]`), Log Supplier (`[OUT]` dan `[IN ]`), dan Log Internal (`[RCV]`, `[RTE]`, `[WLT]`, `[FIN]`).
  - Blade component `_raw_telemetry_terminal.blade.php` di halaman detail transaksi admin (`/office/transactions/{id}`) dengan visual konsol gelap ala terminal engine server pulsa enterprise (*ST24 / OtomaX / IRS*).
* **Dokumentasi AI Terstandarisasi (`docs/ai/`):**
  - Standarisasi 11 dokumen acuan AI di `docs/ai/`: `AGENTS.md`, `PROJECT_OVERVIEW.md`, `ARCHITECTURE.md`, `DATABASE_SCHEMA.md`, `API_REFERENCE.md`, `MIDDLEWARE_MAP.md`, `TRANSACTION_FLOW.md`, `MODULE_MAP.md`, `CODING_CONVENTION.md`, `SECURITY_RULES.md`, `CHANGELOG.md`.

---

## [Fase 10 - Admin Backoffice] - 2026-11-09

### Ditambahkan (Added)

* Admin layout dengan Tailwind dark-mode & navigasi sidebar terstruktur (Dashboard, Transaksi, Produk & SKU, Operator & Prefix, Vendor Gateway, Mitra B2B, Pengguna Mobile, Keuangan & Deposit, Sistem & Keamanan).
* Modul transaksi backoffice: Filter komprehensif, ekspor CSV, status override, manual refund, cetak struk kasir thermal (80mm/58mm), dan salin format teks WhatsApp.
* Modul Keuangan: Persetujuan deposit top-up manual, mutasi double-entry ledger, dan rekonsiliasi provider.
* Modul Keamanan Admin: 2FA TOTP Google Authenticator, konfirmasi password ulang untuk aksi finansial berisiko, dan Content-Security-Policy (CSP) crypto-nonce.

---

## [Fase 1 s/d 9 - Core Engine PPOB & Partner H2H] - 2026-10-28 s/d 2026-11-08

### Ditambahkan (Added)

* Autentikasi Pengguna & OTP WhatsApp via driver Fonnte & WaBiz.
* Dompet Saldo Pengguna, mutasi saldo double-entry append-only, dan integrasi payment gateway Midtrans & Xendit.
* Katalog produk dinamis, operator, kategori SKU, harga modal (HPP), dan margin harga tier.
* Engine transaksi PPOB dengan dukungan Value Object `Money`, validasi `Idempotency-Key`, dan Two-Step PIN Challenge.
* Driver gateway upstream M-Link H2H JSON v1.0 dan integrasi Digiflazz.
* Circuit Breaker Redis per-provider dan Supplier Routing failover otomatis.
* Mitra B2B Open API dengan autentikasi API Key + HMAC-SHA256 signature dan retry webhook dispatcher.

