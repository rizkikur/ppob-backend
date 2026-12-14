# API_REFERENCE.md — Daftar Endpoint API & Envelope Standar

## 1. Standar Response Envelope (`ApiResponse`)
Semua endpoint API publik, mobile, dan partner mengembalikan format JSON standar:

Kontrol operasional dapat mematikan API aplikasi, kelompok endpoint aplikasi, API Partner, kelompok endpoint Partner, atau webhook masuk. Request baru dalam cakupan mati menerima HTTP `503` dengan `error_code=API_MAINTENANCE` dan header `Retry-After: 60`. Request/pekerjaan yang sudah diterima tidak dibatalkan; webhook memiliki kontrol terpisah.

### Respon Berhasil (HTTP 200 / 201)
```json
{
  "success": true,
  "data": {
    "transaction_id": 10842,
    "status": "success",
    "sn": "5421-9981-2231",
    "amount": 20000
  },
  "message": "Transaksi berhasil diproses"
}
```

### Respon Gagal / Error (HTTP 400 / 401 / 409 / 422 / 500)
```json
{
  "success": false,
  "error_code": "INSUFFICIENT_BALANCE",
  "message": "Saldo dompet tidak mencukupi untuk melakukan transaksi ini",
  "errors": null
}
```

---

## 2. Katalog Endpoint Utama

### A. Autentikasi & Akun (`/api/v1/auth/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `POST` | `/api/v1/auth/otp/request` | Public | Kirim OTP WhatsApp (Dual-Key Throttled) |
| `POST` | `/api/v1/auth/otp/verify` | Public | Verifikasi OTP WhatsApp |
| `POST` | `/api/v1/auth/register` | Public | Pendaftaran akun pengguna baru |
| `POST` | `/api/v1/auth/login` | Public | Login akun menggunakan nomor HP dan OTP |
| `GET` | `/api/v1/auth/me` | Bearer | Ambil data profil & status KYC pengguna |
| `POST` | `/api/v1/auth/logout` | Bearer | Revoke token Sanctum aktif |

### B. Keamanan & Verifikasi PIN (`/api/v1/security/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `POST` | `/api/v1/security/pin` | Bearer | Registrasi PIN 6 digit pertama kali |
| `POST` | `/api/v1/security/pin/challenge` | Bearer | Minta token challenge verifikasi PIN |
| `POST` | `/api/v1/security/pin/verify` | Bearer | Verifikasi PIN & terbitkan `pin_verification_token` |
| `PUT` | `/api/v1/security/pin` | Bearer + X-Pin-Token | Ubah PIN |

### C. Produk & Katalog (`/api/v1/products/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `GET` | `/api/v1/products/categories` | Bearer | Ambil daftar kategori produk aktif |
| `GET` | `/api/v1/products/operator-prefix` | Bearer | Deteksi operator berdasarkan nomor dan ambil produk yang sesuai |
| `GET` | `/api/v1/products` | Bearer | Ambil daftar SKU produk dengan filter kategori, provider, atau tipe |

### D. Inquiry & Transaksi PPOB (`/api/v1/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `POST` | `/api/v1/inquiry` | Bearer | Cek tagihan pascabayar atau tujuan PLN prabayar dan e-wallet yang didukung |
| `POST` | `/api/v1/transactions` | Bearer | Order pembelian pulsa/tagihan dengan header `Idempotency-Key` dan `X-Pin-Token` |
| `GET` | `/api/v1/transactions` | Bearer | Riwayat transaksi pengguna (paginated) |
| `GET` | `/api/v1/transactions/{id}` | Bearer | Detail transaksi, Serial Number (SN), dan status |

### E. Dompet & Top-Up Saldo (`/api/v1/wallet/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `GET` | `/api/v1/wallet` | Bearer | Cek saldo dompet terkini |
| `POST` | `/api/v1/wallet/topup` | Bearer | Buat tiket top-up transfer manual atau payment gateway |
| `GET` | `/api/v1/wallet/topup/{id}` | Bearer | Periksa status tiket milik pengguna |
| `POST` | `/api/v1/wallet/topup/{id}/proof` | Bearer | Unggah bukti transfer manual |
| `GET` | `/api/v1/wallet/mutations` | Bearer | Riwayat mutasi kredit/debit saldo dompet |

