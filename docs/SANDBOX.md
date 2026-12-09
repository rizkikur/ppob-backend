# Sandbox FillBill

Gunakan profil **Development** di port `8001` dengan supplier Development (`fillbill_sandbox`) untuk mockup klien, Flutter, dan uji beban. Katalog, operator, SKU, dan nomor uji berasal dari `config/ppob.php` bagian `sandbox`. Profil ini memakai database `fillbill_qa` yang terpisah dari QA Routing dan PHPUnit. Lihat [peta profil QA](STAGING.md#dua-profil-qa-lokal).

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

- Untuk emulator Android, gunakan `http://10.0.2.2:8001/api/v1` untuk mockup Development dan `http://10.0.2.2:8000/api/v1` untuk QA Routing. Pada browser desktop, gunakan `http://localhost:8001/api/v1` untuk mockup.
- Saat berganti profil, login ulang atau pindah ke token yang disimpan khusus profil tersebut, lalu muat ulang katalog. Di QA Routing, SKU `TSEL5K` dan `TSEL10K` memilih M-Link Dev. SKU pada tabel di atas memilih Development.
- Flutter dapat mengambil matriks aktif lewat `GET /api/v1/products/sandbox-scenarios` dengan token Sanctum. Respons berisi `data.products`, `requires_inquiry`, `scenarios` dan `data.callback_delay_seconds`. Profil dengan simulator mati mengembalikan HTTP 404. Admin V2 menampilkan tabel yang sama dari konfigurasi pada **Produk & Harga → Development · Nomor dan ID uji Flutter**.

`SBX-DANA-OPEN` menerima nominal yang dikirim sebagai `amount` dalam satuan sen. Biaya admin fixture Rp1.500. Gunakan `GET /api/v1/products?category=emoney` untuk mengambil SKU.

## Lingkungan untuk klien

1. Siapkan URL aplikasi, database, API key partner, cache, dan antrean yang terpisah dari production. Arahkan koneksi database ke database baru untuk sandbox.
2. Atur `APP_ENV=staging` untuk sandbox klien atau `APP_ENV=local` untuk pengembangan internal. Aktifkan `PPOB_SANDBOX_ENABLED=true`.
3. Jalankan `php artisan migrate` dan `php artisan db:seed --class=SandboxSeeder` pada database sandbox. Seeder menolak database yang sudah berisi supplier lain. Buat akun dan saldo uji melalui alur admin.
4. Untuk pengujian antrean, jalankan `php artisan queue:work --queue=supplier_sandbox,default` dengan konfigurasi profil Development. Gunakan URL Laravel Development sebagai base URL klien. URL lokal hanya dapat dipakai dari mesin atau jaringan yang dapat menjangkaunya.

Sandbox klien membatasi routing PPOB ke simulator. Untuk integrasi M-Link Dev di laptop, gunakan QA Routing di port `8000` dengan kredensial dev. Pengujian callback masuk memerlukan URL HTTPS publik yang meneruskan ke `/api/callback/mlink`.

## Performa katalog

Katalog mobile memuat harga satu tier sekaligus dan katalog partner memuat harga khusus partner sekaligus. Keduanya membaca database. Saldo serta pencatatan debit dan kredit juga memakai database. Pengukuran jumlah query dilakukan tanpa mengaktifkan Redis.
