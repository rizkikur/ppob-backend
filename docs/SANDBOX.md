# Sandbox FillBill

Gunakan satu supplier `FillBill Sandbox` untuk pengujian klien. Katalog, operator, SKU, dan nomor uji berasal dari `config/ppob.php` bagian `sandbox`.

| Operator | SKU | Sukses | Gagal | Pending lalu sukses |
| --- | --- | --- | --- | --- |
| Telkomsel | `SBX-TSEL-PULSA` | `081380312000` | `081380312001` | `081380312003` |
| Indosat | `SBX-ISAT-DATA` | `085700000000` | `085700000001` | `085700000003` |
| XL | `SBX-XL-PULSA` | `081700000000` | `081700000001` | `081700000003` |
| PLN | `PLN-SBX-TOKEN`, `PLN-SBX-TAGIHAN` | `12000000001` | `12000000002` | `12000000003` |
| PDAM | `SBX-PDAM-TAGIHAN` | `91000001` | `91000002` | `91000003` |
| BPJS Kesehatan | `SBX-BPJS-TAGIHAN` | `9900000000000001` | `9900000000000002` | `9900000000000003` |
| DANA | `SBX-DANA-OPEN` | `081900000001` | `081900000002` | `081900000003` |

Pembayaran PLN pascabayar, PDAM, dan BPJS diawali inquiry. Nomor pending memberi status sementara saat pembayaran dan sukses saat worker mengecek status. SKU `PLN-SBX-TOKEN` menghasilkan token dummy `1234-5678-9012-3456-7890`.

`SBX-DANA-OPEN` menerima nominal yang dikirim sebagai `amount` dalam satuan sen. Biaya admin fixture Rp1.500. Gunakan `GET /api/v1/products?category=emoney` untuk mengambil SKU.

## Lingkungan untuk klien

1. Siapkan URL aplikasi, database, API key partner, cache, dan antrean yang terpisah dari production. Arahkan koneksi database ke database baru untuk sandbox.
2. Atur `APP_ENV=staging` untuk sandbox klien atau `APP_ENV=local` untuk pengembangan internal. Aktifkan `PPOB_SANDBOX_ENABLED=true`.
3. Jalankan `php artisan migrate` dan `php artisan db:seed --class=SandboxSeeder` pada database sandbox. Seeder menolak database yang sudah berisi supplier lain. Buat akun dan saldo uji melalui alur admin.
4. Untuk pengujian antrean, jalankan worker pada `supplier_sandbox` dan antrean default. Gunakan URL sandbox sebagai base URL klien. URL lokal hanya dapat dipakai dari mesin atau jaringan yang dapat menjangkaunya.

Mode ini membatasi routing PPOB ke simulator tanpa HTTP ke supplier. Production tidak mengaktifkan simulator. Untuk menguji M-Link dev secara nyata, gunakan instance integrasi terpisah dengan `PPOB_SANDBOX_ENABLED=false`, kredensial dev, dan URL HTTPS publik yang meneruskan callback ke `/api/callback/mlink`.

## Performa katalog

Katalog mobile memuat harga satu tier sekaligus dan katalog partner memuat harga khusus partner sekaligus. Keduanya membaca database. Saldo serta pencatatan debit dan kredit juga memakai database. Pengukuran jumlah query dilakukan tanpa mengaktifkan Redis.
