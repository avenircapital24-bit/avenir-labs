# Spesifikasi Monitoring & Notifikasi Laporan Keuangan IDX

Dokumen ini mendefinisikan arsitektur teknis, alur kerja (workflow), protokol rate-limiting, dan integrasi antarmuka untuk fitur **Monitoring & Notifikasi Laporan Keuangan IDX** pada platform Avenir Research.

---

## 1. Latar Belakang & Tujuan Fitur

Platform Avenir Research memproses data fundamental emiten berdasarkan laporan keuangan resmi yang diunggah oleh emiten ke Bursa Efek Indonesia (BEI / IDX).

Tujuan utama fitur ini:
1. **Pemberitahuan Dini (Early Notification)**: Memberitahu tim admin secara *real-time/harian* ketika emiten merilis laporan keuangan baru (Kuartal 1, Kuartal 2, Kuartal 3, atau Laporan Tahunan/Audit).
2. **Akses Langsung File Excel (`.xlsx`)**: Menyediakan tautan unduh instan ke file `.xlsx` resmi yang disediakan IDX tanpa perlu mencari manual di halaman pencarian IDX.
3. **Efisiensi Server & Kebijakan Minimal Hit (Zero-Waste Requests)**: Menghindari beban scraping berlebihan dengan membatasi request otomatis maksimal 1x per hari kerja via Cron, disertai proteksi cooldown pada tombol pengecekan manual.
4. **Hemat Penyimpanan Server**: Tautan file mengarah langsung ke server penyimpanan resmi IDX (*direct download link*), sehingga tidak membebani kapasitas disk lokal server Avenir.

---

## 2. Arsitektur Teknis & Komponen

```mermaid
graph TD
    A[Bursa Efek Indonesia / IDX] -->|1x per hari kerja / Cron 19:00 WIB| B[FetchIdxFinancialReportsCommand]
    B --> C[IdxFinancialReportService]
    Admin[Admin Panel User] -->|Tombol Cek Sekarang / Cooldown 5 mnt| C
    C -->|Simpan data unik & link XLSX| D[(Tabel idx_financial_reports)]
    D --> E[In-App Topbar Bell Icon & Dropdown]
    D --> F[Halaman Monitoring /admin/idx-financial-reports]
    F -->|Klik Download XLSX| A
```

### A. Skema Database: `idx_financial_reports`
File migration: `database/migrations/2026_09_21_012210_create_idx_financial_reports_table.php`

| Kolom | Tipe Data | Deskripsi |
| :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` (PK) | Primary key unik. |
| `ticker` | `VARCHAR(10)` (Index) | Kode emiten saham (contoh: `BBRI`, `TLKM`, `ASII`). |
| `emiten_name` | `VARCHAR(255)` | Nama lengkap perusahaan emiten. |
| `year` | `VARCHAR(4)` | Tahun buku laporan keuangan (contoh: `2026`). |
| `period` | `VARCHAR(20)` | Periode laporan (`TW1`, `TW2`, `TW3`, `Audit`, `Tahunan`). |
| `report_title` | `VARCHAR(255)` (Nullable) | Judul rilis laporan keuangan dari IDX. |
| `xlsx_file_name` | `VARCHAR(255)` (Nullable) | Nama file Excel resmi (contoh: `FinancialReport-2026-I-BBRI.xlsx`). |
| `xlsx_file_url` | `TEXT` (Nullable) | URL unduh langsung file `.xlsx` dari CDN/server IDX. |
| `pdf_file_name` | `VARCHAR(255)` (Nullable) | Nama file PDF laporan pendukung. |
| `pdf_file_url` | `TEXT` (Nullable) | URL dokumen PDF resmi di IDX. |
| `idx_source_url` | `TEXT` (Nullable) | URL halaman sumber IDX (`https://idx.co.id/...`). |
| `published_at` | `DATETIME` (Index) | Waktu publikasi laporan oleh IDX. |
| `is_read` | `BOOLEAN` (Index, Default: `0`) | Status peninjauan oleh admin (`0`: baru/belum dibaca, `1`: sudah dibaca). |
| `read_at` | `TIMESTAMP` (Nullable) | Waktu saat admin menandai laporan telah dibaca. |

**Unique Index**: `(ticker, year, period, xlsx_file_name)`
> Memastikan bahwa rilis laporan yang sama tidak akan pernah tersimpan berulang kali atau menimbulkan duplikasi notifikasi.

---

### B. Service Layer: `App\Services\Idx\IdxFinancialReportService`
Lokasi file: `app/Services/Idx/IdxFinancialReportService.php`

