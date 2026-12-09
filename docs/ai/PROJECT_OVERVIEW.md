# PROJECT_OVERVIEW.md — Gambaran Umum FillBill PPOB Engine

## 1. Identitas & Tujuan Sistem
**FillBill** adalah platform server transaksi PPOB (Payment Point Online Bank) dan dompet digital (*digital wallet*) multi-channel performa tinggi. Sistem ini melayani transaksi pembelian pulsa, paket data, token PLN, e-wallet, voucher game, dan pembayaran tagihan bulanan (PLN pasca, BPJS, PDAM, telkom, multifinance).

Sistem dirancang untuk mendukung 3 jenis konsumen:
1. **Aplikasi Mobile (B2C & Retail):** Pengguna retail & agen toko kelontong melalui aplikasi Flutter Android/iOS.
2. **Mitra B2B (Open API JSON):** Mitra korporat yang melakukan integrasi H2H menggunakan autentikasi API Key + HMAC-SHA256 signature.
3. **Engine H2H Telekomunikasi (OTOMAX / IRS):** Protokol server pulsa standar industri telekomunikasi (stub ready).

---

## 2. Target Kapasitas & Skalabilitas
Angka berikut adalah target desain. Lihat [audit awal](PRODUCTION_REVIEW.md) untuk status pengukuran.

* **Throughput:** Target pemrosesan puncak (peak) 50 – 100 RPS (Request Per Second) dengan latensi rata-rata < 1,5 detik per transaksi.
* **Kapasitas Tahunan:** Dirancang untuk menampung 1.000.000+ transaksi per tahun.
* **High Availability & Anti-Fraud:** 
  - Circuit Breaker otomatis memutus routing ke provider yang mengalami downtime.
  - Failover dinamis mengalihkan transaksi ke provider cadangan jika provider utama gangguan.
  - Dual-Key Rate Limiting IP + Nomor HP untuk mencegah serangan brute-force login & OTP flooding.

---

## 3. Technology Stack

| Komponen | Teknologi | Keterangan |
|---|---|---|
| **Framework** | Laravel 13.x | PHP 8.3+, Typed Properties, Native Attributes |
| **Arsitektur** | Modular Monolith (DDD) | Pemisahan domain yang bersih dan terisolasi |
| **Database** | SQLite (Dev) / PostgreSQL (Prod) | Mendukung native JSONB, partitioned tables, row-level locks |
| **Cache & Queue** | Laravel Cache dan Queue | Driver mengikuti konfigurasi lingkungan. Ada named queue per supplier dan konfigurasi supervisor Horizon. |
| **Keamanan** | Laravel Sanctum, HMAC-SHA256 | Enkripsi data, 2FA TOTP, one-time PIN token |
| **Admin UI** | Tailwind CSS + Alpine.js | Dark mode dashboard, CSP nonce security, live telemetri |
| **Upstream Gateway** | M-Link H2H JSON v1.0, Digiflazz, Mock Engine | Driver modular `PpobProviderInterface` |
| **Payment Gateway** | Midtrans, Xendit, Fake Driver | Top-up otomatis via Virtual Account & QRIS |
| **Notifikasi OTP** | WhatsApp API (Fonnte, WaBiz) | Dual-driver OTP pengiriman kode via WhatsApp |

