# CHANGELOG.md — Riwayat Arsitektur & Perubahan Fitur

Seluruh catatan pembaruan, perbaikan keamanan, dan evolusi arsitektur pada platform FillBill PPOB:

## Kontrol Ketersediaan API (2026-12-14)

- Super Admin dapat mematikan API aplikasi secara global, kelompok endpoint aplikasi, API Partner/kelompok endpoint Partner, dan webhook masuk secara terpisah melalui menu V2 Kontrol API.
- Middleware menolak request baru dengan HTTP 503 `API_MAINTENANCE`; transaksi yang sudah diterima, queue/worker, dan callback yang tidak dimatikan tetap berjalan. Perubahan langsung memperbarui cache, memerlukan password admin, dan masuk audit log.
- Migrasi `2026_12_14_140437_create_api_availability_controls_table` menyimpan kontrol yang diubah; kontrol yang belum tersimpan dianggap aktif.

## CRUD Rekening Tujuan Top-Up (2026-12-14)

- Finance V2 menampilkan daftar rekening tujuan dan menyediakan tambah, ubah, hapus, serta aktivasi rekening.
- Satu rekening aktif digunakan untuk instruksi top-up manual yang baru dibuat. Rekening aktif yang dihapus digantikan rekening tersimpan berikutnya, dan rekening aktif terakhir tidak bisa dihapus; snapshot tiket lama tidak berubah.
- Setiap perubahan memerlukan konfirmasi password admin, permission `manage-topup-destination`, dan dicatat ke audit log. Migrasi `2026_12_14_114338_add_is_active_to_manual_topup_destinations_table` menambah status aktif dan mempertahankan satu rekening lama sebagai aktif.

## Allowlist Katalog Produk Partner (2026-12-14)

- Partner baru dan lama memakai `product_catalog_mode=all` secara default, sehingga seluruh produk aktif tetap tersedia.
- Admin dapat mengubah mode ke `selected` dan mengelola SKU yang diizinkan melalui detail Partner V2. Produk aktif yang tidak ada di allowlist tidak tampil di `GET /partner/products` dan transaksi langsung untuk SKU tersebut ditolak sebagai `PRODUCT_NOT_FOUND`.
- Akses per SKU disimpan di `partner_product_accesses` dan perubahan mode/allowlist dicatat pada audit log admin. Harga khusus dan routing supplier per kategori tetap terpisah dari izin katalog.

## Keputusan Finance V2 (2026-12-11)

- Penyesuaian saldo manual diproses langsung oleh satu admin setelah konfirmasi password. Untuk operasional saat ini tidak ada tahap approval checker/admin kedua; alasan dan audit tetap dicatat. Kebijakan ini khusus penyesuaian saldo dan tidak mengubah approval top-up manual.

## Top-up manual dan zona waktu

- API top-up mengirim timestamp UTC dan status batas transfer berdasarkan jam Laravel. Batas transfer dihitung 24 jam sejak pembuatan, dengan batas akhir eksklusif.
- Admin Finance V1/V2 dapat menyetujui tiket lewat batas jika mutasi menunjukkan dana masuk sejak tiket dibuat dan sebelum batas. Untuk tiket dengan tenggat, Finance mengisi waktu mutasi dalam WIB dan referensi unik dari bank setelah mencocokkan rekening tujuan dan nominal. `bank_received_at` merekam waktu dana masuk, sementara `confirmed_at` merekam waktu approval. Referensi mutasi hanya dapat dikaitkan ke satu tiket. Tiket historis pending tanpa `expires_at` tetap mendukung proses sebelumnya.
- Dana yang tiba tepat pada batas atau sesudahnya tercatat di antrean top-up Finance untuk rekonsiliasi. Laravel menyimpan waktu, referensi, nominal, dan audit verifikasi tanpa kredit saldo. Finance menindaklanjuti melalui prosedur rekonsiliasi atau pengembalian dana. Bukti transfer menjadi lampiran penelusuran, sementara dana dikonfirmasi dari mutasi rekening bank.
- Filter dan ringkasan tanggal top-up Finance menggunakan `Asia/Jakarta`. Batas awal hari dan awal hari berikutnya dikonversi menjadi zona penyimpanan yang dipakai Laravel. Migrasi `2026_12_10_000002_add_bank_verification_to_topup_requests_table` menambah waktu dan referensi mutasi. Penyimpanan timestamp mengikuti konfigurasi yang sudah berlaku hingga audit data historis selesai.

---

## [Unreleased / Versi Terkini] - 2026-12-09

### Notifikasi & Pesan Inkremental (2026-12-09)
- **Database & Domain (`App\Domain\Notification`):** Menambahkan migrasi `2026_12_09_000001_create_user_notifications_table`, model `UserNotification` & `UserNotificationRead`, serta `NotificationService` (mengirim notifikasi aman tanpa menggagalkan transaksi utama).
- **Integrasi Event Otomatis:** `TransactionService::markSuccess()` & `failAndRefund()` serta `TopupService::markAsPaid()` & `confirmManual()` otomatis mencatat notifikasi pengguna.
- **API Mobile (`routes/api/notifications.php`):** Menambahkan `GET /api/v1/notifications` (mendukung `after_id` untuk sinkronisasi inkremental, `latest_id`, dan `unread_count`), `POST /api/v1/notifications/{id}/read`, dan `POST /api/v1/notifications/read-all`.
- **Verifikasi:** `NotificationApiTest` (1 passed / 20 assertions) dan migrasi PostgreSQL QA selesai dijalankan.

