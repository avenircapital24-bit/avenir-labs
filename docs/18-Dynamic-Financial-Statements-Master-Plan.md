# Planning & Handoff Kerja: Dynamic Financial Statements (Branch `master` / Demo)

Dokumen ini menjadi panduan kerja lanjutan di rumah agar pengerjaan tetap sejalan dengan **PRD v2.0 (`PRD_Avenir_Dynamic_Financial_Statements_v2_Detail.pdf`)** dan hasil kerja hari ini (17 November 2026).

---

## 1. Aturan Branch & Environment (Wajib Diikuti)

| Komponen | Demo (`master`) — **Fokus Pengerjaan** | Production (`live`) — **Jangan Disentuh** |
| :--- | :--- | :--- |
| **Git Branch** | `master` (commit terbaru: `c89b44e8`) | `live` |
| **URL** | `https://demo.researchavenir.com/` | `https://researchavenir.com/` |
| **Path VPS** | `/home/avenir/public_html` | `/home/avenir/live_html` |
| **Database** | `db_avenir` | `db_avenir_live` |
| **PHP CLI** | `/usr/bin/php8.3` | `/usr/bin/php8.3` |

> **Catatan:**
> - Semua perubahan Dynamic Financial Statements dikerjakan di branch **`master`** (Demo) terlebih dahulu sampai UAT bersama Owner & tim analis lulus.
> - **Tab Fundamental** (`emiten_financials`) tetap dipisah dari tabel baru `fs_*` agar Tab Fundamental tidak terganggu.

---

## 2. Baseline yang Sudah Selesai Hari Ini (`c89b44e8`)

1. **Skema MySQL Relasional (`fs_*`)**
   - `database/migrations/2026_11_17_090000_create_dynamic_financial_statement_tables.php`
   - Tabel: `fs_source_documents`, `fs_filings`, `fs_filing_sheets`, `fs_account_identities`, `fs_source_lines`, `fs_fact_values`, `fs_review_events`.
2. **Parser XLSX Dinamis Lintas 8 Taksonomi IDX**
   - `scripts/parse_dynamic_fs_xlsx.py`
   - Mendukung **seluruh 8 taksonomi akuntansi IDX (`1xxxxxx`–`8xxxxxx`)** tanpa template statis menggunakan pola regex:
     - `balance`: `^[1-8]2\d{5}$`
     - `income`: `^[1-8]3\d{5}$`
     - `cashflow`: `^[1-8]5\d{5}$`
   - 8 kategori taksonomi IDX:
     1. `1xxxxxx` — Umum (*General*: Perkebunan, Tambang, Manufaktur, Jasa — teruji: `AALI`, `AADI`, `APIC`)
     2. `2xxxxxx` — Properti & Real Estat (teruji: `APLN`)
     3. `3xxxxxx` — Infrastruktur (teruji: `BUKK`)
     4. `4xxxxxx` — Keuangan & Perbankan (teruji: `BBCA`, `BBKP`, `ARTO`)
     5. `5xxxxxx` — Asuransi
     6. `6xxxxxx` — Perusahaan Efek & Sekuritas
     7. `7xxxxxx` — Perusahaan Pembiayaan (*Multifinance*)
     8. `8xxxxxx` — Kontrak Investasi Kolektif (*KIK / DIRE / ETF*)
   - Membaca `xl/workbook.xml` + `xl/_rels/workbook.xml.rels`, metadata `[1000000]` (termasuk `Jenis laporan atas laporan keuangan` → `AUDITED`/`UNAUDITED`), `row 5` untuk XLSX 2022–2023, `xl/styles.xml` (`alignment/@indent`) untuk hierarki parent–child, memisahkan unit `EPS`, serta membedakan `null` vs `0`.
3. **Backend API & Quarterly Standalone**
   - `app/Services/DynamicFinancialStatementService.php`
   - `app/Http/Controllers/DeskBriefController.php` (`GET /api/emiten/{symbol}/dynamic-financials`)
   - Mode `Quarterly` default menghitung **Standalone (`Q2 = 6M - 3M`, `Q3 = 9M - 6M`, `Q4 = FY - 9M`)** dalam tahun fiskal & `account_identity_id` yang sama, dengan toggle ke **Reported YTD**.
   - Menyembunyikan baris yang bernilai `0` / `—` di semua periode tampilan, sambil mempertahankan *heading* parent (*Include Ancestors*).
