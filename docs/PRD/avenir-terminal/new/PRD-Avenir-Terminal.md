# PRD — Avenir Terminal

**Versi** 1.0 · **Tanggal** 7 Agustus 2026 · **Status** siap implementasi backend
**Pemilik produk** Avenir Research · **Penerima** tim developer

---

## 1. Ringkasan

Avenir Terminal adalah terminal analisis per-emiten untuk pasar saham Indonesia (IDX). Satu emiten dipilih, lalu delapan modul analisis menampilkan sisi berbeda dari emiten tersebut: fundamental kuartalan, risiko harga, mikrostruktur transaksi, pola chart, uji strategi, model stokastik, aliran broker, dan profil perusahaan.

Saat ini seluruh produk berjalan sebagai **satu berkas HTML mandiri (2,8 MB)** dengan data tertanam. PRD ini mendefinisikan pemindahan data ke API sehingga berkas HTML kembali ringan (~350 KB) dan data dapat diperbarui tanpa build ulang.

### 1.1 Tujuan rilis ini

| # | Tujuan | Ukuran keberhasilan |
|---|---|---|
| G1 | Seluruh data dilayani API, bukan ditanam | HTML < 500 KB, semua modul terisi dari endpoint |
| G2 | Data fundamental & broker terperbarui otomatis | Job harian sukses ≥ 95% hari bursa |
| G3 | Angka backend dan frontend identik | Selisih ≤ 1 unit desimal terakhir pada uji paritas |
| G4 | Waktu muat dapat diterima di ponsel | First contentful paint < 2,5 detik pada 4G |

### 1.2 Bukan tujuan rilis ini

- Eksekusi order atau integrasi broker
- Data intraday / real-time streaming (harian sudah cukup)
- Multi-user, autentikasi, atau personalisasi portofolio
- Rekomendasi beli/jual otomatis

---

## 2. Prinsip yang tidak bisa ditawar

Prinsip ini mengikat implementasi. Pelanggaran atasnya dianggap bug tingkat tinggi, bukan preferensi gaya.

**P1 — Jangan mengarang data.** Nilai yang tidak tersedia dikirim `null`, bukan 0, bukan hasil forward-fill, bukan interpolasi. Frontend menampilkan "tidak tersedia" dan alasannya.

**P2 — Data contoh wajib berlabel.** Setiap payload yang bukan berasal dari sumber sebenarnya membawa `is_dummy: true`. UI menampilkan badge `Data demo`. Data dummy dilarang masuk lingkungan produksi.

**P3 — Skrip Python adalah acuan.** Bila frontend dan backend menghitung hal yang sama, nilai backend yang benar. Perbedaan harus dijelaskan, bukan didiamkan.

**P4 — Anomali ditandai, bukan disembunyikan.** EPS negatif tampil negatif. P/E dari laba negatif dikirim `null` karena tidak bermakna. Perubahan cakupan konsolidasi diberi catatan.

**P5 — Uji statistik menyertakan pembanding acak.** Setiap klaim "strategi/pola ini bekerja" harus dibandingkan dengan sinyal acak yang melewati protokol seleksi identik. Tanpa itu, hasilnya tidak boleh diterbitkan sebagai sinyal.

**P6 — Foreign flow hanya pasar reguler.** Angka yang mencampur transaksi negosiasi dilarang dipakai.

**P7 — Kepemilikan tidak boleh dilabeli "masyarakat" tanpa syarat.** Lihat §6.5.

---

## 3. Arsitektur

```
┌───────────────────────┐     ┌──────────────────────┐     ┌─────────────────┐
│  Sumber data          │     │  Avenir Backend      │     │  Avenir         │
│  · Sectors API        │────▶│  FastAPI + scheduler │────▶│  Terminal       │
│  · CSV harga harian   │     │  · klien + cache     │     │  (HTML/JS)      │
│  · XLSX KSEI ≥1%      │     │  · transform         │     │                 │
└───────────────────────┘     │  · store (Postgres)  │     └─────────────────┘
                              └──────────────────────┘
```

**Backend** menormalkan seluruh sumber menjadi kontrak JSON tetap. Frontend tidak pernah memanggil Sectors API langsung — kunci API tidak boleh ada di sisi klien.

