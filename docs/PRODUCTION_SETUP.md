# Panduan Setup & Menyalakan Mode Production FillBill (`laravel-project`)

Dokumen ini merangkum langkah setup dan cara menyalakan aplikasi untuk **uji coba mode production di lokal** maupun **deploy di server production** (melengkapi [STAGING.md](STAGING.md)).

---

## 1. Prasyarat Environment

- **PHP:** `^8.3` (`ext-pdo_pgsql` untuk PostgreSQL, `ext-redis` / `predis` untuk Redis, `ext-mbstring`, `ext-openssl`, `ext-curl`)
- **Database:** PostgreSQL (production/staging) atau SQLite (dev cepat)
- **Queue & Cache:** Redis (sangat disarankan di production agar `REDIS_QUEUE_RETRY_AFTER=660` aman untuk job export `timeout=600` detik)
- **Node.js & npm:** Untuk build aset Tailwind/Vite (`npm ci && npm run build`)

---

## 2. Konfigurasi `.env` Production (Checklist Wajib)

Salin `.env.example` (atau `.env.docker.example` jika pakai Docker) ke `.env`, lalu pastikan variabel berikut terisi dengan benar:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-anda.com

# Database (PostgreSQL)
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=fillbill_prod
DB_USERNAME=fillbill
DB_PASSWORD=<password-kuat>

# Queue & Cache (Redis)
QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_QUEUE_RETRY_AFTER=660

# PPOB & Supplier
PPOB_SANDBOX_ENABLED=false
PPOB_SUPPLIER_QUEUES=supplier_mlink
```

> [!IMPORTANT]
> - `REDIS_QUEUE_RETRY_AFTER=660` wajib lebih besar dari `$timeout = 600` pada `ExportTransactionsJob` & `ExportAdminDataJob` agar job export data besar tidak di-requeue di tengah jalan.
> - Jangan pernah menyalakan `APP_DEBUG=true` atau `PPOB_SANDBOX_ENABLED=true` di production.

---

## 3. Setup Awal & Build (Sekali saat Deploy / Update)

Jalankan di direktori `laravel-project/`:

```bash
# 1. Install dependency PHP tanpa dev packages
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction

# 2. Generate key (hanya saat install pertama kali — JANGAN dijalankan ulang jika DB sudah berisi data terenkripsi!)
php artisan key:generate

# 3. Build aset frontend Admin V1 & V2 (Vite + Tailwind)
npm ci
npm run build

# 4. Jalankan migrasi database
php artisan migrate --force --no-interaction

# 5. Pastikan partisi bulanan tabel transactions (PostgreSQL) tersedia
php artisan ppob:partitions:ensure --no-interaction

# 6. Cache konfigurasi, route, dan view untuk performa maksimal
php artisan optimize
```

---

## 4. Menyalakan Service di Production (Wajib Jalan Terus)

Agar transaksi PPOB, callback webhook, dan **Async CSV Export** berjalan tanpa memblokir web server, nyalakan **3 jenis proses** berikut (via Supervisor / systemd / Docker Compose):

### A. Web Server (Nginx + PHP-FPM)
Melayani HTTP/HTTPS menuju `public/index.php`.

### B. Queue Workers
1. **Worker Default & Export & Webhook (`default`, `transactions`):**
   ```bash
   php artisan queue:work redis --queue=default,transactions --sleep=1 --tries=3 --timeout=600
   ```
2. **Worker Supplier PPOB (`PPOB_SUPPLIER_QUEUES`):**
   Cek antrean aktif dengan `php artisan ppob:queue:status`. Contoh untuk M-Link & supplier lain di `config/ppob.php`:
   ```bash
   php artisan queue:work redis --queue=supplier_mlink,supplier_telkomsel,supplier_indosat,supplier_xl,supplier_pln,supplier_pdam --sleep=1 --tries=3 --timeout=90
   ```

### C. Laravel Scheduler (Cron)
Tambahkan 1 baris cron pada user aplikasi (`crontab -e`):
```cron
* * * * * cd /path/to/laravel-project && php artisan schedule:run >> /dev/null 2>&1
```
Scheduler ini menjalankan tugas terjadwal di `routes/console.php`:
- `ppob:webhook:retry` (tiap menit)
- `ppob:health:check` (tiap 5 menit)
- `ppob:transactions:reconcile --stale-minutes=30 --auto-resolve` (tiap 15 menit)
- `ppob:cleanup:tokens --hours=24` (tiap jam)
- `ppob:cleanup:idempotency --days=30` (harian `02:00`)
- `ppob:traffic:prune --days=30` (harian `03:00`)
- `ppob:partitions:ensure` (harian `03:15`)
- `exports:cleanup` (bersihkan file CSV export >24 jam)

---

## 5. Cara Test Simulasi Production di Lokal (Windows / Linux)

Jika ingin menguji perilaku mirip production di laptop lokal (termasuk **Async Export**, **Queue Worker**, dan **Config Cache**) sebelum naik ke server:

1. **Siapkan `.env` lokal** (pastikan `QUEUE_CONNECTION=database` atau `redis`, bukan `sync`, agar job benar-benar masuk antrean).
2. **Build aset & jalankan migrasi:**
   ```bash
   npm run build
   php artisan migrate --force
   php artisan optimize
   ```
3. **Buka 3 terminal terpisah di `laravel-project/`:**
   - **Terminal 1 (Web Server):**
     ```bash
     php artisan serve
     ```
   - **Terminal 2 (Queue Worker):**
     ```bash
     php artisan queue:work --queue=default,transactions,supplier_mlink,supplier_sandbox --tries=3 --timeout=600
     ```
   - **Terminal 3 (Scheduler — opsional untuk uji cron lokal):**
     ```bash
     php artisan schedule:work
     ```
4. **Uji Cepat End-to-End:**
   - Buka `/up` (pastikan status HTTP `200`).
   - Login ke Admin V2 (`/office/v2`), buka menu **Transaksi** atau **Ledger**, lalu klik **Export CSV** → pastikan banner progress muncul (`pending` → `processing` → `completed`) dan file `.csv` terunduh otomatis.
   - Cek `php artisan schedule:list` dan `php artisan queue:failed` (pastikan tidak ada job gagal).
5. **Saat kembali ke mode development biasa**, bersihkan cache optimasi agar perubahan `.env` / route langsung terbaca:
   ```bash
   php artisan optimize:clear
   ```

---

## 6. Opsi Docker Compose (Staging / Production Stack)

Jika menggunakan Docker Compose seperti di [STAGING.md](STAGING.md):

```bash
docker compose --env-file .env.staging -p fillbill-staging up -d db redis
docker compose --env-file .env.staging -p fillbill-staging run --rm app php artisan migrate --force --no-interaction
docker compose --env-file .env.staging -p fillbill-staging run --rm app php artisan optimize
docker compose --env-file .env.staging -p fillbill-staging up -d app web queue supplier-queue scheduler
```
Cek kesehatan container dengan `docker compose ps` dan `php artisan schedule:list`.
