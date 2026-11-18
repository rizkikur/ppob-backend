# ARCHITECTURE.md — Arsitektur Aplikasi & Keputusan Desain (ADR)

## 1. Pola Arsitektur: Modular Monolith Domain-Driven Design (DDD)
Sistem menggunakan pendekatan **Modular Monolith** dengan struktur Domain-Driven. Semua logika bisnis, entitas database, dan interface HTTP dikelompokkan ke dalam domain masing-masing di bawah direktori `app/Domain/`:

```
app/Domain/
├── Admin/         # Manajemen Backoffice & Keamanan Sistem
├── Auth/          # Autentikasi Pengguna & OTP
├── Inquiry/       # Tagihan Pascabayar (PLN, BPJS, PDAM)
├── Partner/       # Mitra B2B Open API (HMAC)
├── Ppob/          # Supplier Upstream Drivers & Circuit Breaker
├── Product/       # Katalog SKU, Operator, Pricing Tier
├── Security/      # Manajemen PIN & 2FA Admin
├── Shared/        # Komponen Lintas Domain (Money, Envelope)
├── Transaction/   # State Machine Transaksi PPOB & Telemetri
└── Wallet/        # Dompet Saldo & Ledger Mutasi
```

Setiap domain memiliki struktur internal standar:
* `Models/`: Eloquent Model entitas domain.
* `Services/`: Logika bisnis murni (tidak bergantung pada HTTP).
* `Http/Controllers/`: Handler request HTTP yang mengembalikan `ApiResponse`.
* `Http/Requests/`: Form request validation.
* `Http/Resources/`: Transformasi data JSON response.

---

## 2. Ringkasan Keputusan Arsitektur (Architecture Decision Records - ADR)

### ADR-001: Nilai Uang Menggunakan Sen Rupiah (Cents)
* **Keputusan:** Semua nilai mata uang disimpan sebagai bilangan bulat (`bigint`) dalam satuan sen (Rp 10.000 disimpan sebagai `1000000`).
* **Rasional:** Menghindari galat pembulatan desimal (*floating point rounding error*) yang lazim terjadi di sistem perbankan.
* **Implementasi:** Value Object `Money` (`app/Domain/Shared/ValueObjects/Money.php`) dan Eloquent Cast `MoneyCast`.

### ADR-002: Multi-Supplier via Named Queue
* **Keputusan:** Setiap vendor upstream memiliki antrean background worker (*queue*) terisolasi, bukan masuk ke antrean `default`.
* **Rasional:** Jika satu supplier mengalami bottleneck atau timeout (misal M-Link down), antrean transaksi ke supplier lain (misal Digiflazz) tidak ikut macet.
* **Implementasi:** Field `queue_name` pada tabel `providers` dan konfigurasi worker di `config/horizon.php`.

### ADR-003: Circuit Breaker per-Supplier
* **Keputusan:** State ketersediaan supplier disimpan di Redis (`circuit:{provider}:state`) dengan status: `CLOSED` (Normal), `OPEN` (Gangguan), `HALF-OPEN` (Uji Pemulihan).
* **Rasional:** Menolak transaksi lebih awal (*fail-fast*) tanpa membebani supplier yang sedang down dan mencegah dana user tertahan berlama-lama.
* **Implementasi:** `App\Domain\Ppob\Services\CircuitBreakerService`.

### ADR-004: Pre-Routing Failover vs Retry (Aturan Keras)
* **Aturan Keras:**
  - **Retry:** Mengirim ulang transaksi yang timeout ke **supplier yang sama**.
  - **Failover:** Mengalihkan transaksi ke supplier lain **hanya boleh terjadi sebelum job pertama dieksekusi** (`SupplierRoutingService::resolve()`).
  - Sekali order dikirim ke Supplier A, **dilarang keras** memindahkan order tersebut ke Supplier B di tengah jalan (untuk mencegah risiko *double-spend* / nomor terisi dua kali).

### ADR-005: Non-Blocking Telemetry & Traffic Logging
* **Keputusan:** Pencatatan log traffic HTTP klien dan percakapan supplier menggunakan event post-response `dispatchAfterResponse()`.
* **Rasional:** Overhead latensi ke pengguna akhir adalah **0 ms** karena respon HTTP telah selesai dikirim ke client socket sebelum penulisan log ke disk/database dimulai.

