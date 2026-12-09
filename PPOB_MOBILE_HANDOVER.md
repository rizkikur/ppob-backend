# PPOB MOBILE DEVELOPER HANDOVER DOCUMENTATION
**Project:** PPOB Core Engine & Backend Ecosystem  
**Repository:** `ppob-backend`  
**Date of Audit:** October 20, 2026  
**Auditor:** Antigravity Engineering Agent  
**Target Consumer:** AI Mobile Developer / Flutter Mobile Development Team  
**Scope:** Complete Backend Architecture, Database Schema, Business Flows, API Inventory, Security Protocols, and Mobile Readiness Evaluation.

---

> [!IMPORTANT]
> **RULE OF TRUTH & IMMUTABILITY**
> This document reflects the **actual, audited state** of the codebase, routes, migrations, models, services, and configurations as of October 2026. No source code was modified, and no missing features were assumed to exist. All features are explicitly classified as **IMPLEMENTED**, **PARTIAL / IN PROGRESS**, or **NOT IMPLEMENTED**.

---

## 1. PROJECT OVERVIEW

### 1.1 Project Identity & Objective
The **PPOB Backend Ecosystem** (`ppob-backend`) is a financial-grade, modular monolith backend developed in **Laravel 11/13 + PHP 8.3 + PostgreSQL 16 + Redis + Laravel Horizon**.

The primary purpose of the platform is to provide high-concurrency, resilient, and secure financial switching for digital goods and utility bill payments:
1. **Prepaid Products (B2C & B2B):** Cellular Airtime (Pulsa), Mobile Data Packages, PLN Electricity Tokens, E-Money Top-ups (GoPay, OVO, Dana, ShopeePay, LinkAja), Game Vouchers.
2. **Postpaid Utility Bills (B2C & B2B):** PLN Postpaid Electricity, PDAM Regional Water Utilities, BPJS Kesehatan, Internet/Cable TV, Multi-finance installments.
3. **Closed-Loop Digital Wallet:** Complete ledger-based digital balance system for end-users, agents, and B2B partners.
4. **B2B Host-to-Host (H2H) Gateway:** High-throughput JSON Open API (with future stubs for legacy protocols OTOMAX and IRS).
5. **Backoffice Administration Panel:** Multi-tier administration web console (`/office`) with granular role-based access control, real-time KPI dashboards, supplier circuit breaker controls, and financial reconciliation.

### 1.2 Target User Personas
1. **Retail End-Users (B2C Mobile Consumers):** Individuals purchasing digital goods or paying monthly household utility bills directly from their Android or iOS mobile application.
2. **Agent / Reseller Network (B2B Retail Agents):** Counter agents and retail kiosk owners operating under discounted tiered pricing to resell digital goods to walk-in customers.
3. **H2H Partners (Corporate / B2B Wholesalers):** External systems and fintech platforms connecting directly via API Key + HMAC SHA-256 signatures with custom SLA and dedicated routing rules.
4. **Operations & Finance Administrators:** Backoffice staff managing provider connections, manual refunds, top-up approvals, dispute settlements, and daily accounting reconciliation.

### 1.3 Business & Financial Model
- **Pre-Funded Wallet Model (Deposit-First):** Users and agents must hold sufficient wallet balance before executing transactions. There is zero negative-balance or credit-line allowance.
- **Tiered Margin Engine:** Prices are dynamically computed per user tier (`end_user`, `agent`, `reseller`). Each tier has custom selling margins above the base provider cost (`product_tier_prices`).
- **Closed-Loop Balance Ledger:** Every rupiah movement is recorded in an immutable, append-only double-entry ledger (`wallet_mutations`).
- **Multi-Supplier Dynamic Aggregation:** The backend resolves the optimal upstream supplier based on priority, real-time circuit breaker health, balance threshold, and cost guards.

### 1.4 High-Level System Architecture

```mermaid
graph TD
    subgraph "Clients"
        MobileApp["Mobile App (Flutter: Android/iOS)"]
        B2BPartner["B2B H2H Partner (JSON / OpenAPI)"]
        AdminWeb["Admin Backoffice (/office)"]
    end

    subgraph "Edge / Security Layer"
        Cloudflare["Cloudflare Proxy / DDoS Guard"]
        Nginx["Nginx Reverse Proxy (mTLS for Webhooks)"]
        RateLimiter["Redis Dual-Key Rate Limiter"]
    end

    subgraph "Core Laravel Backend (Modular Monolith)"
        SanctumAuth["Laravel Sanctum Auth Guard"]
        PartnerAuth["Partner Auth (API Key + HMAC SHA256)"]
        AdminAuth["Admin Guard (Session + 2FA TOTP)"]
        
        ApiController["Domain API Controllers (/api/v1)"]
        WalletService["WalletService (SELECT FOR UPDATE)"]
        InquiryService["InquiryService"]
        TransactionService["TransactionService"]
        RoutingService["SupplierRoutingService"]
        CircuitBreaker["CircuitBreakerService (Redis)"]
    end

    subgraph "Asynchronous Queue & Storage"
        Horizon["Laravel Horizon (Named Queues per Supplier)"]
        Postgres[(PostgreSQL 16 Database)]
        Redis[(Redis Cache / Lock / Horizon)]
    end

    subgraph "Upstream Integrations"
        PaymentGateways["Topup Gateways (Midtrans Snap / Xendit)"]
        PPOBProviders["Upstream Suppliers (M-Link, Telkomsel, PLN, PDAM)"]
        WhatsAppOTP["WhatsApp OTP (Fonnte / WABiz)"]
        FCM["Firebase Cloud Messaging (FCM)"]
    end

    MobileApp --> Cloudflare
    B2BPartner --> Cloudflare
    AdminWeb --> Cloudflare

    Cloudflare --> Nginx
    Nginx --> RateLimiter
    RateLimiter --> SanctumAuth & PartnerAuth & AdminAuth

    SanctumAuth --> ApiController
    PartnerAuth --> ApiController
    AdminAuth --> ApiController

    ApiController --> WalletService
    ApiController --> InquiryService
    ApiController --> TransactionService

    TransactionService --> RoutingService
    RoutingService --> CircuitBreaker
    TransactionService --> Horizon
    TransactionService --> WalletService

    WalletService --> Postgres
    Horizon --> PPOBProviders
    ApiController --> PaymentGateways
    ApiController --> WhatsAppOTP
    TransactionService -.-> FCM
```

---

## 2. CURRENT TECH STACK

| Component | Technology / Version | Implementation Details |
|---|---|---|
| **Core Framework** | Laravel Framework `^13.17` (Laravel 11/13 architecture) | Domain-driven modular monolith structure under `app/Domain/`. |
| **Runtime Language** | PHP `^8.3` (Running PHP 8.3.35 CLI/FPM) | Strict typing, Value Objects, readonly properties, union types. |
| **Primary Database** | PostgreSQL 16+ | Range partitioning on `transactions`, JSONB data columns, native triggers for immutability. |
| **In-Memory Store** | Redis | Caching, atomic row locks, distributed rate limiters, Circuit Breaker state machine. |
| **Queue Management** | Laravel Horizon | Named queues partitioned per supplier (`supplier_telkomsel`, `supplier_mlink`, etc.) to prevent cross-supplier blocking. |
| **Mobile Authentication** | Laravel Sanctum | Bearer token authentication via `personal_access_tokens` table. |
| **Security Challenge** | Custom Ephemeral Token Engine | Two-step PIN challenge (`/security/pin/challenge` + `/security/pin/verify`) generating single-use 32-byte hex `X-Pin-Token`. |
| **B2B Authentication** | Custom HMAC-SHA256 Middleware | `X-Api-Key` + `X-Timestamp` (300s window) + `X-Signature` with constant-time hash comparison and IP whitelisting. |
| **Admin Web Guard** | Laravel Session + 2FA TOTP | Guard `admin` with separate `admins` table, CSP Nonce, rate limiting, and granular Gates. |
| **API Architecture** | RESTful JSON API (`/api/v1`) | Enforced uniform JSON response envelope via `ApiResponse` base utility. |
| **Key Packages** | `laravel/sanctum`, `laravel/horizon`, `laravel/pail`, `laravel/tinker`, `fakerphp/faker` | Full composer dependency management. |
| **Top-up Gateways** | Midtrans Snap & Xendit | Implemented drivers: `MidtransGatewayDriver`, `XenditGatewayDriver`, `FakeGatewayDriver`. |
| **PPOB Upstream Drivers**| M-Link H2H JSON, Telkomsel, Indosat, XL, PLN, PDAM | Standard interface `PpobProviderInterface` with automated error mapping. |
| **WhatsApp OTP Driver** | Fonnte & WABiz API | Integrated via `FonnteOtpDriver`, `WaBizOtpDriver`, and `FakeOtpDriver` for unit tests. |
| **Push Notifications** | Firebase Cloud Messaging (FCM) | Device token storage implemented (`users.fcm_token`); push dispatcher pending background integration. |

