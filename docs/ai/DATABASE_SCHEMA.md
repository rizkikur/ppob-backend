# DATABASE_SCHEMA.md — Struktur Database, Relasi & Skema Data

## 1. Konsep Utama Desain Database
* **Double-Entry Saldo:** Setiap pergerakan uang tercatat di dua tempat: `wallets` (saldo terkini) dan `wallet_mutations` (jurnal perubahan saldo mutlak append-only).
* **Partisi Tabel Transaksi:** Tabel `transactions` dirancang untuk dipartisi per bulan berdasarkan kolom `created_at` (`PARTITION BY RANGE (created_at)` di PostgreSQL).
* **Append-Only Logs:** Tabel `api_traffic_logs`, `supplier_api_logs`, dan `admin_audit_logs` tidak memiliki kolom `updated_at` (hanya `created_at`), bebas lock overhead.

---

## 2. Peta Entitas Utama & Relasi

```mermaid
erDiagram
    users ||--o{ wallets : "memiliki"
    users ||--o{ user_devices : "terhubung"
    users ||--o{ transactions : "membuat"
    wallets ||--o{ wallet_mutations : "mencatat"
    categories ||--o{ products : "mengelompokkan"
    operators ||--o{ products : "memiliki"
    providers ||--o{ products : "menyuplai"
    products ||--o{ transactions : "dipesan"
    transactions ||--o{ supplier_api_logs : "memiliki riwayat vendor"
    transactions ||--o{ webhook_deliveries : "mengirim ke B2B"
    partners ||--o{ transactions : "memiliki order B2B"
    admins ||--o{ admin_audit_logs : "pelaksana audit"
```

---

## 3. Rincian Tabel-Tabel Kritis

### A. Tabel `transactions` (Partisi Bulanan)
| Kolom | Tipe Data | Deskripsi |
|---|---|---|
| `id` | `bigint unsigned PK` | Auto increment ID transaksi |
| `user_id` | `bigint unsigned FK` | Referensi ke tabel `users` |
| `product_id` | `bigint unsigned FK` | Referensi ke tabel `products` |
| `inquiry_id` | `bigint unsigned nullable FK` | Referensi data tagihan pascabayar (jika ada) |
| `customer_number` | `varchar(100)` | Nomor tujuan pengisian (HP, No Meter, ID Pelanggan) |
| `amount_cents` | `bigint` | Modal provider (HPP) dalam sen rupiah |
| `sell_price_cents` | `bigint` | Harga jual ke pengguna dalam sen rupiah |
| `status` | `varchar(20)` | `pending`, `processing`, `success`, `failed`, `refunded` |
| `idempotency_key` | `varchar(64) UNIQUE` | Token pencegah order ganda |
| `provider_ref` | `varchar(100) nullable` | Serial Number (SN) / Tracer ID dari provider |
| `provider_response`| `json nullable` | Raw response payload dari provider |
| `failure_reason` | `text nullable` | Alasan jika transaksi gagal |
| `supplier_id` | `bigint unsigned FK` | Provider upstream yang mengeksekusi |
| `is_failover` | `boolean` | `true` jika dieksekusi oleh jalur cadangan |
| `partner_id` | `bigint unsigned nullable`| Terisi jika transaksi berasal dari mitra Open API |
| `created_at` | `timestamp` | Waktu order (kunci partisi bulanan) |

### B. Tabel `wallets` & `wallet_mutations` (Append-Only)
* **`wallets`:** `user_id`, `balance_cents` (bigint), `held_balance_cents` (dana tertahan/escrow).
* **`wallet_mutations`:** `wallet_id`, `user_id`, `type` (`credit` / `debit`), `amount_cents`, `balance_before_cents`, `balance_after_cents`, `category` (`transaction`, `topup`, `refund`, `adjustment`), `reference_id`, `created_at`.
  > *Catatan Keamanan:* Mutasi saldo bersifat mutlak *immutable*. Tidak boleh ada operasi `UPDATE` atau `DELETE` pada tabel ini.

### D. Tabel `favorites`
- Menyimpan nomor tujuan PPOB berdasarkan pemilik (`user_id`), layanan (`service`), dan provider opsional.
- Kolom utama: `user_id` (FK ke users, cascade delete), `service`, `label` nullable, `customer_number`, `provider_code` (string kosong jika tidak ditentukan), timestamps.
- Unique constraint `user_id + service + provider_code + customer_number` mencegah entri favorit ganda; index `user_id + service + created_at` mendukung daftar per layanan.
- API selalu membatasi baca/perubahan ke user yang terautentikasi.

### E. Tabel `user_notifications` & `user_notification_reads`
- **`user_notifications`:** Menyimpan notifikasi personal (`user_id` terisi, `read_at` per baris) maupun pesan broadcast sistem/promo (`user_id` nullable). Kolom utama: `user_id` (FK nullable, cascade delete), `category` (`notification` | `message`), `type` (`transaction` | `topup` | `security` | `promo` | `system`), `title`, `body`, `meta` (json), `read_at`, timestamps. Index komposit `(user_id, category, id)` dan `(category, id)` mendukung query inkremental `after_id`.
- **`user_notification_reads`:** Mencatat status baca per user untuk pesan broadcast (`user_id`, `notification_id`, `read_at`, unique `user_id + notification_id`).

### C. Tabel Telemetri & Traffic Monitoring
* **`api_traffic_logs`:**
  - `request_id`, `client_type`, `client_id`, `client_name`, `ip_address`, `user_agent`, `method`, `endpoint`, `route_name`, `http_status`, `response_time_ms`, `request_headers` (json), `request_body` (json), `response_headers` (json), `response_body` (json), `error_message`, `created_at`.
* **`supplier_api_logs`:**
  - `transaction_id`, `provider_slug`, `direction` (`OUTBOUND` / `INCOMING_CALLBACK`), `tracer_id`, `action`, `endpoint`, `request_payload` (json), `response_payload` (json), `http_status`, `duration_ms`, `created_at`.
* **`admin_audit_logs`:**
  - `admin_id`, `action`, `target_type`, `target_id`, `changes` (json), `reason`, `ip_address`, `user_agent`, `created_at`.

