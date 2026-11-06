# Spesifikasi & Metodologi Perhitungan EPS dan P/E Sektor di Avenir Terminal
**Dokumen Acuan Diskusi & Evaluasi Tim Analis Equity Research**  
*Versi: 1.0 — Tanggal Evaluasi: 6 November 2026*

---

## 1. Pendahuluan & Latar Belakang

Dokumen ini disusun untuk memberikan transparansi penuh kepada Tim Analis mengenai metodologi perhitungan **EPS (Earnings Per Share)** dan **P/E (Price to Earnings Ratio)** yang diimplementasikan di **Avenir Terminal (Tab Fundamental & Valuasi)**, sekaligus menjelaskan rasionalitas di balik perbedaan angka antara:
1. **Publikasi Statistik Resmi Bursa Efek Indonesia (IDX)** pada dokumen *Summary Financial Ratio by Industry (Juli 2026)* (File Excel fisik resmi telah disertakan di folder ini: [`Summary Financial Ratio by Industry - Jul 2026.xlsx`](./Summary%20Financial%20Ratio%20by%20Industry%20-%20Jul%202026.xlsx)).
2. **Kalkulasi Agregat Manual Seluruh Konstituen Database Avenir** (91 emiten Sektor Energi).
3. **Deret Valuasi Harian Avenir Terminal** (*Capped Free Float Weighted*).

---

## 2. Metodologi Perhitungan EPS & P/E

### A. Tingkat Emiten Individual (Stock Level)

$$\text{EPS} = \frac{\text{Laba Bersih Entitas Induk (Net Profit to Parent Company)}}{\text{Jumlah Saham Beredar (Listed Shares)}}$$

* **Kuartalan (Quarterly / TTM Basis):**
  Untuk perbandingan tahunan yang konsisten dan bebas efek musiman:
  * **Basis TTM (Trailing Twelve Months):** Menjumlahkan 4 kuartal terakhir secara bergulir ($Q_0 + Q_{-1} + Q_{-2} + Q_{-3}$).
  * **Basis Disetahunkan (Annualized):**
    * $Q1 \times 4$
    * $Q2 \times 2$
    * $Q3 \times \frac{4}{3}$
    * $Q4 \times 1$ (Full Year)

$$\text{P/E Emiten} = \frac{\text{Harga Penutupan Pasar (Close Price)}}{\text{EPS Disetahunkan (atau EPS TTM)}}$$

---

### B. Tingkat Sektor (Industry / Sector Aggregate)

Dalam pasar modal institusional, rasio valuasi tingkat sektor dihitung menggunakan metode **Agregat Fundamental Terbobot (*Market-Cap Weighted Aggregate*)**:

$$\text{EPS Sektor} = \frac{\sum_{i=1}^{N} \text{Laba Bersih}_i}{\sum_{i=1}^{N} \text{Jumlah Saham Beredar}_i}$$

$$\text{P/E Sektor} = \frac{\text{Total Kapitalisasi Pasar Sektor}}{\text{Total Laba Bersih Sektor}} = \frac{\sum_{i=1}^{N} (\text{Harga}_i \times \text{Saham}_i)}{\sum_{i=1}^{N} (\text{EPS Disetahunkan}_i \times \text{Saham}_i)}$$

> **PENTING (Standar Eliminasi Outlier):**  
> Emiten yang **merugi ($\text{EPS} \le 0$ atau $\text{Laba Bersih} \le 0$) dikeluarkan dari pembagi agregat**. Jika emiten rugi dimasukkan, laba agregat akan terdistorsi ke bawah, menyebabkan P/E sektor menjadi negatif atau membesar semu secara ekstrem (*misleading valuation*).

---

## 3. Studi Kasus Komparasi: Sektor Energi (A. Energy) Per 31 Juli 2026

Berdasarkan data 91 emiten konstituen Sektor Energi di Bursa Efek Indonesia per 31 Juli 2026:

| Parameter Evaluasi | Kalkulasi Agregat Manual Konstituen (Database Avenir) | Publikasi Resmi IDX (Summary Jul 2026) | Analisis Metodologi & Keterangan |
| :--- | :---: | :---: | :--- |
| **Total Konstituen** | 91 emiten tercatat | Seluruh emiten sektor A | Konstituen lengkap |
| **Status Laba Konstituen** | 68 Berlaba, 23 Rugi | Diklasifikasi per sub-sektor | Emiten rugi dieksklusi dari agregat |
| **Total Market Cap** | **Rp 1.425,74 Triliun** | — | Khusus 68 emiten berlaba |
| **Total Laba Bersih (TTM)** | **Rp 86,06 Triliun** | — | Total laba bersih tahunan entitas induk |
| **Total Saham Beredar** | **1.349,58 Miliar Lembar** | — | Total listed shares konstituen berlaba |
| **EPS Sektor** | **63,77 IDR** | **15,97 IDR** | *Lihat penjelasan gap di Seksi 4* |
| **P/E Sektor (Agregat Murni)**| **16,57x** | **12,70x** | $\frac{\text{Rp 1.425,74 T}}{\text{Rp 86,06 T}}$ |
| **P/E Rata-rata Konstituen**| **15,47x** | **12,70x** | Average P/E emiten berlaba |
| **P/E Terminal Harian (Capped FF)**| **9,35x – 11,36x** | **12,70x** | Deret grafik harian berjalan (Capped Free Float 9%) |

---

## 4. Mengapa Terjadi Perbedaan Angka (EPS 63,77 IDR vs 15,97 IDR)?

Terdapat 3 faktor fundamental yang menyebabkan perbedaan angka antara publikasi IDX dengan kalkulasi agregat konstituen:

### 1. Pembobotan Antar Sub-Sektor di Publikasi IDX
Pada publikasi IDX *Summary Financial Ratio by Industry (Jul 2026)*, Sektor Energi dipecah menjadi 2 sub-sektor:
* **A1. Oil, Gas & Coal:** EPS = **18,89 IDR**, P/E = **12,68x**
* **A2. Alternative Energy:** EPS = **-27,00 IDR**, P/E = **14,33x**

IDX menerapkan pembobotan bertingkat (*harmonic / capped weighted average*) antar sub-sektor agar emiten raksasa komoditas (seperti ADRO, AADI, PTBA, ITMG yang memiliki EPS ratusan hingga ribuan rupiah) tidak mendominasi rasio seluruh industri secara timpang.

### 2. Sifat Agregat Nominal Murni (*Market-Cap Weighted*)
Kalkulasi agregat murni memberikan bobot penuh pada besaran nominal laba bersih. Ketika emiten-emiten batubara membukukan laba puluhan triliun rupiah, total laba sektor terangkat menjadi Rp 86,06 Triliun, sehingga membagi angka ini ke seluruh saham beredar menghasilkan EPS Rp 63,77.

### 3. Dua Pendekatan di Avenir Terminal
Platform Avenir Terminal dirancang menyajikan kedua perspektif ini secara objektif:
* **Sebagai Baseline Regulasi:** Menampilkan angka resmi IDX (EPS 15,97 IDR & P/E 12,70x) pada tabel *Peer Comparison* (`faPeer`) dan tabel *Industry Ratio*.
* **Sebagai Tracking Valuasi Dinamis:** Menampilkan grafik P/E harian berbasis *Capped Free Float 9% Weighted* yang merefleksikan likuiditas pasar terkini tanpa didominasi kepemilikan pengendali (*non-free float*).

---

## 5. Rencana Perbaikan Tab Fundamental (Action Plan UI/UX)

Untuk menjawab kebutuhan tim analis dan menghindari kerancuan pengguna, berikut 3 poin perbaikan yang akan diimplementasikan pada Tab Fundamental:

### A. Transparansi Sumber Data (Source Badging)
Menambahkan label sumber data yang tegas pada kartu rasio:
* Label: **`IDX Official (Summary Jul 2026)`** untuk angka acuan regulasi bursa.
* Label: **`Avenir Market-Cap Weighted`** jika menampilkan agregat internal.