---

## 3. DATABASE STRUCTURE & ENTITY RELATIONSHIPS

All monetary values in the database are stored as **`bigint` in cents** (satuan sen) to eliminate floating-point precision errors. 
Example: `Rp 10.000` is stored as `1000000` (10,000 * 100).

```mermaid
erDiagram
    user_tiers ||--o{ users : "assigns"
    users ||--|| wallets : "owns"
    users ||--o{ otp_codes : "requests"
    users ||--o{ pin_verification_tokens : "generates"
    users ||--o{ topup_requests : "initiates"
    users ||--o{ inquiries : "checks"
    users ||--o{ transactions : "executes"
    wallets ||--o{ wallet_mutations : "records"
    
    product_categories ||--o{ products : "categorizes"
    operators ||--o{ products : "operates"
    providers ||--o{ products : "supplies"
    providers ||--o{ provider_products : "pricelist"
    providers ||--o{ provider_error_mappings : "maps"
    products ||--o{ product_tier_prices : "prices"
    products ||--o{ product_supplier_routes : "routes"
    providers ||--o{ product_supplier_routes : "serves"
    
    inquiries ||--o{ transactions : "precedes"
    products ||--o{ transactions : "purchased"
    providers ||--o{ transactions : "fulfills"
    users ||--o{ idempotency_keys : "scopes"
```

### 3.1 Tables Relevant to Mobile Development

#### 1. `users`
Master table for application users and retail agents.
- `id` (bigserial, PK)
- `user_tier_id` (bigint, FK → `user_tiers.id`, Default: 1 / `end_user`)
- `name` (varchar 100, NOT NULL)
- `phone` (varchar 20, NOT NULL, UNIQUE, E.164 format, e.g., `+6281234567890`)
- `email` (varchar 150, NULLABLE, UNIQUE)
- `pin_hash` (varchar 255, NULLABLE, bcrypt hash of 6-digit numeric PIN)
- `fcm_token` (varchar 255, NULLABLE, device FCM registration token)
- `role` (varchar 20, NOT NULL, DEFAULT `'user'`)
- `is_active` (boolean, NOT NULL, DEFAULT `true`)
- `is_verified` (boolean, NOT NULL, DEFAULT `false`, set true upon first OTP verification)
- `created_at`, `updated_at` (timestamptz)

#### 2. `user_tiers`
User pricing classifications (`end_user`, `agent`, `reseller`).
- `id` (bigserial, PK)
- `name` (varchar 50, NOT NULL, UNIQUE)
- `label` (varchar 100, NOT NULL)
- `description` (text, NULLABLE)
- `created_at`, `updated_at` (timestamptz)

#### 3. `wallets`
Digital wallet balance container. Strictly 1-to-1 with `users`.
- `id` (bigserial, PK)
- `user_id` (bigint, FK → `users.id`, UNIQUE)
- `balance_cents` (bigint, NOT NULL, DEFAULT 0, CHECK constraint: `balance_cents >= 0`)
- `created_at`, `updated_at` (timestamptz)

#### 4. `wallet_mutations`
**Append-only ledger**. Every balance change writes a row here. Protected by a PostgreSQL DB trigger rejecting any `UPDATE` or `DELETE`.
- `id` (bigserial, PK)
- `wallet_id` (bigint, FK → `wallets.id`)
- `user_id` (bigint, FK → `users.id`)
- `type` (varchar 20, NOT NULL: `'credit'` [inflow] or `'debit'` [outflow])
- `amount_cents` (bigint, NOT NULL, CHECK `> 0`)
- `balance_after_cents` (bigint, NOT NULL, snapshot of balance after mutation)
- `reference_type` (varchar 50, NOT NULL: `'topup'`, `'transaction'`, `'refund'`, `'adjustment'`)
- `reference_id` (bigint, NULLABLE, ID in the reference table)
- `note` (text, NULLABLE)
- `created_at` (timestamptz)

#### 5. `topup_requests`
Balance deposit requests.
- `id` (bigserial, PK)
- `user_id` (bigint, FK → `users.id`)
- `amount_cents` (bigint, NOT NULL, CHECK `> 0`)
- `method` (varchar 30, NOT NULL: `'payment_gateway'`, `'manual_transfer'`)
- `payment_gateway` (varchar 30, NULLABLE: `'midtrans'`, `'xendit'`)
- `gateway_ref` (varchar 100, NULLABLE, Gateway transaction ID)
- `gateway_payload` (jsonb, NULLABLE, raw response payload from payment gateway)
- `status` (varchar 20, NOT NULL: `'pending'`, `'paid'`, `'failed'`, `'expired'`)
- `idempotency_key` (varchar 100, NULLABLE, UNIQUE)
- `paid_at` (timestamptz, NULLABLE)
- `confirmed_by` (bigint, NULLABLE, FK → `admins.id` or `users.id`)
- `confirmed_at` (timestamptz, NULLABLE)
- `created_at`, `updated_at` (timestamptz)

#### 6. `product_categories`
Product grouping categories.
- `id` (bigserial, PK)
- `name` (varchar 100, NOT NULL, e.g., `'Pulsa'`, `'Paket Data'`, `'Token Listrik'`, `'Tagihan Listrik'`, `'PDAM'`)
- `code` (varchar 30, NOT NULL, UNIQUE, e.g., `'pulsa'`, `'paket_data'`, `'token_listrik'`, `'tagihan_listrik'`, `'pdam'`)
- `icon_url` (varchar 255, NULLABLE)
- `sort_order` (smallint, NOT NULL DEFAULT 0)
- `is_active` (boolean, NOT NULL DEFAULT `true`)
- `created_at`, `updated_at` (timestamptz)

#### 7. `operators`
Cellular and utility brand operators (Telkomsel, Indosat, XL, PLN, etc.) with prefix auto-detection rules.
- `id` (bigserial, PK)
- `category_id` (bigint, NULLABLE, FK → `product_categories.id`)
- `name` (varchar 100, NOT NULL, e.g., `'Telkomsel'`)
- `code` (varchar 50, NOT NULL, UNIQUE, e.g., `'telkomsel'`)
- `icon_url` (varchar 255, NULLABLE)
- `prefix_rules` (jsonb, NULLABLE, array of phone prefixes, e.g., `["0811","0812","0813","0821","0822"]`)
- `sort_order` (smallint, DEFAULT 0)
- `is_active` (boolean, DEFAULT `true`)
- `created_at`, `updated_at` (timestamptz)