**Pembagian perhitungan.** Deret yang bisa diturunkan dari OHLCV dihitung di browser untuk menghemat payload: MA, drawdown, rolling volatility, return harian, dan enam deret transaksi (turnover, rasio volume, rentang, gap, OBV, A/D). Backend tetap wajib menyediakan endpoint yang mengembalikan nilai-nilai ini agar konsumen lain (mis. Screener, DeskBrief) tidak perlu mengimplementasi ulang, dan agar paritas dapat diuji.

---

## 4. Cakupan data saat ini

| Kategori | Jumlah | Keterangan |
|---|---|---|
| Emiten di selector | 45 | Universe LQ45 dengan data fundamental |
| Emiten berdata harga asli | 40 | 37 di dalam universe + ELSA, NCKL, INDY di luar |
| Emiten masih data demo | 8 | CPIN, CUAN, GOTO, MDKA, MEDC, SCMA, SMGR, TOWR |
| Rentang harga terpanjang | 1.345 sesi | 4 Jan 2021 – 7 Ags 2026 |
| Riwayat pendek | AADI 391, MBMA 779, PGEO 813, ADMR 1.093 | listing setelah 2021 |
| Aliran broker | 0 emiten asli | seluruhnya masih demo, menunggu kuota Sectors |
| Kepemilikan ≥1% | 45 emiten | KSEI per 31 Jul 2026 |

**Prioritas pengisian:** (a) broker summary untuk seluruh emiten, (b) harga asli untuk 8 emiten sisa, (c) fundamental kuartalan otomatis menggantikan snapshot statis.

---

## 5. Spesifikasi modul

### 5.1 Chart harga (selalu tampil)

Chart candlestick di canvas, tanpa pustaka pihak ketiga.

| Kemampuan | Detail |
|---|---|
| Interaksi | seret untuk geser, roda/pinch untuk zoom berpusat kursor, seret sumbu harga/waktu untuk mengubah skala, klik ganda mengembalikan skala harga otomatis |
| Interval | D / W / M; rentang panjang otomatis beragregasi (3T→mingguan, ALL→bulanan) |
| Agregasi | open = bar pertama, high = maksimum, low = minimum, close = bar terakhir, volume dijumlahkan; MA dihitung ulang pada deret hasil agregasi |
| Batas kepadatan | lebar candle minimum ~2,5 px; kelebihan bar digeser, bukan dipadatkan |
| Indikator | seluruhnya lewat tombol ƒx |
| Label sumbu waktu | dijangkar dari bar terbaru mundur ke kiri, sehingga tanggal terakhir selalu berlabel |

**Indikator overlay (panel harga):** MA, EMA, Bollinger Bands, VWAP, Donchian, ZigZag, Pola Chart
**Indikator panel terpisah:** Volume, RSI, MACD, ATR, Stochastic, OBV

Setiap indikator punya baris legend: nama, parameter, nilai pada posisi crosshair, tombol sembunyikan dan hapus.

### 5.2 Tab Fundamental (F1)

Sumber: `GET /api/emiten/{symbol}/financials` (§6.1).

Menampilkan 8 kuartal terakhir: pendapatan, laba operasi, laba bersih, margin bersih; neraca (aset, liabilitas, ekuitas); arus kas operasi/investasi/pendanaan; serta rasio EPS, ROE, ROA, NPM, P/E, P/BV.

**Aturan tampilan:** P/E dikirim `null` bila laba negatif. Rasio historis yang belum tersedia ditampilkan kosong dengan catatan, bukan diisi nol.

### 5.3 Tab Technical & Risk (F2)

Sumber: `GET /api/emiten/{symbol}/risk`. Tab ini **tidak lagi memuat plot indikator** — semua indikator ada di chart. Isinya murni analisis:

- Drawdown underwater, distribusi return, rolling volatility 20 hari, rolling Sharpe 60 hari (Rf dapat diatur), perbandingan return kumulatif antar emiten, autokorelasi return
- Uji sinyal teknikal: 13 kondisi × 4 horizon, selisih terhadap baseline dengan t-stat terkoreksi overlap
- Return terkondisi per bucket RSI / %B / ADX / rezim volatilitas
- Variance ratio multi-horizon (uji Lo–MacKinlay)
- Struktur pergerakan: panjang run vs harapan acak, efficiency ratio, porsi waktu di atas MA200
- Peta parameter MA crossover (grid Sharpe)
- Support & resistance (swing pivot + pivot klasik), diagnostik Hurst/variance ratio/vol clustering, ringkasan teknikal berbasis 5 sinyal
- Peta musiman, tabel risk/return, tail risk, trailing returns, drawdown episodes

