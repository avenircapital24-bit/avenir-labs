# PRD & Analisa Planning: Integrasi Data Dashboard Makro (Demo / Branch `master`)

**Status:** Draft untuk Diskusi Tim IT & Riset  
**Target Environment:** Demo (`demo.researchavenir.com` / branch `master`) sebelum rilis ke `live`  
**Referensi Utama:**
- `PRD Domestik Makro — Avenir Research` (7 Tab: Makro, Indikator, Konsensus, Obligasi, Seri, Kuantitatif, Pasar Saham)
- `PRD Global Macro Monitor — Avenir Research` (1 Layar: Makro AS, Kurva Yield Treasury, Lintas Aset, Indeks Global, Kuantitatif)
- Implementasi saat ini di `master`: `DashboardMakroController.php`, `DashboardMakro/Show.vue`, `domestik.html`, `global.html`

---

## 1. Latar Belakang & Prinsip Rilis

Saat ini di branch `master` (demo):
- Tab **Pasar Saham (`#pasar`)** sudah dirender *native* dari endpoint real `/dashboard-makro/pasar-saham-data` (`DeskBriefController::data()`).
- Namun **6 tab Domestik Makro lainnya** (`Makro`, `Indikator`, `Konsensus`, `Obligasi`, `Seri`, `Kuantitatif`) dan halaman **Global Macro Monitor** masih memakai data statis/hardcoded di file HTML.
- Sesuai arahan manajemen: **Dashboard Makro tidak boleh naik ke production (`live`) sebelum seluruh panel bebas dari data dummy/statis.**

Tujuan dokumen ini adalah menyepakati **arsitektur sumber data resmi** (tanpa membebani tim riset dengan input manual satu per satu di Admin) dan **rencana implementasi bertahap** antara Tim IT dan Tim Riset.

---

## 2. Audit Ketersediaan Data (Sudah Ada vs Masih Kosong)

### A. Data yang Sudah Ada di Ekosistem Desk Brief / Terminal (`db_avenir_live`)
Data berikut **sudah tersedia** dan dapat langsung diintegrasikan ke Dashboard Makro:
1. **Pasar Saham & Sektor**: Seluruh 13 panel Desk Brief (Market Regime, Signal Confluence, Foreign Flow, RRG Sektor & 25 Emiten per Sektor, Heatmap, Korelasi, Top Movers).
2. **Harga & Komoditas**: IHSG, LQ45, IDX30, USD/IDR, Brent, Gold (dari pipeline EOD / Yahoo Finance).
3. **Stress & Risiko Domestik**: Drawdown IHSG, volatilitas IHSG, volatilitas IDR, dan SBN 10Y (untuk komponen domestik Risk Monitor).

### B. 11 Item Domestik yang Masih Kosong / Belum Tersambung
Berdasarkan hasil pengecekan analis, berikut 11 komponen yang perlu disiapkan sumber datanya:
1. **BI Rate** (bulanan / keputusan RDG BI)
2. **IKK** — Indeks Keyakinan Konsumen (bulanan, BI)
3. **Penjualan Eceran** — Retail Sales YoY (bulanan, BI)
4. **Kredit** — Pertumbuhan Kredit Perbankan YoY (bulanan, BI/OJK)
5. **Transaksi Berjalan** — Current Account % PDB / US$ Miliar (kuartalan, BI)
6. **SBN 2Y** (harian)
7. **SBN 5Y** (harian)
8. **INDONIA** (harian, BI)
9. **PMI Manufaktur** (bulanan, S&P Global)
10. **CDS 5Y Indonesia** (harian)
11. **Angka Konsensus (`Forecast / Actual / Prev`)** untuk tabel **Catalyst Calendar** (rilis BI, BPS, The Fed, dll.)

### C. Data Global Macro Monitor (AS & Indeks Global)
- **Yield Treasury AS**: UST 3M, 2Y, 5Y, 10Y, 30Y + spread `2s10s`, `10Y-3M`, `30Y-10Y`.
- **Makro AS**: EFFR (Fed Funds Rate), CPI YoY, Unemployment Rate, Real GDP YoY, NFP, PCE, Retail Sales, Sahm Rule proxy.
- **Risiko & Lintas Aset**: VIX (`VIXCLS`), Broad Dollar (`DTWEXBGS`), S&P 500, Nasdaq, Dow, WTI, Emas, Bitcoin, serta 6+ indeks global utama.

