# TASK: Audit & Perencanaan Fitur API Traffic Monitoring – Laravel PPOB

## 1. KONTEKS PROJECT

Saya memiliki aplikasi PPOB berbasis Laravel yang sudah berjalan dan memiliki alur bisnis serta API yang harus tetap stabil.

Saya ingin menambahkan modul **API Traffic Monitoring** pada halaman Admin untuk memantau seluruh HTTP request yang masuk melalui API.

Fitur ini nantinya mencakup:
- Monitoring seluruh request API masuk.
- Pencatatan request sukses maupun gagal.
- Monitoring response time.
- Monitoring HTTP status code.
- Filter traffic berdasarkan berbagai parameter.
- Detail request dan response.
- Dashboard ringkasan traffic.

Namun, sebelum melakukan implementasi, kamu WAJIB memahami arsitektur dan spesifikasi project yang sudah ada.

## 2. ATURAN UTAMA (WAJIB DIPATUHI)

Prioritas tertinggi adalah menjaga stabilitas sistem yang sudah berjalan.

**DILARANG:**
1. Mengubah business logic transaksi PPOB yang sudah ada.
2. Mengubah alur inquiry, payment, callback, reversal, refund, dan proses transaksi lainnya.
3. Mengubah struktur atau format JSON response API yang sudah digunakan client.
4. Mengubah autentikasi, authorization, signature validation, dan mekanisme keamanan yang sudah berjalan.
5. Mengubah URL endpoint API yang sudah tersedia.
6. Mengubah struktur tabel transaksi yang sudah ada tanpa persetujuan.
7. Melakukan refactoring terhadap kode existing yang tidak berkaitan dengan fitur monitoring.
8. Menghapus atau mengganti middleware existing.
9. Mengubah konfigurasi production tanpa persetujuan.
10. Menginstal package tambahan tanpa alasan teknis yang jelas dan persetujuan.

**WAJIB:**
- Mengikuti coding convention project yang sudah ada.
- Mengikuti struktur folder dan arsitektur existing.
- Menggunakan komponen, helper, service, dan library existing jika relevan.
- Meminimalkan perubahan file existing.
- Memisahkan fitur monitoring dari business logic transaksi.
- Memastikan kegagalan pencatatan log tidak menyebabkan transaksi PPOB gagal.
- Tidak mengasumsikan teknologi atau struktur yang belum ditemukan di repository.

## 3. PHASE 1 — SYSTEM AUDIT (READ ONLY)

Pada tahap ini, JANGAN MELAKUKAN PERUBAHAN KODE.

Lakukan pemeriksaan menyeluruh terhadap:

### A. Laravel Architecture
- Versi Laravel dan PHP.
- Struktur folder project.
- Konfigurasi environment.
- Database connection.
- Pola penggunaan Controller, Model, Service, Repository, dan Middleware.
- Pola penamaan class dan file.
- Exception handling.
- Logging mechanism.

### B. API Architecture
Identifikasi:
- Seluruh API routes.
- Route groups.
- API middleware yang digunakan.
- Authentication mechanism.
- Signature validation.
- API client identification.
- Rate limiting.
- API response standard.
- Exception dan error response handling.

### C. Transaction Flow

Pelajari alur transaksi existing, terutama:
- Inquiry.
- Payment.
- Transaksi pulsa.
- Transaksi paket data.
- PLN.
- E-wallet.
- Callback supplier.
- Transaction status update.

Tujuannya untuk mengetahui titik pencatatan traffic yang aman tanpa mengintervensi proses transaksi.

### D. Database Architecture

Periksa:
- Database engine.
- Struktur tabel existing.
- Naming convention.
- Primary key convention.
- Indexing convention.
- Penggunaan timestamp.
- Volume transaksi jika dapat diketahui.

### E. Background Processing

Periksa apakah project sudah menggunakan:
- Laravel Queue.
- Database Queue / Redis.
- Job Processing.
- Scheduler.
- Existing logging service.

Jangan menambahkan teknologi baru sebelum mengetahui fasilitas yang sudah tersedia.

## 4. PHASE 2 — DESIGN API TRAFFIC MONITORING

Setelah audit selesai, buat rancangan teknis tanpa implementasi terlebih dahulu.

Rancangan minimal mencakup:

### A. Database Design

Usulkan tabel baru bernama `api_traffic_logs` atau nama lain yang sesuai convention project.

Pertimbangkan kolom:

- id
- request_id
- client_id
- ip_address
- method
- endpoint
- http_status
- response_time_ms
- request_body
- response_body
- error_message
- created_at

Kolom tambahan diperbolehkan jika memang dibutuhkan berdasarkan hasil audit.

Ketentuan:
- Jangan mengubah tabel transaksi existing.
- Tentukan indexing yang sesuai kebutuhan filter.
- Pertimbangkan volume data yang besar.
- Pertimbangkan strategi log retention dan penghapusan data lama.
- Evaluasi kebutuhan penyimpanan JSON dan ukuran payload.

### B. Logging Mechanism

