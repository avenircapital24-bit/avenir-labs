# 📌 Rules & Spesifikasi Sinkronisasi Data Panel 5, 6 & 7 (Desk Brief Intelligence)

**Dokumen Referensi:** `PRD-Panel-5-6-7.pdf`  
**Tanggal Update:** 29 Juli 2026  
**Scope:** Panel 5 (Signal Confluence), Panel 6 (Foreign Flow Divergence), Panel 7 (Sector Rotation - RRG), Top Movers (Net Buy / Net Sell)

---

## 1. Aturan Sinkronisasi Tanggal (Date Sync Rule)

### 🔴 Problem Sebelumnya
Sebelumnya, kalkulasi RRG (Panel 7) & data pasar di-generate menggunakan `$latestBrief->date` (tanggal artikel draf/terbit). Akibatnya, ketika Admin mengunggah file EOD Ringkasan Saham terbaru (misal tanggal 28 & 29 Juli), grafik RRG tetap tertinggal 2 hari karena artikel draf belum diperbarui tanggalnya.

### 🟢 Aturan Resmi (Mandatory Rule)
1. **RRG (Panel 7) Wajib Menggunakan Tanggal Pasar Terbaru (`StockPrice::max('date')`)**:
   - Generator RRG (`rrg_jdk.py`) WAJIB selalu mengekspor harga saham (`pricesCsv`), benchmark (`benchCsv`), dan master sektor berdasarkan **tanggal data pasar terbaru yang ada di database (`StockPrice::max('date')`)**, BUKAN berdasarkan tanggal artikel Desk Brief.
   - Apabila ada data EOD baru diunggah (misal tanggal 28 & 29), RRG akan secara otomatis menghitung hingga sesi ke-22 paling mutakhir (tanggal 29).

2. **Pembersihan Cache / Re-generation RRG Saat Upload Baru**:
   - Setiap kali Admin mengunggah file Ringkasan Saham (`.xlsx`), sistem wajib me-refresh file JSON RRG di `storage/app/python_bridge/rrg_{date}` agar tanggal terbaru langsung direfleksikan di RRG stage.

---

## 2. Aturan Kalkulasi Foreign Net Flow (Panel 5, 6 & Top Movers)

### 🟢 Aturan Resmi (Mandatory Rule)
1. **Nominal Rupiah (Value), Bukan Lembar Saham (Volume)**:
   - Seluruh ranking *Top Net Buy Foreign* & *Top Net Sell Foreign* pada Panel Top Movers, Panel 5 (Smart Money), dan Panel 6 (Divergence) WAJIB menggunakan **Nominal Uang/Rupiah (Value)**:
     $$\text{Foreign Net Value} = \text{foreign\_net} \times \text{last\_close}$$
   - Pengurutan murni berdasarkan lembar saham (volume) DILARANG karena menyebabkan saham receh/penny stock berharga murah mendominasi ranking di atas saham bluechip berkapitalisasi besar.

2. **Standardisasi Nama Key di Backend**:
   - Dalam array item `$stocks`, key harga penutupan yang digunakan adalah `'last_close'`. 
   - Backend WAJIB menggunakan `$s['last_close'] ?? $s['close'] ?? 0` untuk menghindari bug perkalian dengan `null` yang menghasilkan nilai `0.00 B`.

---

## 3. Aturan Cron Job & Otomasi Backend

1. **Upload Admin (Real-time Instant Processing)**:
   - Setiap upload file Ringkasan Saham di `/admin/desk-brief` memicu pemrosesan `BreadthService` & `ConfluenceService` secara langsung (1 kali eksekusi real-time).

2. **Scheduled Backup Cron Job (`deskbrief:rebuild-foreign-flow`)**:
   - Berjalan 1 kali sehari di hari kerja (Senin - Jumat jam 17:30 WIB) via `routes/console.php`.
   - Command `deskbrief:rebuild-foreign-flow` memiliki fitur **Auto-Fallback ke Database (`stock_prices`)**, sehingga jika direktori temporary `mb_*` di disk tidak ditemukan, sistem akan merekonstruksi snapshot `TOP_MOVERS` langsung dari database `stock_prices`.

---

## 4. Checklist Pengujian & Verifikasi

- [x] RRG Panel 7 menampilkan tanggal terbaru di header (misal `...–29 Jul · 22 sesi`).
- [x] Top Net Buy & Top Net Sell Foreign pada Top Movers menampilkan nilai nominal Rupiah berakhiran `M` / `B` (bukan `0.00 B`).
- [x] Perhitungan `rrg_jdk.py` berjalan menggunakan `StockPrice::max('date')`.
- [x] Command `php artisan deskbrief:rebuild-foreign-flow` sukses berjalan baik dari folder `mb_*` maupun fallback database.