**Filter rentang per kartu:** 1T / 3T / 5T / ALL pada kartu deret waktu, tiap kartu independen.

### 5.4 Tab Transaksi (F3)

Turnover harian, volume vs rata-rata 20 hari, OBV, A/D line, rentang harian, gap pembukaan, statistik likuiditas, perilaku perdagangan, 10 sesi volume terbesar. Filter rentang per kartu seperti §5.3.

### 5.5 Tab Pola (F4)

Deteksi 8 pola chart dari deret pivot zigzag, lalu **menguji apakah pola meramal sesuatu**.

| Parameter | Nilai | Alasan |
|---|---|---|
| Ambang ayunan zigzag | 3 × deviasi harian, dibatasi 4%–18% | ambang tetap membuat saham bergejolak menghasilkan ratusan pivot palsu |
| Panjang kaki minimum | 8 bar | mencegah "double bottom" berumur 1–2 hari |
| Rentang pola minimum | 25 bar (H&S 40 bar) | |
| Toleransi puncak/lembah setara | 4% (bahu H&S 8%) | bahu jarang setara persis |
| Jendela dedupe | 12 bar | satu gerakan pernah dihitung sebagai 3 pola sekaligus |
| Tiang flag | satu kaki zigzag, retrace wajib 15%–60%, lebar ≤ 12% | tanpa ini reli menanjak terus ikut terlabeli flag |
| N minimum untuk t-stat | 10 | N=2 pernah menghasilkan t=113 |

Titik **konfirmasi** adalah bar saat harga menembus neckline/resistensi; seluruh return diukur setelah titik itu. Pola bearish dinilai dari sisi posisi jual.

### 5.6 Tab Algo (F5)

Backtest 7 keluarga strategi pada seluruh emiten berdata asli.

| Aturan | Nilai |
|---|---|
| Pembagian data | 60% pertama in-sample (pemilihan parameter), 40% sisa out-of-sample (penilaian) |
| Eksekusi | sinyal hari t−1 dieksekusi pada penutupan hari t |
| Biaya | 0,15% beli + 0,25% jual, dibebankan tiap perubahan posisi |
| Posisi | long/flat saja |
| Gerbang lolos | transaksi ≥ 6, Sharpe OOS > 0,3, CAGR mengalahkan buy & hold, drawdown tidak lebih dalam |
| Pembanding acak | sinyal acak melewati protokol seleksi identik (P5) |

**Sinyal live hanya diterbitkan bila tingkat kelolosan strategi melampaui pembanding acak.** Saat ini tidak: 8,1% vs 17,7%, sehingga panel status aturan menampilkan peringatan bahwa kolom LONG/CASH bukan rekomendasi.

### 5.7 Tab Quant (F6)

GARCH(1,1) dan GJR-GARCH via maximum likelihood (Nelder-Mead), proyeksi Monte Carlo 63 hari dengan inovasi student-t, block bootstrap pembanding, volatility cone, deteksi rezim, dan **validasi Kupiec proportion-of-failures** untuk VaR 95% dan 99%.

Perhitungan berat (~1,3 detik), dijalankan saat tab dibuka dan di-cache per emiten.

### 5.8 Tab Flow (F7)

Sumber: `GET /api/emiten/{symbol}/flow` (§6.2). Panel: gauge aksi broker, ringkasan broker (nilai/lot/frekuensi/harga rata-rata), distribusi diverging, aliran net kumulatif per broker, foreign flow harian dan kumulatif, posisi & P/L broker, split kohort, asing vs domestik, net flow vs harga dengan korelasi lead-lag, mikrostruktur (HHI, momentum, rotasi), dan analisis naratif.

### 5.9 Tab Profile (F8)

Profil perusahaan, struktur kepemilikan dengan toggle `> 1%` / `100%`, neraca ringkas, rasio kunci, skor 7 faktor, tren kuartalan, peer sub-industri, posisi di universe.

---

## 6. Spesifikasi API

