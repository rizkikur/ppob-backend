# Alur transaksi PPOB

## Pembelian dan pembayaran pelanggan

1. Klien melakukan verifikasi PIN melalui route keamanan. Saat membuat order lewat `POST /api/v1/transactions`, kirim token pada header `X-Pin-Token`, bersama Bearer token dan `Idempotency-Key`. Body memakai `sku_code`, `customer_number`, serta `inquiry_id` atau `amount` jika berlaku.
2. `routes/api/transactions.php` menerapkan middleware idempotensi sebelum middleware PIN. `TransactionController::store()` mencari produk aktif lalu memanggil `TransactionService::create()`.
3. Service menghitung harga dari katalog, tier, atau inquiry sesuai produk, lalu menyelesaikan routing supplier sebelum membuka transaksi database. Jika routing gagal di tahap ini, debit belum dilakukan.
4. Middleware mencatat `Idempotency-Key` dan hash request sebelum memproses order. Di transaksi database yang sama, service membuat order `PENDING` dan `WalletService` mencatat debit langsung dengan ID order. Setelah commit, `ProcessTransactionJob` dikirim ke named queue. Controller mengembalikan HTTP 201. Pengulangan dengan operasi dan input yang sama mendapat HTTP 409 `IDEMPOTENCY_CONFLICT` beserta respons pertama jika hash tersedia. Operasi atau input berbeda mendapat HTTP 409 `IDEMPOTENCY_PAYLOAD_MISMATCH`. Key lama tanpa hash tetap menghasilkan `IDEMPOTENCY_CONFLICT` tanpa data respons pertama. Respons gagal membatalkan pencatatan key sehingga request dapat diperbaiki dan dicoba lagi.

## Inquiry dan pembayaran pascabayar

`POST /api/v1/inquiry` memanggil supplier melalui `InquiryService` dan menyimpan hasil serta masa berlaku inquiry. TTL mengikuti `ppob.inquiry.expire_minutes`, dengan fallback 10 menit di service. Saat membuat transaksi pascabayar, klien mengirim `inquiry_id`. Service memvalidasi inquiry dan menggunakan nominal tagihan serta biaya admin untuk debit.

## Partner, supplier, dan status akhir

- Jalur partner masuk lewat `routes/partner.php`, lalu membuat order melalui `TransactionService::createForPartner()`. Jalur ini memakai autentikasi partner dan aturan pricing serta routing partner.
- `ProcessTransactionJob` memuat transaksi `PENDING`, mengubahnya menjadi `PROCESSING`, lalu mengirim order ke supplier yang dipilih. Pemilihan supplier cadangan dilakukan sebelum pengiriman order. Status yang belum final dapat ditindaklanjuti melalui callback atau pengecekan status provider.
- `TransactionService::markSuccess()` mengunci baris saat menyimpan keberhasilan. `failAndRefund()` mengunci baris, menyimpan status `FAILED`, lalu mengkreditkan saldo dan mencatat mutasi refund dalam transaksi database. Refund manual punya jalur admin tersendiri.
- Transaksi partner dapat menghasilkan pengiriman webhook keluar. Scheduler menjalankan rekonsiliasi transaksi `PROCESSING` yang stale dan retry pengiriman webhook partner.
- Test utama ada di `tests/Feature/{Transaction,Inquiry,Wallet,Partner,Ppob}/`. Lihat [audit awal](PRODUCTION_REVIEW.md) untuk verifikasi antrean dan konkurensi yang masih diperlukan.