4. **Frontend Dinamis (`TabFs.vue`)**
   - `resources/js/Pages/AvenirTerminal/Partials/TabFs.vue`
   - Kolom akun tidak memanjang ke samping (`max-width: 310px` dengan *text wrap*) agar 3–4+ kolom periode terlihat di desktop.
   - Expand/collapse hierarki `▾/▸`, pilihan satuan (`Penuh`, `Juta`, `Miliar`, `Triliun`), auto-switch `Annual` → `Quarterly` bila data `FY` belum ada, serta *Source Provenance Drawer* saat angka diklik.
5. **Integrasi Upload Admin & Sync Google Drive**
   - `app/Jobs/ProcessFinancialRatioUploadJob.php` otomatis memanggil `DynamicFinancialStatementService::ingestXlsx(..., autoPublish: true)` setiap upload dari `/admin/financial-ratios`.
   - `app/Console/Commands/IngestDynamicFsXlsxCommand.php` (`fs:ingest`)
   - `app/Console/Commands/SyncGdriveFsCommand.php` + `scripts/sync_gdrive_fs_xlsx.py` (`fs:sync-gdrive`)
   - Data yang sudah ter-ingest & terverifikasi di Demo: `AADI`, `BUKK`, `AALI`, `BBCA`, `BBKP`.

---

## 3. Rencana Kerja Malam Ini di Laptop Rumah (Step-by-Step)

### Langkah 0 — Sync Repo di Laptop Rumah
```bash
git checkout master
git pull origin master
```

### Langkah 1 — Jalankan Bulk Sync Google Drive di Demo VPS (`nohup`)
Tarik dan proses seluruh emiten dari folder Google Drive analis (`45-512`) di server Demo:
```bash
ssh -p 50008 root@101.50.1.12
cd /home/avenir/public_html

nohup /usr/bin/php8.3 artisan fs:sync-gdrive "https://drive.google.com/drive/folders/1TkEk-L7fojL1fObJ6SyT9JptbfLLJqvF" --publish > /tmp/fs_sync_gdrive.log 2>&1 &
```
Pantau progresnya:
```bash
tail -f /tmp/fs_sync_gdrive.log
```
Setelah selesai (`Selesai: ...`), rapikan izin folder & cek jumlah emiten yang masuk:
```bash
chown -R avenir:avenir /home/avenir/public_html/storage/app/private/gdrive-xlsx /home/avenir/public_html/storage/app/private/fs-immutable

mysql db_avenir -e "SELECT COUNT(DISTINCT kode) AS total_emiten, COUNT(*) AS total_filings FROM fs_filings WHERE is_current_published=1;"
```
> **Cek khusus:** Pastikan jika ada emiten dari kategori `5xxxxxx` (Asuransi), `6xxxxxx` (Sekuritas), `7xxxxxx` (Multifinance), atau `8xxxxxx` (KIK), semuanya ter-parse tanpa error di `/tmp/fs_sync_gdrive.log`.

---

### Langkah 2 — Improve Menu Admin `/admin/financial-ratios` (Review Queue & Mapping Akun Ambigu)
Sesuai **Bab 12 PRD v2.0**, kembangkan halaman yang sudah ada (`resources/js/Pages/Admin/FinancialRatios/Index.vue` & `app/Http/Controllers/Admin/FinancialRatioUploadController.php`) tanpa membuat menu baru terpisah:
1. **Dukungan Upload `.zip` di `ProcessFinancialRatioUploadJob.php`:**
   - Jika file yang diunggah `.zip`, ekstrak `.xlsx` di dalamnya dan proses satu per satu ke `IdxFinancialParserService` + `DynamicFinancialStatementService`.
2. **Pilihan Mode Publikasi di Form Upload:**
   - Tambahkan toggle/checkbox `Auto-Publish` vs `Simpan sebagai Draft (PENDING_REVIEW)`.
3. **Tab Baru ke-4 di `/admin/financial-ratios`: `Dynamic FS Review & Mapping`:**
   - **Antrean Filing (`PENDING_REVIEW` / `PUBLISHED` / `REJECTED`):**
     - Tombol **Preview** (lihat sheet terpilih, skala, mata uang, `AUDITED`/`UNAUDITED`, jumlah baris).
     - Tombol **Approve & Publish** serta **Rollback** ke versi sebelumnya jika revisi keliru.
   - **Resolusi Akun Ambigu Lintas Periode (`fs_account_identities` + `fs_review_events`):**
     - Tampilkan baris yang belum tersambung antar periode (contoh kasus `BUKK`: `"Beban keuangan"` di Q1 vs `"Beban bunga dan keuangan"` di FY) + saran kemiripan (*suggestion*, bukan *auto-merge*).
     - Analis/Admin klik **Gabungkan ke Identitas Akun** atau **Biarkan Terpisah** (dicatat permanen di `fs_review_events`).

