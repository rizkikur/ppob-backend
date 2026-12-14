# Roadmap Web Admin V2 (Stitch UI/UX)

Branch: `feature/phase-12-admin-web-v2`
Base URL: `/office/v2/...` (Route names: `admin.v2.*`)
Views Root: `resources/views/admin/v2/`

## Prinsip Arsitektur
1. **Zero Regression V1:** Controller lama (`admin.*`) tetap utuh dan berjalan normal.
2. **Reuse Controllers:** Route `/office/v2/...` menggunakan controller yang sama via deteksi `request()->routeIs('admin.v2.*')`, dengan data tambahan V2 disuntikkan melalui **View Composer** (`DashboardV2Composer`, dll.).
3. **100% Stitch Fidelity + Light/Dark Toggle:** Design tokens Stitch di-register di `resources/css/app.css` (`@theme` + CSS variables untuk Light & Dark mode), tanpa Tailwind CDN eksternal.
4. **Wuz-Wuz UX:** Sidebar 1x load dengan `window.Seamless` (swap `<main>` + `AbortController` prefetch) dan tabel filter/search/pagination menggunakan komponen reusable Alpine `ajaxTable` (`fetch()` + `simplePaginate()`).

## Keputusan Alur Finance V2

- **Penyesuaian saldo manual:** untuk penggunaan saat ini oleh satu admin, mutasi diproses langsung setelah konfirmasi password dan pencatatan alasan/audit. Tidak perlu approval checker atau admin kedua agar alur operasional tetap cepat.
- Keputusan ini berlaku untuk penyesuaian saldo manual saja. Persetujuan top-up manual tetap mengikuti alur approval top-up yang tersedia.
- Jika nanti jumlah admin atau kebutuhan kontrol berubah, alur checker dapat ditambahkan sebagai perubahan kebijakan terpisah.

## Checklist Task Bertahap

### Phase 1 — Pondasi V2 & Dashboard (Target Awal)
- [x] **1.1** Update `AdminContentSecurityPolicy` (izinkan `fonts.googleapis.com` & `fonts.gstatic.com` untuk Inter, JetBrains Mono, dan Material Symbols Outlined).
- [x] **1.2** Tambahkan Stitch Design Tokens (Light + Dark mode CSS variables + spacing + typography) ke `resources/css/app.css` dan jalankan `npm run build`.
- [x] **1.3** Tambahkan grup route `/office/v2/...` (`admin.v2.*`) di `routes/admin.php` + halaman placeholder `Coming Soon` (kemudian digantikan modul penuh pada Phase 5 untuk `Promo & Cashback`).
- [x] **1.4** Buat `resources/views/admin/v2/layouts/app.blade.php` persis desain Stitch (10 menu sidebar Stitch, top header dengan global search & notifikasi, tombol Light/Dark toggle, serta `window.Seamless` engine).
- [x] **1.5** Buat `DashboardV2Composer` + `resources/views/admin/v2/dashboard/index.blade.php` (4 KPI real data, Grafik Volume 7 Hari, Layanan Teratas, Tabel Transaksi Terbaru + filter chip).
- [x] **1.6** Verifikasi `npm run build` + PHPUnit tests (`AdminDashboardTest` + test route `/office/v2/dashboard`).

### Phase 2 — Transaksi & Produk V2
- [x] **2.1** `admin/v2/transactions/index.blade.php` + `_table.blade.php` (sesuai Stitch `Transaksi Admin Fill Bill`, pakai `ajaxTable`).
- [x] **2.2** `admin/v2/products/index.blade.php` + `_table.blade.php` (sesuai Stitch `Produk & Harga` + 4 KPI summary via `ProductsV2Composer`).
- [x] **2.3** Verifikasi test Transaksi & Produk V2.

### Phase 3 — Pengguna, Keuangan & Supplier V2
- [x] **3.1** `admin/v2/users/index.blade.php` + `_user_table.blade.php` (sesuai Stitch `Pengguna & Agen`).
- [x] **3.2** `admin/v2/finance/` (`topups`, `ledger`, `reconciliation`) sesuai Stitch Keuangan.
- [x] **3.3** `admin/v2/providers/index.blade.php` sesuai Stitch Supplier.
- [x] **3.4** Verifikasi test Users, Finance, & Providers V2.

### Phase 4 — Monitoring, Audit Log, Pengaturan & Finalisasi
- [x] **4.1** `admin/v2/traffic/index.blade.php` + `_traffic_table.blade.php` sesuai Stitch `API Traffic Monitoring`.
- [x] **4.2** `admin/v2/audit_logs/index.blade.php` + `_audit_table.blade.php` sesuai Stitch `Audit Log Aktivitas Admin Global`.
- [x] **4.3** `admin/v2/profile/index.blade.php` sesuai Stitch `Pengaturan Akun`.
- [x] **4.4** Full test suite (`tests/Feature/Admin`) + update `docs/ai/CHANGELOG.md`.

### Phase 5 — Promo & Cashback V2 + Integrasi API Mobile
- [x] **5.1** Migrasi tabel `promos`, `promo_usages`, dan kolom promo pada `transactions` (`promo_id`, `promo_code`, `discount_cents`, `cashback_cents`).
- [x] **5.2** Domain `App\Domain\Promo` (`Promo`, `PromoUsage`, `PromoService` dengan row lock, diskon saat checkout, cashback ke Wallet saat `SUCCESS`, dan release kuota/budget saat `failAndRefund`).
- [x] **5.3** Integrasi API Mobile (`GET /api/v1/promos`, `POST /api/v1/promos/validate`, dan `promo_code` pada `POST /api/v1/transactions`).
- [x] **5.4** Admin V2 UI (`AdminPromoController`, `AdminPromoManagementService`, `StorePromoRequest`, `UpdatePromoRequest`, `resources/views/admin/v2/promo/*`, Gate `manage-promos` untuk Super Admin & Finance Admin) sesuai Stitch screen `bc5a132e83fe450cbeb60e8e172fd3ee`.
- [x] **5.5** Verifikasi `AdminPromoV2Test`, `PromoTransactionFlowTest`, `AdminV2RoutesTest`, dan `TransactionFlowTest`.

### Phase 6 — Unified Async Export Engine (V1 & V2)
Seluruh download CSV pada menu berdata besar dijalankan **asinkron via Queue Worker** (`chunk(500)` + query terindeks + file sementara 24 jam di `storage/app/exports`, dibersihkan oleh `exports:cleanup`) agar HTTP worker web tetap ringan dan bebas timeout:
- [x] **6.1** Pondasi Engine Terpadu: kolom `export_type` pada `transaction_export_jobs`, `ExportAdminDataJob` (`chunk(500)`), `AdminAsyncExportController`, dan route `admin.exports.*` (V1) + `admin.v2.exports.*` (V2).
- [x] **6.2** Upgrade **Finance → Ledger / Mutasi Wallet** (`V1` & `V2`) dan **Promo & Cashback** (`V2`) ke Async Export.
- [x] **6.3** Tambah Async Export ke **Finance → Topup Approvals** & **Finance → Reconciliation** (`V1` & `V2`).
- [x] **6.4** Tambah Async Export ke **Users**, **Audit Logs**, **Traffic Monitoring**, & **Products / Price History** (`V1` & `V2`).