Basis: `https://api.avenir.internal/v1`. Seluruh respons JSON UTF-8. Waktu ISO-8601. Nilai uang dalam rupiah penuh kecuali disebut lain.

### Konvensi umum

**Header**

| Header | Wajib | Keterangan |
|---|---|---|
| `Authorization: Bearer <token>` | ya | token layanan, bukan kunci Sectors |
| `X-Request-Id` | tidak | diteruskan ke log |

**Amplop respons**

```jsonc
{
  "data":  { },                 // muatan
  "meta": {
    "symbol": "BBCA",
    "as_of": "2026-08-07",      // tanggal data, bukan tanggal permintaan
    "source": "sectors-api",    // sectors-api | csv-upload | ksei | dummy
    "is_dummy": false,
    "cached": true,
    "cache_age_s": 1820
  }
}
```

**Kode kesalahan**

| HTTP | `error.code` | Kapan |
|---|---|---|
| 400 | `bad_request` | parameter tidak valid |
| 404 | `not_found` | simbol tidak dikenal atau tidak ada data untuk rentang itu |
| 422 | `insufficient_data` | data ada tapi kurang untuk perhitungan (mis. < 30 sesi) |
| 429 | `rate_limited` | batas pemanggilan klien |
| 503 | `upstream_quota` | kuota Sectors habis; **jangan** kembalikan data karangan |
| 502 | `upstream_error` | kegagalan lain dari sumber |

```jsonc
{ "error": { "code": "upstream_quota",
             "message": "Kuota Sectors habis pada endpoint broker-summary",
             "retry_after_s": 3600 } }
```

---

### 6.1 Financial — `GET /api/emiten/{symbol}/financials`

Laporan keuangan kuartalan, sumber utama tab Fundamental dan bagian Profile.

**Parameter**

| Nama | Tipe | Default | Keterangan |
|---|---|---|---|
| `n_quarters` | int 1–20 | 8 | jumlah kuartal terakhir |
| `include` | csv | `income,balance,cashflow,ratios` | bagian yang dikembalikan |
| `currency` | enum | `IDR` | hanya IDR saat ini |
| `unit` | enum `full`\|`million`\|`billion` | `million` | satuan nilai uang |

**Pemetaan sumber.** Sectors `fetch-quarterly-financials` (1 kredit per kuartal, strictly per-ticker; `n_quarters=20` berbiaya sama dengan `n_quarters=8` — hanya jumlah ticker yang menaikkan biaya). Nilai dari `get-company-financial` datang dalam **juta IDR** dan harus dibagi 1.000 untuk konsisten dengan miliar; `roa`/`roe` dari endpoint itu **sudah dalam persen**, jangan dikali 100 lagi.

**Respons**

```jsonc
{
  "data": {
    "symbol": "BBCA",
    "name": "Bank Central Asia Tbk.",
    "sector": "Financials",
    "sub_industry": "Banks",
    "is_syariah": false,
    "unit": "million",
    "fiscal_dates": ["2024-06-30","2024-09-30","2024-12-31","2025-03-31",
                     "2025-06-30","2025-09-30","2025-12-31","2026-03-31"],
    "labels": ["24 Q2","24 Q3","24 Q4","25 Q1","25 Q2","25 Q3","25 Q4","26 Q1"],

    "income": {
      "revenue":      [26832.8, 27863.4, 27769.7, 28124.3, 28589.9, 29162.7, 27987.7, 28434.1],
      "operating":    [17307.5, 17623.7, 17371.6, 17455.7, 18338.0, 17973.3, 17493.9, 18077.1],
      "net_income":   [14000.3, 14223.1, 13764.3, 14147.8, 14881.7, 14400.0, 14159.4, 14695.5],
      "net_margin":   [52.2, 51.0, 49.6, 50.3, 52.1, 49.4, 50.6, 51.7]
    },
    "balance": {
      "assets":       [1425417.2, null, null, null, null, null, null, 1640830.6],
      "liabilities":  [1176303.9, null, null, null, null, null, null, 1370360.2],
      "equity":       [ 249113.3, null, null, null, null, null, null,  259358.8]
    },
    "cashflow": {
      "operating":    [ 21440.1, null, null, null, null, null, null,  18922.4],
      "investing":    [-13209.8, null, null, null, null, null, null, -11004.2],
      "financing":    [ -6120.4, null, null, null, null, null, null,  -5844.9]
    },
    "ratios": {
      "eps":  [null, null, null, null, null, null, null, 120.41],
      "bvps": [null, null, null, null, null, null, null, 2125.15],
      "roe":  [null, null, null, null, null, null, null, 22.66],
      "roa":  [null, null, null, null, null, null, null, 3.58],
      "npm":  [null, null, null, null, null, null, null, 51.68],
      "der":  [null, null, null, null, null, null, null, 5.284],
      "per":  [null, null, null, null, null, null, null, 13.54],
      "pbv":  [null, null, null, null, null, null, null, 3.04]
    },
    "notes": [
      { "quarter": "25 Q4", "type": "scope_break",
        "message": "Perubahan cakupan konsolidasi; pertumbuhan tahunan tidak sebanding." }
    ]
  },
  "meta": { "symbol":"BBCA", "as_of":"2026-03-31", "source":"sectors-api", "is_dummy": false }
}
```