Fungsi utama:
1. `fetchLatestReports($pageSize, $year, $period, $force)`:
   - Melakukan request ke endpoint resmi IDX: `https://www.idx.co.id/primary/ListedCompany/GetFinancialReport`.
   - Menggunakan header browser standar (`User-Agent`, `Referer`, `Accept`, `Sec-Fetch-*`).
   - Mencegah spam request dengan pengecekan cooldown (default: 5 menit antar request).
2. `processReportItem($item)`:
   - Mengekstrak informasi emiten dan membedah array `Attachments`.
   - Mengidentifikasi file bertipe `.xlsx` / `.xls` dan `.pdf`.
   - Memasukkan ke database hanya jika entri belum ada (*idempotent insertion*).
3. `getUnreadCount()` & `getRecentUnread($limit)`:
   - Mengambil jumlah dan 5 daftar laporan terbaru yang belum dibaca untuk kebutuhan notifikasi topbar.
4. `markAsRead($id)` & `markAllAsRead()`:
   - Mengubah status `is_read` menjadi `true` secara individual maupun massal.

---

### C. Console Command & Penjadwalan (Cron)
Lokasi command: `app/Console/Commands/FetchIdxFinancialReportsCommand.php`
Signature CLI:
```bash
php artisan idx:fetch-financial-reports {--force} {--limit=50} {--year=} {--period=}
```

Konfigurasi Cron di `routes/console.php`:
```php
// Monitoring & Notifikasi Laporan Keuangan Baru IDX (Senin-Jumat jam 19:00 WIB setelah penutupan bursa)
Schedule::command('idx:fetch-financial-reports')
    ->weekdays()
    ->at('19:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->runInBackground();
```

---

## 3. Alur Antarmuka Pengguna (Admin UI)

### 1. In-App Bell Dropdown (Topbar Admin)
- Ikon lonceng terletak di header atas Admin Panel (`AdminLayout.vue`).
- Menampilkan **badge angka kuning berkedip** ketika ada laporan keuangan baru yang belum dibaca.
- Saat diklik, popover dropdown terbuka dan menampilkan:
  - Header: Jumlah laporan baru.
  - 5 Laporan terbaru: Badge ticker, nama emiten, periode laporan, dan tombol cepat **"Download XLSX"**.
  - Footer link: Navigasi cepat ke halaman monitoring lengkap.

### 2. Halaman Khusus Monitoring Lapkeu IDX (`/admin/idx-financial-reports`)
- Rute: `route('admin.idx-financial-reports.index')`
- Sidebar Menu: Terletak pada grup `CONTENT MANAGEMENT` dengan label **`Lapkeu IDX (Baru)`**.
- Fitur Halaman:
  - **Kartu Statistik**: Total laporan terdeteksi, jumlah belum dibaca, waktu pengecekan terakhir, dan informasi jadwal Cron.
  - **Aksi Cepat**: Tombol *Cek Laporan Terbaru* (dengan animasi loading & countdown cooldown), tombol *Tandai Semua Dibaca*, dan tombol *Buka Web IDX*.
  - **Filter Interaktif**: Pencarian nama/ticker emiten, filter tahun, filter kuartal/periode, dan filter status baca.
  - **Tabel Laporan**: Menampilkan indikator status titik warna (kuning untuk baru, abu-abu untuk dibaca), kode ticker, nama emiten, tanggal upload IDX, tombol **Download XLSX** (ikon hijau Excel), link **PDF Laporan**, serta tombol aksi **Tandai Dibaca**.

---

## 4. Pengujian Otomatis (Automated Testing)

Fitur ini dilengkapi dengan automated test suite:

### Menjalankan Pengujian:
```bash
# Menjalankan seluruh test suite IDX Financial Report
php artisan test --filter=IdxFinancialReport
```

### Rincian Test Cases:
1. `tests/Unit/IdxFinancialReportServiceTest.php`:
   - `test_process_report_item_creates_record_with_xlsx_and_pdf_links`: Memvalidasi parsing data emiten, link XLSX, dan link PDF.
   - `test_process_report_item_prevents_duplicate_entries`: Memvalidasi pencegahan duplikasi laporan.
   - `test_fetch_latest_reports_with_mocked_http_api`: Memvalidasi penarikan data via HTTP mock.
   - `test_mark_as_read_and_unread_counts`: Memvalidasi perubahan status baca dan counter notifikasi.
2. `tests/Feature/AdminIdxFinancialReportTest.php`:
   - `test_guest_and_regular_user_cannot_access_idx_reports_page`: Memvalidasi proteksi RBAC (hanya admin & tim_internal).
   - `test_admin_can_view_idx_reports_index_page`: Memvalidasi perenderan halaman Vue Inertia `/admin/idx-financial-reports`.
   - `test_admin_can_trigger_manual_fetch`: Memvalidasi eksekusi trigger penarikan data via endpoint POST.
   - `test_admin_can_mark_report_as_read_and_mark_all_read`: Memvalidasi aksi tandai baca individual dan massal.
