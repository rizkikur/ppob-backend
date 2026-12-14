# SECURITY_RULES.md — Aturan & Desain Keamanan Sistem

Dokumen ini memuat standar keamanan siber, pencegahan fraud, dan proteksi integritas data pada platform FillBill PPOB:

---

## 1. Mekanisme Keamanan Transaksi (Two-Step PIN Challenge)

Untuk mencegah kebocoran PIN saat transaksi:
1. **Dilarang mengirimkan PIN ke endpoint pembelian transaksi.**
2. **Langkah 1: Challenge PIN (`POST /api/v1/security/pin/challenge`)**
   - Klien meminta challenge token acak.
3. **Langkah 2: Verifikasi PIN (`POST /api/v1/security/pin/verify`)**
   - User memasukkan PIN 6 digit. PIN di-hash menggunakan `Hash::check()` dengan salt Bcrypt.
   - Jika PIN benar ➡️ sistem menerbitkan `pin_verification_token` (UUIDv4) dengan masa aktif 5 menit dan status sekali pakai (*one-time-use*).
   - Jika PIN salah 3x berturut-turut ➡️ akun dikunci sementara selama 15 menit.
4. **Langkah 3: Pembelian Transaksi**
   - Endpoint `/api/v1/transactions` menerima token melalui header `X-Pin-Token`. Lihat `PinTokenMiddleware` untuk urutan validasi dan konsumsi token.

---

## 2. Pencegahan Brute-Force & Rate Limiting (Dual-Key Throttling)

Sistem menggunakan **Dual-Key Throttling** yang menggabungkan IP Address dan Identitas Pengguna (Nomor HP):

```mermaid
flowchart TD
    Req[Incoming Login / OTP Request] --> K1{Batas IP Address?}
    K1 -->|Melebihi Limit| Block1[HTTP 429: Jaringan Terlalu Padat]
    K1 -->|Lolos| K2{Batas Nomor HP?}
    K2 -->|Melebihi Limit| Block2[HTTP 429: Akun Sedang Ditahan Sementara]
    K2 -->|Lolos| Pass[Proses Request]
```

* **Rate Limiter Login (`api-auth-login`):**
  - Kunci 1 (IP): Maksimal 10 request per menit per IP.
  - Kunci 2 (Nomor HP): Maksimal 5 percobaan gagal per 5 menit per Nomor HP (Mencegah serangan *Distributed Brute Force* dari berbagai IP ke 1 akun sasaran).
* **Rate Limiter OTP WhatsApp (`api-auth-otp`):**
  - Kunci 1 (IP): Maksimal 5 permintaan OTP per menit per IP.
  - Kunci 2 (Nomor HP): Maksimal 3 permintaan OTP per 10 menit per Nomor HP (Mencegah tagihan SMS/WA membengkak akibat *OTP flooding*).

---

## 3. Keamanan Webhook & Integrasi Mitra B2B

Semua webhook masuk dari provider dan panggilan API dari mitra B2B dilindungi:
1. **X-Signature (HMAC-SHA256):**
   - Header `X-Signature` diverifikasi menggunakan rahasia `hash_hmac('sha256', $body, $secretKey)`.
   - Jika signature tidak cocok ➡️ langsung tolak dengan HTTP 401 Unauthorized.
2. **X-Timestamp Toleransi:**
   - Header `X-Timestamp` wajib ada. Jika selisih waktu antara timestamp header dan server > 300 detik (5 menit), request ditolak (HTTP 422) untuk mencegah serangan *Replay Attack*.
3. **Idempotency Event ID:**
   - Header `X-Event-Id` dicatat di tabel `processed_webhook_events`. Jika ID event yang sama dikirim ulang oleh provider, sistem mengembalikan HTTP 409 Conflict tanpa memproses ulang saldo.

---

## 4. Keamanan Admin Backoffice Panel
1. **Proteksi Dua Langkah (2FA Google Authenticator):**
   - Setiap admin wajib mengaktifkan TOTP 2FA. Session admin tidak dapat mengakses menu sensitif sebelum 2FA terverifikasi.
2. **Password Re-Confirmation:**
   - Aksi manual refund dana, persetujuan top-up manual, dan status override mewajibkan admin memasukkan ulang kata sandi (`password.confirm`).
3. **Content Security Policy (CSP) Crypto-Nonce:**
   - Semua halaman Blade admin menyertakan header CSP dengan atribut `nonce="{{ $csp_nonce }}"` untuk memblokir script injection berbahaya (*Zero Tolerance Cross-Site Scripting*).