**Aturan wajib**

1. Seluruh array `income`/`balance`/`cashflow`/`ratios` **sejajar indeks** dengan `labels`. Kuartal tanpa data diisi `null`.
2. `per` bernilai `null` bila `eps ≤ 0`. Jangan mengirim P/E negatif.
3. `net_margin` = `net_income / revenue × 100`, dikirim `null` bila `revenue ≤ 0`.
4. Emiten sektor keuangan memakai `revenue` = pendapatan operasional; sertakan `notes` bila definisinya berbeda dari sektor lain.
5. Kejadian luar biasa (laba satu kali, perubahan cakupan) masuk `notes`, tidak dihapus dari angka.
6. `get-companies-report` **tidak** mengekspos kolom rasio (`per`, `pbv`, `roe`, `roa`, `npm`, `der`) sebagai kolom pilihan — rasio harus dihitung dari laporan kuartalan atau diambil dari `get-company-financial`.

**Endpoint pendukung**

| Endpoint | Kegunaan |
|---|---|
| `GET /api/emiten/{symbol}/financial-dates` | daftar tanggal laporan tersedia, untuk polling kesegaran |
| `GET /api/financials/updated-since?date=YYYY-MM-DD` | emiten yang melaporkan kuartal baru sejak tanggal itu |

---

### 6.2 Broker Summary — `GET /api/emiten/{symbol}/flow`

Aliran broker dan asing, sumber tab Flow.

**Parameter**

| Nama | Tipe | Default | Keterangan |
|---|---|---|---|
| `days` | int 1–14 | 14 | **Sectors membatasi broker summary maksimal 14 hari** |
| `end` | date | hari ini | tanggal akhir |
| `foreign_days` | int 1–90 | 42 | rentang foreign flow (batas 90 hari) |
| `cohort` | enum | `all` | `retail`, `mixed`, `institutional` |
| `origin` | enum | `all` | `domestic`, `foreign` |

**Pemetaan sumber & biaya**

| Sumber | Kredit | Catatan |
|---|---|---|
| `fetch-broker-summary` | 1 | rincian per broker per hari, maks 14 hari |
| `fetch-brokers` | 1 | registry broker; tarik sekali, cache 30 hari |
| `fetch-foreign-flow` | 1 | net inflow asing harian, maks 90 hari |
| `fetch-broker-summary-top` | 2 | opsional, untuk peringkat cepat |

**Respons**

```jsonc
{
  "data": {
    "symbol": "BBCA",
    "range": { "start": "2026-07-21", "end": "2026-08-07", "sessions": 12 },
    "market": "RG",

    "registry": {
      "AK": { "name": "UBS Sekuritas Indonesia", "origin": "foreign",  "cohort": "institutional" },
      "CC": { "name": "Mandiri Sekuritas",       "origin": "domestic", "cohort": "bumn" },
      "YP": { "name": "Mirae Asset Sekuritas",   "origin": "domestic", "cohort": "retail" }
    },

    "daily": [
      { "date": "2026-08-07",
        "brokers": [
          { "code":"AK", "bval":13241933842, "sval":5374922030,
            "blot":21180, "slot":8601, "bfreq":132, "sfreq":54 }
        ]
      }
    ],

    "foreign": [
      { "date": "2026-08-07", "net": 2510334000 }
    ],

    "totals": {
      "net_buy_value": 215790000000,
      "net_sell_value": -391590000000,
      "top_net_buyer": "NI",
      "top_net_seller": "YP",
      "hhi": 1706,
      "accumulation_days": 7,
      "distribution_days": 5
    }
  },
  "meta": { "symbol":"BBCA", "as_of":"2026-08-07", "source":"sectors-api", "is_dummy": false }
}
```