#### 8. `products`
Master catalog items available for sale.
- `id` (bigserial, PK)
- `provider_id` (bigint, FK → `providers.id`)
- `category_id` (bigint, FK → `product_categories.id`)
- `operator_id` (bigint, NULLABLE, FK → `operators.id`)
- `sku_code` (varchar 50, NOT NULL, UNIQUE, e.g., `'TLS-5000'`, `'PLN-TOKEN'`, `'PLN-POST'`)
- `name` (varchar 150, NOT NULL)
- `description` (text, NULLABLE)
- `product_type` (varchar 10, NOT NULL: `'prepaid'` or `'postpaid'`)
- `base_price_cents` (bigint, NOT NULL, provider acquisition cost in cents)
- `admin_fee_cents` (bigint, NOT NULL DEFAULT 0, fixed system administrative fee)
- `allow_failover` (boolean, DEFAULT `true`)
- `is_active` (boolean, NOT NULL DEFAULT `true`)
- `created_at`, `updated_at` (timestamptz)

#### 9. `product_tier_prices`
Custom selling prices per user tier.
- `id` (bigserial, PK)
- `product_id` (bigint, FK → `products.id`)
- `user_tier_id` (bigint, FK → `user_tiers.id`)
- `sell_price_cents` (bigint, NOT NULL, CHECK `> 0`)
- `created_at`, `updated_at` (timestamptz)
- **Unique Constraint:** `(product_id, user_tier_id)`

#### 10. `providers`
Upstream aggregators and billers (M-Link, Telkomsel, PLN, PDAM).
- `id` (bigserial, PK)
- `name` (varchar 100, NOT NULL)
- `code` (varchar 30, NOT NULL, UNIQUE, e.g., `'mlink'`, `'telkomsel'`, `'pln'`)
- `callback_slug` (varchar 50, NULLABLE, UNIQUE, e.g., `'mlink-webhook'`)
- `driver` (varchar 50, NOT NULL, driver class name, e.g., `'MLinkGatewayDriver'`)
- `config` (jsonb, NULLABLE, encrypted credentials)
- `queue_name` (varchar 50, NOT NULL, e.g., `'supplier_mlink'`)
- `max_workers` (smallint, DEFAULT 10)
- `rate_limit_per_minute` (integer, DEFAULT 60)
- `timeout_seconds` (smallint, DEFAULT 30)
- `priority` (smallint, DEFAULT 1)
- `supports_balance_api` (boolean, DEFAULT `false`)
- `balance_alert_threshold_cents` (bigint, NULLABLE)
- `is_active` (boolean, DEFAULT `true`)
- `created_at`, `updated_at` (timestamptz)

#### 11. `inquiries`
Temporary billing inquiry result for postpaid products (PLN Postpaid, PDAM, etc.).
- `id` (bigserial, PK)
- `user_id` (bigint, FK → `users.id`)
- `product_id` (bigint, FK → `products.id`)
- `customer_number` (varchar 50, NOT NULL, meter number or customer account ID)
- `amount_cents` (bigint, NOT NULL, billing amount returned by upstream provider)
- `admin_fee_cents` (bigint, NOT NULL DEFAULT 0)
- `inquiry_ref` (varchar 100, NULLABLE, provider reference ID)
- `provider_response` (jsonb, NULLABLE, raw provider inquiry response)
- `status` (varchar 20, NOT NULL: `'pending'`, `'success'`, `'failed'`, `'expired'`)
- `expires_at` (timestamptz, NOT NULL, default: creation time + 10 minutes)
- `created_at` (timestamptz)

#### 12. `transactions`
**Partitioned Table** (`PARTITION BY RANGE (created_at)` per month). Primary transaction records.
- `id` (bigserial, composite PK with `created_at`)
- `user_id` (bigint, FK → `users.id`)
- `product_id` (bigint, FK → `products.id`)
- `inquiry_id` (bigint, NULLABLE, FK → `inquiries.id` for postpaid)
- `supplier_id` (bigint, FK → `providers.id`, actual supplier chosen)
- `original_supplier_id` (bigint, NULLABLE, preferred supplier before failover)
- `is_failover` (boolean, NOT NULL DEFAULT `false`)
- `partner_id` (bigint, NULLABLE, NULL for mobile users)
- `customer_number` (varchar 50, NOT NULL, phone number or account ID)
- `amount_cents` (bigint, NOT NULL, nominal transaction amount)
- `sell_price_cents` (bigint, NOT NULL, total amount debited from user wallet)
- `status` (varchar 20, NOT NULL DEFAULT `'pending'`: `'pending'`, `'processing'`, `'success'`, `'failed'`, `'refunded'`)
- `idempotency_key` (varchar 100, NOT NULL)
- `provider_ref` (varchar 100, NULLABLE, provider transaction reference ID or SN)
- `provider_response` (jsonb, NULLABLE, raw final provider response)
- `failure_reason` (varchar 255, NULLABLE)
- `created_at` (timestamptz, NOT NULL, partition key)
- `updated_at` (timestamptz, NOT NULL)

#### 13. `idempotency_keys`
Table enforcing exactly-once request processing.
- `id` (bigserial, PK)
- `user_id` (bigint, FK → `users.id`)
- `key_value` (varchar 100, NOT NULL)
- `endpoint` (varchar 100, NOT NULL)
- `response_code` (smallint, NOT NULL)
- `response_body` (jsonb, NOT NULL)
- `created_at` (timestamptz)
- **Unique Constraint:** `(user_id, key_value)`

#### 14. `pin_verification_tokens`
Ephemeral single-use tokens validating that the user passed the PIN check.
- `id` (bigserial, PK)
- `user_id` (bigint, FK → `users.id`)
- `token` (varchar 64, NOT NULL, UNIQUE, 32-byte hex string)
- `purpose` (varchar 50, NOT NULL: `'transaction'`, `'change_pin'`)
- `used_at` (timestamptz, NULLABLE, marked immediately upon use)
- `expires_at` (timestamptz, NOT NULL, creation time + 5 minutes)
- `created_at` (timestamptz)

#### 15. `otp_codes`
WhatsApp OTP codes for registration, login, and verification.
- `id` (bigserial, PK)
- `phone` (varchar 20, NOT NULL)
- `code` (varchar 10, NOT NULL, 6-digit numeric OTP)
- `type` (varchar 30, NOT NULL: `'register'`, `'login'`, `'reset_pin'`)
- `attempts` (smallint, DEFAULT 0, max 3 attempts)
- `expires_at` (timestamptz, NOT NULL, creation time + 5 minutes)
- `verified_at` (timestamptz, NULLABLE)
- `created_at` (timestamptz)

---

## 4. BUSINESS FLOW PPOB