Rancang mekanisme pencatatan menggunakan middleware atau pendekatan lain yang paling sesuai dengan arsitektur existing.

Harus mampu mencatat:
- Request sukses.
- Unauthorized (401).
- Forbidden (403).
- Validation Error (422).
- Not Found (404).
- Internal Server Error (500).
- Invalid Signature.
- Request yang gagal sebelum masuk controller, sejauh dapat ditangkap oleh titik integrasi yang dipilih.

Evaluasi apakah pencatatan sebaiknya:
- Synchronous.
- Asynchronous menggunakan Queue.
- Menggunakan mekanisme logging lain.

Pilih berdasarkan kondisi project, bukan asumsi.

Kegagalan logging tidak boleh memengaruhi response atau hasil transaksi.

### C. Security

Terapkan prinsip data minimization.

Jangan menyimpan:
- Password.
- PIN.
- API Secret.
- Authorization Token.
- Access Token.
- Private Key.
- Data autentikasi sensitif.

Request dan response body harus melalui proses sanitasi sebelum disimpan.

Pertimbangkan konfigurasi field yang boleh dan tidak boleh dicatat.

### D. Admin Dashboard

Rancang halaman monitoring menggunakan teknologi frontend yang sudah digunakan project.

Fitur yang direncanakan:

**Dashboard Summary**
- Total Request.
- Successful Request.
- Failed Request.
- Success Rate.
- Average Response Time.
- Request per Minute / Hour.

**Traffic Filter**
- Date Range.
- Client / API Partner.
- Endpoint.
- HTTP Method.
- HTTP Status Code.
- IP Address.
- Response Time.
- Status.

**Traffic Table**
- Timestamp.
- Request ID.
- Client.
- IP Address.
- Method.
- Endpoint.
- HTTP Status.
- Response Time.

**Traffic Detail**
- Request Header (sudah disanitasi).
- Request Body (sudah disanitasi).
- Response Body (sudah disanitasi).
- Error Message.
- Response Time.
- Timestamp.

Pertimbangkan pagination server-side dan optimasi query.

## 5. PHASE 3 — RISK ANALYSIS

Buat analisis risiko sebelum implementasi.

Identifikasi:
- Potensi perubahan urutan middleware.
- Potensi perubahan response API.
- Potensi bottleneck database.
- Dampak logging terhadap response time.
- Potensi kegagalan Queue.
- Potensi penyimpanan payload terlalu besar.
- Risiko kebocoran informasi sensitif.
- Dampak terhadap transaksi dengan volume tinggi.

Berikan mitigasi untuk setiap risiko.

## 6. PHASE 4 — IMPLEMENTATION PLAN

Buat daftar implementasi secara bertahap:

1. Database migration.
2. Model.
3. Logging middleware/service.
4. Sanitization mechanism.
5. Queue/job jika diperlukan.
6. Admin controller.
7. Admin routes.
8. Admin dashboard.
9. Filter dan pagination.
10. Detail traffic.
11. Testing.
12. Retention dan maintenance.

Untuk setiap tahap, sebutkan:
- File baru yang akan dibuat.
- File existing yang perlu diubah.
- Tujuan perubahan.
- Risiko perubahan.
- Dependency dengan tahap lainnya.

Utamakan membuat file baru dibandingkan mengubah file existing.

## 7. PHASE 5 — TESTING STRATEGY

Rancang pengujian untuk memastikan:

- Request normal tetap berjalan.
- Response JSON tidak berubah.
- Inquiry dan payment tetap berjalan.
- Callback supplier tidak terganggu.
- Unauthorized request tercatat.
- Invalid signature tercatat.
- Validation error tercatat.
- Internal server error tercatat.
- Logging failure tidak menggagalkan transaksi.
- Filter dan pagination bekerja.
- Sanitization berjalan dengan benar.
- Tidak terjadi kebocoran data sensitif.

## 8. OUTPUT YANG SAYA INGINKAN

Setelah selesai melakukan audit, berikan laporan dengan format:

1. Existing System Architecture.
2. API Architecture Mapping.
3. Existing Middleware Mapping.
4. Existing Transaction Flow.
5. Database Architecture.
6. Recommended API Traffic Monitoring Architecture.
7. Proposed Database Schema.
8. Security & Sanitization Strategy.
9. Performance Considerations.
10. Risk Analysis.
11. Implementation Plan.
12. List of Files to Create.
13. List of Existing Files to Modify.

Berikan rekomendasi yang konkret dan sesuai kondisi repository, bukan sekadar best practice umum.

## 9. FINAL INSTRUCTION

**PENTING: Ini adalah tahap audit dan perencanaan saja.**

Jangan membuat file baru, mengubah kode, menjalankan migration, mengubah database, atau mengubah konfigurasi project.

Setelah laporan selesai, BERHENTI dan tunggu persetujuan saya.

Implementasi baru boleh dilakukan setelah saya menyetujui rancangan teknis dan daftar perubahan file.

Jika ada informasi yang belum ditemukan atau keputusan arsitektur yang belum jelas, sampaikan secara eksplisit. Jangan membuat asumsi sendiri.