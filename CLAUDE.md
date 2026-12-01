# PPOB Backend — Context untuk AI Agent

## Ringkasan Project
Backend PPOB (pulsa, token listrik, tagihan, dst) + wallet, dibangun Laravel 11 + PostgreSQL + Redis + Horizon. Target skala: 1 juta transaksi/tahun, peak 50–100 RPS. Konsumen: mobile app + partner Open API (JSON) + partner H2H (OTOMAX, IRS nanti).

## Dokumen Acuan (baca sebelum mengerjakan task apapun)
@docs/openapi.yaml
@docs/ERD.md
@docs/security-design.md
@docs/backend-skeleton-structure.md
@docs/dev-roadmap.md
@docs/architecture-decisions.md

Kalau ada perbedaan antara dokumen di atas dan kode yang sudah ada, dokumen yang benar — perbarui dokumen dulu baru ubah kode, jangan diam-diam menyimpang.

## Arsitektur
Modular monolith, domain-oriented di `app/Domain/{DomainName}/`. Setiap domain punya `Models/`, `Services/`, `Http/Controllers`, `Http/Requests`, `Http/Resources`. Detail lengkap di `docs/backend-skeleton-structure.md`. Jangan taruh Model/Controller baru di `app/Models` atau `app/Http/Controllers` default Laravel — semua masuk ke domain masing-masing di bawah `app/Domain/`.

## Aturan Keras (tidak boleh dilanggar, apapun alasannya)

1. **Uang selalu `Money` value object** (`app/Domain/Shared/ValueObjects/Money.php`), tidak pernah float/decimal mengambang. Kolom database untuk uang selalu `bigint` cents, di-cast pakai `MoneyCast`.
2. **Semua perubahan saldo wajib lewat `WalletService`** — tidak ada controller/job lain yang boleh `Wallet::update()` langsung. Method di `WalletService` wajib pakai `SELECT ... FOR UPDATE` (row lock) + insert ke `wallet_mutations` dalam satu DB transaction.
3. **`wallet_mutations` append-only** — jangan pernah generate migration atau kode yang UPDATE/DELETE baris di tabel ini. Sudah ada trigger di level database yang menolak ini, tapi jangan coba mengakalinya.
4. **Endpoint yang ubah saldo/stok wajib validasi `Idempotency-Key`** — cek unique constraint `(user_id, idempotency_key)`, kalau duplikat kembalikan hasil transaksi pertama (response `409`), jangan diproses ulang.
5. **PIN tidak pernah dikirim ke endpoint transaksi.** Alurnya: `POST /security/pin/challenge` → `POST /security/pin/verify` (baru di sini PIN dicek) → terbitkan `pin_verification_token` sekali pakai → endpoint transaksi terima token ini, bukan PIN. Detail di `docs/security-design.md` bagian 2.
6. **Produk prabayar (`product_type=prepaid`): harga selalu dari katalog server-side.** `amount` dari klien diabaikan untuk produk ini. Produk pascabayar (`product_type=postpaid`): wajib inquiry dulu, `amount` divalidasi sama dengan hasil inquiry.
7. **Webhook (`/ppob/callback`, `/wallet/callback`) endpoint terpisah dari API publik**, validasi berurutan: mTLS → `X-Signature` (HMAC-SHA256) → `X-Timestamp` (tolak jika selisih >300 detik) → cek `event_id` di `processed_webhook_events` (tolak duplikat dengan `409`, jangan diproses ulang).
8. **Response envelope selalu lewat `ApiResponse`/`ApiController`** (`app/Domain/Shared/Http/`) — jangan return `response()->json()` mentah di controller manapun.
9. **`error_code` di response error harus dari daftar yang sudah distandarkan** di `docs/security-design.md` bagian 11 — jangan bikin string error baru sembarangan.
10. **Tabel `transactions` di-partition per bulan** — migration untuk tabel ini pakai raw SQL (`DB::statement`), bukan Schema Builder biasa. Lihat contoh di `docs/ERD.md`. Untuk ALTER TABLE transactions, selalu pakai `DB::statement`.

## Keputusan Arsitektur (ADR) — Ringkasan Wajib Dibaca

Detail lengkap ada di `docs/architecture-decisions.md`. Ringkasan di bawah adalah yang harus selalu diingat saat coding:

### ADR-002: Multi-Supplier via Named Queue
- Setiap `Provider` di DB punya `queue_name` — job dikirim ke queue supplier yang sesuai, bukan ke `default`.
- Konfigurasi worker per supplier ada di `config/horizon.php`.
- Field di `providers`: `queue_name`, `max_workers`, `rate_limit_per_minute`, `timeout_seconds`, `priority`, `supports_balance_api`, `balance_alert_threshold_cents`.

### ADR-003: Circuit Breaker Per-Supplier
- State disimpan di Redis: `circuit:{supplier_code}:state` — nilai: `closed` | `open` | `half-open`.
- Saat circuit OPEN, transaksi langsung return error `PROVIDER_UNAVAILABLE` tanpa memanggil supplier.
- Service: `App\Domain\Ppob\Services\CircuitBreakerService`.

### ADR-004: Failover Routing (Opsional Per-Klien)
- Failover hanya boleh terjadi **sebelum** job pertama di-dispatch, di `SupplierRoutingService::resolve()`.
- Dikontrol per klien via tabel `partner_routing_rules` + `product_supplier_routes`.
- Klien tanpa aturan → default: `allow_failover = false`.