Top-up transfer manual berlaku 24 jam sejak pembuatan. Pada `server_now >= expires_at`, API mengembalikan `transfer_window_closed: true`. Timestamp `server_now`, `created_at`, `expires_at`, `proof_uploaded_at`, dan `confirmed_at` menggunakan UTC dengan akhiran `Z`. Field yang belum terisi bernilai `null`.

`GET /api/v1/wallet/topup/{id}` mengembalikan status terbaru untuk pemilik tiket. Tiket yang lewat batas tampil `pending` jika bukti menunggu verifikasi atau Finance sedang merekonsiliasi mutasi terlambat (`requires_reconciliation: true`). Tiket tanpa keduanya tampil `expired`. `POST /api/v1/wallet/topup/{id}/proof` mengikuti `can_upload_proof`. Pengguna bisa mengunggah bukti pertama setelah batas untuk rekonsiliasi.

### F. Webhook Supplier & Gateway (`/api/callback/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `POST` | `/api/v1/ppob/callback` | HMAC-SHA256 | Webhook status transaksi dari provider PPOB |
| `POST` | `/api/v1/wallet/callback` | Gateway Signature | Webhook pembayaran top-up dari gateway |
| `GET`, `POST` | `/api/callback/mlink` | `req_id` sebagai referensi | Callback yang memicu CekStatus ke M-Link |

### H. Nomor Favorit (`/api/v1/favorites`)
Semua endpoint memerlukan Bearer Sanctum dan hanya mengakses data pemilik token.
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `GET` | `/api/v1/favorites?service={slug}&per_page=20` | Bearer | Daftar favorit terpaginasikan; filter layanan opsional; page size 1 to 100 |
| `POST` | `/api/v1/favorites` | Bearer | Simpan favorit dengan `service`, `customer_number`, opsional `label` dan `provider_code` |
| `PATCH` | `/api/v1/favorites/{id}` | Bearer | Perbarui field favorit |
| `DELETE` | `/api/v1/favorites/{id}` | Bearer | Hapus favorit (204) |

Slug layanan: `pulsa`, `paket_data`, `token_listrik`, `tagihan_listrik`, `emoney`, `pdam`, `bpjs`, `game`. Duplikat kombinasi user + layanan + provider + nomor menghasilkan HTTP 409 `FAVORITE_ALREADY_EXISTS`.
### G. Mitra B2B Open API (/partner/)
Gunakan `/api/v1/partner/` untuk integrasi baru. Path yang ditandatangani dengan HMAC mengikuti URL request, termasuk prefix `/api/v1` jika dipakai. Pembuatan order mengembalikan HTTP 201 dalam mode sync atau HTTP 202 dalam mode async.

| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `GET` | `/partner/balance` | API-Key + HMAC | Cek saldo deposit mitra B2B |
| `GET` | `/partner/products` | API-Key + HMAC | Ambil pricelist produk aktif yang tersedia bagi partner (`all` atau allowlist `selected`) |
| `POST` | `/partner/transactions` | API-Key + HMAC | Transaksi order H2H mitra B2B; SKU di luar allowlist partner ditolak sebagai `PRODUCT_NOT_FOUND` |
| `GET` | `/partner/transactions/{ref}` | API-Key + HMAC | Cek status transaksi via partner reference |

### I. Notifikasi & Pesan (`/api/v1/notifications`)
Semua endpoint memerlukan Bearer Sanctum dan mendukung sinkronisasi inkremental untuk cache lokal mobile.

| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `GET` | `/api/v1/notifications?after_id={id}&category={cat}&limit=50` | Bearer | Ambil notifikasi personal & broadcast; jika `after_id > 0`, hanya mengembalikan item lebih baru (`id > after_id`), beserta `latest_id` dan `unread_count` |
| `POST` | `/api/v1/notifications/{id}/read` | Bearer | Tandai satu notifikasi (personal atau broadcast) sudah dibaca |
| `POST` | `/api/v1/notifications/read-all` | Bearer | Tandai seluruh notifikasi & pesan yang belum dibaca sebagai sudah dibaca |