---

## 3. Arsitektur 3 Jalur Sumber Data (Tanpa Biaya API Mahal)

Agar data akurat, otomatis untuk seri harian, dan tetap praktis bagi tim riset untuk seri bulanan/kuartalan, sumber data dibagi menjadi **3 jalur**:

### Jalur 1 — Python Cron Job EOD (Data Harian Pasar & Obligasi Domestik)
- **Cakupan Data:** `SBN 2Y` (`ID02Y`), `SBN 5Y` (`ID05Y`), `SBN 10Y` (`ID10Y`), `CDS 5Y` (`ID5Y` / `IDGV5YUSD`), `USD/IDR`, dan `INDONIA`.
- **Sumber Teknis:**
  - **TradingView Bond / Scanner API** (`scanner.tradingview.com/indonesia/scan` atau `bond/scan` via Python `requests` / `tvDatafeed`) untuk penutupan harian SBN 2Y, 5Y, 10Y, CDS 5Y, dan USD/IDR. *(Gratis, stabil, tanpa API key berbayar).*
  - **Web Scrape / Fetch Resmi BI atau PHEI** untuk `INDONIA` harian (dengan fallback/verifikasi silang jika struktur halaman BI berubah).
- **Jadwal:** Berjalan otomatis via cron EOD setiap hari bursa (mis. 17:30 WIB & 18:30 WIB) dan menyimpan hasilnya ke database / JSON cache terstruktur.

### Jalur 2 — FRED API Resmi (Data Makro & Yield Global)
- **Cakupan Data:**
  - *Global Macro Monitor*: `DGS3MO`, `DGS2`, `DGS5`, `DGS10`, `DGS30`, `EFFR`, `CPIAUCSL`, `UNRATE`, `GDPC1`, `PAYEMS`, `PCEPI`, `RSAFS`.
  - *Risk Monitor Global* (di Domestik Makro): `VIXCLS`, `DGS10`, `T10Y2Y`, `DTWEXBGS`.
- **Sumber Teknis:** REST API resmi Federal Reserve Economic Data (`https://api.stlouisfed.org/fred/series/observations?series_id=...&api_key=...&file_type=json`).
- **Keamanan:** Gratis dan resmi dengan API Key; seluruh pemanggilan dilakukan di backend (Laravel/Python cron), API Key disimpan di `.env` (tidak pernah diekspos ke frontend).

### Jalur 3 — Google Sheets Master Makro / Upload CSV Terstandar (Data Bulanan, Kuartalan & Konsensus)
- **Cakupan Data:** `BI Rate`, `IKK`, `Penjualan Eceran`, `Kredit`, `Transaksi Berjalan`, `PMI Manufaktur`, serta tabel **Catalyst Calendar & Konsensus (`Event`, `Tanggal/WIB`, `Actual`, `Forecast`, `Previous`, `Impact`)**.
- **Alur Kerja Praktis:**
  - Tim Riset cukup memperbarui **1 file Google Sheets Master Makro** (terdiri dari beberapa tab rapi: `Indikator_Bulanan`, `Indikator_Kuartalan`, `Kalender_Konsensus`), atau mengunggah file CSV/Excel template di Admin Panel.
  - Backend menarik URL **Publish-to-Web CSV** (`https://docs.google.com/spreadsheets/d/{SHEET_ID}/export?format=csv&gid={GID}`) via cron berkala atau tombol **"Sync Data Makro"** di Admin Panel.
- **Keuntungan:** Tim IT tidak perlu membangun puluhan form input manual di Admin Panel, dan Tim Riset bisa memperbarui angka tepat setelah rilis BI/BPS tanpa perlu bolak-balik export/upload file.

---

## 4. Arsitektur Penyajian di Aplikasi (`master` → `live`)

Untuk menggantikan `domestik.html` dan `global.html` yang saat ini masih menyuntikkan objek statis:
1. **Backend Endpoint Terpusat** (`/api/macro/domestik` & `/api/macro/global`, atau via Inertia props / JSON cache di `storage/app/public/macro/`):
   - Menggabungkan hasil **Jalur 1 (EOD)** + **Jalur 2 (FRED)** + **Jalur 3 (Google Sheets / Upload)** + **Desk Brief (`market_snapshots`, `desk_briefs`)**.
   - Menyertakan metadata `as_of` (tanggal update terakhir) pada setiap seri agar pengguna tahu kesegaran data.
   - Jika suatu seri belum memiliki data dari sumber resmi, UI menampilkan status eksplisit **"Data belum tersedia"** (tidak pernah menampilkan angka dummy).