### ADR-005: Retry vs Failover (ATURAN KERAS)
- Retry = kirim ulang ke **supplier yang sama**.
- Failover = pindah ke supplier lain **sebelum** request pertama berhasil.
- Sekali job di-dispatch ke supplier X, **tidak boleh pindah** ke supplier lain di tengah jalan.
- Field di `transactions`: `supplier_id`, `original_supplier_id`, `is_failover`.

### ADR-006: Multi-Protocol API
- REST/JSON untuk mobile + partner JSON: `/api/v1/*`.
- H2H OTOMAX: `/h2h/otomax/*` — stub saja untuk sekarang (return 501).
- H2H IRS: `/h2h/irs/*` — stub saja untuk sekarang (return 501).
- Admin panel: `/admin/*` dengan middleware `role:admin`.
- Field di `users`: `role` (user | admin | super_admin).
- Field di `partners`: `protocol` (json | otomax | irs).
- Tabel `partner_product_prices` untuk harga flat per partner (terpisah dari `product_tier_prices`).

### ADR-007: Per-Klien Response Mode
- Field di `partners`: `response_mode` (sync|async), `response_timeout_ms`, `callback_url`, `callback_secret`.
- Mode sync: tunggu sampai `response_timeout_ms`, kalau belum selesai return 202 + status pending.
- Mode async: langsung return 202 + transaction_id, kirim callback setelah selesai.

### ADR-008: Webhook Retry ke Klien (Exponential Backoff)
- Max 5 attempt: langsung → +1m → +5m → +30m → +2j → alert admin.
- Tracking di tabel `webhook_deliveries`.
- Job: `App\Domain\Partner\Jobs\DeliverWebhookJob`.

### ADR-009: Supplier Balance Monitoring
- Tabel `supplier_balances` untuk histori saldo deposit di supplier.
- Command `supplier:check-balance` scheduled setiap 15 menit.
- Circuit breaker otomatis OPEN jika saldo terdeteksi 0.

### ADR-010: Rekonsiliasi Harian
- Command `reconcile:daily {supplier}` — scheduled harian.
- Ketidakcocokan dicatat di `reconciliation_discrepancies`.
- Ringkasan di `reconciliation_reports`.

## Encoding & Format File PHP
- **WAJIB**: semua file PHP harus **UTF-8 without BOM**.
- Pastikan tidak ada karakter `0xEF 0xBB 0xBF` di awal file. BOM menyebabkan `namespace` error.
- Jika membuat file baru, pastikan editor/tool menyimpan tanpa BOM.

## Commands
```bash
./vendor/bin/sail up -d          # jalankan environment (Postgres+Redis+app)
php artisan migrate              # jalankan migration
php artisan test                 # atau: ./vendor/bin/pest
php artisan horizon              # jalankan queue worker (wajib untuk test job async)
./vendor/bin/phpstan analyse     # static analysis
```

## Testing — wajib, bukan opsional
Setiap fitur yang menyentuh saldo/stok WAJIB punya Feature test untuk:
- **Idempotency**: kirim request sama 2x dengan `Idempotency-Key` sama, assert hasil kedua = hasil pertama (bukan transaksi baru)
- **Race condition**: dua request bersamaan ke wallet yang sama tidak boleh membuat saldo minus atau ganda
- **Validasi prepaid/postpaid**: inquiry ditolak untuk SKU prepaid, amount mismatch ditolak untuk SKU postpaid

Jangan tandai task selesai kalau test belum ditulis dan lulus.

## Alur Kerja Git & Task (Wajib Diikuti)
Setiap pengerjaan fase atau fitur baru wajib mengikuti alur kerja berikut:
1. **Feature Branch**: Sebelum mulai koding, buat branch baru dari `main` dengan format `feature/{phase-name}` (contoh: `feature/phase-5-inquiry`).
2. **Implementasi & Testing**: Kerjakan task sesuai task spec, tulis Feature & Unit tests, jalankan `php artisan test` (harus 100% lulus), jalankan `vendor/bin/pint`, dan pastikan 0 file dengan UTF-8 BOM.
3. **Dokumentasi & Changelog**:
   - Catat rincian perubahan di `CHANGELOG.md` pada versi fase terkait.
   - Update status item di `docs/dev-roadmap.md` ke `✅ Selesai`.
4. **Commit Terstruktur**: Gunakan format Conventional Commits (contoh: `feat(inquiry): implement InquiryService and PlnDriver`).
5. **Push & Pull Request (PR)**: Push branch ke GitHub (`git push -u origin feature/{phase-name}`) dan sediakan instruksi/link pembuatan PR untuk di-review dan di-ACC oleh user sebelum dimerge ke `main`.

## Yang TIDAK boleh dilakukan
- Jangan commit langsung ke `main` — selalu lewat branch + PR, terutama untuk perubahan domain bisnis dan migration.
- Jangan akses atau baca file `.env` production dalam sesi manapun.
- Jangan generate kode yang mem-bypass validasi `Idempotency-Key` atau `pin_verification_token` "untuk mempercepat testing".
- Jangan taruh file PHP dengan BOM — selalu simpan sebagai UTF-8 without BOM.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.3. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Follow existing application Enum naming conventions.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
