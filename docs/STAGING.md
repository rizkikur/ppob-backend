# Staging integrasi M-Link dev

Jalankan pada checkout terpisah untuk staging. Siapkan URL HTTPS tetap, database PostgreSQL dan Redis staging, serta akun admin, klien, dan kredensial M-Link dev yang berbeda dari production. Uji lokal melalui ngrok sudah menghasilkan callback sukses (order #27) dan callback gagal dengan satu refund meskipun callback diulang (order #28).

## Konfigurasi

Salin `.env.docker.example` ke `.env.staging`, lalu isi `APP_KEY`, `APP_URL`, dan `DB_PASSWORD` khusus staging. Tetapkan pengaturan berikut.

```dotenv
APP_ENV=staging
APP_DEBUG=false
PPOB_ENV_FILE=.env.staging
PPOB_SANDBOX_ENABLED=false
PPOB_SUPPLIER_QUEUES=supplier_mlink
REDIS_QUEUE_RETRY_AFTER=660
```

Pakai port host berbeda jika beberapa stack berbagi VM. Pasang reverse proxy dan TLS pada host yang meneruskan ke port web Compose di loopback. Untuk M-Link dev, daftarkan `https://<host-staging>/api/callback/mlink`. Kalau lingkungan juga dipakai klien untuk simulasi FillBill, gunakan stack lain dengan database dan API key terpisah.

## Mulai stack

Jalankan dari checkout staging. Bangun aset frontend dengan `npm ci` dan `npm run build`.

```sh
docker compose --env-file .env.staging -p fillbill-staging up -d db redis
docker compose --env-file .env.staging -p fillbill-staging run --rm app composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
docker compose --env-file .env.staging -p fillbill-staging run --rm app php artisan migrate --force --no-interaction
docker compose --env-file .env.staging -p fillbill-staging run --rm app php artisan route:cache --no-interaction
docker compose --env-file .env.staging -p fillbill-staging up -d app web queue supplier-queue scheduler
```

Provision akun admin, user QA, dan supplier M-Link dengan kredensial dev. Jika rantai TLS dev memerlukan CA yang belum tersedia di kontainer, pasang PEM tepercaya di staging dan arahkan `PPOB_MLINK_CA_BUNDLE` ke path dalam kontainer. Pertahankan verifikasi sertifikat.

Worker `supplier-queue` menangani pembayaran M-Link. Worker `queue` menangani `default` untuk callback dan status, serta `transactions` untuk fallback. Saat ada supplier aktif lain, cek `php artisan ppob:queue:status` dan tambahkan antreannya ke `PPOB_SUPPLIER_QUEUES`. Queue Redis memiliki waktu reservasi 660 detik agar melampaui timeout ekspor 600 detik pada antrean default.

## Verifikasi

1. Buka `/up` melalui URL HTTPS staging, lalu cek status `queue`, `supplier-queue`, dan `scheduler` dengan `docker compose ps` dan log masing-masing proses.
2. Jalankan `php artisan schedule:list` di kontainer aplikasi. Verifikasi tick scheduler di log, termasuk retry webhook per menit dan rekonsiliasi setiap 15 menit.
3. Uji dua order QA `TS5L3` dari [skenario M-Link](supplier-mlink-integration.md). Order sukses menghasilkan satu debit dan satu SN. Order gagal menghasilkan satu debit dan satu refund. Catat hasil callback dan pastikan antrean selesai tanpa failed job.
