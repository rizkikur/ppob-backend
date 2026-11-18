# TRANSACTION_FLOW.md — Alur Transaksi PPOB & State Machine

Dokumen ini menjelaskan alur siklus hidup (*lifecycle*) transaksi PPOB prabayar, pascabayar, penanganan kegagalan, dan rekonsiliasi.

---

## 1. State Machine Transaksi

```mermaid
stateDiagram-v2
    [*] --> PENDING : 1. User Submit Order & Validasi Idempotency
    PENDING --> PROCESSING : 2. Debet Saldo Dompet (Row Lock) & Dispatch ke Queue Supplier
    
    state PROCESSING {
        [*] --> OutboundSupplier : Hit Provider Upstream
        OutboundSupplier --> WaitCallback : Provider Return PROCESSING / PENDING
        OutboundSupplier --> ImmediateSuccess : Provider Return SUCCESS (Synchronous)
        OutboundSupplier --> ImmediateFail : Provider Return FAILED
    }

    PROCESSING --> SUCCESS : Provider Konfirmasi Sukses + SN Terbit
    PROCESSING --> FAILED : Provider Konfirmasi Gagal (No HP Salah, dsb.)
    
    FAILED --> REFUNDED : Auto-Refund Saldo Dompet Seketika
    SUCCESS --> REFUNDED : Manual Refund oleh Admin via Backoffice
    
    REFUNDED --> [*]
    SUCCESS --> [*]
```

---

## 2. Alur Pembelian Prabayar (Prepaid: Pulsa, Data, Token PLN, E-Wallet)

1. **Client Request:**
   - User memilih SKU produk dan memasukkan nomor tujuan.
   - User memverifikasi PIN melalui security challenge ➡️ menghasilkan `pin_token`.
   - Client mengirimkan:
     `POST /api/v1/transactions` dengan header `Idempotency-Key: {UUID}` dan payload:
     `{ "product_id": 1, "customer_number": "081234567890", "pin_token": "..." }`.

2. **Validasi & Harga:**
   - Sistem memvalidasi `pin_token` (harus valid & belum expired).
   - Harga jual selalu diambil dari database server (`product.sell_price_cents`), harga input dari klien **diabaikan**.

3. **Atomic Balance Lock & Mutation:**
   - Di dalam database transaction:
     ```php
     $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
     ```
   - Cek saldo cukup: jika saldo < harga jual ➡️ throw `BusinessException('INSUFFICIENT_BALANCE', 422)`.
   - Potong saldo dompet & buat record `wallet_mutations` dengan kategori `transaction`.
   - Buat record transaksi di tabel `transactions` dengan status `PENDING`.

4. **Routing Supplier & Circuit Breaker:**
   - `SupplierRoutingService` mencari supplier prioritas utama (misal M-Link).
   - Cek Circuit Breaker: jika M-Link statusnya `OPEN` (gangguan) dan klien mengizinkan failover ➡️ dialihkan ke Digiflazz (failover route).
   - Jika semua provider gangguan ➡️ transaksi langsung gagal dan saldo dikembalikan (*refund*) seketika.

5. **Eksekusi Supplier (Outbound Hit):**
   - Driver gateway (`MLinkGatewayDriver`) mengirim HTTP POST request ke vendor upstream.
   - Waktu hit out `[OUT]`, target URL, dan request payload dicatat ke `supplier_api_logs`.
   - Respon vendor diterima:
     - **Jika Langsung SUKSES:** Status transaksi diubah menjadi `SUCCESS`, simpan Serial Number (SN), kirim respon sukses ke klien.
     - **Jika PROCESSING / PENDING:** Status transaksi diubah menjadi `PROCESSING`, kembalikan respon pending ke klien, dan sistem menunggu notifikasi Webhook Callback dari vendor.
     - **Jika GAGAL:** Transaksi diubah menjadi `FAILED` ➡️ `TransactionService::failAndRefund()` otomatis mengembalikan saldo user 100% dan mencatat mutasi refund.

---

## 3. Alur Pembayaran Pascabayar (Postpaid: PLN Pasca, BPJS, PDAM)

1. **Fase 1: Inquiry Tagihan (`POST /api/v1/inquiry`)**
   - Sistem menembak ke vendor upstream untuk mengecek status tagihan pelanggan.
   - Vendor mengembalikan nama pelanggan, lembar tagihan, nominal pokok, dan biaya admin.
   - Sistem menyimpan data ke tabel `inquiries` dan menerbitkan `inquiry_ref`.

2. **Fase 2: Pembayaran Tagihan (`POST /api/v1/transactions`)**
   - Klien mengirimkan `inquiry_id` yang valid.
   - Sistem memvalidasi nominal pembayaran sama persis dengan hasil inquiry yang belum expired (TTL 15 menit).
   - Saldo didebet sebesar `(nominal pokok + biaya admin)`.
   - Transaksi dibayar ke supplier ➡️ jika sukses, struk/SN diterbitkan.

---

## 4. Penanganan Transaksi Nyangkut (Stale Reconciliation)
* Transaksi berstatus `PROCESSING` yang tidak menerima kabar lebih dari 30 menit otomatis diperiksa oleh background job scheduler:
  ```sh
  php artisan ppob:transactions:reconcile --stale-minutes=30 --auto-resolve
  ```
* Job ini akan melakukan re-query status ke provider:
  - Jika provider menyatakan sukses ➡️ update menjadi `SUCCESS` + simpan SN.
  - Jika provider menyatakan gagal/expired ➡️ update menjadi `FAILED` + auto-refund saldo user.

