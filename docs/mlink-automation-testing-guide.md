# Panduan Lengkap Automation Test Supplier M-Link Gateway

Dokumen ini berisi panduan teknis operasional untuk pengujian otomatis (*automation testing*) integrasi supplier **M-Link Gateway (H2H-JSON V.1.0)**, daftar perintah CLI Artisan, daftar nomor pengujian QA, standarisasi ID referensi (`req_id`), dan tata cara pemantauan log transaksi.

---

## 1. Daftar Perintah CLI Artisan (`ppob:test-mlink`)

Gunakan command `php artisan ppob:test-mlink` untuk menjalankan pengujian otomatis dengan output tabel interaktif langsung di terminal:

```bash
# 1. Uji seluruh skenario M-Link dalam Mode Simulasi QA Sandbox (Default)
php artisan ppob:test-mlink

# 2. Hit HTTP sungguhan secara live/real-time ke endpoint server M-Link
php artisan ppob:test-mlink --live

# 3. Filter pengujian per kategori produk tertentu:
php artisan ppob:test-mlink --scenario=pulsa      # Uji seluruh nomor pulsa GSM
php artisan ppob:test-mlink --scenario=pln        # Uji seluruh nomor PLN Token
php artisan ppob:test-mlink --scenario=ewallet    # Uji seluruh akun E-Wallet
php artisan ppob:test-mlink --scenario=balance    # Uji cek saldo & ambil pricelist
php artisan ppob:test-mlink --scenario=catalog    # Uji tarik katalog produk

# 4. Kombinasi live hit dengan filter kategori:
php artisan ppob:test-mlink --live --scenario=pulsa
php artisan ppob:test-mlink --live --scenario=pln
php artisan ppob:test-mlink --live --scenario=ewallet
```

---

## 2. Parameter & Mode Pengujian

| Opsi / Flag | Deskripsi | Default |
| :--- | :--- | :--- |
| `--live` | Mengirim HTTP request POST nyata ke endpoint M-Link Gateway lengkap dengan HMAC-SHA256 signature. | `false` (Mode Simulasi) |
| `--scenario` | Membatasi skenario yang diuji: `all`, `pulsa`, `pln`, `ewallet`, `balance`, `catalog`. | `all` |

> [!NOTE]
> **Mode Simulasi (`default`)** cocok digunakan untuk pipeline CI/CD lokal tanpa koneksi internet dan tanpa memotong deposit saldo M-Link.  
> **Mode Live (`--live`)** digunakan untuk memvalidasi koneksi langsung ke server development / production M-Link.

---

## 3. Daftar Nomor Pengujian & Unit Test Skenario (Sandbox M-Link)

Berdasarkan dokumen resmi QA M-Link Gateway, berikut daftar nomor uji coba yang dieksekusi otomatis:

### A. Pulsa GSM (`TS10L3` & `TS5L3`)
| Nomor Tujuan | Produk | Skenario | Ekspektasi Status | RC | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `081380312000` | `TS10L3` | Transaksi Sukses Langsung | `SUCCESS` | `000` | Menerbitkan Serial Number (`0041000180894618`) |
| `081380312001` | `TS10L3` | Gagal - Nomor Salah | `FAILED` | `007` | Respon: *Nomor tidak ditemukan* |
| `081380312002` | `TS10L3` | Gagal - Gangguan Biller | `FAILED` | `023` / `006` | Respon: *Gagal Biller* (Trigger failover) |
| `081380312003` | `TS10L3` | Transaksi Pending | `PENDING` | `030` | Respon: *Transaction PENDING* |
| `081380312000` | `TS5L3` | Pending &rarr; Sukses via Webhook | `SUCCESS` | `000` | Update status saat callback diterima |
| `081380312001` | `TS5L3` | Pending &rarr; Gagal via Webhook | `FAILED` | `007` | Update status gagal saat callback diterima |

### B. PLN Token Prabayar (`PLN20`)
| No. Meter / ID Pel | Aksi | Skenario | Ekspektasi Status | RC | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `12000000001` | Query & Topup | Query Sukses & Topup Sukses | `SUCCESS` | `000` | Terbit Token PLN & kWh (`3797-4760-0161-1083-4669`) |
| `12000000002` | Query & Topup | Query Sukses & Topup Pending | `PENDING` | `030` | Topup berstatus pending menunggu callback |
| `12000000005` | Query & Topup | Query Sukses & Topup Gagal | `FAILED` | `011` / `006` | Query tembus, namun topup gagal di biller |
| `12000000000` | Query | Query Gagal - Nomor Salah | `FAILED` | `007` | Respon: *Nomor meter tidak ditemukan* |
| `12000000003` | Query | Query Gagal - Timeout | `FAILED` | `003` | Respon: *Internal Processing Timeout* |
| `12000000004` | Query | Query Gagal - Gangguan Biller | `FAILED` | `023` / `006` | Respon: *Gagal koneksi biller* |

