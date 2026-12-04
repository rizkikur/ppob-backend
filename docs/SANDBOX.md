# Sandbox FillBill

Gunakan profil **Development** dengan satu supplier bernama **Development** dan kode `fillbill_sandbox` untuk mockup klien, Flutter, dan uji beban. Katalog, operator, SKU, dan nomor uji berasal dari `config/ppob.php` bagian `sandbox`. Profil lokal memakai database `fillbill_qa`, terpisah dari M-Link Dev dan PHPUnit. Lihat [peta profil QA](STAGING.md#dua-profil-qa-lokal).

| SKU | Sukses | Gagal | Pending | Pending → callback gagal | Pending → callback sukses |
| --- | --- | --- | --- | --- | --- |
| `SBX-TSEL-PULSA` | `081380312000` | `081380312001` | `081380312004` | `081380312005` | `081380312003` |
| `SBX-ISAT-DATA` | `085700000000` | `085700000001` | `085700000004` | `085700000005` | `085700000003` |
| `SBX-XL-PULSA` | `081700000000` | `081700000001` | `081700000004` | `081700000005` | `081700000003` |
| `PLN-SBX-TOKEN`, `PLN-SBX-TAGIHAN` | `12000000001` | `12000000002` | `12000000004` | `12000000005` | `12000000003` |
| `SBX-PDAM-TAGIHAN` | `91000001` | `91000002` | `91000004` | `91000005` | `91000003` |
| `SBX-BPJS-TAGIHAN` | `9900000000000001` | `9900000000000002` | `9900000000000004` | `9900000000000005` | `9900000000000003` |
| `SBX-DANA-OPEN` | `081900000001` | `081900000002` | `081900000004` | `081900000005` | `081900000003` |

Pembayaran PLN pascabayar, PDAM, BPJS, dan DANA open amount diawali inquiry. Semua nomor pada matriks bisa melewati inquiry yang diwajibkan agar pembayaran gagal dapat diuji terpisah. Untuk menguji inquiry ditolak, gunakan nomor dengan format valid yang tidak tercantum pada matriks. SKU `PLN-SBX-TOKEN` menghasilkan token dummy `1234-5678-9012-3456-7890`.

Skenario pending tetap `PROCESSING`. Skenario callback dijadwalkan 10 detik setelah pembayaran diproses pada antrean `supplier_sandbox` dan memakai transisi status serta refund standar FillBill. Jalankan queue asinkron seperti database atau Redis agar jeda terlihat. Flutter membaca status terbaru dari endpoint detail transaksi biasa.

## Berpindah profil di Flutter

- Simpan dua base URL Laravel yang dikonfigurasi oleh tim, misalnya `http://10.0.2.2:8000` untuk Development dan `http://10.0.2.2:8001` untuk M-Link Dev jika memakai emulator Android dan port lokal tersebut. Gunakan endpoint `/api/v1` pada keduanya. M-Link Dev memakai koneksi upstream dari Laravel.
- Saat berganti profil, login ulang atau pindah ke token yang disimpan khusus profil tersebut, lalu muat ulang katalog. SKU Development dan M-Link Dev dapat berbeda.
- Flutter dapat mengambil matriks aktif lewat `GET /api/v1/products/sandbox-scenarios` dengan token Sanctum. Respons berisi `data.products`, `requires_inquiry`, `scenarios` dan `data.callback_delay_seconds`. Profil lain mengembalikan HTTP 404 untuk endpoint ini. Admin V2 menampilkan tabel yang sama dari konfigurasi pada **Produk & Harga → Development · Nomor dan ID uji Flutter**.

`SBX-DANA-OPEN` menerima nominal yang dikirim sebagai `amount` dalam satuan sen. Biaya admin fixture Rp1.500. Gunakan `GET /api/v1/products?category=emoney` untuk mengambil SKU.

## Lingkungan untuk klien

1. Siapkan URL aplikasi, database, API key partner, cache, dan antrean yang terpisah dari production. Arahkan koneksi database ke database baru untuk sandbox.
2. Atur `APP_ENV=staging` untuk sandbox klien atau `APP_ENV=local` untuk pengembangan internal. Aktifkan `PPOB_SANDBOX_ENABLED=true`.
3. Jalankan `php artisan migrate` dan `php artisan db:seed --class=SandboxSeeder` pada database sandbox. Seeder menolak database yang sudah berisi supplier lain. Buat akun dan saldo uji melalui alur admin.
4. Untuk pengujian antrean, jalankan `php artisan queue:work --queue=supplier_sandbox,default` dengan konfigurasi profil Development. Gunakan URL Laravel Development sebagai base URL klien. URL lokal hanya dapat dipakai dari mesin atau jaringan yang dapat menjangkaunya.

Mode ini membatasi routing PPOB ke simulator tanpa HTTP ke supplier. Production tidak mengaktifkan simulator. Untuk menguji M-Link dev secara nyata, gunakan instance integrasi terpisah dengan `PPOB_SANDBOX_ENABLED=false`, kredensial dev, dan URL HTTPS publik yang meneruskan callback ke `/api/callback/mlink`.

## Performa katalog

Katalog mobile memuat harga satu tier sekaligus dan katalog partner memuat harga khusus partner sekaligus. Keduanya membaca database. Saldo serta pencatatan debit dan kredit juga memakai database. Pengukuran jumlah query dilakukan tanpa mengaktifkan Redis.