```mermaid
sequenceDiagram
    autonumber
    actor Mobile as Mobile User (Flutter)
    participant API as PPOB API Gateway
    participant Wallet as WalletService (Postgres Lock)
    participant Horizon as Horizon (Named Queue)
    participant Provider as Upstream Provider (M-Link/PLN)

    Note over Mobile,Provider: PHASE A: PRODUCT INQUIRY & SELECTION
    Mobile->>API: GET /products/operator-prefix?phone=08123456789
    API-->>Mobile: List Prepaid Products + User Tier Price
    
    alt Postpaid Utility Product (PLN/PDAM)
        Mobile->>API: POST /inquiry (sku_code, customer_number)
        API->>Provider: Upstream Bill Inquiry
        Provider-->>API: Bill Amount + Customer Name
        API-->>Mobile: Inquiry Detail (inquiry_id, bill_amount, admin_fee, expires_in_10m)
    end

    Note over Mobile,Provider: PHASE B: TWO-STEP PIN CHALLENGE
    Mobile->>API: POST /security/pin/challenge {purpose: "transaction"}
    API-->>Mobile: {challenge_id}
    Mobile->>API: POST /security/pin/verify {challenge_id, pin: "123456"}
    API-->>Mobile: {pin_verification_token} (TTL 5 mins, single-use)

    Note over Mobile,Provider: PHASE C: TRANSACTION DISPATCH & WALLET DEBIT
    Mobile->>API: POST /transactions [Headers: Idempotency-Key, X-Pin-Token]<br/>Body: {sku_code, customer_number, inquiry_id}
    API->>API: Validate Idempotency & Consume Pin-Token
    API->>Wallet: SELECT FOR UPDATE on Wallet<br/>Debit Balance & Insert Mutation (Ref: transaction)
    API->>Horizon: Dispatch ProcessTransactionJob to provider queue
    API-->>Mobile: HTTP 201 Created (Transaction status: PENDING)

    Note over Mobile,Provider: PHASE D: ASYNC EXECUTION & SETTLEMENT
    Horizon->>Provider: Send Payment / Topup Request
    alt Immediate Success (Synchronous)
        Provider-->>Horizon: Success (SN / Provider Ref)
        Horizon->>API: Mark Transaction SUCCESS
    else Pending (Asynchronous)
        Provider-->>Horizon: Status Accepted / In-Process
        Horizon->>Horizon: Dispatch CheckTransactionStatusJob (2s, 10s, 15s, 30s, 45s)
        Provider-->>API: Webhook Callback (/api/callback/{slug})
        API->>API: Mark Transaction SUCCESS (with SN)
    else Provider Failed / Rejected
        Provider-->>Horizon: Failed (e.g., Number Blocked / Out of Stock)
        Horizon->>Wallet: SELECT FOR UPDATE on Wallet<br/>Credit Balance & Insert Mutation (Ref: refund)
        Horizon->>API: Mark Transaction FAILED (failure_reason set)
    end

    Mobile->>API: GET /transactions/{id} (or Push Notification)
    API-->>Mobile: Final Status (SUCCESS with SN or FAILED with Refund)
```

### 4.1 Detailed Flow Explanations

#### 1. User Registration Flow
1. Mobile calls `POST /auth/register` with `phone` (+62...), `name`, and optional `email`.
2. Backend creates inactive `users` record (`is_verified = false`), triggers `OtpService` to send a 6-digit WhatsApp OTP, and returns HTTP 201.
3. Mobile collects OTP and calls `POST /auth/verify-register` with `phone` and `code`.
4. Backend verifies OTP:
   - Sets `users.is_verified = true`.
   - Creates `wallets` record with `balance_cents = 0`.
   - Issues a Laravel Sanctum Personal Access Token (`Bearer {token}`).
   - Returns `{ token, user }`.

#### 2. Login & Authentication Flow
1. Mobile calls `POST /auth/otp` with `phone` and `purpose = 'login'`.
2. Backend verifies user exists and is active, generates 6-digit OTP, sends via WhatsApp, and sets 5-minute expiry in Redis/DB.
3. Mobile collects OTP and calls `POST /auth/login` (or `POST /auth/otp/verify`) with `phone` and `code`.
4. Backend verifies OTP code, marks `verified_at`, deletes active OTP cache, and issues a fresh Sanctum token.

#### 3. Balance Inquiry Flow
- Mobile calls `GET /wallet` (or `GET /home`).
- Backend queries `wallets` table, returns `balance_cents` and formatted string (e.g., `Rp 150.000,00`).

#### 4. Product Catalog & Operator Auto-Detection
- **Standard Catalog:** `GET /products?category=pulsa` returns all active products with prices dynamically computed for the user's tier.
- **Auto-Detection (Recommended for Mobile UI):**
  - When user types phone number (e.g., `0812...`), mobile calls `GET /products/operator-prefix?phone=08123456789`.
  - Backend runs `PhoneOperatorService`, detects prefix `0812` as Telkomsel, and returns all active Telkomsel prepaid airtime and data products with user-tier pricing.

#### 5. Postpaid Inquiry Flow
1. For postpaid products (`product_type = 'postpaid'`, e.g., PLN Postpaid, PDAM), the user **must** perform an inquiry first.
2. Mobile calls `POST /inquiry` with `sku_code` and `customer_number`.
3. Backend calls upstream provider inquiry API, saves the result in `inquiries` table with `status = 'pending'`, and sets `expires_at = now() + 10 minutes`.
4. Response returns: `inquiry_id`, `amount` (cents), `admin_fee` (cents), `amount_display`, and customer details.

#### 6. Payment Confirmation & Two-Step PIN Security Flow
To prevent plaintext PIN transmission on transaction routes:
1. **Step 1 (Challenge):** Mobile calls `POST /security/pin/challenge` with body `{"purpose": "transaction"}`.
   - Backend checks brute-force lockout (5 failed attempts locks account for 15 minutes).
   - Generates a UUID `challenge_id` cached for 10 minutes.
2. **Step 2 (Verify):** Mobile prompts user for 6-digit PIN and calls `POST /security/pin/verify` with `{"challenge_id": "...", "pin": "123456"}`.
   - Backend verifies PIN using `Hash::check()`.
   - Generates a random 32-byte hex `pin_verification_token` with 5-minute TTL saved in `pin_verification_tokens`.
   - Returns `{ token, expires_at }`.

#### 7. Transaction Execution & Wallet Debit Flow
1. Mobile calls `POST /transactions` with:
   - **Header:** `Idempotency-Key: {uuid-v4}` 
   - **Header:** `X-Pin-Token: {pin_verification_token}`
   - **Body:** `{"sku_code": "TLS-5000", "customer_number": "081234567890", "inquiry_id": null}`
2. **Middleware Pipeline:**
   - `IdempotencyMiddleware` checks if `(user_id, idempotency_key)` exists in `idempotency_keys`. If duplicate, returns original response with `HTTP 409 Conflict`.
   - `PinTokenMiddleware` validates `X-Pin-Token` exists, belongs to user, matches purpose `'transaction'`, is not expired, and has not been used (`used_at IS NULL`). It immediately marks the token as used (`used_at = now()`).
3. **Execution Inside Database Transaction:**
   - `WalletService::debit()` locks the wallet row with `SELECT ... FOR UPDATE`.
   - Checks `balance_cents >= sell_price_cents`. If insufficient, throws `INSUFFICIENT_BALANCE` (HTTP 422).
   - Deducts balance and appends a row to `wallet_mutations` (`type = 'debit'`, `reference_type = 'transaction'`).
   - Resolves provider via `SupplierRoutingService::resolve()`.
   - Creates `transactions` record with `status = 'pending'`.
   - Dispatches `ProcessTransactionJob` to the provider's named queue (`supplier_{code}`).
4. Returns HTTP 201 Created with initial transaction details (`status: "pending"`).

#### 8. Status Lifecycle (SUCCESS, PENDING, FAILED)
- `pending`: Transaction created and wallet debited; queued for upstream processing.
- `processing`: Provider has accepted the request and is fulfilling it asynchronously.
- `success`: Provider confirmed transaction. Provider serial number (SN) or reference ID is saved.
- `failed`: Provider rejected the transaction or timeout exceeded.
- `refunded`: Transaction failed and wallet balance has been returned.

#### 9. Callback / Webhook Flow
1. Provider calls `/api/callback/{slug}` or `/ppob/callback`.
2. Backend verifies HMAC signature (`X-Signature`), timestamp tolerance (`|now - timestamp| <= 300s`), and checks `processed_webhook_events` for duplicate `event_id`.
3. If valid, updates transaction status:
   - On success: updates `status = 'success'`, saves provider reference / SN.
   - On failure: calls `TransactionService::failAndRefund()`.

#### 10. Auto-Refund & Reversal Flow
- Whenever a transaction fails (whether via direct upstream response, failed webhook, or exhausted polling), `TransactionService::failAndRefund()` is triggered.
- Inside a DB transaction with `lockForUpdate()`, it updates `transactions.status = 'failed'` and calls `WalletService::credit()` with `reference_type = 'refund'` and note `"Pengembalian dana transaksi #{id}: {reason}"`.
- An immutable mutation is inserted into `wallet_mutations`, instantly restoring the user's balance.