### C. E-Wallet (`DNAP`)
| Nomor Pelanggan | Nominal | Skenario | Ekspektasi Status | RC | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `081380312000` | Rp 20.000 | Inquiry & Pay Sukses | `SUCCESS` | `000` | Akun: `DANA Top Up DUMXX 000` |
| `081380312001` | Rp 20.000 | Payment Gagal - Akun Salah | `FAILED` | `007` | Respon: *Akun tidak valid / gagal* |
| `081380312000` | Rp 5.000 | Pending &rarr; Sukses via Webhook | `PENDING` | `030` | Delay callback ±5 detik |
| `081380312003` | Rp 5.000 | Pending &rarr; Gagal via Webhook | `PENDING` | `030` | Delay callback ±5 detik |

---

## 4. Standarisasi Generator ID Transaksi (`ReferenceGenerator`)

Untuk memenuhi batasan teknis M-Link Gateway (**maksimal 20 karakter** untuk `req_id`) dan menghindari error `Max. length for req_id is 20 char`, sistem menggunakan generator terpusat:

📁 **`App\Domain\Shared\Services\ReferenceGenerator`**

### Struktur Karakter (Tepat 20 Karakter):
```
[PREFIX (3 char)] + [TIMESTAMP MIKRODETIK (13 char)] + [MONOTONIC SEQUENCE (4 digit: 0000-9999)]
Contoh: TRX261026031117470001 (20 karakter)
```

### Cara Pemanggilan:
```php
use App\Domain\Shared\Services\ReferenceGenerator;

// 1. Generate ID Alfanumerik per kategori
$trxId = ReferenceGenerator::generate('TRX'); // TRX261026031117470001
$plnId = ReferenceGenerator::generate('PLN'); // PLN261026031117470002
$ewId  = ReferenceGenerator::generate('EW');  // EW261026031117470003

// 2. Format 20 Digit Angka Murni (Untuk SNAP BI / Maybank)
$bankRef = ReferenceGenerator::generate('', numericOnly: true); // 17929833693559430001

// 3. Normalisasi ID Eksternal / Idempotency Key Panjang (> 20 char)
$safeReqId = ReferenceGenerator::ensureValid($longUuid); // Otomatis dipotong jadi <= 20 char unik
```

---

## 5. Lokasi Log & Pemantauan Request

Metadata HTTP request dan respons M-Link dicatat pada channel log aplikasi:
📁 **`storage/logs/laravel-YYYY-MM-DD.log`**

Informasi yang dicatat meliputi:
- **Action**: `Balance`, `ProductInquiry`, `TopupRequest`, `PLNPrepaidQuery`, `PLNPrepaidTopup`, `eWalletQuery`, `eWalletPayment`, `CekStatus`
- **URL Endpoint**: `https://api.m-link.id:7771/json`
- **Client ID & Req ID**: `rizki_dev` dan ID referensi unik
- **Status HTTP**: Metadata respons untuk pemeriksaan koneksi
- **Payload outbound dan callback**: Tersimpan pada `supplier_api_logs` setelah sanitasi oleh `ApiTrafficSanitizer`. Gunakan referensi request atau transaksi untuk penelusuran.

Contoh pencarian log di terminal:
```powershell
$log = Get-ChildItem storage/logs -Filter 'laravel-*.log' |
  Sort-Object Name -Descending | Select-Object -First 1
if ($log) { Get-Content -LiteralPath $log.FullName -Tail 50 }
```

---

## 6. Pengujian Webhook Callback di Lingkungan Lokal

Karena development berjalan di `localhost`, server M-Link tidak dapat mengirim callback HTTP langsung tanpa tunneling.

### Langkah Setup Callback Live:
1. Jalankan tunnel port lokal Anda (misal menggunakan Ngrok):
   ```bash
   ngrok http 8000
   ```
2. Salin URL publik Ngrok yang dihasilkan, contoh:
   ```
   https://xyz123.ngrok-free.app
   ```
3. Buka dashboard web panel **M-Link Developer / Merchant**:
   - Daftarkan URL callback: `https://xyz123.ngrok-free.app/api/callback/mlink`
   - Pastikan webhook secret key di database / config sama dengan portal M-Link.
4. Setiap transaksi `PENDING` (seperti `TS5L3` atau `081380312003`) akan otomatis ditembak oleh server M-Link ke endpoint tersebut.

---

## 7. Eksekusi PHPUnit Automated Test Suite

Untuk verifikasi otomatis sebelum deploy atau di pipeline CI/CD:

```bash
# Jalankan test suite integrasi skenario M-Link
php vendor/bin/phpunit tests/Feature/Ppob/MLinkScenarioAutomationTest.php

# Jalankan unit test driver M-Link
php vendor/bin/phpunit tests/Unit/Ppob/MLinkGatewayDriverTest.php

# Jalankan unit test generator ID referensi
php vendor/bin/phpunit tests/Unit/Shared/ReferenceGeneratorTest.php

# Jalankan seluruh test suite M-Link sekaligus
php vendor/bin/phpunit tests/Unit/Shared/ReferenceGeneratorTest.php tests/Unit/Ppob/MLinkGatewayDriverTest.php tests/Feature/Ppob/MLinkScenarioAutomationTest.php
```
