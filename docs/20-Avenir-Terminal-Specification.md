# Avenir Terminal — Specification & Engineering Rules (v1.0)

> **Dokumen Terkait**: `docs/01-PRD.md`, `docs/02-Software-Architecture.md`, `docs/04-Database-Architecture.md`, `docs/11-Desk-Brief-Specification.md`, `docs/16-Ownership-Intelligence-Specification.md`.
> **PRD Source**: `docs/PRD/avenir-terminal/new/PRD-Avenir-Terminal.md`.

---

## 1. Ringkasan & Ruang Lingkup

**Avenir Terminal** adalah terminal analisis per-emiten untuk pasar saham Indonesia (IDX). Mengintegrasikan 9 modul analisis per emiten:
1. **Fundamental Kuartalan (FA / F1)**
2. **Finansial Laporan Keuangan (FS / F9)** (Disebelah kanan Fundamental)
3. **Risiko Harga & Teknikal (TA / F2)**
4. **Mikrostruktur Transaksi (TX / F3)**
5. **Pola Chart & Konfirmasi (PT / F4)**
6. **Uji Strategi Algo & Out-of-Sample (AL / F5)**
7. **Model Stokastik & GARCH Quant (QT / F6)**
8. **Aliran Broker & Foreign Flow (FL / F7)**
9. **Profil Emiten & Struktur Kepemilikan (PF / F8)**

### Tujuan Utama:
- **G1**: Seluruh data dilayani API, bukan ditanam dalam payload (~350 KB HTML/JS footprint).
- **G2**: Data fundamental & broker terperbarui otomatis via scheduler.
- **G3**: Angka backend dan frontend identik (selisih ≤ 1 unit desimal terakhir).
- **G4**: Waktu muat cepat di ponsel (First Contentful Paint < 2.5s pada 4G).

---

## 2. Prinsip Non-Negotiable (P1 – P7)

Setiap implementasi backend dan frontend WAJIB mematuhi 7 prinsip utama:

- **P1 — No Data Fabrication**: Nilai yang tidak tersedia dikirim `null`, bukan `0`, bukan forward-fill, dan bukan interpolasi. UI menampilkan badge "tidak tersedia".
- **P2 — Mandatory Dummy Labeling**: Setiap payload dummy wajib memiliki flag `"is_dummy": true` dan UI wajib menampilkan badge "Data demo".
- **P3 — Python Single Source of Truth**: Bila frontend dan backend menghitung indikator/metrik yang sama, kalkulasi backend adalah acuan utama.
- **P4 — Anomali Ditandai**: EPS negatif ditampilkan negatif. P/E dari laba bersih negatif dikirim `null`. Perubahan cakupan konsolidasi wajib diberi catatan.
- **P5 — Random Benchmark Gate**: Setiap klaim performa strategi atau pola wajib dibandingkan dengan sinyal acak yang melewati protokol seleksi identik. Jika tidak mengalahkan acak, tidak boleh diterbitkan sebagai sinyal live.
- **P6 — Regular Market Foreign Flow**: Foreign flow hanya menghitung transaksi pasar reguler, dilarang mencampur transaksi pasar negosiasi.
- **P7 — Ownership Labeling Boundaries**: Pengumuman KSEI ≥5% yang bersifat scripless ditandai `"partial": true`. Bila `partial = true`, persentase sisa DILARANG dilabeli sebagai "masyarakat".
- **P8 — Mandatory USD to IDR Currency Conversion**: Seluruh data laporan keuangan yang ber-denominasi USD (misal AADI, ADRO) WAJIB dikonversi ke Rupiah (IDR) menggunakan kurs transaksi/tahun terkait (~16.000 IDR/USD) agar seluruh grafik dan tabel konsisten dalam Miliar IDR (Rp).

---

## 3. Spesifikasi 8 Modul Analisis

### 3.1 Chart Harga (Always Rendered)
- Candlestick canvas murni tanpa dependensi library pihak ketiga yang berat.
- Interval: D (Harian), W (Mingguan), M (Bulanan).
- Skala: Linear / Logaritmik, Seret & Zoom berpusat kursor.
- Overlay: MA20, MA50, MA200, EMA, Bollinger Bands, VWAP, Donchian, Zigzag, Pola Chart.
- Panel Terpisah: Volume, RSI, MACD, ATR, Stochastic, OBV.

### 3.2 Fundamental (F1 / FA)
- 8 kuartal terakhir: Pendapatan, Laba Operasi, Laba Bersih, Margin Operasi/Bersih.
- Neraca: Total Aset, Liabilitas, Ekuitas, Cash & Equivalents.
- Arus Kas: Kas Operasi, Investasi, Pendanaan, Free Cash Flow.
- Rasio: EPS, BVPS, ROE, ROA, NPM, P/E, P/BV, DER.
- P/E dikirim `null` bila laba negatif.

### 3.3 Technical & Risk (F2 / TA)
- Drawdown Underwater, Distribusi Return Harian, Rolling Volatility (20-day annualized), Rolling Sharpe (60-day, Rf 5.75%).
- Uji Sinyal Teknikal (13 kondisi × 4 horizon dengan t-stat terkoreksi overlap).
- Variance Ratio Multi-Horizon (Uji Lo–MacKinlay).
- Parameter Heatmap MA Crossover (Sharpe Grid).
- Support & Resistance (Swing pivot + Pivot klasik), Diagnostik Hurst/variance ratio.

