# SPESIFIKASI & RENCANA IMPLEMENTASI: AVENIR INDEX & REBALANCING PORTOFOLIO

> **Dokumen Perencanaan Teknis & Arsitektur Fitur**  
> **Tanggal**: 15 November 2026  
> **Target**: Fitur Menu Baru "Avenir Index", Modul Rebalancing Mingguan (Admin Panel), dan Perbaikan Kurva Indeks LQ45.

---

## 1. Latar Belakang & Permintaan Owner

Berdasarkan diskusi dan arahan owner:
1. **Model Portofolio Manual & Rebalancing Mingguan**:
   - Portofolio tidak lagi bergantung murni pada algoritma otomatis yang kaku.
   - Rebalancing dilakukan secara manual setiap minggu oleh analis (**@Wildan Wisnu Avenir**).
   - Pemilihan emiten (10 emiten) dan bobot alokasi ditentukan secara teknikal dari saham-saham yang lolos konsensus.
2. **Struktur Menu Baru ("Avenir Index")**:
   - Dibuatkan menu mandiri bernama **Avenir Index** di navigasi utama.
   - Di bawah grafik performa ditampilkan **10 emiten pilihan** aktif beserta bobot dan kinerjanya.
   - Di bawahnya lagi disediakan riwayat **In / Out (Rotasi Saham)** dan realisasi **Gain/Loss**.
   - Menyediakan filter periode performa: **1B (1 Bulan), 3B (3 Bulan), 6B (6 Bulan), 1Y (1 Tahun), 3Y (3 Tahun)**.
3. **Koreksi Kurva Benchmark LQ45**:
   - Menghapus rumus sintetis yang menduplikasi kurva IHSG ($(\text{IHSG} - 100) \times 0.92$).
   - Menyajikan kurva pergerakan LQ45 riil dari data historis pasar.

---

## 2. Arsitektur Data & Skema Database

Untuk mendukung pencatatan rebalancing mingguan dan pelacakan riwayat transaksi secara akurat, disiapkan 3 tabel baru:

### A. Tabel `avenir_index_rebalancings` (Sesi Rebalancing)
Mencatat setiap sesi rotasi mingguan yang dieksekusi oleh tim riset.
```sql
CREATE TABLE avenir_index_rebalancings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rebalance_date DATE NOT NULL,              -- Tanggal efektif rebalancing (misal tiap Senin)
    version_title VARCHAR(100) NOT NULL,       -- Contoh: "Rebalancing Minggu III November 2026"
    rebalanced_by VARCHAR(100) NULL,           -- "Wildan Wisnu"
    notes TEXT NULL,                           -- Catatan analis / rasional teknikal
    nav_value DECIMAL(12, 4) DEFAULT 100.0000, -- Nilai NAV akumulatif portofolio saat sesi
    is_active BOOLEAN DEFAULT TRUE,            -- Status versi aktif
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

### B. Tabel `avenir_index_constituents` (10 Emiten Aktif per Sesi)
Menyimpan 10 emiten terpilih dan alokasi bobotnya.
```sql
CREATE TABLE avenir_index_constituents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rebalancing_id BIGINT UNSIGNED NOT NULL,
    ticker VARCHAR(10) NOT NULL,               -- Misal: BBRI, ASII
    weight_pct DECIMAL(5, 2) NOT NULL,         -- Bobot alokasi (misal: 10.00%, 15.00%)
    entry_date DATE NOT NULL,                  -- Tanggal masuk portofolio
    entry_price DECIMAL(14, 2) NOT NULL,       -- Harga saham saat masuk
    current_price DECIMAL(14, 2) NULL,         -- Harga penutupan terkini (auto EOD)
    floating_return_pct DECIMAL(7, 2) NULL,    -- Return belum terealisasi (%)
    technical_notes VARCHAR(255) NULL,         -- Alasan teknikal masuk
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    FOREIGN KEY (rebalancing_id) REFERENCES avenir_index_rebalancings(id) ON DELETE CASCADE
);
```

### C. Tabel `avenir_index_trade_logs` (Riwayat Saham In & Out)
Menyimpan riwayat keluar masuk saham dan realisasi Gain/Loss.
```sql
CREATE TABLE avenir_index_trade_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rebalancing_id BIGINT UNSIGNED NOT NULL,
    ticker VARCHAR(10) NOT NULL,
    action_type ENUM('IN', 'OUT', 'WEIGHT_ADJ') NOT NULL,
    execution_date DATE NOT NULL,
    entry_date DATE NOT NULL,
    entry_price DECIMAL(14, 2) NOT NULL,
    exit_date DATE NULL,
    exit_price DECIMAL(14, 2) NULL,
    holding_days INT NULL,                     -- Lama memegang saham (hari)
    realized_gain_loss_pct DECIMAL(7, 2) NULL, -- Realisasi Cuan/Rugi (%)
    realized_profit_nominal DECIMAL(18, 2) NULL,
    reason VARCHAR(255) NULL,                  -- Alasan keluar (misal: "Target Price Hit", "Cut Loss")
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

---

## 3. Alur Kerja Rebalancing di Panel Admin

Modul Admin baru di `/admin/avenir-index`:
1. **Form Input Sesi Rebalancing Baru**:
   - Analis memilih tanggal efektif dan memberikan nama sesi.
   - Analis memilih **10 emiten** dari daftar saham konsensus/screener BEI.
   - Analis menentukan bobot alokasi masing-masing emiten (Total harus 100%).
