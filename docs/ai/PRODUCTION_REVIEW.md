# Audit awal backend dan performa FillBill

## Penilaian awal

Struktur modular Laravel sudah memberi titik masuk yang jelas untuk API pelanggan, partner, dan admin. Mutasi saldo melalui `WalletService`, transaksi database, job per supplier, audit log, dan jadwal rekonsiliasi menyediakan fondasi operasional. Status kesiapan production masih terbuka sampai jalur transaksi, deployment, dan kapasitas diuji pada konfigurasi yang menyerupai production.

Baseline 2026-12-01 memakai PHP 8.3.35, Laravel 13.33.0, dan SQLite in-memory. Perintah `php vendor/bin/phpunit --fail-on-risky` meluluskan 425 tes (5.123 assertion) tanpa kegagalan, error, atau status risky. Perbaikan mencakup validasi OTP lokal, fixture dan route tes API traffic, ekspektasi format rupiah, dan capture stream SSE. Hasil pengujian PostgreSQL terisolasi tercatat di bagian terkait.

## Prioritas verifikasi

| Area | Bukti dari repo | Yang perlu diverifikasi |
| --- | --- | --- |
| Route cache | Nama callback versi API dipisahkan dengan prefiks nama `api.v1.`. `php artisan route:cache` berhasil dan keempat URL callback mencapai handler yang sama dengan cache aktif. | Jalankan route cache pada konfigurasi staging dan verifikasi URL callback dari jaringan supplier. |
| Antrean dan commit | `TransactionService::create()` dan `createForPartner()` dispatch job di dalam transaksi database. Konfigurasi Redis memakai `after_commit=false`. | Dengan worker terpisah, uji apakah job bisa diambil sebelum transaksi terlihat. Uji rollback, retry, dan satu debit per order. |
| Idempotensi paralel | Middleware mencatat key dengan unique constraint sebelum menjalankan handler. Pada PostgreSQL 16.3 lokal, dua request paralel pada masing-masing jalur mobile dan partner menghasilkan satu order, satu debit, satu job, dan satu panggilan ke supplier simulasi. Respons kedua HTTP 409 merujuk ke ID order pertama. | Ulangi di staging dengan worker dan infrastruktur deployment yang dipakai. |
| Operasi worker | `config/horizon.php` mendefinisikan supervisor. Dependensi aplikasi tidak mendeklarasikan `laravel/horizon`. Scheduler mendaftarkan rekonsiliasi, retry webhook, dan cleanup. | Konfirmasi worker yang dipakai deployment, cakupan antreannya, timeout dan retry, backlog, scheduler, serta pemulihan setelah restart. |
| Database dan deployment | Suite default memakai SQLite. Migrasi punya cabang PostgreSQL untuk partisi transaksi. | Jalankan migrasi dan test finansial pada database target, termasuk locking, callback berulang, rekonsiliasi, dan restore backup. Verifikasi pengaturan proxy, cache, queue, dan logging di staging. |

## Dugaan sumber lambat dan cara mengukurnya

| Menu atau aksi | Yang terlihat di kode atau konfigurasi lokal | Pengukuran |
| --- | --- | --- |
| Dashboard dan Daftar Transaksi | View membuka koneksi SSE. Kedua controller membaca cache dalam loop tiap 250 ms, dengan durasi default 25 detik dan batas khusus 1 detik untuk CLI server Windows. Cache lokal berbasis database. | Di Network tab, ukur TTFB navigasi terpisah dari stream. Bandingkan dengan tab stream ditutup dan dengan server yang mendukung request paralel. |
| Buat transaksi atau mulai export | Queue lokal memakai `sync`. Pekerjaan job dapat berjalan dalam request, termasuk panggilan supplier untuk transaksi. | Pisahkan waktu request dan durasi job. Ulangi dengan antrean lokal dan worker yang mendengarkan nama queue terkait, memakai supplier mock. |
| Inquiry | `InquiryService` memanggil supplier dalam request. | Catat waktu supplier dan bandingkan mock dengan sandbox yang disetujui. |
| Dashboard ringkasan dan Finance | Dashboard memakai cache TTL 10–60 detik. Finance menjalankan agregasi dan filter tanggal di request. | Catat jumlah dan durasi query saat cache dingin dan hangat. Untuk query dominan, cek execution plan dengan data yang representatif. |
| API umum | Middleware membaca dan menyaring payload sebelum menjadwalkan insert sesudah respons. Logging supplier melakukan insert di jalur pemanggil. | Pisahkan waktu sanitasi, insert, dan penggunaan worker. Bandingkan TTFB dan throughput. |

Untuk setiap menu yang dikeluhkan, catat route, volume data, mode server, queue, cache, TTFB, durasi penuh, dan jumlah query. Ulangi pada kondisi yang sama sebelum dan sesudah perubahan. Penelusuran ini menemukan kandidat bottleneck dari kode dan konfigurasi lokal. Latensi aktual di browser dan kapasitas production masih perlu diukur.

## Detail Transaksi