**Aturan wajib**

1. `bval`/`sval` dalam **rupiah penuh**; frontend yang meringkas ke jt/M/T.
2. `blot`/`slot` dalam **lot** (1 lot = 100 lembar). Harga rata-rata diturunkan sebagai `bval / (blot × 100)` — ini **harga eksekusi tersirat, bukan data order**. Wajib disebut di UI.
3. `origin` ∈ `foreign` | `domestic` | `unknown`; `cohort` ∈ `retail` | `mixed` | `institutional` | `bumn` | `unknown`. Nilai diambil dari registry, bukan ditebak dari nama.
4. `foreign[].net` positif = asing net beli. **Hanya pasar reguler** (P6). Angka agregat di PDF IDX menyertakan pasar negosiasi dan tidak boleh dipakai.
5. Bila `days > 14`, kembalikan 400 dengan pesan yang menyebut batas Sectors, jangan diam-diam memotong.
6. Hari tanpa transaksi broker dihilangkan dari `daily`, tidak diisi array kosong.
7. Broker summary mencerminkan **eksekusi**, bukan kepemilikan akhir. Bukan data KSEI. Wajib tercantum sebagai catatan di respons atau didokumentasikan agar UI menampilkannya.

**Endpoint pendukung**

| Endpoint | Kegunaan |
|---|---|
| `GET /api/brokers` | registry broker lengkap dengan origin & cohort |
| `GET /api/emiten/{symbol}/flow/top?n=10` | top akumulator & distributor (2 kredit) |
| `GET /api/broker/{code}/activity?start&end` | aktivitas satu broker lintas emiten |

---

### 6.3 Harga & risiko — `GET /api/emiten/{symbol}/risk`

**Parameter:** `days` (30–1500, default seluruh riwayat), `end`, `rf` (default 5.75).

Mengembalikan `dates`, `open`, `high`, `low`, `close`, `vol`, `ret`, `ma20/50/200`, `dd`, `rvol`, `hist_counts`, `hist_edges`, `monthly`, `episodes`, `trailing`, `trx`, `summary`.

`summary` memuat: `n`, `start`, `end`, `last`, `total_ret`, `cagr`, `ann_vol`, `sharpe`, `sortino`, `calmar`, `maxdd`, `maxdd_date`, `var95`, `var99`, `cvar95`, `cvar99`, `skew`, `kurt`, `winrate`, `ulcer`, `omega`, `best`, `worst`, `rf`.

`trailing` memuat kunci `1B`, `3B`, `6B`, `YTD`, `1T`, `2T`, `3T`, `ITD`; masing-masing `{ total, cagr, vol, sharpe, maxdd }` atau `null` bila riwayat belum mencukupi.

**Aturan:** seluruh array sejajar indeks dengan `dates`. Anualisasi memakai √252. `open`/`high`/`low` bernilai `null` bila sumbernya endpoint `daily` Sectors yang hanya menyediakan close dan volume; akibatnya `rng`, `gap`, dan `adl` ikut `null` — jangan diisi perkiraan.

### 6.4 Transaksi — `GET /api/emiten/{symbol}/transaction`

Subset dari §6.3: `dates` + `trx`. `trx` memuat `turnover` (miliar), `volratio`, `rng`, `gap`, `obv` (juta), `adl` (juta), `topvol` (10 sesi volume terbesar), dan `stat`.

`stat` memuat: `avg_vol`, `med_turnover`, `avg_turnover`, `max_turnover`, `upvol`, `dnvol`, `updn_ratio`, `vwap`, `last_vs_vwap`, `avg_rng`, `max_rng`, `gap_up`, `gap_dn`, `max_gap_up`, `max_gap_dn`, `obv_end`, `adl_end`, `days`.

### 6.5 Kepemilikan — `GET /api/emiten/{symbol}/ownership`

