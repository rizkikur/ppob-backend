# CODING_CONVENTION.md — Standar Coding & Konvensi Penulisan

Dokumen ini adalah acuan gaya penulisan kode (*coding style*) untuk memastikan konsistensi, keterbacaan, dan keamanan di seluruh repositori:

---

## 1. Standar Bahasa & Framework

### Antarmuka backoffice

- Gunakan Instrument Sans yang sudah tersedia. Dashboard dan Transaksi memakai judul halaman 30 px, teks pengantar 16 px, serta label filter dan isi tabel 14 px. Pakai angka tabular untuk nominal dan jumlah.
- Tampilkan antrean yang bisa ditindaklanjuti sebelum ringkasan statistik. Tautan antrean harus mencerminkan status yang dihitung.
- Pertahankan kontrol live dan tombol refresh manual. Dashboard dan Daftar Transaksi membuka SSE saat admin mengaktifkan live. Hentikan stream saat meninggalkan halaman atau menyembunyikan tab.
- Tandai hasil tabel dengan `data-transaction-results` agar AJAX mengganti kontainer berdasarkan atribut fungsional.
* **PHP Version:** PHP 8.3+ (Gunakan fitur modern: constructor property promotion, match expressions, typed properties, union types).
* **Framework:** Laravel 13.x.
* **Format Penulisan:** Mengikuti standar PSR-12 dan Laravel Pint.

---

## 2. Aturan Finansial: Value Object `Money`
* **DILARANG:**
  ```php
  // SALAH! Rentan galat pembulatan desimal
  $total = $price * 1.1;
  $wallet->balance = $wallet->balance - $total;
  ```
* **WAJIB:**
  ```php
  // BENAR! Menggunakan Value Object Money berbasis sen (cents)
  $amount = Money::fromRupiah(10000); // 1.000.000 cents
  $formatted = $amount->format();     // "Rp 10.000"
  ```
* Di model Eloquent, gunakan casting:
  ```php
  protected $casts = [
      'amount_cents' => MoneyCast::class,
      'sell_price_cents' => MoneyCast::class,
  ];
  ```

---

## 3. Manipulasi Saldo Dompet
* **DILARANG:** Mengubah saldo dompet langsung dari Controller, Command, atau Job.
* **WAJIB:** Semua perubahan saldo wajib didelegasikan ke `WalletService`:
  ```php
  // Debet saldo saat order transaksi
  $walletService->debit(
      $user,
      $moneyAmount,
      WalletMutation::CATEGORY_TRANSACTION,
      $transaction->id,
      "Pembelian {$product->name}"
  );

  // Kredit saldo saat refund transaksi gagal
  $walletService->credit(
      $user,
      $moneyAmount,
      WalletMutation::CATEGORY_REFUND,
      $transaction->id,
      "Refund dana transaksi #{$transaction->id}"
  );
  ```

---

## 4. Response Controller API
* **DILARANG:** Me-return respon mentah:
  ```php
  return response()->json(['status' => 'ok', 'data' => $data]); // DILARANG
  ```
* **WAJIB:** Menggunakan helper statis `ApiResponse`:
  ```php
  use App\Domain\Shared\Http\ApiResponse;

  return ApiResponse::success($data, 'Data berhasil diambil');
  return ApiResponse::created($transaction, 'Transaksi berhasil dibuat');
  return ApiResponse::error('INSUFFICIENT_BALANCE', 'Saldo tidak mencukupi', 422);
  return ApiResponse::unauthenticated('Token autentikasi tidak valid');
  return ApiResponse::notFound('Produk tidak ditemukan');
  ```

---

## 5. Keamanan & Sanitasi Payload
Saat mencatat log atau menyimpan payload pihak ketiga:
* Gunakan `ApiTrafficSanitizer::sanitizePayload($data)` atau `TransactionService::maskSensitivePayload($data)`.
* Pastikan field rahasia (`password`, `pin`, `otp`, `secret`, `token`, `authorization`) dimaskir menjadi `[REDACTED]`.