- SN memakai accessor `Transaction::serial_number`. Produk kategori `token_listrik` memakai label Token PLN di detail dan struk.
- Log klien dicocokkan lewat identitas pengguna atau partner, endpoint transaksi, dan ID persis pada respons. Log supplier mengutamakan ID transaksi. Log lama tanpa ID hanya dicocokkan memakai supplier dan referensi provider yang sama. Detail menampilkan hingga 20 entri terbaru per kelompok dan menyaring kredensial saat render.
- M-Link mencatat request pembayaran, respons atau kegagalan koneksi, serta callback yang terkait. Mode simulasi diberi label. Jalur yang belum menghasilkan log terstruktur akan menampilkan keadaan kosong. Untuk respons yang bukan JSON, detail menampilkan metadata log saja.
- Callback M-Link memakai `req_id` untuk mencocokkan transaksi supplier. Status akhir dan refund mengikuti hasil `CekStatus`, dengan HTTPS dan verifikasi sertifikat. Uji callback, worker status, dan koneksi HTTPS ke supplier di staging.
- Timeout, respons yang belum meyakinkan, dan status M-Link `011` (order belum ditemukan) mempertahankan `PROCESSING`. Job status, re-query admin, dan rekonsiliasi menggunakan supplier yang ditetapkan. Refund otomatis mengikuti kegagalan definitif. Test memakai HTTP fake dan database suite lokal.

## Persetujuan top-up manual

Dua proses PHP terpisah diuji pada PostgreSQL 16.3 lokal yang baru dimigrasikan. Kedua proses teramati menunggu penguncian tiket yang sama. Setelah lock dilepas, keduanya menerima status `paid`, saldo dummy berubah dari Rp100.000 menjadi Rp350.000 untuk tiket Rp250.000, dan tercatat satu mutasi kredit serta satu audit persetujuan. Uji lokal ini menjalankan `AdminFinanceService::approveTopup()` langsung.

## Refund dan rekonsiliasi

- PostgreSQL 16.3 lokal menunjukkan dua job status yang menunggu lock transaksi yang sama hanya menghasilkan satu refund dari kegagalan supplier definitif.
- Job yang dipicu callback M-Link dan cek status admin yang berjalan bersamaan menghasilkan status `SUCCESS` serta token PLN yang sama, dengan nol refund.
- Gangguan koneksi saat pengiriman mempertahankan `PROCESSING` dan nol refund. Rekonsiliasi yang kemudian menerima konfirmasi sukses menyimpan token PLN.
- Saat transaksi masih `PROCESSING`, gunakan Cek Status ke Supplier. Refund manual dan perubahan status manual dari status tersebut diblokir. Skenario di atas memakai database terisolasi dan supplier simulasi.

## Cek rilis di staging

QA Routing lokal di port `8000` memakai `fillbill_routing_qa` dengan dua SKU pulsa untuk M-Link Dev dan delapan SKU simulasi untuk Development. Port `8001` memakai `fillbill_qa` khusus Development untuk Flutter, mockup klien, dan uji beban. Port `8002` dipensiunkan dan `fillbill_mlink_dev` disimpan sebagai arsip. PHPUnit PostgreSQL memakai `fillbill_qa_test`. [Panduan profil QA](../STAGING.md#dua-profil-qa-lokal)

Cek langsung M-Link Dev dari laptop meluluskan `Balance` dan `ProductInquiry`. Upstream mengembalikan 243 produk. Satu pembelian QA langsung lewat driver untuk `TS10L3` menghasilkan `success`, RC `000`, dan nomor seri. Pemeriksaan ini mengonfirmasi koneksi dan respons supplier. Pengujian melalui API FillBill, worker, ledger, dan callback masuk merupakan verifikasi terpisah.

Smoke test lokal memakai route cache aktif, PostgreSQL sementara, queue database, dan respons supplier simulasi. HTTP 201 membuat satu job di `supplier_mlink`. Worker mengubah transaksi PLN dummy menjadi `PROCESSING`. Callback HTTP 200 menjadwalkan pengecekan pada queue `default`. Worker menyelesaikan transaksi menjadi `SUCCESS` dengan token PLN, satu debit, dan nol failed job.

Image Docker menjalankan PHP-FPM secara default. [Panduan staging](../STAGING.md) memakai Compose untuk menjalankan web, worker supplier, worker callback, dan scheduler sebagai proses terpisah dengan satu konfigurasi staging.

- Gunakan `php artisan ppob:queue:status` untuk melihat nama antrean supplier di database staging. Perintah itu memeriksa pemetaan konfigurasi. Verifikasi proses worker dan antrean yang benar-benar dilayaninya.
- Untuk M-Link, worker pembayaran mendengarkan `supplier_mlink`. Worker callback dan pengecekan status mendengarkan antrean default dari koneksi queue terpilih. Jalankan worker untuk setiap antrean supplier aktif. Laravel Horizon belum menjadi dependensi aplikasi.
- Jadwalkan `php artisan schedule:run` setiap menit. `php artisan schedule:list` menampilkan retry webhook partner setiap menit dan rekonsiliasi setiap 15 menit. Cek log eksekusi dan backlog di staging.
- Di sandbox supplier, jalankan satu transaksi dummy dari pembelian hingga callback dan pengecekan status. Cocokkan ID transaksi, satu debit, satu panggilan pembayaran supplier, dan hasil akhir.