```jsonc
{
  "data": {
    "symbol": "BBCA", "as_of": "2026-07-31",
    "holders": [
      { "n": "PT DWIMURIA INVESTAMA ANDALAN", "p": 54.94, "s": 67729950000,
        "c": "Corporate", "f": 0 }
    ],
    "total": 58.18,
    "public": 41.82,
    "public_shares": 51526000000,
    "outstanding": 123275050000,
    "threshold": 1.0,
    "partial": false,
    "source": "ksei-1pct"
  }
}
```

`f` = 1 bila status Asing. `c` = klasifikasi investor (Corporate, Individual, Insurance, Pension Funds, Mutual Funds, Sovereign Wealth Fund, Private Equity, Bank). `outstanding` diturunkan sebagai `s / (p/100)` dari pemegang terbesar.

**Batas cakupan yang wajib dihormati (P7).** Pengumuman **≥1%** memuat kolom kepemilikan di luar penitipan kolektif sehingga pengendali ikut tercatat — di sini `public` sah dilabeli masyarakat. Pengumuman **≥5%** hanya memuat saldo scripless; pada berkas 5 Ags 2026, TLKM hanya menampilkan BNY Mellon 6,29% sementara Danantara 51,57% tidak muncul, dan 187 dari 839 emiten berstatus `partial`. Bila `partial` bernilai `true`, sisanya **tidak boleh** dilabeli masyarakat.

Unggah berkas: `POST /api/ownership/upload` (multipart XLSX). Format ≥1% dan ≥5% dideteksi otomatis; format ≥1% diutamakan.

### 6.6 Endpoint agregat

| Endpoint | Kegunaan |
|---|---|
| `GET /api/universe` | daftar emiten, nama, sektor, sub-industri, ketersediaan data per modul |
| `GET /api/bundle?symbols=A,B` | bundel siap-tanam untuk mode offline |
| `POST /api/emiten/{symbol}/prices` | unggah CSV harga harian (multipart) |
| `GET /api/health` | status, kredit terpakai, umur cache |

**Parser CSV** wajib mendukung dua varian dan **tidak boleh menebak**:

| Varian | Header | Tanggal | Angka |
|---|---|---|---|
| Indonesia | `Tanggal,Terakhir,…` | `DD/MM/YY` atau `DD/MM/YYYY` | titik = ribuan, koma = desimal (`3.080,00` = 3080) |
| Inggris | `Date,Price,…` | `MM/DD/YYYY` | koma = ribuan, titik = desimal (`3,640` = 3640) |

Salah varian menggeser tanggal dan menggelembungkan harga 100×.

---

## 7. Penjadwalan & kesegaran

| Job | Jadwal | Sumber | Kredit/hari |
|---|---|---|---|
| Harga harian | 18:30 WIB hari bursa | Sectors `daily` | ~45 |
| Broker summary | 19:00 WIB hari bursa | `broker-summary` | ~45 |
| Foreign flow | 19:00 WIB hari bursa | `foreign-flow` | ~45 |
| Registry broker | mingguan | `brokers` | 1 |
| Financial kuartalan | harian, hanya yang berubah | `financial-dates` → `quarterly-financials` | bervariasi |
| Kepemilikan KSEI | saat berkas baru diunggah | XLSX | 0 |

**Cache:** harga & flow 12 jam, financial 24 jam, registry 30 hari. Header `Cache-Control` dan `meta.cache_age_s` wajib dikirim.

**Model biaya Sectors (per-panggilan vs per-record) belum terkonfirmasi** dan pernah menyebabkan kuota habis mendadak. Backend wajib mencatat kredit terpakai per endpoint dan mengekspos di `/api/health` sampai model biayanya jelas.

---

## 8. Kinerja

| Metrik | Target |
|---|---|
| Ukuran HTML | < 500 KB |
| Respons API cache hit | < 150 ms p95 |
| Respons API cache miss | < 2 detik p95 |
| Render tab Technical | < 800 ms |
| Perhitungan tab Quant | < 2 detik, di-cache per emiten |
| Backtest tab Algo | < 30 detik untuk 40 emiten, di-cache per sesi |

---

## 9. Kriteria penerimaan

**A1** Seluruh 8 tab terisi dari API tanpa data tertanam; HTML < 500 KB.