#### 11. Top-Up / Deposit Flow
1. Mobile calls `GET /wallet/channels` to display available payment options (BCA VA, Mandiri VA, QRIS, GoPay, ShopeePay, Bank Transfer).
2. User selects channel and amount. Mobile calls `POST /wallet/topup` with `Idempotency-Key` header and `{ amount, method, payment_gateway }`.
3. Backend creates `topup_requests` (`status = 'pending'`), calls Midtrans/Xendit API to generate Snap redirect URL or VA number, and returns HTTP 201.
4. User completes payment on the payment gateway or bank app.
5. Payment gateway calls `/wallet/callback`.
6. Backend verifies signature, calls `WalletService::credit()` with `reference_type = 'topup'`, updates `topup_requests.status = 'paid'`, and the user's wallet is credited.

#### 12. Failover, Circuit Breaker & Stale Reconciliation
- **Failover (ADR-004/005):** If the primary provider's Circuit Breaker is OPEN, `SupplierRoutingService` switches to a backup provider **before** dispatching the job. Once dispatched to a supplier queue, it never changes suppliers mid-flight.
- **Circuit Breaker (ADR-003):** 5 consecutive failures trips the supplier's circuit to `OPEN` for 60 seconds (returns fail-fast `PROVIDER_UNAVAILABLE`), followed by `HALF-OPEN` trial.
- **Polling Ladder:** For async providers without webhooks, `CheckTransactionStatusJob` polls at intervals: **2s → 10s → 15s → 30s → 45s**.
- **Stale Reconciliation:** Command `ppob:transactions:reconcile` automatically sweeps transactions stuck in `processing` > 30 minutes, re-querying upstream status.

---

## 5. API INVENTORY

### 5.1 Mobile Client Endpoints (Safe for Flutter Mobile App)

All mobile endpoints require header `Accept: application/json`. Endpoints marked with `Bearer Token` require header `Authorization: Bearer {token}`.

```
Base URLs:
- Production:  https://api.ppob.example.com/api/v1 (or /api)
- Development: http://127.0.0.1:8000/api/v1 (or /api)
```

#### Authentication Domain

##### `POST /auth/otp` (Alias: `POST /auth/otp/request`)
- **Auth:** None (Public)
- **Rate Limit:** `throttle:api-auth-otp` (Max 5 req/min per IP; max 3 req/10min per phone number)
- **Request Body:**
  ```json
  {
    "phone": "+6281234567890",
    "purpose": "login" // or "register"
  }
  ```
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "message": "OTP telah dikirim."
    }
  }
  ```
- **Error 422 / 429:** `OTP_RATE_LIMIT_EXCEEDED`, `VALIDATION_ERROR`, `USER_ALREADY_EXISTS`.

##### `POST /auth/register`
- **Auth:** None (Public)
- **Rate Limit:** `throttle:api-auth-login` (10 req/min per IP; max 5 attempts/5min per phone)
- **Request Body:**
  ```json
  {
    "phone": "+6281234567890",
    "name": "Budi Santoso",
    "email": "budi@example.com" // optional
  }
  ```
- **Response 201 Created:**
  ```json
  {
    "success": true,
    "data": {
      "message": "Akun berhasil dibuat. OTP telah dikirim ke WhatsApp Anda.",
      "user": {
        "id": 12,
        "name": "Budi Santoso",
        "phone": "+6281234567890",
        "email": "budi@example.com",
        "role": "user",
        "is_verified": false,
        "created_at": "2026-10-20T14:00:00Z"
      }
    }
  }
  ```

##### `POST /auth/verify-register`
- **Auth:** None (Public)
- **Request Body:**
  ```json
  {
    "phone": "+6281234567890",
    "code": "123456"
  }
  ```
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "token": "1|sanctum_token_string_here...",
      "token_type": "Bearer",
      "user": {
        "id": 12,
        "name": "Budi Santoso",
        "phone": "+6281234567890",
        "email": "budi@example.com",
        "role": "user",
        "tier": "end_user",
        "is_verified": true,
        "created_at": "2026-10-20T14:00:00Z"
      }
    }
  }
  ```

##### `POST /auth/login` (Alias: `POST /auth/otp/verify`)
- **Auth:** None (Public)
- **Request Body:**
  ```json
  {
    "phone": "+6281234567890",
    "code": "123456"
  }
  ```
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "token": "2|sanctum_token_string_here...",
      "token_type": "Bearer",
      "user": {
        "id": 12,
        "name": "Budi Santoso",
        "phone": "+6281234567890",
        "email": "budi@example.com",
        "role": "user",
        "tier": "end_user",
        "is_verified": true
      }
    }
  }
  ```

##### `GET /auth/me`
- **Auth:** `Bearer Token`
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "id": 12,
      "name": "Budi Santoso",
      "phone": "+6281234567890",
      "email": "budi@example.com",
      "role": "user",
      "tier": "end_user",
      "is_verified": true,
      "created_at": "2026-10-20T14:00:00Z"
    }
  }
  ```

##### `PUT /auth/profile`
- **Auth:** `Bearer Token`
- **Request Body:**
  ```json
  {
    "name": "Budi Santoso Updated",
    "email": "newemail@example.com"
  }
  ```
- **Response 200 OK:** Returns updated `UserResource`.

##### `POST /auth/fcm-token`
- **Auth:** `Bearer Token`
- **Request Body:**
  ```json
  {
    "fcm_token": "fcm_device_token_string_from_firebase..."
  }
  ```
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "fcm_token": "fcm_device_token_string_from_firebase..."
    },
    "message": "Token notifikasi berhasil didaftarkan"
  }
  ```

##### `POST /auth/logout`
- **Auth:** `Bearer Token`
- **Response 204 No Content:** Empty body. Token revoked.

---

#### Security & PIN Domain

##### `POST /security/pin`
- **Auth:** `Bearer Token`
- **Description:** Sets 6-digit PIN for the first time.
- **Request Body:**
  ```json
  {
    "pin": "123456",
    "pin_confirmation": "123456"
  }
  ```
- **Response 200 OK:** `{"success": true, "data": {"message": "PIN berhasil diatur."}}`

##### `POST /security/pin/challenge`
- **Auth:** `Bearer Token`
- **Description:** Requests a temporary challenge before entering PIN.
- **Request Body:**
  ```json
  {
    "purpose": "transaction" // or "change_pin"
  }
  ```
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "challenge_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d"
    }
  }
  ```