2. **Konsistensi Tema (Light & Dark Mode)**:
   - Menghilangkan paksaan background gelap (`#080E0A`) di `Show.vue` dan `serveRawHtml()`, serta menyelaraskan seluruh komponen Dashboard Makro dengan token `--brand-paper`, `--brand-ink`, dan `--brand-border`.

---

## 5. Rencana Implementasi Bertahap (Planning)

### Fase 1 — Pondasi Data & Penyimpanan (Estimasi: 2–3 hari)
1. **Desain Tabel / Cache Makro**: Buat tabel `macro_series` (kolom: `series_key`, `region` [`domestik`/`global`], `frequency` [`daily`/`monthly`/`quarterly`], `date`, `value`, `unit`, `source`, `updated_at`) dan `macro_calendar` (`event_date`, `time_wib`, `country`, `event_name`, `impact`, `actual`, `forecast`, `previous`, `source`).
2. **Script Python EOD (Jalur 1)**: Tarik SBN 2Y, SBN 5Y, SBN 10Y, CDS 5Y, USD/IDR via TradingView Scanner + scrape INDONIA BI; simpan ke `macro_series` + jalankan via cron harian.
3. **Sync FRED API (Jalur 2)**: Buat command Laravel/Python untuk mengambil seri AS & global dari `api.stlouisfed.org` menggunakan `FRED_API_KEY` di `.env`.

### Fase 2 — Jembatan Google Sheets & Admin Sync (Estimasi: 2 hari)
1. Buat template **Google Sheets Master Makro** bersama Tim Riset (3 sheet: `Makro_Bulanan`, `Makro_Kuartalan`, `Catalyst_Calendar`).
2. Buat command `php artisan macro:sync-sheets` (+ tombol **"Sync Makro"** dan opsi upload CSV fallback di Admin Panel) yang memvalidasi format angka/tanggal sebelum masuk ke database.

### Fase 3 — Integrasi Frontend Dashboard Makro di `master` & QA (Estimasi: 3–4 hari)
1. Sambungkan **6 tab Domestik Makro** (`Makro`, `Indikator`, `Konsensus`, `Obligasi`, `Seri`, `Kuantitatif`) ke endpoint API/JSON hasil Fase 1 & 2, menggantikan data statis di `domestik.html`.
2. Sambungkan **Global Macro Monitor** (`global.html` / komponen Vue) ke data FRED + indeks global EOD.
3. Hapus seluruh fallback dummy di frontend, uji di **Mode Terang & Mode Gelap** serta **Mobile (390px) & Desktop (1360px)**.
4. Setelah seluruh tab lolos verifikasi Tim Riset di `demo.researchavenir.com` (`master`), baru siap di-merge ke `live`.

---

## 6. Poin Diskusi & Keputusan yang Dibutuhkan dari Tim

1. **Tim IT:**
   - Mengonfirmasi stabilitas endpoint TradingView Scanner (`ID02Y`, `ID05Y`, `ID10Y`, `ID5Y`) dari IP server VPS production/demo (`101.50.1.12`) agar tidak terkena rate-limit/blokir.
   - Menyiapkan `FRED_API_KEY` (gratis) di `.env` server.
   - Menyepakati apakah penyimpanan cukup di tabel SQL `macro_series` + `macro_calendar` atau sekaligus diekspor ke JSON statis untuk kecepatan render.
2. **Tim Riset (Mas Wisnu & Analis):**
   - Menyepakati struktur kolom template **Google Sheets Master Makro** (11 item kosong + Catalyst Calendar) dan PIC yang memperbarui setelah rilis BI/BPS.
   - Mengonfirmasi apakah untuk seri **SBN 2Y & 5Y** cukup memakai data EOD TradingView, sedangkan **BI Rate & indikator kuartalan** dikelola lewat Google Sheets / upload CSV berkala.
   - Menentukan aturan tampilan jika salah satu seri telat rilis: tampilkan tanggal `as_of` terakhir atau label `Menunggu rilis`.