**A2 — Uji paritas.** Untuk 5 emiten sampel × 1.345 sesi, nilai `ma20`, `ma50`, `dd`, `rvol`, `rng`, `obv`, `adl`, `volratio` dari API **identik** dengan hasil hitung frontend. Toleransi hanya 1 unit pada desimal terakhir untuk `turnover` dan `gap` akibat aturan pembulatan tepat di tengah, dan penyimpangan itu harus terdokumentasi.

**A3** Emiten tanpa data pada suatu modul menampilkan pesan spesifik beserta alasannya, bukan kartu kosong atau angka nol.

**A4** Payload dummy manapun membawa `is_dummy: true` dan memunculkan badge di UI.

**A5** Saat kuota Sectors habis, API mengembalikan 503 `upstream_quota`; UI menampilkan status tersebut. Tidak ada data karangan.

**A6** Tab Algo tidak menerbitkan sinyal beli/jual selama tingkat kelolosan strategi tidak melampaui pembanding acak.

**A7** Kepemilikan dengan `partial: true` tidak melabeli sisanya sebagai masyarakat.

**A8** Regresi: 45 emiten × 8 tab × 3 viewport (mobile 430px, tablet 768px, desktop 1300px) tanpa error konsol.

**A9** Chart: label sumbu waktu selalu mencapai tanggal terakhir pada seluruh kombinasi rentang × interval × viewport.

**A10** Emiten awal saat halaman dibuka selalu berada di dalam selector dan memiliki data harga asli.

---

## 10. Risiko

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Kuota Sectors habis | Flow & financial kosong | Pantau kredit, cache agresif, 503 eksplisit |
| Batas 14 hari broker summary | Analisis flow dangkal | Simpan histori harian di database sendiri; akumulasi dari waktu ke waktu |
| Format CSV berubah | Tanggal geser, harga 100× | Validasi rentang tanggal & lonjakan harga setelah parsing |
| Emiten di luar universe | Tab fundamental kosong | Kecualikan dari selector, tetap sertakan untuk backtest |
| Berkas KSEI ≥5% dikira lengkap | Free float salah | Deteksi format otomatis + flag `partial` |
| Backtest dianggap sinyal | Kerugian pengguna | Gerbang pembanding acak + peringatan eksplisit |

---

## 11. Lampiran

### 11.1 Emiten berdata harga asli (40)

AADI, ADMR, ADRO, AKRA, AMMN, AMRT, ANTM, ASII, BBCA, BBNI, BBRI, BBTN, BMRI, BRPT, BUMI, DEWA, ELSA\*, EMTK, ESSA, EXCL, HRTA, ICBP, INCO, INDF, INDY\*, INKP, ISAT, ITMG, JPFA, KLBF, MAPI, MBMA, NCKL\*, PGAS, PGEO, PTBA, TLKM, UNTR, UNVR, WIFI

\* di luar universe LQ45 — tidak muncul di selector, tetap dipakai untuk backtest dan uji pola.

Masih data demo: CPIN, CUAN, GOTO, MDKA, MEDC, SCMA, SMGR, TOWR.

### 11.2 Bobot skor komposit

Value 24% · Quality 20% · Growth 14% · Safety 14% · Yield 12% · Re-rating 8% · Size 8%

Faktor: Value (earnings yield, book yield) · Quality (ROE, ROA, NPM) · Growth (pertumbuhan laba, pendapatan, EPS) · Safety (DER, volatilitas ROE) · Re-rating (perubahan kepemilikan) · Yield (dividend yield) · Size (kapitalisasi). Z-score dihitung netral-sektor.

### 11.3 Glosarium

**Konfirmasi pola** — bar saat harga menembus neckline/resistensi; seluruh return diukur setelah titik ini.
**N efektif** — `N / horizon`, dipakai pada t-stat karena jendela return forward saling tumpang tindih; tanpa koreksi ini signifikansi menggelembung sekitar 4,5×.
**Pembanding acak** — sinyal acak yang melewati protokol seleksi identik, dipakai untuk menguji apakah kelolosan strategi melampaui kebetulan.
**Uji Kupiec POF** — menguji apakah frekuensi pelanggaran VaR sesuai tingkat keyakinannya; p > 0,05 berarti terkalibrasi.
**Partial (kepemilikan)** — berkas KSEI tidak memuat pemegang pengendali, sehingga sisa persentase bukan masyarakat.