##### `POST /security/pin/verify`
- **Auth:** `Bearer Token`
- **Description:** Verifies PIN and returns a single-use token valid for 5 minutes.
- **Request Body:**
  ```json
  {
    "challenge_id": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
    "pin": "123456",
    "purpose": "transaction"
  }
  ```
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "token": "4f9a8c1e2b3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9f",
      "purpose": "transaction",
      "expires_at": "2026-10-20T14:15:00Z"
    }
  }
  ```
- **Error 422 / 429:** `PIN_INVALID` (422), `PIN_LOCKED` (429 - 5 failed attempts locks account for 15 mins).

##### `PUT /security/pin`
- **Auth:** `Bearer Token`
- **Header:** `X-Pin-Token: {pin_verification_token}` (issued with purpose `'change_pin'`)
- **Request Body:**
  ```json
  {
    "new_pin": "654321",
    "new_pin_confirmation": "654321"
  }
  ```
- **Response 200 OK:** `{"success": true, "data": {"message": "PIN berhasil diubah."}}`

---

#### Home Dashboard Domain

##### `GET /home`
- **Auth:** `Bearer Token`
- **Description:** Optimized single-endpoint aggregation for the mobile home screen.
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "user": {
        "id": 12,
        "name": "Budi Santoso",
        "phone": "+6281234567890",
        "email": "budi@example.com",
        "tier": {
          "name": "end_user",
          "label": "End User"
        },
        "is_verified": true
      },
      "wallet": {
        "balance_cents": 25000000,
        "balance_display": "Rp 250.000,00",
        "currency": "IDR"
      },
      "categories": [
        {"id": 1, "name": "Pulsa", "code": "pulsa", "icon_url": "https://..."},
        {"id": 2, "name": "Paket Data", "code": "paket_data", "icon_url": "https://..."},
        {"id": 3, "name": "Token Listrik", "code": "token_listrik", "icon_url": "https://..."}
      ],
      "recent_transactions": [
        {
          "id": 105,
          "sku_code": "TLS-5000",
          "product_name": "Telkomsel 5.000",
          "customer_number": "081234567890",
          "amount_cents": 500000,
          "amount_display": "Rp 5.000,00",
          "sell_price_cents": 585000,
          "sell_price_display": "Rp 5.850,00",
          "status": "success",
          "created_at": "2026-10-20T13:45:00Z"
        }
      ]
    },
    "message": "Data home dashboard berhasil dimuat"
  }
  ```

---

#### Product Catalog Domain

##### `GET /products/categories`
- **Auth:** `Bearer Token`
- **Response 200 OK:** Array of active product categories with icons and sort order.

##### `GET /products/operator-prefix?phone={phoneNumber}`
- **Auth:** `Bearer Token`
- **Description:** Automatically recognizes provider from phone prefix and returns active prepaid products with user-tier pricing.
- **Query Params:** `phone` (string, min 4 digits, e.g., `0812` or `+6281234567890`)
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 1,
        "sku_code": "TLS-5000",
        "name": "Telkomsel 5.000",
        "description": "Masa aktif 7 hari",
        "product_type": "prepaid",
        "sell_price": 585000,
        "sell_price_display": "Rp 5.850,00",
        "provider": "Telkomsel",
        "is_active": true
      }
    ]
  }
  ```
- **Error 422:** `OPERATOR_NOT_FOUND`, `PROVIDER_INACTIVE`.

##### `GET /products`
- **Auth:** `Bearer Token`
- **Query Params:**
  - `category` (optional, string, e.g., `pulsa`, `token_listrik`)
  - `provider` (optional, string, e.g., `telkomsel`, `pln`)
  - `product_type` (optional, string: `prepaid` or `postpaid`)
- **Response 200 OK:** Array of products with user-specific `sell_price`.

---

#### Inquiry Domain (Postpaid Only)

##### `POST /inquiry`
- **Auth:** `Bearer Token`
- **Request Body:**
  ```json
  {
    "sku_code": "PLN-POST",
    "customer_number": "51234567890"
  }
  ```
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "id": 84,
      "product": {
        "id": 15,
        "sku_code": "PLN-POST",
        "name": "PLN Pasca Bayar"
      },
      "customer_number": "51234567890",
      "amount": 14500000,
      "amount_display": "Rp 145.000,00",
      "admin_fee": 250000,
      "admin_fee_display": "Rp 2.500,00",
      "status": "pending",
      "expires_at": "2026-10-20T14:30:00Z",
      "created_at": "2026-10-20T14:20:00Z"
    }
  }
  ```
- **Error 422 / 404:** `PRODUCT_NOT_FOUND`, `PRODUCT_TYPE_MISMATCH` (if attempting inquiry on prepaid SKU), `PROVIDER_UNAVAILABLE`.

---

#### Transaction Domain

##### `GET /transactions`
- **Auth:** `Bearer Token`
- **Query Params:**
  - `status` (optional: `pending`, `processing`, `success`, `failed`)
  - `page` (optional: int, default 1)
- **Response 200 OK (Paginated):**
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 105,
        "product": {
          "id": 1,
          "sku_code": "TLS-5000",
          "name": "Telkomsel 5.000"
        },
        "customer_number": "081234567890",
        "amount": 500000,
        "amount_display": "Rp 5.000,00",
        "sell_price": 585000,
        "sell_price_display": "Rp 5.850,00",
        "status": "success",
        "provider_ref": "SN-20261020-0091283",
        "failure_reason": null,
        "created_at": "2026-10-20T13:45:00Z",
        "updated_at": "2026-10-20T13:45:12Z"
      }
    ],
    "meta": {
      "current_page": 1,
      "per_page": 15,
      "total": 42,
      "last_page": 3
    }
  }
  ```

##### `GET /transactions/{id}`
- **Auth:** `Bearer Token`
- **Response 200 OK:** Single `TransactionResource` object.
- **Error 404:** `TRANSACTION_NOT_FOUND`.

##### `POST /transactions`
- **Auth:** `Bearer Token`
- **Mandatory Headers:**
  - `Idempotency-Key: {unique-uuid-v4}`
  - `X-Pin-Token: {pin_verification_token}`
- **Request Body (Prepaid):**
  ```json
  {
    "sku_code": "TLS-5000",
    "customer_number": "081234567890"
  }
  ```
- **Request Body (Postpaid):**
  ```json
  {
    "sku_code": "PLN-POST",
    "customer_number": "51234567890",
    "inquiry_id": 84,
    "amount": 14500000
  }
  ```
- **Response 201 Created:**
  ```json
  {
    "success": true,
    "data": {
      "id": 106,
      "product": {
        "id": 1,
        "sku_code": "TLS-5000",
        "name": "Telkomsel 5.000"
      },
      "customer_number": "081234567890",
      "amount": 500000,
      "amount_display": "Rp 5.000,00",
      "sell_price": 585000,
      "sell_price_display": "Rp 5.850,00",
      "status": "pending",
      "provider_ref": null,
      "failure_reason": null,
      "created_at": "2026-10-20T14:22:00Z"
    }
  }
  ```
- **Error Responses:**
  - `409 IDEMPOTENCY_CONFLICT`: Request with this key was already processed; returns original response body.
  - `422 IDEMPOTENCY_KEY_REQUIRED`: Missing `Idempotency-Key` header.
  - `422 PIN_TOKEN_INVALID` / `PIN_TOKEN_EXPIRED` / `PIN_TOKEN_USED`: Invalid or consumed PIN token.
  - `422 INSUFFICIENT_BALANCE`: Wallet balance is less than `sell_price`.
  - `422 INQUIRY_REQUIRED` / `INQUIRY_EXPIRED` / `INQUIRY_AMOUNT_MISMATCH`: Postpaid validation failures.

---

#### Wallet & Top-up Domain

##### `GET /wallet`
- **Auth:** `Bearer Token`
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": {
      "id": 12,
      "balance": 25000000,
      "balance_display": "Rp 250.000,00",
      "updated_at": "2026-10-20T14:22:00Z"
    }
  }
  ```

##### `GET /wallet/channels`
- **Auth:** `Bearer Token`
- **Description:** Returns active top-up channels grouped by Virtual Account, QRIS / E-Wallet, and Bank Transfer with fees and limits.
- **Response 200 OK:**
  ```json
  {
    "success": true,
    "data": [
      {
        "group": "Virtual Account",
        "items": [
          {
            "code": "bca_va",
            "name": "BCA Virtual Account",
            "method": "payment_gateway",
            "payment_gateway": "midtrans",
            "min_amount_cents": 1000000,
            "max_amount_cents": 2000000000,
            "fee_cents": 250000,
            "fee_display": "Rp 2.500",
            "fee_type": "flat",
            "is_active": true
          }
        ]
      },
      {
        "group": "QRIS & E-Wallet",
        "items": [
          {
            "code": "qris",
            "name": "QRIS Instant",
            "method": "payment_gateway",
            "payment_gateway": "midtrans",
            "fee_display": "0.7%",
            "fee_type": "percentage",
            "is_active": true
          }
        ]
      }
    ]
  }
  ```