### B. Modal Interaktif Penjelasan Formula $\mathbf{(i)}$
Menyediakan icon info interaktif di samping metrik **EPS** dan **P/E Sektor**:
* Menampilkan rumus matematis lengkap yang digunakan.
* Menjelaskan status kuartal emiten (apakah menggunakan Annualized Q1/Q2/Q3 atau TTM 4 kuartal).
* Menampilkan ringkasan ringkas konstituen (Jumlah emiten berlaba vs rugi).

### C. Baris Komparasi Komprehensif di Tabel Peer (`faPeer`)
Menampilkan baris pembanding yang jelas di tabel posisi emiten terhadap industri:
1. Emiten Terpilih (misal: AALI / ADRO)
2. Sub-Sektor (Acuan Resmi IDX)
3. Sektor (Acuan Resmi IDX)
4. Agregat Konstituen Riil (Kalkulasi Database)
5. IHSG (Pasar)

---

## 6. Query SQL Verifikasi untuk Tim Analis (DBeaver / MySQL)

Tim analis dapat menjalankan query berikut secara langsung di database untuk memverifikasi seluruh komponen data:

### Query 1: Menghitung Manual EPS & P/E Sektor Energi (Per 31 Juli 2026)
```sql
WITH energi_stocks AS (
    SELECT 
        ms.code, 
        ms.name, 
        ms.sector, 
        ms.eps AS eps_emiten,
        sp.close AS harga_penutupan, 
        COALESCE(sp.listed_shares, 1) AS jumlah_saham,
        (sp.close * COALESCE(sp.listed_shares, 1)) AS market_cap,
        (ms.eps * COALESCE(sp.listed_shares, 1)) AS total_laba_bersih
    FROM master_stocks ms
    JOIN stock_prices sp ON sp.kode = ms.code AND sp.date = '2026-07-31'
    WHERE ms.sector LIKE '%Energy%'
      AND sp.close > 0
)
SELECT 
    COUNT(*) AS total_emiten_energi,
    COUNT(CASE WHEN eps_emiten > 0 THEN 1 END) AS emiten_berlaba,
    
    -- 1. Total Market Cap Sektor (Triliun IDR)
    ROUND(SUM(CASE WHEN eps_emiten > 0 THEN market_cap ELSE 0 END) / 1e12, 2) AS total_market_cap_triliun,
    
    -- 2. Total Laba Bersih Sektor (Triliun IDR)
    ROUND(SUM(CASE WHEN eps_emiten > 0 THEN total_laba_bersih ELSE 0 END) / 1e12, 2) AS total_laba_bersih_triliun,
    
    -- 3. Total Saham Beredar Sektor (Miliar Lembar)
    ROUND(SUM(CASE WHEN eps_emiten > 0 THEN jumlah_saham ELSE 0 END) / 1e9, 2) AS total_saham_miliar_lembar,
    
    -- 4. FORMULA EPS SEKTOR = Total Laba Bersih / Total Saham Beredar
    ROUND(
        SUM(CASE WHEN eps_emiten > 0 THEN total_laba_bersih ELSE 0 END) / 
        SUM(CASE WHEN eps_emiten > 0 THEN jumlah_saham ELSE 0 END), 
        2
    ) AS eps_sektor_agregat_idr,
    
    -- 5. FORMULA P/E SEKTOR = Total Market Cap / Total Laba Bersih
    ROUND(
        SUM(CASE WHEN eps_emiten > 0 THEN market_cap ELSE 0 END) / 
        SUM(CASE WHEN eps_emiten > 0 THEN total_laba_bersih ELSE 0 END), 
        2
    ) AS pe_sektor_agregat_x,
    
    -- 6. Rata-rata P/E Konstituen Berlaba
    ROUND(AVG(CASE WHEN eps_emiten > 0 AND (harga_penutupan / eps_emiten) BETWEEN 1 AND 50 THEN harga_penutupan / eps_emiten END), 2) AS pe_rata_rata_konstituen_x
FROM energi_stocks;
```