### 3.4 Transaksi (F3 / TX)
- Daily Turnover, Volume vs Rata-rata 20 Hari, OBV, A/D Line, Daily Range (High-Low), Gap Pembukaan.
- Top 10 Sesi Volume Terbesar & Statistik Likuiditas.

### 3.5 Pola Chart (F4 / PT)
- Deteksi 8 Pola Chart berbasis Zigzag pivot: Double Bottom/Top, Head & Shoulders, Inverse H&S, Bullish/Bearish Flag, Ascending/Descending Triangle.
- Ambang Ayunan: 3× deviasi harian (clamped 4%–18%), panjang kaki min 8 bar, window dedupe 12 bar.
- Titik Konfirmasi: Bar saat harga menembus neckline/resistensi.

### 3.6 Algo Strategy (F5 / AL)
- Backtest 7 keluarga strategi: 60% In-Sample (IS), 40% Out-of-Sample (OOS).
- Biaya Transaksi: 0.15% beli, 0.25% jual.
- Filter kelolosan: Trades ≥ 6, Sharpe OOS > 0.3, CAGR > Buy & Hold.

### 3.7 Quant Stochastic (F6 / QT)
- GARCH(1,1) & GJR-GARCH Maximum Likelihood (Nelder-Mead).
- Monte Carlo Projection 63 Hari dengan Student-t Innovation.
- Uji Kupiec POF untuk VaR 95% & 99%.

### 3.8 Flow (F7 / FL)
- Gauge Aksi Broker, Ringkasan Top Accumulator & Distributor (Maksimal 14 hari sesuai batasan Sectors API).
- Daily & Cumulative Foreign Flow (Reguler Market).
- Split Kohort Investor (Retail, Mixed, Institutional, BUMN) & Lead-Lag Correlation.

### 3.9 Profile (F8 / PF)
- Profil Perusahaan, Struktur Kepemilikan (KSEI > 1% & 100%).
- Composite 7-Factor Radar Score (Value 24%, Quality 20%, Growth 14%, Safety 14%, Yield 12%, Re-rating 8%, Size 8%).

### 3.10 Finansial (F9 / FS — Mentahan Laporan Keuangan)
- Terletak di sebelah kanan tab **Fundamental (FA)**.
- Mentahan ekspor Laporan Keuangan (Income Statement / Laba Rugi, Balance Sheet / Neraca, Cash Flow / Arus Kas).
- Filter Periode: `Annual` (5 tahun) vs `Quarterly` (8 kuartal).
- Mode Format: Currency Nominal (`$`), Persentase YoY/Margin (`%`).
- Mode Visual: Tampilan Tabel Matriks (`📋`) & Tampilan Grafik Trend (`📊`).

---

## 4. Spesifikasi Endpoint API Internal & Catatan Arsitektur

> **Catatan Infrastruktur Sistem**: Domain `https://api.avenir.internal/v1` pada dokumen PRD draf dari client adalah **placeholder konseptual**. Sistem Avenir dikembangkan dengan arsitektur **Monolitik Laravel 13 + Vue 3 (Inertia v2)**. Seluruh endpoint API dilayani secara internal oleh controller Laravel pada domain utama melalui relative path (`/api/...` di `routes/web.php`). Tidak ada microservice eksternal atau server API terpisah.

| Endpoint | Method | Fungsi & Modul | Controller / Handler |
|---|---|---|---|
| `/api/emiten/{symbol}/financials` | GET | Financial Statement 8 Kuartal (FA & PF) | `MasterStockController` / `FinancialsController` |
| `/api/emiten/{symbol}/flow` | GET | Broker Summary & Foreign Flow (FL) | `SmartMoneyController` |
| `/api/emiten/{symbol}/risk` | GET | OHLCV, Risk & Performance Metrics (TA) | `StockHistoricalController` |
| `/api/emiten/{symbol}/transaction` | GET | Liquidity & Transaction Metrics (TX) | `StockHistoricalController` |
| `/api/emiten/{symbol}/ownership` | GET | Struktur Kepemilikan & KSEI 1% / 5% (PF) | `OwnershipController` |
| `/api/universe` | GET | List emiten, sektor, sub-industri & ketersediaan data | `MasterStockController` |
| `/api/health` | GET | Status service, kuota Sectors terpakai & cache age | `HealthController` |

### Aturan Parser CSV Harga Harian:
- **Format Indonesia**: `Tanggal,Terakhir,...` (`DD/MM/YYYY`, titik = ribuan, koma = desimal).
- **Format Inggris**: `Date,Price,...` (`MM/DD/YYYY`, koma = ribuan, titik = desimal).
- Parser DILARANG MENEBAK; harus tervalidasi eksplisit agar tanggal dan harga tidak bergeser 100×.

---

## 5. Kinerja & Target Latensi

- Ukuran HTML / Footprint: < 500 KB.
- API Response (Cache Hit): < 150 ms (p95).
- API Response (Cache Miss): < 2.0 s (p95).
- Render Tab Technical: < 800 ms.
- Computation Tab Quant: < 2.0 s (di-cache per emiten).
