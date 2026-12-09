# Audit Arsitektur & Codebase Laravel — FillBill (`laravel-project`)

**Tanggal Audit:** 2 Desember 2026  
**Mode Audit:** Read-Only (tanpa modifikasi source code, migrasi, atau database)  
**Cakupan:** `laravel-project/` (API Mobile B2C, Open API Partner B2B/H2H, Webhook Provider & Payment Gateway, Admin Backoffice V1 & V2)

---

## Daftar Isi

1. [Executive Summary](#1-executive-summary)
2. [Architecture Overview](#2-architecture-overview)
3. [Folder Structure Review](#3-folder-structure-review)
4. [Detailed Findings](#4-detailed-findings)
5. [Good Practices](#5-good-practices)
6. [Recommended Architecture](#6-recommended-architecture)
7. [Refactoring Roadmap](#7-refactoring-roadmap)
8. [Final Verdict](#8-final-verdict)

---

## 1. Executive Summary

| Aspek | Keterangan |
|---|---|
| **Versi Laravel** | `laravel/framework` `v13.33.0` (`^13.17` di `composer.json`) |
| **Versi PHP (Target)** | `^8.3` (`composer.json`) |
| **Package Utama** | `laravel/sanctum`, `laravel/tinker`; Dev: `laravel/pint`, `laravel/pail`, `laravel/boost`, `laravel/pao`, `phpunit/phpunit` `^12.5.12` |
| **Pola Arsitektur** | Domain-Oriented Modular Monolith (`app/Domain/*`) dengan pemisahan Layer HTTP, Service, Model, Job, Command, Driver, dan Value Object |
| **Kondisi Kesehatan Project** | **Sehat & Matang di Inti Bisnis (Core Fintech/PPOB)**, namun memiliki beberapa celah otorisasi admin, inkonsistensi antar-versi (Admin V1 vs V2), dan risiko operasional partisi database jangka panjang |
| **Penilaian Keseluruhan** | **Layak Lanjut (Production-Capable setelah perbaikan Phase 1 & Phase 2)** |

### Ringkasan Jumlah Temuan

| Kategori | Jumlah Awal | Status Saat Ini | Ringkasan |
|---|---:|---|---|
| **CRITICAL** | 0 | **0 Open** | Tidak ditemukan celah kritis seperti SQL injection, mass-assignment terbuka pada saldo, atau kebocoran XSS di Blade |
| **HIGH** | 4 | **0 Open (4 Resolved)** | Seluruh temuan `H-01` s/d `H-04` telah diperbaiki dan diverifikasi di codebase |
| **MEDIUM** | 6 | **0 Open (6 Resolved)** | Seluruh temuan `M-01` s/d `M-06` telah diperbaiki dan diverifikasi di codebase |
| **LOW** | 5 | **1 Open (4 Resolved)** | `L-01` s/d `L-04` telah dirapikan; tersisa 1 catatan desain valid (`L-05` CSP `'unsafe-eval'`/`'unsafe-inline'` selama dibutuhkan Alpine.js/style) |
| **GOOD** | 5 | **Maintained** | Struktur domain yang jelas, ledger append-only dengan row locking & `Money` Value Object, proteksi `ProcessTransactionJob`, sanitasi Blade & traffic logging non-blocking, serta test suite komprehensif |

> [!NOTE]
> **Update Verifikasi (2 Desember 2026):** Seluruh temuan **HIGH (`H-01`–`H-04`)**, **MEDIUM (`M-01`–`M-06`)**, serta housekeeping **LOW (`L-01`–`L-03`)** telah diverifikasi selesai di codebase. Eksekusi `php artisan test` menggunakan `PHP 8.3.35` menghasilkan **`457` tests (`456` passed, `1` skipped, `0` failed, `5349` assertions)**.

---

## 2. Architecture Overview

Aplikasi menggunakan pendekatan **Laravel 13 streamlined bootstrap** (`bootstrap/app.php` dan `bootstrap/providers.php`) yang mengarahkan tiga kanal trafik utama ke domain masing-masing:

```mermaid
flowchart LR
    subgraph Clients
        M["Mobile App (B2C)"]
        P["B2B Partner (H2H)"]
        W["Provider / Gateway Webhook"]
        A["Admin Web (V1 & V2)"]
    end

    subgraph Routing & Middleware
        RA["routes/api.php + routes/api/*.php\n(RecordApiTrafficMiddleware)"]
        RP["routes/partner.php\n(PartnerAuthMiddleware + IdempotencyMiddleware)"]
        RW["routes/api/webhooks.php\n(HMAC + Timestamp + IP Check)"]
        RAD["routes/admin.php\n(auth:admin + admin.2fa + admin.csp)"]
    end

    subgraph Application Layer
        C["Domain Controllers\n(+ FormRequest Validation)"]
        S["Domain Services\n(TransactionService, WalletService,\nTopupService, PpobService)"]
        Q["Queue Jobs\n(ProcessTransactionJob,\nDeliverWebhookJob,\nExportTransactionsJob)"]
    end

    subgraph Data & External
        DB[("PostgreSQL / SQLite\n(Partitioned transactions,\nAppend-only wallet_mutations)")]
        EXT["Upstream PPOB & Payment Gateway\n(MLink, Midtrans, Fonnte/WaBiz)"]
    end

    M --> RA --> C
    P --> RP --> C
    W --> RW --> C
    A --> RAD --> C
    C --> S --> DB
    S --> Q --> EXT
    EXT --> W
```

---

## 3. Folder Structure Review

Struktur utama berada di `laravel-project/`:

| Direktori | Peran Saat Ini | Penilaian | Catatan |
|---|---|---|---|
| `app/Domain/` | Seluruh logika bisnis dibagi per domain (`Admin`, `Auth`, `Favorite`, `Inquiry`, `Partner`, `Ppob`, `Product`, `Security`, `Shared`, `Transaction`, `Wallet`) | **Tepat** | Pemisahan per konteks bisnis sangat membantu navigasi dan menjaga batas tanggung jawab. |
| `app/Http/` & `app/Models/` | Hanya berisi `Controller.php` dan `User.php` default | **Tepat** | Folder kosong sisa migrasi struktur (`Http/Controllers/V2` dan `Models/Domain`) sudah dibersihkan. |
| `app/Providers/` | `AppServiceProvider.php` (View Composer, RateLimiter, Gates) & `DomainServiceProvider.php` (Service/Driver bindings, Observer, Commands) | **Tepat** | Import `SupplierRoutingService` dan `EnsureTransactionPartitionsCommand` sudah lengkap dan konsisten. |
| `routes/` | `web.php`, `admin.php`, `api.php`, `partner.php`, `console.php`, serta `routes/api/*.php` | **Tepat** | Grup `api/v1` sudah diisolasi dengan `->name('api.v1.')`, dan `ppob:partitions:ensure` sudah terjadwal di `console.php`. |
| `database/migrations/` | File migrasi terstruktur berurutan, termasuk partisi PostgreSQL, trigger immutability, dan tabel `promos`/`promo_usages` | **Tepat** | `0001_01_01_000000_create_users_table.php` sudah diberi komentar penjelas, dan pembuatan partisi bulanan `transactions` sudah diotomasi via command terjadwal. |
| `resources/views/` | `admin/` (V1), `admin/v2/` (V2 Stitch UI), `components/admin/`, `docs/` | **Valid (Transisi)** | Pemisahan V1 dan V2 jelas menggunakan `ResolvesAdminView`, meski ada duplikasi view selama masa transisi. |
| `tests/` | `Unit/` dan `Feature/` (total 86 file `*Test.php`) | **Sangat Baik** | Cakupan skenario bisnis kritikal (idempotency, race condition, failover, security) sangat lengkap. |

---

## 4. Detailed Findings

### Tabel Temuan Audit

| ID | File | Baris | Kategori | Temuan | Risiko | Rekomendasi |
|---|---|---|---|---|---|---|
| **H-01** | `routes/admin.php`<br>`app/Providers/AppServiceProvider.php`<br>`app/Domain/Admin/Http/Requests/StorePartnerRequest.php`<br>`app/Domain/Admin/Http/Requests/AdjustPartnerBalanceRequest.php` | `151-188`<br>`121-131`<br>`9-12`<br>`9-12` | **HIGH** *(RESOLVED)* | **Pelanggaran Otorisasi (Gate tidak diterapkan):** Gate `manage-partners` dan `rotate-partner-keys` (khusus `super_admin`) sebelumnya belum dipasang pada grup route `/partners` dan FormRequest partner. | Admin dengan role `ops_admin` atau `finance_admin` dapat mengakses manajemen partner dan rotasi API key/secret. | **Sudah diperbaiki:** `routes/admin.php` sudah menerapkan `can:manage-partners` & `can:rotate-partner-keys`, dan `authorize()` di `StorePartnerRequest` / `AdjustPartnerBalanceRequest` sudah mengecek `$this->user('admin')?->can('manage-partners')`. |
| **H-02** | `app/Providers/DomainServiceProvider.php` | `20, 75` | **HIGH** *(RESOLVED)* | **Pelanggaran Standar Laravel / Bug Binding:** `$this->app->singleton(SupplierRoutingService::class)` sebelumnya ditulis tanpa `use App\Domain\Ppob\Services\SupplierRoutingService;`. | PHP me-resolve class fiktif `App\Providers\SupplierRoutingService`. | **Sudah diperbaiki:** Import `use App\Domain\Ppob\Services\SupplierRoutingService;` sudah ditambahkan di baris 20 `DomainServiceProvider.php`. |
| **H-03** | `database/migrations/2026_10_01_000013_create_transactions_table.php`<br>`routes/console.php` | `61-72`<br>`55-57` | **HIGH** *(RESOLVED)* | **Risiko Operasional Database:** Migrasi `transactions` di PostgreSQL awalnya hanya membuat partisi 6 bulan ke depan tanpa scheduler otomatis. | Setelah bulan ke-6 di PostgreSQL, `INSERT` ke `transactions` akan gagal. | **Sudah diperbaiki:** `EnsureTransactionPartitionsCommand` (`ppob:partitions:ensure`) telah didaftarkan di `DomainServiceProvider.php` dan dijadwalkan harian di `routes/console.php` (`03:15`). |
| **H-04** | `app/Domain/Ppob/Http/Controllers/WebhookController.php` | `61-74` | **HIGH** *(RESOLVED)* | **Race Condition Idempotency Webhook:** Pengecekan `ProcessedWebhookEvent` sebelumnya tidak atomik sebelum memproses callback. | Dua callback paralel dengan `event_id` sama berpotensi memicu duplikasi proses atau error unique constraint. | **Sudah diperbaiki:** `ppobCallback()` kini membungkus `ProcessedWebhookEvent::query()->createOrFirst(...)` dan `updateTransactionFromCallback(...)` dalam `DB::transaction()` serta mengecek `! $event->wasRecentlyCreated`. |
| **M-01** | `routes/api.php`<br>`bootstrap/app.php` | `31-43`<br>`23` | **MEDIUM** *(RESOLVED)* | **Bukan Best Practice (Duplikasi Route & Potensi Tabrakan Nama):** Route di `routes/api/v1` sebelumnya belum dibungkus `->name('api.v1.')`. | Registrasi route kedua di `api/v1` dapat menimpa nama route root. | **Sudah diperbaiki:** Grup `Route::prefix('api/v1')` di `routes/api.php` sudah memakai `->name('api.v1.')`. |
| **M-02** | `bootstrap/app.php` | `89-98` | **MEDIUM** *(RESOLVED)* | **Inkonsistensi Exception Handler:** Handler `NotFoundHttpException` sebelumnya hanya mengecek `$request->is('admin*')`. | Halaman 404 pada prefix `office*` mengembalikan JSON alih-alih HTML 404. | **Sudah diperbaiki:** `NotFoundHttpException` kini mengecek `$prefix = config('admin.prefix', 'office'); ($request->is("{$prefix}*") || $request->is('admin*'))`. |
| **M-03** | `app/Domain/Transaction/Services/TransactionService.php` | `135, 186` | **MEDIUM** *(RESOLVED)* | **Bukan Best Practice (Coupling Service ke HTTP Request):** `create()` dan `createForPartner()` sebelumnya memanggil `request()->header('Idempotency-Key')` langsung di Service. | Service sulit dipanggil dari Queue Job, Command, atau Unit Test tanpa HTTP Request. | **Sudah diperbaiki:** `create()` dan `createForPartner()` kini menerima parameter eksplisit `?string $idempotencyKey = null` dengan fallback `Str::uuid()`. |
| **M-04** | `app/Domain/Transaction/Http/Controllers/TransactionController.php`<br>`app/Domain/Ppob/Http/Controllers/WebhookController.php` | `46-50`<br>`45-178` | **MEDIUM** *(RESOLVED)* | **Fat Controller & Duplikasi Logic:** `TransactionController::store()` sebelumnya hardcode alias SKU dan `WebhookController::ppobCallback()` menumpuk seluruh logic dalam satu method besar. | Menurunkan keterbacaan dan menyulitkan pemeliharaan. | **Sudah diperbaiki:** Alias SKU kini dibaca dari `config('ppob.transaction_sku_aliases')`, dan `WebhookController` sudah dipisah ke `validatePpobCallback()` dan `updateTransactionFromCallback()`. |
| **M-05** | `app/Domain/Admin/Http/Controllers/V2/Provider/AdminProviderController.php` | `29-64` | **MEDIUM** *(RESOLVED)* | **Inkonsistensi Struktur Controller V2:** `__construct()` sebelumnya di tengah class dan aksi `store`/`forceOpen`/`updateSecurity` memakai validasi inline & `DB::transaction` di controller. | Duplikasi kode antara V1 dan V2 serta inkonsistensi standar penulisan. | **Sudah diperbaiki:** `__construct()` sudah di atas class, dan `store()`, `forceOpen()`, serta `updateSecurity()` kini memakai FormRequest khusus + `AdminProviderManagementService`. |
| **M-06** | `app/Domain/Partner/Models/Partner.php` | `85-107`<br>`132-135` | **MEDIUM** *(RESOLVED)* | **Silent Fallback Dekripsi & Logika Bisnis di Model:** `getSecretDecrypted()` sebelumnya mengembalikan ciphertext jika dekripsi gagal, dan `getOrCreateUser()` melakukan mutasi DB langsung di Model. | Verifikasi HMAC diam-diam memakai ciphertext bila `APP_KEY` berubah. | **Sudah diperbaiki:** `decryptSecret()` kini melempar `DecryptException` saat dekripsi gagal, dan `getOrCreateUser()` kini mendelegasikan ke `PartnerAccountService`. |
| **L-01** | `app/Domain/Auth/Http/Controllers/AuthController.php` | `66, 103, 141` | **LOW** *(RESOLVED)* | **Inkonsistensi Form Request:** `register()`, `otpVerify()`, dan `updateProfile()` sebelumnya memakai `$request->validate(...)` inline. | Validasi tersebar antara FormRequest dan Controller. | **Sudah diperbaiki:** Ketiga method kini memakai `RegisterRequest`, `OtpVerifyRequest`, dan `UpdateProfileRequest`. (Hanya `updateFcmToken()` yang masih validasi 1 field inline). |
| **L-02** | `app/Providers/DomainServiceProvider.php`<br>`app/Domain/Wallet/Services/TopupService.php` | `66-72`<br>`42-46` | **LOW** *(RESOLVED)* | **Dead Binding:** Sebelumnya terdapat binding `'gateway.xendit'` yang belum terpakai di `TopupService`. | Membingungkan pengembang terkait status integrasi Xendit. | **Sudah diperbaiki:** Binding `'gateway.xendit'` sudah dihapus dari `DomainServiceProvider.php`. |
| **L-03** | `database/migrations/0001_01_01_000000_create_users_table.php` | `9-12` | **LOW** *(RESOLVED)* | **Kebersihan Struktur (Housekeeping):** Sebelumnya ada folder kosong sisa refactor dan migrasi awal tanpa keterangan. | Mengurangi kejelasan navigasi kode bagi developer baru. | **Sudah diperbaiki:** Folder kosong `app/Http/Controllers/V2/` dan `app/Models/Domain/` sudah dihapus, dan file migrasi awal sudah diberi komentar penjelas. |
| **L-04** | `app/Domain/Admin/Http/Controllers/Transaction/AdminTransactionController.php`<br>`resources/views/admin/v2/transactions/index.blade.php`<br>`routes/admin.php` | `54`<br>`48-150, 330-410`<br>`261-264` | **LOW** *(RESOLVED)* | **Potensi Improvement Performa:** Jalur export CSV sinkron (`?export=csv`) sebelumnya masih aktif di `index()` dan dipakai oleh tombol Export CSV Admin V2. | Pada dataset transaksi sangat besar, export sinkron berisiko terkena PHP execution timeout atau memblokir worker web. | **Sudah diperbaiki:** Jalur sinkron `?export=csv` dihapus dari `AdminTransactionController::index()`, route async export didaftarkan untuk V2 (`admin.v2.transactions.export.*`), dan tombol Export CSV V2 kini memicu `ExportTransactionsJob` asinkron dengan progress banner. |
| **L-05** | `app/Domain/Admin/Http/Middleware/AdminContentSecurityPolicy.php` | `26-30` | **LOW** *(OPEN - Desain Valid)* | **Pilihan Desain Valid (Improvement Opsional):** Header CSP menyertakan `'unsafe-eval'` pada `script-src` dan `'unsafe-inline'` pada `style-src` (`script-src-attr` sudah diperketat ke `'none'`). | Mengurangi ketatnya proteksi CSP terhadap `eval` / inline style apabila suatu saat terjadi celah DOM XSS. | Pertahankan selama dibutuhkan oleh Alpine.js, atau hilangkan bertahap jika seluruh script/style sudah dibundel penuh tanpa `unsafe-eval`. |

### Cuplikan Kode Temuan Penting

#### 1. Salah Import Singleton di `DomainServiceProvider.php` (H-02)
```php
// app/Providers/DomainServiceProvider.php (Baris 75)
// Tidak ada `use App\Domain\Ppob\Services\SupplierRoutingService;` di atas file!
$this->app->singleton(CircuitBreakerService::class);
$this->app->singleton(SupplierRoutingService::class); // Resolves ke App\Providers\SupplierRoutingService!
$this->app->singleton(PpobService::class);
```

#### 2. Pengecekan Prefix Admin Tidak Konsisten di `bootstrap/app.php` (M-02)
```php
// bootstrap/app.php (Baris 89-97)
$exceptions->render(function (NotFoundHttpException $e, Request $request) {
    if ($request->is('admin*') && ! $request->expectsJson()) { // Tidak mengecek $prefix ('office*')!
        return null;
    }

    return ApiResponse::notFound(
        'Resource tidak ditemukan'
    );
});
```

#### 3. Service Terikat ke `request()` Global di `TransactionService.php` (M-03)
```php
// app/Domain/Transaction/Services/TransactionService.php (Baris 109-111)
return DB::transaction(function () use ($user, $product, $customerNumber, $inquiry, $amount, $sellPrice, $resolvedRoute) {
    $idempotencyKey = request()->header('Idempotency-Key') ?? '';
```

---

## 5. Good Practices

1. **Integritas Ledger & Concurrency Control (`WalletService` & Migrasi `wallet_mutations`):**
   - Seluruh mutasi saldo dipusatkan di `WalletService::credit()` dan `debit()` dengan `DB::transaction()` dan `lockForUpdate()`.
   - Tabel `wallet_mutations` di PostgreSQL dilindungi trigger `prevent_wallet_mutations_modification()` (append-only) dan `CHECK (amount_cents > 0)`.
   - Nominal uang direpresentasikan dalam integer cents melalui `Money` Value Object dan `MoneyCast`, menghindari bug presisi floating-point.
2. **Keandalan Pemrosesan Transaksi Asinkron (`ProcessTransactionJob`):**
   - Menggunakan klaim atomik `claimForProcessing()` agar transaksi tidak dieksekusi ganda oleh worker paralel.
   - Menangkap `\Throwable` setelah pengiriman ke supplier tanpa mengembalikan dana secara membabi-buta ketika status sudah `processing`, melainkan menyerahkannya ke mekanisme rekonsiliasi terjadwal (`ReconcileStaleTransactionsCommand`).
   - Memiliki proteksi *auto-freeze* produk dan notifikasi `OperationalAlertService` ketika harga modal upstream naik melebihi harga jual.
3. **Keamanan Output View & Monitoring Traffic:**
   - Hasil audit seluruh file `.blade.php` di `resources/views/` menunjukkan **nol penggunaan `{!! ... !!}`**, meminimalkan risiko Stored/Reflected XSS di panel admin.
   - `RecordApiTrafficMiddleware` mencatat log request/response secara non-blocking menggunakan `dispatch(...)->afterResponse()` dengan sanitasi payload melalui `ApiTrafficSanitizer`.
   - `AdminContentSecurityPolicy` menerapkan CSP nonce, `X-Frame-Options: DENY`, dan `X-Content-Type-Options: nosniff`.
4. **Rate Limiting Berlapis (`AppServiceProvider`):**
   - Endpoint login dan OTP API dilindungi *Dual-Key Rate Limiter* (kombinasi IP + nomor HP) untuk menahan serangan brute-force terdistribusi.
5. **Kualitas & Kelengkapan Test Suite:**
   - Tersedia **86 file test PHPUnit** (`tests/Unit` dan `tests/Feature`) yang menguji alur kritis: `WalletRaceConditionTest`, `TransactionIdempotencyTest`, `SupplierFailoverRoutingTest`, `ProviderCircuitBreakerTest`, `PinBruteForceTest`, dan `WebhookValidationTest`.

---

## 6. Recommended Architecture

Struktur Modular Domain (`app/Domain/*`) yang sudah digunakan **sangat sesuai** untuk skala dan kompleksitas aplikasi fintech/PPOB ini, sehingga **tidak perlu** dirombak menjadi Repository Pattern atau Microservices. Penyesuaian yang disarankan bersifat penyempurnaan di dalam struktur yang sudah ada:

```text
laravel-project/
├── app/
│   ├── Domain/
│   │   ├── Admin/
│   │   │   ├── Http/
│   │   │   │   ├── Controllers/        # Gunakan 1 controller per resource + ResolvesAdminView
│   │   │   │   │   └── V2/             # Hanya untuk modul yang alur/fiturnya benar-benar berbeda dari V1
│   │   │   │   ├── Middleware/         # Enforce admin.role / Gate di routes/admin.php
│   │   │   │   └── Requests/           # Semua validasi admin wajib lewat FormRequest
│   │   ├── Ppob/
│   │   │   ├── Commands/               # + EnsureTransactionPartitionsCommand (baru)
│   │   │   └── Services/
│   │   │       └── WebhookValidationService.php  # Ekstrak validasi HMAC/IP/Idempotency dari WebhookController
│   │   └── Transaction/
│   │       └── Services/
│   │           └── TransactionService.php        # Terima $idempotencyKey via parameter, bukan request()
│   └── Providers/
│       └── DomainServiceProvider.php   # Perbaiki import SupplierRoutingService
└── routes/
    ├── admin.php                       # Tambahkan middleware can:manage-partners & can:rotate-partner-keys
    ├── api.php                         # Beri Route::name('api.v1.') pada seluruh grup /api/v1
    └── console.php                     # Jadwalkan pembuatan partisi bulanan transactions
```

**Alasan Teknis:** Mempertahankan arsitektur Domain-Oriented yang ada menjaga konsistensi tim dan menghindari overhead abstraksi yang tidak perlu, sambil menutup celah otorisasi, ketergantungan HTTP di Service, serta otomatisasi partisi PostgreSQL.

---

## 7. Refactoring Roadmap

### Phase 1: Critical & High Priority Security/Runtime Fixes
1. **Perbaiki Binding `SupplierRoutingService` (`H-02`)**
   - **File:** `app/Providers/DomainServiceProvider.php`
   - **Perubahan:** Tambahkan `use App\Domain\Ppob\Services\SupplierRoutingService;`.
   - **Manfaat:** Singleton routing service bekerja sesuai rancangan dan tidak lagi mengikat class fiktif.
   - **Risiko & Kesulitan:** Risiko sangat rendah | Kesulitan: Mudah.
2. **Terapkan Gate `manage-partners` dan `rotate-partner-keys` (`H-01`)**
   - **File:** `routes/admin.php`, `app/Domain/Admin/Http/Requests/StorePartnerRequest.php`, `AdjustPartnerBalanceRequest.php`
   - **Perubahan:** Pasang middleware `can:manage-partners` pada grup route `partners`, `can:rotate-partner-keys` pada rotasi key/secret, dan perketat `authorize()` pada FormRequest.
   - **Manfaat:** Mencegah eskalasi hak akses oleh admin non-super-admin.
   - **Risiko & Kesulitan:** Risiko rendah (pastikan role admin di test/production sesuai) | Kesulitan: Mudah.
3. **Otomatisasi Pembuatan Partisi Bulanan `transactions` (`H-03`)**
   - **File:** Command baru di `app/Domain/Transaction/Commands/`, `app/Providers/DomainServiceProvider.php`, `routes/console.php`
   - **Perubahan:** Buat Artisan command untuk mengecek & membuat partisi `transactions_YYYY_MM` untuk 3 bulan ke depan pada PostgreSQL, jalankan bulanan via `Schedule`.
   - **Manfaat:** Mencegah kegagalan total transaksi saat memasuki bulan ke-7 di PostgreSQL.
   - **Risiko & Kesulitan:** Risiko rendah | Kesulitan: Sedang.
4. **Atomic Idempotency pada `WebhookController` (`H-04`)**
   - **File:** `app/Domain/Ppob/Http/Controllers/WebhookController.php`
   - **Perubahan:** Gunakan klaim atomik (`insertOrIgnore` / `DB::transaction`) untuk `ProcessedWebhookEvent` sebelum memproses update transaksi.
   - **Manfaat:** Menghilangkan error 500 atau eksekusi ganda saat callback paralel diterima.
   - **Risiko & Kesulitan:** Risiko rendah | Kesulitan: Mudah.

### Phase 2: High/Medium Priority Architecture & Consistency
1. **Perbaiki Handler `NotFoundHttpException` untuk Prefix Admin (`M-02`)**
   - **File:** `bootstrap/app.php`
   - **Perubahan:** Gunakan `($request->is("{$prefix}*") || $request->is('admin*'))`.
   - **Manfaat:** Halaman 404 pada `/office/*` tampil sebagai HTML yang semestinya.
   - **Risiko & Kesulitan:** Risiko sangat rendah | Kesulitan: Mudah.
2. **Isolasi Route Name `/api/v1` (`M-01`)**
   - **File:** `routes/api.php`
   - **Perubahan:** Terapkan `->name('api.v1.')` pada seluruh grup `Route::prefix('api/v1')`.
   - **Manfaat:** Mencegah tabrakan nama route dengan endpoint root.
   - **Risiko & Kesulitan:** Risiko rendah | Kesulitan: Mudah.
3. **Lepaskan Ketergantungan `request()` dari `TransactionService` (`M-03`)**
   - **File:** `app/Domain/Transaction/Services/TransactionService.php`, `TransactionController.php`, `PartnerController.php`
   - **Perubahan:** Oper `$idempotencyKey` sebagai argumen method `create()` dan `createForPartner()`.
   - **Manfaat:** Service menjadi murni, mudah diuji, dan aman dipanggil dari luar siklus HTTP.
   - **Risiko & Kesulitan:** Risiko rendah | Kesulitan: Mudah.

### Phase 3: Maintainability Improvements
1. **Rapikan Controller V2 & Ekstrak Logic dari Fat Controller (`M-04`, `M-05`)**
   - **File:** `V2/Provider/AdminProviderController.php`, `TransactionController.php`, `WebhookController.php`
   - **Perubahan:** Pindahkan `__construct()` ke atas class, gunakan FormRequest & Service di V2, pindahkan mapping alias SKU dari `TransactionController` ke konfigurasi/service produk, dan ekstrak logika validasi `ppobCallback` ke `WebhookValidationService`.
   - **Manfaat:** Kode lebih bersih, konsisten, dan mudah dirawat jangka panjang.
   - **Risiko & Kesulitan:** Risiko sedang (perlu regresi test V2 & transaksi) | Kesulitan: Sedang.
2. **Perbaiki `Partner::getSecretDecrypted()` & Pindahkan `getOrCreateUser()` (`M-06`)**
   - **File:** `app/Domain/Partner/Models/Partner.php`, `AdminPartnerManagementService.php`
   - **Perubahan:** Jangan kembalikan ciphertext saat dekripsi gagal; pindahkan `getOrCreateUser()` ke Service.
   - **Manfaat:** Kegagalan kunci enkripsi terdeteksi cepat dan Model tetap fokus pada representasi data.
   - **Risiko & Kesulitan:** Risiko sedang | Kesulitan: Sedang.
3. **Standarisasi Form Request di `AuthController` & Housekeeping (`L-01`, `L-02`, `L-03`)**
   - **File:** `AuthController.php`, `TopupService.php`, direktori kosong di `app/Http/Controllers/V2` & `app/Models/Domain`
   - **Perubahan:** Gunakan `RegisterRequest` dan `OtpVerifyRequest` yang sudah ada, rapikan binding `gateway.xendit`, dan hapus direktori kosong.
   - **Manfaat:** Konsistensi codebase meningkat.
   - **Risiko & Kesulitan:** Risiko sangat rendah | Kesulitan: Mudah.

### Phase 4: Optional Optimization
1. **Pensiunkan Export CSV Sinkron (`L-04`)** — Arahkan seluruh export CSV transaksi ke `AdminTransactionExportController` (queue) untuk mencegah timeout pada data besar.
2. **Perketat CSP Admin (`L-05`)** — Hilangkan `'unsafe-eval'` dan `'unsafe-inline'` jika seluruh aset JS/CSS admin telah dibundel penuh via Vite dengan nonce.

---

## 8. Final Verdict

1. **Apakah project sudah mengikuti standar Laravel?**  
   **Ya, sebagian besar sudah mengikuti standar Laravel 13 dengan sangat baik** — terutama pada pemakaian `bootstrap/app.php`, Form Request, API Resource, Queue Job, Schedule, dan Eloquent casting. Penyimpangan hanya bersifat lokal (seperti penempatan `__construct()`, penggunaan `request()` di Service, dan FormRequest yang belum dipakai merata di `AuthController`).
2. **Apakah arsitekturnya sehat?**  
   **Sehat dan tepat guna.** Pemisahan domain (`app/Domain/*`), pengamanan mutasi saldo via `WalletService` + row lock + append-only ledger, serta penanganan kegagalan provider di `ProcessTransactionJob` menunjukkan desain arsitektur fintech yang matang.
3. **Apakah layak dilanjutkan untuk pengembangan fitur?**  
   **Layak dilanjutkan**, dengan syarat perbaikan pada **Phase 1** segera dikerjakan sebelum/bersamaan dengan pengembangan fitur baru agar celah otorisasi admin dan risiko partisi PostgreSQL tertutup.
4. **5 Hal Terpenting yang Harus Segera Diperbaiki:**
   1. Terapkan Gate `manage-partners` dan `rotate-partner-keys` pada route/controller manajemen Partner (`H-01`).
   2. Perbaiki import `SupplierRoutingService` di `DomainServiceProvider.php` (`H-02`).
   3. Buat command & schedule otomatis untuk partisi bulanan tabel `transactions` di PostgreSQL (`H-03`).
   4. Buat pengecekan `ProcessedWebhookEvent` di `WebhookController` menjadi atomik (`H-04`).
   5. Samakan pengecekan prefix admin pada `NotFoundHttpException` di `bootstrap/app.php` serta lepaskan `request()` dari `TransactionService` (`M-02`, `M-03`).