---

## [Unreleased / Versi Terkini] - 2026-12-02

### Promo & Cashback V2 + Integrasi API Mobile (2026-12-02)
- **Database & Domain (`App\Domain\Promo`):** Menambahkan tabel `promos`, `promo_usages`, dan kolom promo pada `transactions` (`promo_id`, `promo_code`, `discount_cents`, `cashback_cents`). `PromoService` menerapkan row locking (`lockForUpdate()`) saat reservasi kuota/plafon subsidi.
- **Alur Transaksi (`TransactionService`):** Promo tipe `discount` langsung memotong `sell_price_cents` saat checkout; promo tipe `cashback` mengkreditkan saldo ke Wallet via `WalletService::credit()` (`WalletMutation::REF_CASHBACK`) setelah transaksi berstatus `SUCCESS`; kuota dan anggaran otomatis dilepas (`releaseOnFailure()`) saat `failAndRefund()`.
- **API Mobile (`routes/api/promos.php`):** Menambahkan `GET /api/v1/promos`, `POST /api/v1/promos/validate`, dan dukungan `promo_code` pada `POST /api/v1/transactions`.
- **Admin Web V2 (`resources/views/admin/v2/promo/`):** Membangun halaman `index`, `create`, `edit`, `show`, serta export CSV sesuai screen Stitch `bc5a132e83fe450cbeb60e8e172fd3ee` dengan Gate `manage-promos` (semua admin bisa melihat; hanya Super Admin & Finance Admin yang dapat membuat/mengedit/toggle).
- **Verifikasi:** `AdminPromoV2Test`, `PromoTransactionFlowTest`, dan `AdminV2RoutesTest` (18 passed / 165 assertions) serta `TransactionFlowTest` (7 passed / 24 assertions).

## [Unreleased / Versi Terkini] - 2026-11-30

### Supplier V2 — tahap penyelarasan Stitch (2026-12-01)
- Daftar supplier memakai tabel dan ringkasan; metrik tanpa sumber nyata ditandai belum tersedia.
- Normalisasi status circuit dan jumlah katalog diperbaiki; query tab produk/error diterapkan kembali saat membuka detail.
- Endpoint ping V2 tidak lagi memakai simulasi; saldo V2 memerlukan capability live driver dan respons valid, tanpa fallback saldo contoh. Cache saldo berlaku lima menit.
- V1 tetap memakai layanan saldo/ping yang sudah ada. MLink menambahkan pemeriksaan capability live secara aditif.
- Lanjutan: form tambah supplier V2 (dibuat nonaktif), pemeriksaan saldo massal berurutan, paksa circuit OPEN dengan alasan/audit, dan konfigurasi whitelist callback per supplier. Penulisan secret webhook tersedia untuk MLink; nilai tersimpan tidak dikirim balik ke form.
- Whitelist opt-in diperiksa di endpoint callback supplier dan callback PPOB umum; supplier tanpa whitelist mempertahankan perilaku sebelumnya.
- Detail memakai susunan form utama dan panel diagnostik sesuai struktur Stitch, tabel mapping RC dan pemetaan SKU internal; dropdown V2 dan modal Alpine menggantikan kontrol native di halaman detail.
- Regresi route V2, operasi supplier V1, dan validasi webhook: 43 tes/270 assertion lulus sebelum pemolesan tabel terakhir. Verifikasi browser visual dan pengujian koneksi supplier nyata masih belum dilakukan; ping/latensi/success rate yang belum memiliki sumber nyata tetap ditandai tidak tersedia.
- Pengujian tambahan pada AdminV2RoutesTest mencakup create inactive + render detail, enforcement whitelist pada dua jalur callback, saldo unavailable, serta paksa trip dan audit. Hasil akhir file tersebut: 10 tes/117 assertion lulus. Bug default database saat create diperbaiki dengan refresh sebelum pembaruan konfigurasi.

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
* **Admin Web V2 (Stitch UI/UX Foundation & Core Menus — `/office/v2/...`):**
  - Isolasi rute V2 (`admin.v2.*`) di `routes/admin.php` dan folder view `resources/views/admin/v2/` dengan trait `ResolvesAdminView` sehingga 1 controller melayani V1 & V2 tanpa duplikasi logika.
  - Design tokens Stitch (Light Mode default + Dark Mode toggle via CSS variables), typography scale, dan Material Symbols Outlined di `resources/css/app.css`, serta izin font Google di `AdminContentSecurityPolicy`.
  - Layout V2 (`admin/v2/layouts/app.blade.php`) dengan 10 menu sidebar Stitch, `window.Seamless` navigation (swap `<main>` + active sidebar sync), dan komponen reusable Alpine `ajaxTable`.
  - View Composer `DashboardV2Composer` & `ProductsV2Composer` untuk menyuntikkan metrik V2 (volume 7 hari, layanan teratas, transaksi terbaru, KPI katalog) tanpa mengubah flow controller V1.
  - Halaman V2 selesai untuk: Dashboard, Transaksi, Produk & Harga, Pengguna & Agen, Keuangan (Top-Up, Ledger, Rekonsiliasi), Supplier, Monitoring Traffic, Audit Trail, Pengaturan Akun, dan placeholder Promo & Cashback.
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
* **Admin Web V2 (Stitch UI/UX Foundation & Core Menus — `/office/v2/...`):**
  - Isolasi rute V2 (`admin.v2.*`) di `routes/admin.php` dan folder view `resources/views/admin/v2/` dengan trait `ResolvesAdminView` sehingga 1 controller melayani V1 & V2 tanpa duplikasi logika.
  - Design tokens Stitch (Light Mode default + Dark Mode toggle via CSS variables), typography scale, dan Material Symbols Outlined di `resources/css/app.css`, serta izin font Google di `AdminContentSecurityPolicy`.
  - Layout V2 (`admin/v2/layouts/app.blade.php`) dengan 10 menu sidebar Stitch, `window.Seamless` navigation (swap `<main>` + active sidebar sync), dan komponen reusable Alpine `ajaxTable`.
  - View Composer `DashboardV2Composer` & `ProductsV2Composer` untuk menyuntikkan metrik V2 (volume 7 hari, layanan teratas, transaksi terbaru, KPI katalog) tanpa mengubah flow controller V1.
  - Halaman V2 selesai untuk: Dashboard, Transaksi, Produk & Harga, Pengguna & Agen, Keuangan (Top-Up, Ledger, Rekonsiliasi), Supplier, Monitoring Traffic, Audit Trail, Pengaturan Akun, dan placeholder Promo & Cashback.