2. **Kalkulasi Otomatis Sistem**:
   - Jika ada saham yang dikeluarkan (**OUT**), sistem otomatis membandingkan `entry_price` dengan harga penutupan terakhir untuk mencatat **Realized Gain/Loss** ke dalam log.
   - Saham baru (**IN**) otomatis mencatat harga penutupan sesi sebagai `entry_price`.
3. **Publishing**:
   - Klik tombol **"Terapkan Rebalancing"**.
   - Sistem memperbarui cache halaman publik `Avenir Index` secara instan.

---

## 4. Rancang Tampilan Halaman Publik (`/avenir-index`)

```
+-----------------------------------------------------------------------------------+
|  AVENIR INDEX  |  Portofolio Pilihan & Rebalancing Mingguan Tim Riset Avenir      |
+-----------------------------------------------------------------------------------+
|  [Filter Periode: 1B | 3B | 6B | 1Y | 3Y | ALL]                                   |
|                                                                                   |
|  [GRAFIK INTERAKTIF: PERFORMA KUMULATIF]                                         |
|  Garis Hijau: Avenir Index (+28.4%)                                              |
|  Garis Biru : IHSG (+6.2%)                                                        |
|  Garis Oranye: LQ45 (-1.8%)                                                       |
|                                                                                   |
|  [KPI SUMMARY]                                                                    |
|  Return Avenir Index: +28.4% | Alpha vs IHSG: +22.2% | Win Rate: 72.5%             |
+-----------------------------------------------------------------------------------+
|  10 EMITEN PILIHAN MINGGU INI (Active Portfolio)                                 |
|  +--------+--------+-------------+--------------+------------+-----------------+  |
|  | Ticker | Bobot  | Entry Price | Latest Price | Return (%) | Status          |  |
|  +--------+--------+-------------+--------------+------------+-----------------+  |
|  | BBRI   | 10.0%  | Rp 4.520    | Rp 4.780     | +5.75%     | Running Profit  |  |
|  | ASII   | 10.0%  | Rp 4.900    | Rp 5.150     | +5.10%     | Running Profit  |  |
|  | ... (10 Emiten)                                                             |  |
|  +--------+--------+-------------+--------------+------------+-----------------+  |
+-----------------------------------------------------------------------------------+
|  RIWAYAT TRANSAKSI: SAHAM IN / OUT & GAIN-LOSS                                   |
|  +------------+--------+--------+-------------+------------+----------+--------+  |
|  | Tanggal    | Ticker | Aksi   | Entry Price | Exit Price | Gain/Loss| Alasan |  |
|  +------------+--------+--------+-------------+------------+----------+--------+  |
|  | 10/11/2026 | AMRT   | OUT    | Rp 2.800    | Rp 3.250   | +16.07%  | TP Hit |  |
|  | 10/11/2026 | BREN   | IN     | Rp 6.800    | -          | -        | Break  |  |
|  +------------+--------+--------+-------------+------------+----------+--------+  |
+-----------------------------------------------------------------------------------+
```

---

## 5. Perbaikan Kurva Indeks LQ45 (Real Index Data)

### Masalah Saat Ini
Di file `app/Services/WatchlistBacktestService.php` baris 126-131:
```php
// RUMUS LAMA (SINTETIS):
$lq45Eq = [];
foreach ($ihsgEq as $val) {
    $pct = ($val - 100.0) * 0.92;
    $lq45Eq[] = round(100.0 + $pct, 2);
}
```
Rumus ini hanya menduplikasi grafik IHSG dengan faktor perkalian 0.92, sehingga bentuk grafiknya identik persis dengan IHSG (sebagaimana dikeluhkan owner).

### Solusi Teknis
1. Ambil data historis harian riil indeks LQ45 dari tabel harga indeks BEI (kode `^LQ45` atau agregasi tertimbang kapitalisasi 45 emiten konstituen LQ45 di database `stock_prices`).
2. Masukkan array harga penutupan riil LQ45 ke dalam perhitungan ekuitas:
   $$\text{LQ45\_Equity}_t = 100 \times \left( \frac{\text{LQ45\_Close}_t}{\text{LQ45\_Close}_{t0}} \right)$$
3. Hasilnya, kurva LQ45 akan menunjukkan dinamika pergerakan riil yang independen dan berbeda dari IHSG.

---

## 6. Tahapan Eksekusi (Roadmap)

1. **Tahap 1: Backend Database & Migration**
   - Buat migrasi untuk 3 tabel: `avenir_index_rebalancings`, `avenir_index_constituents`, dan `avenir_index_trade_logs`.
   - Buat Model Eloquent dan Relasi antar tabel.
2. **Tahap 2: Koreksi LQ45 di Data Feed**
   - Perbaiki `WatchlistBacktestService` agar menarik data EOD riil LQ45.
3. **Tahap 3: Modul Admin Rebalancing**
   - Buat halaman Admin `/admin/avenir-index` untuk input form 10 emiten mingguan, penentuan bobot, dan rotasi in/out.
4. **Tahap 4: Halaman Publik & Navigasi**
   - Tambahkan menu `Avenir Index` di navbar desktop dan mobile.
   - Buat halaman Vue baru `resources/js/Pages/V2/AvenirIndex.vue` dengan grafik performa, kartu 10 emiten, dan tabel In/Out Gain-Loss.
5. **Tahap 5: Verifikasi, Build & Deployment**
   - Pengujian input rebalancing oleh Wildan.
   - Kompilasi aset `npm run build` dan deploy ke VPS live.