---

### Langkah 3 — Lengkapi Mode Chart (`📊`) & Persentase (`%`) di `TabFs.vue`
Saat ini di `resources/js/Pages/AvenirTerminal/Partials/TabFs.vue`, baru mode **Tabel** yang membaca `dynamicData` (`fs_*`):
1. **Mode Persentase (`%`):**
   - Jika `dynamicData?.has_dynamic_data` aktif, hitung persentase terhadap baris basis yang valid (`Pendapatan` / `Penjualan` di Laba Rugi; `Jumlah aset` / `Total aset` di Neraca) hanya untuk baris `unit_family === 'MONETARY'`.
2. **Mode Grafik (`📊`):**
   - Hubungkan `renderChartIfNeeded()` ke `dynamicData` (ambil baris utama seperti Pendapatan, Laba Bruto, Laba Tahun Berjalan untuk Laba Rugi; Total Aset, Liabilitas, Ekuitas untuk Neraca; CFO/CFI/CFF untuk Arus Kas) agar grafik konsisten dengan data dinamis.

---

### Langkah 4 — Verifikasi & Deploy ke Demo (`master`)
Setiap selesai satu langkah di laptop rumah:
```bash
php -l app/Services/DynamicFinancialStatementService.php
npm run build
git add -A && git commit -m "..." && git push origin master
```
Lalu pull & build di Demo VPS (`/home/avenir/public_html`) dan lakukan UAT di `https://demo.researchavenir.com/avenir-terminal` sebelum mengajukan *merge* ke `live`.

---

## Pembaruan 26 Desember 2026: menu Finansial memakai data ini

- Layar `TabFs.vue` membaca `/api/terminal/laporan-keuangan/{kode}` (`App\Services\LaporanKeuangan\PembacaLaporan`). Laba rugi, neraca, dan arus kas datang sekaligus, akun per akun.
- Pengisian tidak lagi dijalankan dengan tangan. `php artisan fs:isi` jalan tiap lima menit lewat scheduler, mengerjakan unggahan admin, arsip R2 `backups/financial-uploads`, dan folder Google Drive di atas, yang terbaru lebih dulu, sampai antrean `fs_fill_items` habis. Daftar filenya dilihat lagi sehari sekali. Matikan dengan `LAPKEU_ISI_OTOMATIS=false`, paksa sekarang dengan `php artisan fs:isi --daftar`.
- Demo dan Live satu VPS, jadi sebelum tiap file pengisian memeriksa sisa disk (folder aplikasi, folder sementara, dan folder data MySQL). Di bawah `LAPKEU_SISA_DISK_GB` (5) atau kalau tabel `fs_*` melewati `LAPKEU_JATAH_GB` (3) pengisian berhenti, dicatat di log, dan lanjut sendiri saat ruangnya ada lagi. Ukurannya sekitar 160 KB per file: 3.600 file sekitar 0,6 GB, seluruh emiten 18 periode sekitar 2,6 GB.
- Angka satu kuartal tidak ditampilkan (`n/a`) kalau akunnya hanya ada di salah satu dari dua laporan yang diselisihkan, karena selisihnya bisa jadi angka sejak awal tahun. Alasannya dikirim di `tahan` tiap baris: `lalu`, `kini`, atau `pindah`.
- Laporan yang sudah tayang untuk satu periode tidak ditimpa pengisian otomatis. Unggahan admin tetap menggantikan seperti sebelumnya.
- Lembar yang dibaca pembaca versi lama (`parse_status = PARSED`) tetap terbaca dan diisi ulang di tempatnya menjadi `PARSED_V2`: kolom pembanding ikut disimpan, akun yang namanya kembar dipisah, baris kosong tidak disimpan.
- Aturan angka: laba rugi dan arus kas di xlsx kumulatif, jadi satu kuartal adalah selisih dua laporan dan tidak ditampilkan kalau salah satunya tidak ada. Pembulatan yang salah tulis di file (banyak di tahun buku 2023) dan laba per saham yang ikut dibagi pembulatan diluruskan. Tidak ada angka perkiraan.
