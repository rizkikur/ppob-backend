# AGENTS.md — Instruksi Permanen untuk AI Coding Assistant

Dokumen ini adalah **pedoman wajib** bagi semua AI Agent (Antigravity, Claude, Cursor, Copilot, dsb.) saat membaca, menganalisis, atau memodifikasi codebase **FillBill PPOB Backend**.

---

## 1. Aturan Emas (Golden Rules)
1. **Dilarang Mengubah Logika Finansial Sembarangan:**
   - Semua manipulasi saldo dompet pengguna **WAJIB** melalui `WalletService`.
   - Tidak boleh ada query langsung seperti `Wallet::where(...)->update(['balance' => ...])`.
   - Perubahan saldo wajib menggunakan row-level lock (`SELECT ... FOR UPDATE`) dan menghasilkan mutasi di `wallet_mutations`.
2. **Uang Selalu Menggunakan Value Object `Money`:**
   - Dilarang menggunakan tipe `float` atau `double` untuk kalkulasi finansial.
   - Kolom database untuk nominal uang selalu berupa `bigint` (satuan cents/sen rupiah) dan di-cast menggunakan `MoneyCast`.
3. **Idempotency Wajib untuk Transaksi Saldo/Produk:**
   - Endpoint yang memakai `IdempotencyMiddleware` mewajibkan header `Idempotency-Key` hingga 100 karakter. Klien dapat memakai UUIDv4.
   - Key yang sudah tersimpan menghasilkan HTTP 409 dengan data respons awal. Pertahankan urutan middleware dan cek efek pada saldo serta supplier saat meninjau request paralel.
4. **PIN Tidak Pernah Dikirim ke Endpoint Transaksi:**
   - Alur transaksi: `POST /api/v1/security/pin/challenge` ➡️ `POST /api/v1/security/pin/verify` ➡️ terbitkan `pin_verification_token` sekali pakai (TTL 5 menit).
   - Endpoint transaksi menerima token lewat header `X-Pin-Token`.
5. **Format Respon Konsisten via `ApiResponse`:**
   - Seluruh endpoint API publik/mobile/partner wajib me-return instance `ApiResponse` (envelope standar JSON). Dilarang me-return `response()->json([...])` mentah di controller API.
6. **Logging Non-Blocking & Sanitasi:**
   - Middleware menyiapkan dan menyaring payload di request, lalu menjadwalkan penulisan log API dengan `afterResponse()`.
   - Data sensitif (`password`, `pin`, `otp`, `token`, `secret`, `authorization`) wajib disanitasi menjadi `[REDACTED]`.

---

## 2. Struktur Arsitektur Codebase
Proyek ini mengadopsi **Domain-Driven Design (DDD) Modular Monolith** di bawah direktori `app/Domain/`:
* `app/Domain/Admin/`: Dashboard backoffice, role, audit trail log, traffic monitoring.
* `app/Domain/Auth/`: Registrasi, login nomor HP, verifikasi OTP WhatsApp (Fonnte/WaBiz), Sanctum token.
* `app/Domain/Inquiry/`: Inquiry tagihan pascabayar (PLN Pasca, BPJS, PDAM, dsb.).
* `app/Domain/Partner/`: B2B Open API (API Key + HMAC SHA256), webhook outgoing.
* `app/Domain/Ppob/`: Upstream supplier gateway driver (M-Link, Digiflazz), circuit breaker, routing failover.
* `app/Domain/Product/`: Katalog produk, operator, kategori SKU, harga modal (HPP) & harga jual tier.
* `app/Domain/Security/`: PIN manajemen, 2FA Google Authenticator, device security.
* `app/Domain/Shared/`: Value Objects (`Money`), Http Envelope (`ApiResponse`), Exceptions, Base Controller.
* `app/Domain/Transaction/`: Engine transaksi PPOB, state machine, idempotency, observer, telemetri.
* `app/Domain/Wallet/`: Dompet saldo user, topup payment gateway (Midtrans, Xendit, Fake), mutasi saldo.

> **PENTING:** Jangan membuat Controller/Model baru langsung di bawah `app/Models` atau `app/Http/Controllers`. Tempatkan selalu di domain masing-masing.

---

## 3. Eksekusi Perintah & Lingkungan
* **PHP Binary:** Gunakan PHP ^8.3 (Scoop PHP: `C:\Users\R\scoop\apps\php83\current\php.exe`).
* **Database Default Lokal:** SQLite (`laravel-project/database/database.sqlite`) dan support PostgreSQL / MySQL.
* **Manajemen Perubahan Kode:** Lakukan perubahan secara bertahap dan selalu uji verifikasi dengan test script sebelum menyelesaikan task.

