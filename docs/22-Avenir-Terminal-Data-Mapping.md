# Pemetaan Data Avenir Terminal (`/desk-brief/terminal`) — Tabel Database & Sumber Excel Admin Panel

Dokumen ini berisi pemetaan lengkap **100% 1-arah** untuk setiap modul dan komponen di **Avenir Terminal** (`/desk-brief/terminal`). Setiap komponen di Avenir Terminal MURNI dimuat dari tabel database MySQL lokal yang diisi melalui proses upload file Excel pada halaman Panel Admin terkait.

---

## 📌 Ringkasan Pemetaan Sumber Data (Terminal ➔ Database ➔ Admin Panel Excel)

| No | Modul / Komponen Terminal | Tabel Database MySQL | Halaman Panel Admin | Jenis File Excel yang Diupload |
|:---|:---|:---|:---|:---|
| **1** | **Header & Search Bar** (Profil ringkas emiten, Nama, Kode, Sektor, Sub-sektor, Saham Beredar, Market Cap) | `master_stocks` | **`/admin/master-stock`** | Excel Master Stock / Form CMS Master Stock |
| **2** | **Tab Fundamental (`FA`)** | | | |
| 2a | - Laba Rugi Kuartalan (Revenue, Operating Profit, Net Profit, EPS) | `emiten_financials` (`period_type='Quarterly'`) | **`/admin/financial-ratios`** | File Excel Financial Statement / Laporan Keuangan |
| 2b | - Neraca Keuangan (Total Assets, Total Liabilities, Total Equity, DER) | `emiten_financials` (`period_type='Quarterly'`) | **`/admin/financial-ratios`** | File Excel Financial Statement / Laporan Keuangan |
| 2c | - Arus Kas (CFO Operating, CFI Investing, CFF Financing) | `emiten_financials` (`period_type='Quarterly'`) | **`/admin/financial-ratios`** | File Excel Financial Statement / Laporan Keuangan |
| 2d | - Pasar, Sektor & Sub-Sektor (Rasio Agregat IDX 18 Kuartal) | `emiten_financials` (Garis Emiten) & `INDDATA` (Garis Sektor/Pasar) | **`/admin/financial-ratios`** | File Excel Financial Statement / Laporan Keuangan |
| 2e | - Financial Indicators (EPS, ROE, ROA, Net Margin, P/E, P/BV TTM) | `emiten_financials` & `stock_prices` (Harga EOD `close`) | **`/admin/financial-ratios`** & **`/admin/eod-uploads`** | Excel Keuangan + Excel Stock Summary Harian |
| 2f | - Nilai Intrinsik (DCF, Relative Valuation, DDM) | `emiten_financials` (`fcf`, `cfo`, `cfi`, `debt`, `cash`, `eps`, `bvps`) & `stock_prices` | **`/admin/financial-ratios`** & **`/admin/eod-uploads`** | Excel Keuangan + Excel Stock Summary Harian |
| **3** | **Tab Finansial Mentahan (`FS`)** (Income Statement, Balance Sheet, Cash Flow, Key Ratios Mentahan) | `emiten_financials` (`period_type='Quarterly'` & `'Annual'`) | **`/admin/financial-ratios`** | File Excel Financial Statement / Laporan Keuangan |
| **4** | **Tab Technical & Risk (`TA`)** (EOD Candlestick Chart, MA20/50/200, RSI, MACD, Stochastic, Beta, Volatility, Sharpe, Drawdown) | `stock_prices` (`date`, `open`, `high`, `low`, `close`, `volume`, `value`) | **`/admin/eod-uploads`** | File Excel Stock Summary Harian IDX |
| **5** | **Tab Transaksi (`TX`)** (Volume, Turnover Value, Frequency, Bandarmologi/Tick Size, Ticket Size Analysis) | `stock_prices` (`volume`, `value`, `frequency`, `close`) & `foreign_flow_daily` | **`/admin/eod-uploads`** | File Excel Stock Summary Harian IDX |
| **6** | **Tab Flow (`FL`)** (Cumulative Foreign Flow, Net Foreign Buy/Sell, Foreign vs Retail Volume, SMI Smart Money Index) | `foreign_flow_daily` (`foreign_buy`, `foreign_sell`, `foreign_net`) & `stock_prices` | **`/admin/eod-uploads`** | File Excel Stock Summary Harian IDX |
| **7** | **Tab Pola (`PT`)** (Chart Pattern Recognition: Support/Resistance, Breakout, Triangle, Double Bottom/Top) | `stock_prices` (`high`, `low`, `close`, `volume`) | **`/admin/eod-uploads`** | File Excel Stock Summary Harian IDX |
| **8** | **Tab Algo (`AL`)** (Algorithmic Trading Signals: Momentum, Mean Reversion, Trend Following) | `stock_prices` & `emiten_financials` | **`/admin/eod-uploads`** & **`/admin/financial-ratios`** | Excel Stock Summary + Excel Keuangan |
| **9** | **Tab Quant (`QT`)** (Quantitative Factor Scores: Value, Growth, Quality, Momentum, Low Volatility) | `emiten_financials` & `stock_prices` | **`/admin/financial-ratios`** & **`/admin/eod-uploads`** | Excel Keuangan + Excel Stock Summary |
| **10** | **Tab Profile (`PF`)** (Profil Emiten, Sektor/Sub-Sektor, Jumlah Lembar Saham, Market Cap, Listing Date) | `master_stocks` | **`/admin/master-stock`** | Excel Master Stock / Form CMS Master Stock |

---

## ⚙️ Aturan Pipeline Backend Rebuild Data (`php artisan terminal:build-data`)

1. **Perintah Pembangkitan Dataset**:
   - Dataset Avenir Terminal diproses secara otomatis dari database MySQL lokal via perintah `php artisan terminal:build-data`.
   - Hasil olahan disimpan ke file statis JS:
     - `public/js/avenir-terminal-data.js`
     - `public/js/avenir-terminal-data-extended.js`
     - `storage/app/terminal/avenir-terminal-data-extended.js`

2. **Aturan Hapus Total Fallback API / Dummy (Murni 1-Arah)**:
   - DILARANG KERAS membuat angka sintetis/dummy buatan (seperti `buildQuarters()` 20-kuartal generator) untuk emiten yang belum di-upload data Excel-nya.
   - Apabila emiten (seperti `BACH`) belum memiliki data di tabel `emiten_financials` (0/18 kuartal), Terminal WAJIB mengembalikan *empty state* / "Belum ada data", secara 1:1 akurat dengan audit Panel Admin.
   - DILARANG KERAS menarik/menimpa data keuangan maupun harga dari API eksternal (Sectors API / Yahoo Finance).
