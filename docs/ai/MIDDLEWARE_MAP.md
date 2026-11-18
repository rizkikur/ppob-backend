# MIDDLEWARE_MAP.md — Pemetaan Middleware Sistem

Dokumen ini memetakan seluruh middleware, grup eksekusi, serta fungsinya di dalam pipeline HTTP Laravel 13 (`bootstrap/app.php`):

---

## 1. Middleware Global & Pipeline API

```mermaid
flowchart TD
    A[Incoming Request] --> B[TrustProxies]
    B --> C[RecordApiTrafficMiddleware: API Group]
    C --> D[Throttle / Rate Limiting]
    D --> E[Authentication: Sanctum / PartnerAuth]
    E --> F[IdempotencyMiddleware]
    F --> G[Controller Action]
    G --> H[Response Generated]
    H --> I[Dispatch Telemetry Post-Response]
```

### A. Grup Middleware `api`
Didaftarkan di `bootstrap/app.php`:
* **`RecordApiTrafficMiddleware` (Prepend):**
  - **Lokasi:** `app/Domain/Admin/Http/Middleware/RecordApiTrafficMiddleware.php`
  - **Fungsi:** 
    1. Membuat / meneruskan header `X-Request-Id` (UUID).
    2. Menghitung durasi pemrosesan (ms).
    3. Resolusi identitas klien (`mobile_user`, `b2b_partner`, `vendor_callback`, `public_guest`).
    4. Sanitasi header & body (masking PIN, Password, Bearer token).
    5. Menulis log secara non-blocking via `dispatchAfterResponse()`.

---

## 2. Middleware Alias & Route-Level Guard

| Alias Middleware | Class Handler | Lingkup Penggunaan | Fungsi & Tanggung Jawab |
|---|---|---|---|
| `auth:sanctum` | `Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful` | Endpoint API Member | Otentikasi token Bearer pengguna mobile/retail. |
| `throttle:api-auth-login` | RateLimiter `api-auth-login` | `/api/v1/auth/login` | Dual-key throttle: Maks 10 req/menit per IP dan 5x gagal per 5 menit per Nomor HP. |
| `throttle:api-auth-otp` | RateLimiter `api-auth-otp` | `/api/v1/auth/otp/*` | Dual-key throttle: Maks 5 OTP/menit per IP dan 3x OTP per 10 menit per Nomor HP. |
| `idempotent` | `App\Domain\Shared\Middleware\IdempotencyMiddleware` | Endpoint Transaksi | Validasi header `Idempotency-Key` (UUIDv4) untuk mencegah order duplikat. |
| `partner.auth` | `App\Domain\Partner\Http\Middleware\PartnerAuthMiddleware` | `/partner/*` | Validasi API Key, IP Whitelist, dan HMAC-SHA256 signature mitra B2B. |
| `admin.role` | `App\Domain\Admin\Http\Middleware\AdminRoleMiddleware` | Admin Backoffice | Validasi peran admin (Super Admin, Finance Admin, Support Admin). |
| `admin.2fa` | `App\Domain\Admin\Http\Middleware\EnsureTwoFactorAuthenticated` | Admin Backoffice | Memastikan admin telah menyelesaikan challenge 2FA Google Authenticator. |
| `admin.csp` | `App\Domain\Admin\Http\Middleware\AdminContentSecurityPolicy` | Admin Backoffice | Injeksi header Content-Security-Policy (CSP) berbasis crypto-nonce anti-XSS. |
| `password.confirm`| `Illuminate\Auth\Middleware\EnsurePasswordIsConfirmed` | Aksi Sensitif Admin | Mengharuskan admin memasukkan ulang kata sandi sebelum aksi finansial/refund. |

---

## 3. Exception Handler Mapping di `bootstrap/app.php`

Semua exception diubah secara otomatis menjadi format envelope `ApiResponse`:
* **`ValidationException` (HTTP 422):** `ApiResponse::validationError(errors, message)`
* **`AuthenticationException` (HTTP 401):** `ApiResponse::unauthenticated('Autentikasi diperlukan')`
* **`ModelNotFoundException` / `NotFoundHttpException` (HTTP 404):** `ApiResponse::notFound('Resource tidak ditemukan')`
* **`BusinessException` (Custom Code):** Mengembalikan error code terdaftar (misal `INSUFFICIENT_BALANCE`, `PRODUCT_OFFLINE`) dengan status HTTP yang sesuai.

