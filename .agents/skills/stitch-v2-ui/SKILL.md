---
name: stitch-v2-ui
description: >-
  Token-efficient workflow, Stitch Screen ID mapping, and V2 Blade component reference
  for building or updating Admin Web V2 (Stitch UI/UX) views in FillBill Laravel.
  Use whenever creating, updating, or auditing resources/views/admin/v2/ or Admin V2 routes/controllers.
---

# Admin Web V2 (Stitch UI/UX) Reference & Workflow

## 1. Stitch Project & Screen ID Map (Skip `list_projects` / `list_screens`)

- **Project**: `PPOB Enterprise Admin Portal`
- **Project ID**: `projects/3739807066248698622`

| Modul | Judul Screen Stitch | Screen Resource Name |
| :--- | :--- | :--- |
| **Dashboard** | Dashboard Operasional | `projects/3739807066248698622/screens/65454d55b69b4ba7b6af8cd9db892f39` |
| **Dashboard** | Dashboard Operasional (Dark Mode) | `projects/3739807066248698622/screens/83523273831845838b07e41cc8dad53e` |
| **Transaksi** | Semua Transaksi | `projects/3739807066248698622/screens/47440113d6994d2cbc871c3fdb022929` |
| **Transaksi** | Semua Transaksi (Dark Mode) | `projects/3739807066248698622/screens/55b2fe8f28504cc68c941da015a44a26` |
| **Transaksi** | Detail Transaksi | `projects/3739807066248698622/screens/0db0b174e0d0476fa40b13ae6ec1a7f2` |
| **Transaksi** | Detail Transaksi (Dark Mode) | `projects/3739807066248698622/screens/789567bd04b14a4fb41f646ffa069900` |
| **Keuangan** | Ringkasan Saldo | `projects/3739807066248698622/screens/694ec545e79040d0a29606600ddc36c3` |
| **Keuangan** | Daftar Ledger | `projects/3739807066248698622/screens/2e4fc8e596da40069c888de6f9d82ce5` |
| **Keuangan** | Detail Ledger | `projects/3739807066248698622/screens/16569d3443124425ba10d9ed7a972c34` |
| **Keuangan** | Penyesuaian Saldo | `projects/3739807066248698622/screens/90dde4622188436faf3ff3295df8188f` |
| **Keuangan** | Persetujuan Checker - Penyesuaian Saldo | `projects/3739807066248698622/screens/ef15f98f177c49c8800ad97d03b065ce` |
| **Keuangan** | Notifikasi Sukses Persetujuan Checker | `projects/3739807066248698622/screens/9d68ae91021e4740a7f17afb3e29ebf1` |
| **Keuangan** | Detail Jurnal Ledger Pasca Approval Checker | `projects/3739807066248698622/screens/ef8865ddce434a8bb519672f2085f7af` |
| **Keuangan** | Cetak Bukti Pemotongan Saldo & Jurnal Ledger | `projects/3739807066248698622/screens/8e7eaaaf592a4b2e91cf3b19c4d95a9e` |
| **Produk** | Daftar Harga | `projects/3739807066248698622/screens/16ef027379ec435496c1eea8bf71749f` |
| **Produk** | Detail / Edit Harga | `projects/3739807066248698622/screens/97e57e6b6ba5456c975758bbce1ff9f4` |
| **Produk** | Aturan Harga | `projects/3739807066248698622/screens/daf7f25d9f4a416087e02de1934ce591` |
| **Produk** | Riwayat Perubahan Harga | `projects/3739807066248698622/screens/3ecbe5b19de74d748ed3209c94427271` |

---

## 2. Daftar Komponen V2 & JS Helpers (Skip Reading Component Files)

### Blade Components (`resources/views/components/admin/v2/`)

1. **Layout Utama**: `<x-admin.v2.layouts.app title="..." pageTitle="..." pageSubtitle="...">`
   - Sudah termasuk sidebar V2, topbar global search (`v2:global-search`), toggle dark/light mode, dan **Seamless Navigation** (`window.Seamless.navigateTo`).
   - Tambahkan `data-no-seamless` pada link download/export CSV atau link yang keluar dari prefix `/v2`.
2. **Dropdown Stitch (Alpine)**: `<x-admin.v2.select>`
   - Props: `id`, `name`, `label`, `placeholder`, `value`, `defaultValue` (`''`), `options` (`[['value' => ..., 'label' => ...]]`), `searchable` (`true`/`false`), `includeBlank` (`true`/`false`).
   - Event: memancarkan `v2-select-change` dengan `$event.detail = { name, value }`.
   - **Wajib** dipakai untuk semua dropdown filter/form V2 (dilarang `<select>` native).
3. **Kalender Rentang Tanggal**: `<x-admin.v2.date-range :startDate="$curStart" :endDate="$curEnd" :maxDays="31" />`
   - Event: memancarkan `v2-date-range-change` dengan `$event.detail = { start, end }`.
   - Default `maxDays` = `31` hari.

### Alpine Helpers (`resources/js/app.js`)

- `ajaxTable(baseUrl)` — menyediakan `isFetching`, `tableError`, `submitFilter()`, `resetFilter()`, `handleTableClick($event)` (untuk paginasi), serta memancarkan `v2-table-updated` `{ url }`.
- Membutuhkan `x-ref="filterForm"` pada `<form>` dan `x-ref="tableContainer"` pada wrapper tabel.

---

## 3. Token-Efficient Workflow

1. **Panggil langsung `get_screen`** memakai Screen Resource Name dari tabel di atas.
2. **Unduh `screenshot` & `htmlCode`** via `download_file`:
   - Tinjau `screenshot` terlebih dahulu untuk memastikan tata letak, jumlah KPI card, badge, dan tombol aksi.
   - Ekstrak struktur `<main>` dari `htmlCode` (abaikan `<script>`/`<style>`/`<aside>` agar konteks tetap hemat).
3. **Cek kecocokan backend dulu**: jika ada kolom/aksi di Stitch yang belum ada di Controller/Model Laravel, laporkan ke user sebelum mengarang data.
4. **Standar Kode V2**:
   - `Money` ValueObject: selalu cek `instanceof \App\Domain\Shared\ValueObjects\Money` (`->format()` atau `->toCents()`), jangan membagi objek `Money` langsung dengan `100`.
   - Datetime: `->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB'`.
   - Modal konfirmasi: gunakan modal Alpine (`x-show` + `x-cloak`), dilarang `confirm()`/`alert()` browser.
   - Controller & Route: gunakan trait `ResolvesAdminView` (`$this->adminView(...)` & `$this->adminRoute(...)`).
5. **Verifikasi**:
   ```powershell
   php artisan view:clear
   php artisan test tests/Feature/Admin/AdminV2RoutesTest.php
   ```
   (Tambahkan `npm run build` jika mengubah `resources/js/` atau `resources/css/`.)