* Admin layout dengan Tailwind dark-mode & navigasi sidebar terstruktur (Dashboard, Transaksi, Produk & SKU, Operator & Prefix, Vendor Gateway, Mitra B2B, Pengguna Mobile, Keuangan & Deposit, Sistem & Keamanan).
* Modul transaksi backoffice: Filter komprehensif, ekspor CSV, status override, manual refund, cetak struk kasir thermal (80mm/58mm), dan salin format teks WhatsApp.
* Modul Keuangan: Persetujuan deposit top-up manual, mutasi double-entry ledger, dan rekonsiliasi provider.
* Modul Keamanan Admin: 2FA TOTP Google Authenticator, konfirmasi password ulang untuk aksi finansial berisiko, dan Content-Security-Policy (CSP) crypto-nonce.

---

## [Fase 1 s/d 9 - Core Engine PPOB & Partner H2H] - 2026-10-28 s/d 2026-11-08

### Ditambahkan (Added)
* **Admin Web V2 (Stitch UI/UX Foundation & Core Menus — `/office/v2/...`):**
  - Isolasi rute V2 (`admin.v2.*`) di `routes/admin.php` dan folder view `resources/views/admin/v2/` dengan trait `ResolvesAdminView` sehingga 1 controller melayani V1 & V2 tanpa duplikasi logika.
  - Design tokens Stitch (Light Mode default + Dark Mode toggle via CSS variables), typography scale, dan Material Symbols Outlined di `resources/css/app.css`, serta izin font Google di `AdminContentSecurityPolicy`.
  - Layout V2 (`admin/v2/layouts/app.blade.php`) dengan 10 menu sidebar Stitch, `window.Seamless` navigation (swap `<main>` + active sidebar sync), dan komponen reusable Alpine `ajaxTable`.
  - View Composer `DashboardV2Composer` & `ProductsV2Composer` untuk menyuntikkan metrik V2 (volume 7 hari, layanan teratas, transaksi terbaru, KPI katalog) tanpa mengubah flow controller V1.
  - Halaman V2 selesai untuk: Dashboard, Transaksi, Produk & Harga, Pengguna & Agen, Keuangan (Top-Up, Ledger, Rekonsiliasi), Supplier, Monitoring Traffic, Audit Trail, Pengaturan Akun, dan placeholder Promo & Cashback.

* Autentikasi Pengguna & OTP WhatsApp via driver Fonnte & WaBiz.
* Dompet Saldo Pengguna, mutasi saldo double-entry append-only, dan integrasi payment gateway Midtrans & Xendit.
* Katalog produk dinamis, operator, kategori SKU, harga modal (HPP), dan margin harga tier.
* Engine transaksi PPOB dengan dukungan Value Object `Money`, validasi `Idempotency-Key`, dan Two-Step PIN Challenge.
* Driver gateway upstream M-Link H2H JSON v1.0 dan integrasi Digiflazz.
* Circuit Breaker Redis per-provider dan Supplier Routing failover otomatis.
* Mitra B2B Open API dengan autentikasi API Key + HMAC-SHA256 signature dan retry webhook dispatcher.