**Hasil Eksekusi Query 1 (DBeaver):**
![Hasil Eksekusi Query 1 - Agregat Sektor Energi](./Screenshot%20from%202026-11-06%2013-52-34.png)

---

### Query 2: Komparasi Langsung (Acuan Resmi IDX vs Agregat Database)
```sql
SELECT 
    'Publikasi Resmi IDX (Summary Financial Ratio Jul 2026)' AS metode_perhitungan,
    avg_eps AS eps_sektor_idr,
    avg_per AS pe_sektor_x,
    avg_bvps AS bvps_sektor_idr,
    avg_pbv AS pbv_sektor_x
FROM industry_financial_ratios 
WHERE sector = 'A. Energy'

UNION ALL

SELECT 
    'Kalkulasi Agregat Manual Seluruh Konstituen Database (31 Jul 2026)' AS metode_perhitungan,
    ROUND(SUM(CASE WHEN ms.eps > 0 THEN ms.eps * COALESCE(sp.listed_shares, 1) ELSE 0 END) / 
          SUM(CASE WHEN ms.eps > 0 THEN COALESCE(sp.listed_shares, 1) ELSE 0 END), 2) AS eps_sektor_idr,
    ROUND(SUM(CASE WHEN ms.eps > 0 THEN sp.close * COALESCE(sp.listed_shares, 1) ELSE 0 END) / 
          SUM(CASE WHEN ms.eps > 0 THEN ms.eps * COALESCE(sp.listed_shares, 1) ELSE 0 END), 2) AS pe_sektor_x,
    ROUND(AVG(CASE WHEN ms.book_value > 0 THEN ms.book_value END), 2) AS bvps_sektor_idr,
    ROUND(AVG(CASE WHEN ms.book_value > 0 AND sp.close > 0 THEN sp.close / ms.book_value END), 2) AS pbv_sektor_x
FROM master_stocks ms
JOIN stock_prices sp ON sp.kode = ms.code AND sp.date = '2026-07-31'
WHERE ms.sector LIKE '%Energy%' AND sp.close > 0;
```

**Hasil Eksekusi Query 2 (DBeaver):**
![Hasil Eksekusi Query 2 - Komparasi IDX vs Agregat Database](./Screenshot%20from%202026-11-06%2013-53-42.png)

---

### Query 3: Rincian Konstituen Sektor Energi Berdasarkan Kontribusi Laba
```sql
SELECT 
    ms.code AS ticker,
    ms.name AS nama_perusahaan,
    sp.close AS harga_juli,
    ms.eps AS eps_emiten,
    ROUND(COALESCE(sp.listed_shares, 1) / 1e9, 2) AS saham_beredar_miliar,
    ROUND((sp.close * COALESCE(sp.listed_shares, 1)) / 1e12, 2) AS market_cap_triliun,
    ROUND((ms.eps * COALESCE(sp.listed_shares, 1)) / 1e12, 2) AS laba_bersih_triliun,
    ROUND(sp.close / NULLIF(ms.eps, 0), 2) AS pe_emiten
FROM master_stocks ms
JOIN stock_prices sp ON sp.kode = ms.code AND sp.date = '2026-07-31'
WHERE ms.sector LIKE '%Energy%'
  AND sp.close > 0
ORDER BY market_cap_triliun DESC;
```

**Hasil Eksekusi Query 3 (DBeaver):**

*Bagian 1 (Emiten Berkapitalisasi & Laba Terbesar - ADRO, BYAN, CUAN, BUMI, dsb):*
![Hasil Eksekusi Query 3 - Rincian Emiten Energi Bagian 1](./Screenshot%20from%202026-11-06%2013-56-09.png)

*Bagian 2 (Emiten Lapis Menengah):*
![Hasil Eksekusi Query 3 - Rincian Emiten Energi Bagian 2](./Screenshot%20from%202026-11-06%2013-57-06.png)

*Bagian 3 (Emiten Lapis Bawah & Emiten Rugi):*
![Hasil Eksekusi Query 3 - Rincian Emiten Energi Bagian 3](./Screenshot%20from%202026-11-06%2013-58-01.png)