##### `GET /wallet/mutations`
- **Auth:** `Bearer Token`
- **Query Params:** `type` (`credit` or `debit`), `per_page` (default 15), `page` (int)
- **Response 200 OK (Paginated):**
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 302,
        "type": "debit",
        "amount": 585000,
        "amount_display": "Rp 5.850,00",
        "balance_after": 24415000,
        "reference_type": "transaction",
        "reference_id": 106,
        "note": "Pembelian Telkomsel 5.000",
        "created_at": "2026-10-20T14:22:00Z"
      }
    ],
    "meta": {
      "current_page": 1,
      "per_page": 15,
      "total": 85,
      "last_page": 6
    }
  }
  ```

##### `POST /wallet/topup`
- **Auth:** `Bearer Token`
- **Mandatory Header:** `Idempotency-Key: {unique-uuid-v4}`
- **Request Body:**
  ```json
  {
    "amount": 5000000, // in cents -> Rp 50.000
    "method": "payment_gateway", // or "manual_transfer"
    "payment_gateway": "midtrans" // or "xendit"
  }
  ```
- **Response 201 Created:**
  ```json
  {
    "success": true,
    "data": {
      "id": 45,
      "amount": 5000000,
      "amount_display": "Rp 50.000,00",
      "method": "payment_gateway",
      "payment_gateway": "midtrans",
      "gateway_ref": "SNAP-TOKEN-OR-REF-12345",
      "payment_url": "https://app.sandbox.midtrans.com/snap/v2/vtweb/SNAP-TOKEN-OR-REF-12345",
      "status": "pending",
      "created_at": "2026-10-20T14:25:00Z"
    }
  }
  ```

---

### 5.2 Server-to-Server & Webhook Endpoints (NOT FOR MOBILE APP)

These endpoints are strictly for payment gateways, upstream providers, and B2B partners. They must never be called by the Flutter app.

1. **Payment Gateway Callbacks:**
   - `POST /wallet/callback`: Midtrans Snap / Xendit payment notification webhook.
2. **PPOB Upstream Callbacks:**
   - `POST /ppob/callback`: Generic PPOB webhook with mTLS, `X-Signature` HMAC-SHA256, and `X-Timestamp`.
   - `GET|POST /api/callback/{slug}`: Dynamic upstream webhook router per provider (e.g., `/api/callback/mlink`).
3. **B2B Host-to-Host Partner APIs (`/partner/*`):**
   - Protected by `PartnerAuthMiddleware` with `X-Api-Key`, `X-Timestamp`, `X-Signature`, and IP whitelist.
   - Endpoints: `GET /partner/balance`, `GET /partner/products`, `POST /partner/transactions`, `GET /partner/transactions/{partnerRef}`.
4. **Admin Backoffice (`/office/*` and `/admin/*`):**
   - Session + 2FA guarded administration panel.

---

## 6. AUTHENTICATION & SECURITY

### 6.1 Mobile Authentication Architecture
- **Bearer Token (Laravel Sanctum):** After verifying the WhatsApp OTP, the user receives an opaque Personal Access Token stored in the database as SHA-256 (`personal_access_tokens` table).
- **Token Transmission:** Mobile must attach `Authorization: Bearer {token}` on all protected requests.
- **Session Duration:** Tokens have a default lifetime of **30 days**. Tokens are revoked upon `POST /auth/logout`.
- **Refresh Token Mechanism:** **NOT IMPLEMENTED**. Sanctum uses long-lived opaque tokens. There is no `/auth/refresh` endpoint. If an API returns `HTTP 401 UNAUTHENTICATED`, mobile must redirect user to the WhatsApp OTP login screen.

### 6.2 Transaction PIN Security Architecture
Under strict security guidelines, **the user's PIN is NEVER transmitted to the `/transactions` endpoint**.

```
1. Mobile calls POST /security/pin/challenge -> receives {challenge_id}
2. Mobile calls POST /security/pin/verify with {challenge_id, pin} -> receives {pin_verification_token}
3. Mobile calls POST /transactions with header X-Pin-Token: {pin_verification_token}
```

- **Brute-Force Lockout:** 5 incorrect PIN attempts locks the user's PIN verification in Redis for **15 minutes** (`PIN_LOCKED` error 429).
- **Token Properties:**
  - **Single-use:** Marked `used_at = now()` immediately upon processing.
  - **Expiry:** Strict 5-minute lifespan (`expires_at = now() + 5m`).
  - **Scoped Purpose:** Token created for `purpose = 'transaction'` cannot be used for `change_pin`.

### 6.3 Financial Protection Guards
1. **Pessimistic Row-Locking (`SELECT ... FOR UPDATE`):**
   All wallet debits and credits execute inside a database transaction holding an exclusive row lock on the user's `wallets` record. Concurrent requests cannot cause negative balances or race conditions.
2. **Immutable Ledger Trigger:**
   PostgreSQL database trigger `wallet_mutations_immutable` rejects any `UPDATE` or `DELETE` statement on `wallet_mutations` at the database engine level.
3. **Double-Click & Replay Protection (`Idempotency-Key`):**
   All endpoints mutating funds (`/wallet/topup`, `/transactions`) mandate an `Idempotency-Key` header (UUID v4). Re-transmitting the same key returns the identical original response with HTTP 409, preventing accidental double debits.
4. **Integer Cents Representation (`Money` Value Object):**
   All financial amounts are strictly represented in integer cents (e.g. `1000000` for Rp 10.000). Floating-point math is banned.

---

## 7. PROVIDER INTEGRATION ARCHITECTURE

### 7.1 Upstream Multi-Supplier Routing
The system operates as an aggregator connecting to upstream providers (e.g., M-Link Gateway, Telkomsel Digipos, PLN Biller):
- **Named Horizon Queues:** Each supplier has a dedicated queue worker (e.g., `supplier_telkomsel`, `supplier_mlink`) configured in `config/horizon.php`. A slow or unresponsive supplier will never block transactions destined for other suppliers.
- **Circuit Breaker Engine (`CircuitBreakerService`):**
  - Stored in Redis: `circuit:{supplier_code}:state` (`CLOSED`, `OPEN`, `HALF-OPEN`).
  - If a supplier fails 5 consecutive times, the circuit trips to `OPEN` for 60 seconds.
  - When OPEN, incoming transactions fail-fast with `PROVIDER_UNAVAILABLE` (HTTP 503) without hitting the supplier.
  - After 60 seconds, it transitions to `HALF-OPEN` to test a single transaction.

### 7.2 Failover vs. Retry Policy (Strict Architectural Rule)
- **Failover:** Allowed **ONLY BEFORE** the job is dispatched to a queue. If Provider A's circuit is OPEN, `SupplierRoutingService::resolve()` switches to Provider B.
- **Retry:** Once a job is dispatched to Supplier A's queue, **it cannot switch suppliers mid-flight**. Any subsequent attempt must be a retry to Supplier A. If Supplier A permanently fails, the transaction is marked `FAILED` and auto-refunded to the user.

### 7.3 Information Masking: Backend-Only vs. Mobile-Safe
To safeguard supplier secrets and commercial agreements:

| Field / Logic | Backend Only (Confidential) | Safe for Mobile App |
|---|:---:|:---:|
| Upstream Supplier Name (e.g. M-Link, Digipos) | ✅ | ❌ Masked (only operator shown) |
| Supplier HPP / Base Cost (`base_price_cents`) | ✅ | ❌ Masked (only `sell_price` shown) |
| Supplier Raw JSON Payload / Error Codes | ✅ | ❌ Masked (mapped to clean message) |
| Provider Serial Number (SN) / Token PLN | ❌ | ✅ Displayed in transaction detail |
| Final Status (`success`, `pending`, `failed`) | ❌ | ✅ Displayed to user |
| Customer Number & Bill Breakdown | ❌ | ✅ Displayed to user |
| Refund Mutation Note | ❌ | ✅ Displayed in mutation ledger |

---

## 8. MOBILE READINESS AUDIT

This table provides a comprehensive evaluation of backend features against what a Flutter mobile app requires:

| Feature / Domain | Backend Ready | API Available | Missing Components for Mobile | Implementation Status | Priority for Mobile Dev |
|---|:---:|:---:|---|---|:---:|
| **OTP Auth (WhatsApp)** | **YES** | **YES** | None. Fully functional via Fonnte/WABiz. | **IMPLEMENTED** | High |
| **Sanctum Session** | **YES** | **YES** | Refresh token mechanism not implemented. | **IMPLEMENTED** | High |
| **Profile Management** | **YES** | **YES** | Avatar photo upload not available. | **PARTIAL** | Medium |
| **FCM Push Token Registration** | **YES** | **YES** | Backend saves token; background push job pending. | **PARTIAL** | High |
| **PIN Setup & Verification** | **YES** | **YES** | None. 2-Step challenge fully implemented. | **IMPLEMENTED** | High |
| **Forgot / Reset PIN (Mobile)** | **NO** | **NO** | No mobile OTP-based PIN reset endpoint (admin reset only). | **NOT IMPLEMENTED** | High |
| **Home Screen Dashboard** | **YES** | **YES** | Promo banner / announcement carousel endpoint missing. | **PARTIAL** | Medium |
| **Digital Wallet Balance** | **YES** | **YES** | None. Atomic with Money formatting. | **IMPLEMENTED** | High |
| **Top-up Channels & Gateway** | **YES** | **YES** | Midtrans Snap & manual transfer ready. | **IMPLEMENTED** | High |
| **Ledger / Mutations History** | **YES** | **YES** | None. Append-only paginated list. | **IMPLEMENTED** | High |
| **Product Categories** | **YES** | **YES** | None. Icons & active filters available. | **IMPLEMENTED** | High |
| **Phone Prefix Auto-Detect** | **YES** | **YES** | None. Returns matching products & prices. | **IMPLEMENTED** | High |
| **Prepaid Product Catalog** | **YES** | **YES** | None. Prices computed per user tier. | **IMPLEMENTED** | High |
| **Postpaid Bill Inquiry** | **YES** | **YES** | None. 10-minute expiry validated. | **IMPLEMENTED** | High |
| **PPOB Payment Execution** | **YES** | **YES** | None. Idempotency + PIN Token protected. | **IMPLEMENTED** | High |
| **Transaction History** | **YES** | **YES** | None. Monthly partitioned, paginated. | **IMPLEMENTED** | High |
| **Transaction Detail & SN** | **YES** | **YES** | None. Serial number & failure reason returned. | **IMPLEMENTED** | High |
| **In-App Notification Inbox** | **NO** | **NO** | No `notifications` table or list endpoint. | **NOT IMPLEMENTED** | Low |
| **Favorite / Saved Numbers** | **YES** | **NO** | Authenticated CRUD at `/api/v1/favorites`; migration applied to the local database. | **BE IMPLEMENTED** | Medium |
| **In-App KYC Verification** | **NO** | **NO** | No KTP / selfie document upload endpoint. | **NOT IMPLEMENTED** | Medium |
| **Biometric Auth Challenge** | **NO** | **NO** | Backend lacks FIDO/WebAuthn public key challenge. | **NOT IMPLEMENTED** | Low (Handle locally in Flutter) |

---

## 9. RECOMMENDED MOBILE INTEGRATION (FLUTTER)

### 9.1 Standard Envelope Parsing
Every API response strictly follows the `ApiResponse` schema. In Flutter, build an abstract generic model:

```dart
class ApiResponse<T> {
  final bool success;
  final String? message;
  final String? errorCode;
  final T? data;
  final Map<String, dynamic>? errors;
  final PaginationMeta? meta;

  ApiResponse({
    required this.success,
    this.message,
    this.errorCode,
    this.data,
    this.errors,
    this.meta,
  });

  factory ApiResponse.fromJson(Map<String, dynamic> json, T Function(dynamic) fromJsonT) {
    return ApiResponse<T>(
      success: json['success'] ?? false,
      message: json['message'],
      errorCode: json['error_code'],
      data: json['data'] != null ? fromJsonT(json['data']) : null,
      errors: json['errors'],
      meta: json['meta'] != null ? PaginationMeta.fromJson(json['meta']) : null,
    );
  }
}
```

### 9.2 Currency & Amount Handling
- The backend communicates all monetary amounts in **cents** (`amount`, `sell_price`, `balance_cents`).
- **Display Fields Provided:** The backend also provides ready-to-render strings like `sell_price_display` (`"Rp 5.850,00"`).
- **Rule for Flutter:** Use `sell_price_display` for UI labels. For math operations, convert cents using integer division (`amount_cents / 100`). Never parse float decimals from string.

### 9.3 Idempotency Strategy
For `/transactions` and `/wallet/topup`:
- Generate a fresh UUID v4 on the mobile device **when the user opens the confirmation dialog**.
- Pass this UUID in the `Idempotency-Key` header.
- If a connection timeout occurs, retry with the **same** UUID. The backend will return HTTP 409 with the cached response, preventing duplicate charges.
- Generate a new UUID only when starting a completely new transaction.

### 9.4 Biometric & PIN Security on Mobile
- Because the backend does not have a biometric public-key challenge endpoint, implement biometric authentication **locally on the device**:
  1. Store the user's 6-digit PIN securely in `flutter_secure_storage` (protected by iOS Keychain / Android Keystore).
  2. When user authenticates via FaceID or Fingerprint, retrieve the stored PIN and execute the 2-step challenge (`/security/pin/challenge` → `/security/pin/verify`).
  3. Obtain the 5-minute ephemeral `pin_verification_token` and use it in `X-Pin-Token`.

### 9.5 State Management & Polling Strategy
- When `POST /transactions` returns HTTP 201 with `status = "pending"`, transition the UI to a "Processing" state.
- Implement an exponential polling loop on `GET /transactions/{id}`:
  - Poll at **2s → 5s → 10s → 15s** (max 4 attempts).
  - If status becomes `success` or `failed`, display the final receipt modal.
  - If still `processing` after 4 attempts, show "Transaksi Sedang Diproses" with a button to check history later.

### 9.6 Environment Configuration (Flavors)
Set up Flutter environment configurations:
- **Development / Staging:** `http://10.0.2.2:8000/api/v1` (Android Emulator) or `http://127.0.0.1:8000/api/v1` (iOS Simulator).
- **Production:** `https://api.ppob.example.com/api/v1`.

---

## 10. CONCLUSION & HANDOVER SUMMARY

The `ppob-backend` project is **architecturally solid, tested, and ready for Flutter mobile application development** across all core retail features:
1. **Authentication:** 100% functional via WhatsApp OTP and Sanctum Bearer tokens.
2. **Product Catalog & Auto-Detection:** Highly responsive with instant cellular operator prefix resolution (`GET /products/operator-prefix`).
3. **Core Financial Engine:** Bulletproof with atomic row locks (`SELECT ... FOR UPDATE`), append-only DB triggers, and integer cents precision.
4. **Security:** Industry-standard 2-step challenge token protecting user PINs from network exposure.
5. **Top-Up & Billing:** Integrated with Midtrans/Xendit and multi-supplier upstream billers (M-Link Gateway, PLN, Telkomsel).

*This document serves as the single source of truth for the mobile development team. Do not deviate from the API contracts, security flows, or money handling guidelines specified herein.*
