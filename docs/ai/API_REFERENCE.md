# API_REFERENCE.md — Daftar Endpoint API & Envelope Standar

## 1. Standar Response Envelope (`ApiResponse`)
Semua endpoint API publik, mobile, dan partner mengembalikan format JSON standar:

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
| `POST` | `/api/v1/auth/login` | Public | Login akun menggunakan nomor HP & Password |
| `GET` | `/api/v1/auth/me` | Bearer | Ambil data profil & status KYC pengguna |
| `POST` | `/api/v1/auth/logout` | Bearer | Revoke token Sanctum aktif |

### B. Keamanan & Verifikasi PIN (`/api/v1/security/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `POST` | `/api/v1/security/pin/setup` | Bearer | Registrasi PIN 6 digit pertama kali |
| `POST` | `/api/v1/security/pin/challenge` | Bearer | Minta token challenge verifikasi PIN |
| `POST` | `/api/v1/security/pin/verify` | Bearer | Verifikasi PIN & terbitkan `pin_verification_token` |
| `POST` | `/api/v1/security/pin/change` | Bearer | Ubah PIN lama ke PIN baru |

### C. Produk & Katalog (`/api/v1/products/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `GET` | `/api/v1/products/categories` | Public | Ambil daftar kategori produk aktif |
| `GET` | `/api/v1/products/operators` | Public | Ambil daftar operator / biller |
| `GET` | `/api/v1/products` | Public | Ambil daftar SKU produk (filter operator & kategori) |
| `GET` | `/api/v1/products/{id}` | Public | Detail produk & harga jual tier user |

### D. Inquiry & Transaksi PPOB (`/api/v1/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `POST` | `/api/v1/inquiry` | Bearer | Cek tagihan pascabayar (PLN Pasca, BPJS, PDAM) |
| `POST` | `/api/v1/transactions` | Bearer | Order pembelian pulsa/tagihan (Wajib `Idempotency-Key` & `pin_token`) |
| `GET` | `/api/v1/transactions` | Bearer | Riwayat transaksi pengguna (paginated) |
| `GET` | `/api/v1/transactions/{id}` | Bearer | Detail transaksi, Serial Number (SN), dan status |

### E. Dompet & Top-Up Saldo (`/api/v1/wallet/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `GET` | `/api/v1/wallet/balance` | Bearer | Cek saldo dompet terkini |
| `POST` | `/api/v1/wallet/topup` | Bearer | Request top-up saldo via VA / QRIS payment gateway |
| `GET` | `/api/v1/wallet/mutations` | Bearer | Riwayat mutasi kredit/debit saldo dompet |

### F. Webhook Supplier & Gateway (`/api/callback/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `POST` | `/api/callback/ppob` | HMAC-SHA256 | Webhook status transaksi dari provider PPOB |
| `POST` | `/api/callback/wallet` | Gateway Signature | Webhook pembayaran top-up dari Midtrans / Xendit |

### G. Mitra B2B Open API (`/partner/`)
| Method | Endpoint | Auth | Deskripsi |
|---|---|:---:|---|
| `GET` | `/partner/balance` | API-Key + HMAC | Cek saldo deposit mitra B2B |
| `GET` | `/partner/products` | API-Key + HMAC | Ambil pricelist produk B2B |
| `POST` | `/partner/transactions` | API-Key + HMAC | Transaksi order H2H mitra B2B |
| `GET` | `/partner/transactions/{ref}` | API-Key + HMAC | Cek status transaksi via partner reference |

