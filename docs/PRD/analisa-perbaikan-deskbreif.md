# 📊 Analisis & Rencana Perbaikan — Avenir Desk Brief
**Tanggal Analisis:** 29 Juli 2026  
**Scope:** Panel 5, Panel 6, Top Movers (Net Buy / Net Sell)

---

> [!IMPORTANT]
> Dokumen ini adalah hasil analisis mendalam terhadap codebase Avenir (`default-avenir`), database backup `2026-07-29`, dan file PRD testing di `revisi270726` & `revisi280726`. Berisi temuan root cause, rencana perbaikan teknis, dan bahan diskusi untuk klien.

---

## 1. Ringkasan Masalah yang Ditemukan

| Panel / Fitur | Status | Masalah Utama |
|---|---|---|
| **Top Movers — Net Buy** | ❌ Salah / Kosong | Data `foreign_net` tidak masuk ke TOP_MOVERS jika file Ringkasan Saham tidak punya kolom `foreign_buy`/`foreign_sell` yang terbaca |
| **Top Movers — Net Sell** | ❌ Salah / Kosong | Sama dengan Net Buy |
| **Panel 5 — Signal Confluence (kolom Smart Money)** | ❌ Selalu Netral | `foreign_net` di-hardcode `0` saat data dikirim ke Python |
| **Panel 6 — Foreign Flow Divergence (Akumulasi Senyap / Distribusi)** | ❌ Mock Data | Tidak ada pipeline real-time; list emiten masih dari mock data statis |
| **Panel 4 (perhitungan client)** | ⚠️ Deviasi | Client menghitung sendiri berdasarkan PRD, hasilnya beda dengan yang ditampilkan |

---

## 2. Root Cause Analysis (RCA) Per Masalah

### 🔴 Masalah A: Top Movers Net Buy / Net Sell Kosong atau Salah

**Lokasi kode:** [`BreadthService.php`](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/app/Services/MarketIntelligence/BreadthService.php#L103) dan [`avenir_regime_engine_py/market_breadth.py`](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/scripts/python/avenir_regime_engine_py/market_breadth.py#L16)

**Alur data saat ini:**
```
Admin upload Ringkasan Saham (.xlsx)
  → Python: market_breadth.py
  → Output: market_breadth_stock_detail.csv (berisi kolom foreign_net)
  → PHP BreadthService membaca CSV → sort by foreign_net → simpan ke market_snapshots (TOP_MOVERS)
  → DeskBriefController::getTopMovers() ambil dari market_snapshots
  → Ditampilkan di DeskBriefTopMovers.vue
```

**Root Cause:**  
Python script `avenir_regime_engine_py/market_breadth.py` mencoba mendeteksi kolom foreign flow dengan urutan:
1. `foreign_buy` + `foreign_sell` → dihitung selisihnya
2. `foreign_net` / `net_foreign` / `asing_net`
3. Fallback ke kolom ke-24 dan ke-25 (by position)
4. **Jika semua gagal → `foreign_net = 0.0` untuk semua emiten**

Jika file Ringkasan Saham IDX yang di-upload **tidak memiliki kolom foreign flow**, maka **semua saham akan punya `foreign_net = 0`** — akibatnya:
- `$netBuy` array akan **kosong** (filter `> 0` tidak ada yang lolos)
- `$netSell` array akan **kosong** (filter `< 0` tidak ada yang lolos)  
- Panel Top Movers tab "Net Buy" & "Net Sell" tampil **Data tidak tersedia**

**Bukti dari database:** Dari data di confluence_engine, terlihat semua `"flow": {"net": 0, "sig": 0, "inten": 0}` — ini konfirmasi bahwa `foreign_net` tidak terisi.

---

### 🔴 Masalah B: Panel 5 — Kolom Smart Money Selalu ● (Netral)

**Lokasi kode:** [`ConfluenceService.php`](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/app/Services/MarketIntelligence/ConfluenceService.php#L40)

**Root Cause — Line 40:**
```php
$stockPricesArray = $prices->map(function ($p) {
    return [
        'code' => $p->code,
        'date' => substr((string)$p->date, 0, 10),
        'close' => (float)$p->close,
        'volume' => (int)$p->volume,
        'value' => (float)$p->value,
        'frequency' => (int)$p->frequency,
        'foreign_net' => 0,  // ⚠️ HARDCODED 0 — TIDAK PERNAH DIISI DATA REAL
    ];
})->toArray();
```

Data `foreign_net` yang dikirim ke Python `sector_confluence.py` selalu `0` untuk semua saham, sehingga kolom **Smart Money** di Panel 5 selalu menampilkan `●` (netral) untuk semua sektor.

**Tabel `stock_prices`** memiliki kolom `value` tapi tidak punya kolom `foreign_buy`/`foreign_sell`/`foreign_net`. Data foreign hanya ada di `market_snapshots.sparkline_json` (TOP_MOVERS) sebagai JSON, tidak disimpan per-emiten per-hari.

---

### 🟡 Masalah C: Panel 6 — Foreign Flow Divergence Masih Mock Data

**Lokasi kode:** [`DeskBriefPanel6.vue`](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/resources/js/Pages/DeskBrief/Partials/DeskBriefPanel6.vue#L78-L89)

```javascript
const currentData = computed(() => {
  const mock = FFD[win.value];
  if (props.ffd && props.ffd[win.value]) {
    return {
      ...mock,     // ⚠️ acc dan dis masih dari mock!
      from: props.ffd[win.value].from,
      to: props.ffd[win.value].to,
      tot: props.ffd[win.value].tot,
    };
  }
  return mock;
});
```

Props `ffd` dari server hanya mengisi **aggregate** (total, dari-sampai tanggal), tapi **list emiten** (`acc` = akumulasi senyap, `dis` = distribusi saat menguat) masih dari mock data statis di `MockDataPanel567.js`.

**Di controller:** [`DeskBriefController.php`](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/app/Http/Controllers/DeskBriefController.php#L155-L173) — `$ffd` hanya berisi `tot` (total aggregate), tidak ada `acc` dan `dis`.

---

### 🟡 Masalah D: Panel 4 — Deviasi Perhitungan Client

Dari folder `prd-testing/desk-brief/revisi270726` dan `revisi280726`, client memiliki file Python sendiri:
- `avenir_foreign_flow_momentum_v2-1.py`
- `avenir_market_stress_engine_v2-1.py`  
- `run_calculations.py`
- Output CSV: `avenir_foreign_flow_momentum_v2_output-1.csv` (1.08 MB — ~3000 baris data historis)

Client ingin panel 4 menghitung dengan **metodologi yang sama persis** dengan script Python mereka, bukan interpolasi atau fallback dari data minimal.

---

## 3. Rencana Perbaikan Teknis

### Sprint 1 — Fix Net Buy / Net Sell (Priority: CRITICAL) ⏱️ 1-2 hari

#### Langkah A: Tambah kolom `foreign_buy`, `foreign_sell`, `foreign_net` ke tabel `stock_prices`

```sql
ALTER TABLE stock_prices 
  ADD COLUMN foreign_buy BIGINT DEFAULT NULL AFTER frequency,
  ADD COLUMN foreign_sell BIGINT DEFAULT NULL AFTER foreign_buy,
  ADD COLUMN foreign_net BIGINT DEFAULT NULL AFTER foreign_sell;
```

#### Langkah B: Update `StockSummaryImport.php` untuk membaca kolom foreign flow

```php
// Di StockSummaryImport::model(), tambahkan:
'foreign_buy'  => isset($row['foreign_buy']) ? (int)$row['foreign_buy'] : null,
'foreign_sell' => isset($row['foreign_sell']) ? (int)$row['foreign_sell'] : null,
'foreign_net'  => isset($row['foreign_net']) 
    ? (int)$row['foreign_net'] 
    : (isset($row['foreign_buy']) && isset($row['foreign_sell']) 
        ? (int)$row['foreign_buy'] - (int)$row['foreign_sell'] 
        : null),
```

#### Langkah C: Gunakan data dari `stock_prices` untuk TOP_MOVERS fallback

Di [`DeskBriefController::getTopMovers()`](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/app/Http/Controllers/DeskBriefController.php#L577-L608), tambahkan fallback Net Buy/Sell langsung dari `stock_prices`:

```php
if (empty($movers['net_buy']) || empty($movers['net_sell'])) {
    if ($latestPriceDate) {
        $netBuyData = StockPrice::whereDate('date', $latestPriceDate)
            ->whereNotNull('foreign_net')
            ->where('foreign_net', '>', 0)
            ->orderBy('foreign_net', 'desc')
            ->limit(10)
            ->get()
            ->map(fn($sp) => [
                'symbol' => $sp->kode,
                'last_close' => (float)$sp->close,
                'foreign_net' => (float)$sp->foreign_net,
                'price_pct' => $sp->last_price > 0 
                    ? round((($sp->close - $sp->last_price) / $sp->last_price) * 100, 2) 
                    : 0,
            ])->toArray();
            
        if (!empty($netBuyData)) $movers['net_buy'] = $netBuyData;
        
        // Similar untuk net_sell...
    }
}
```

---

### Sprint 2 — Fix Panel 5 Smart Money (Priority: HIGH) ⏱️ 1 hari

#### Update `ConfluenceService.php`

Ganti hardcode `'foreign_net' => 0` dengan data real dari `stock_prices`:

```php
// Sebelum map, ambil data foreign_net
$foreignNets = StockPrice::where('date', $latestPriceDate)
    ->whereNotNull('foreign_net')
    ->get(['kode', 'foreign_net'])
    ->keyBy('kode');

$stockPricesArray = $prices->map(function ($p) use ($foreignNets) {
    $fnet = $foreignNets->get($p->code);
    return [
        'code'        => $p->code,
        'date'        => substr((string)$p->date, 0, 10),
        'close'       => (float)$p->close,
        'volume'      => (int)$p->volume,
        'value'       => (float)$p->value,
        'frequency'   => (int)$p->frequency,
        'foreign_net' => $fnet ? (float)$fnet->foreign_net : 0,
    ];
})->toArray();
```

Dengan ini, kolom **Smart Money** di Panel 5 akan menampilkan sinyal yang akurat per sektor (▲ net beli / ▼ net jual / ● netral).

---

### Sprint 3 — Fix Panel 6 (Akumulasi Senyap / Distribusi) (Priority: HIGH) ⏱️ 2-3 hari

#### Langkah A: Hitung per-emiten di server

Tambahkan method `calculateForeignFlowDivergence()` di controller/service yang menghasilkan:
```json
{
  "5": {
    "from": "2026-07-23",
    "to": "2026-07-29",
    "tot": 1234567890,
    "npos": 312,
    "nneg": 245,
    "n": 557,
    "acc": [{ "c": "BBCA", "n": "Bank Central Asia", "chg": 0.8, "net": 345000000, "int_": 2.3, "s": "Financials" }],
    "dis": [{ "c": "TLKM", "n": "Telkom Indonesia", "chg": 3.5, "net": -210000000, "int_": -1.8, "s": "Infrastructures" }]
  }
}
```

#### Langkah B: Kirim `acc` dan `dis` ke frontend

```php
// Di DeskBriefController::index(), ganti:
'ffd' => $ffd,
// Dengan:
'ffd' => $this->getForeignFlowDivergence($date),
```

#### Langkah C: Update Panel6.vue

```javascript
const currentData = computed(() => {
  if (props.ffd && props.ffd[win.value] && props.ffd[win.value].acc !== undefined) {
    return props.ffd[win.value];  // Gunakan data real sepenuhnya
  }
  return FFD[win.value];  // Fallback ke mock jika tidak ada data
});
```

---

### Sprint 4 — Integrasi Panel 4 dengan Metodologi Client (Priority: MEDIUM) ⏱️ 3-5 hari

#### Opsi yang Direkomendasikan

**Opsi A — Upload otomatis (paling elegan):**
- Client upload file foreign flow harian via menu `/admin/eod-uploads` (format sama)
- Backend jalankan `avenir_foreign_flow_momentum_v2-1.py` yang sudah ada di `prd-testing`
- Output disimpan ke `market_snapshots` atau tabel baru `foreign_flow_daily`
- Panel 4 membaca dari tabel tersebut

**Opsi B — Sinkronisasi output CSV:**
- Client jalankan script Python sendiri → upload output CSV ke admin
- Backend parsing CSV → simpan ke DB → Panel 4 baca dari DB

**Opsi C — Penyesuaian rumus (tanpa script Python):**
- Rekonstruksi logika `avenir_foreign_flow_momentum_v2-1.py` ke PHP
- Tidak disarankan karena banyak rumus statistik yang kompleks

---

## 4. Struktur Data yang Perlu Diperbaiki

### Tabel Baru yang Diusulkan: `foreign_flow_daily`

```sql
CREATE TABLE foreign_flow_daily (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    date DATE NOT NULL,
    kode VARCHAR(10) NOT NULL,
    foreign_buy BIGINT DEFAULT 0,
    foreign_sell BIGINT DEFAULT 0,
    foreign_net BIGINT GENERATED ALWAYS AS (foreign_buy - foreign_sell) STORED,
    source ENUM('ringkasan_saham', 'manual', 'api') DEFAULT 'ringkasan_saham',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_date_kode (date, kode),
    INDEX idx_date (date),
    INDEX idx_kode (kode),
    INDEX idx_foreign_net (date, foreign_net)
);
```

Keuntungan tabel terpisah:
- Query net buy/sell per tanggal cepat (indexed)
- Tidak membebani tabel `stock_prices` yang sudah besar
- Mudah di-audit dan dikoreksi

---

## 5. Checklist Perbaikan (Urutan Prioritas)

- [ ] **[CRITICAL]** Migrasi DB: tambah kolom `foreign_buy`, `foreign_sell`, `foreign_net` ke `stock_prices`
- [ ] **[CRITICAL]** Update `StockSummaryImport.php` untuk membaca kolom foreign flow
- [ ] **[CRITICAL]** Update `BreadthService.php` — pastikan `market_breadth_stock_detail.csv` kolom foreign_net terbaca dengan benar
- [ ] **[HIGH]** Fix `ConfluenceService.php` line 40 — ganti hardcode `0` dengan data real
- [ ] **[HIGH]** Tambah method `getForeignFlowDivergence()` di `DeskBriefController`
- [ ] **[HIGH]** Update `DeskBriefPanel6.vue` untuk render data `acc` dan `dis` dari server
- [ ] **[HIGH]** Verifikasi nama kolom file Ringkasan Saham IDX — dokumentasikan header yang didukung
- [ ] **[MEDIUM]** Integrasi script `avenir_foreign_flow_momentum_v2-1.py` ke alur upload admin
- [ ] **[MEDIUM]** Panel 4 — sinkronisasi metodologi dengan script Python client
- [ ] **[LOW]** Buat halaman dokumentasi format file yang didukung di panel admin

---

## 6. Pertanyaan Diskusi untuk Client

> [!NOTE]
> Poin-poin berikut perlu dikonfirmasi sebelum implementasi dimulai

### Tentang Format File Ringkasan Saham

1. **Header kolom foreign flow** — File Ringkasan Saham IDX yang saat ini di-upload, apakah sudah punya kolom seperti `Foreign Buy`, `Foreign Sell`, atau `Foreign Net`? Jika ya, apa nama header tepatnya?
2. **Sumber data** — Data foreign flow berasal dari IDX langsung, atau dari provider lain (Sectors.app, Refinitiv, Bloomberg)?

### Tentang Panel 4

3. **Metodologi yang diinginkan** — Apakah perhitungan Panel 4 harus 100% sama dengan script Python di `prd-testing`? Atau ada rumus yang bisa disederhanakan?
4. **Frekuensi update** — Panel 4 perlu update real-time intraday atau cukup EOD (end of day)?
5. **Data historis** — File `avenir_foreign_flow_momentum_v2_output-1.csv` di `revisi280726` sudah berisi data historis sejak Januari 2025. Apakah data ini ingin di-import ke database?

### Tentang Panel 5 & 6

6. **Threshold akumulasi senyap** — Di Panel 6 saat ini: harga ≤ +1%, asing net beli → "Akumulasi Senyap". Apakah threshold ini sudah sesuai keinginan client, atau perlu disesuaikan?
7. **Window waktu** — Panel 6 menyediakan 3 window: 5, 10, 22 sesi. Apakah sudah sesuai?

### Tentang Alur Upload Data

8. **Proses upload harian** — Siapa yang upload file setiap hari? Tim internal Avenir atau otomatis dari sistem?
9. **Validasi data** — Perlu ada mekanisme validasi atau notifikasi jika data foreign flow tidak terbaca?

---

## 7. Estimasi Waktu & Resources

| Sprint | Scope | Estimasi | Dependensi |
|---|---|---|---|
| Sprint 1 | Net Buy / Net Sell Top Movers | 1-2 hari | Format file Ringkasan Saham dikonfirmasi |
| Sprint 2 | Panel 5 Smart Money | 1 hari | Sprint 1 selesai |
| Sprint 3 | Panel 6 Divergence List Emiten | 2-3 hari | Sprint 1 selesai |
| Sprint 4 | Panel 4 Integrasi Metodologi | 3-5 hari | Konfirmasi opsi dari client |
| **Total** | | **7-11 hari kerja** | |

---

## 8. Lampiran Teknis

### File yang Relevan

| File | Lokasi | Keterangan |
|---|---|---|
| [DeskBriefController.php](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/app/Http/Controllers/DeskBriefController.php) | Controller utama | `getTopMovers()` line 546 |
| [BreadthService.php](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/app/Services/MarketIntelligence/BreadthService.php) | Service | Proses CSV → TOP_MOVERS |
| [ConfluenceService.php](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/app/Services/MarketIntelligence/ConfluenceService.php) | Service | Line 40: hardcode `foreign_net = 0` |
| [DeskBriefTopMovers.vue](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/resources/js/Pages/DeskBrief/Partials/DeskBriefTopMovers.vue) | Frontend | Komponen Top Movers |
| [DeskBriefPanel5.vue](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/resources/js/Pages/DeskBrief/Partials/DeskBriefPanel5.vue) | Frontend | Signal Confluence |
| [DeskBriefPanel6.vue](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/resources/js/Pages/DeskBrief/Partials/DeskBriefPanel6.vue) | Frontend | Foreign Flow Divergence |
| [market_breadth.py](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/scripts/python/avenir_regime_engine_py/market_breadth.py) | Python | Script breadth + TOP_MOVERS |
| [StockSummaryImport.php](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/app/Imports/StockSummaryImport.php) | Import | Tidak ada kolom foreign |
| [MockDataPanel567.js](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/resources/js/Pages/DeskBrief/Partials/MockDataPanel567.js) | Frontend | Mock data yang masih dipakai |

### Alur Data Lengkap (Current State)

```
Admin Upload
├── Ringkasan Saham (.xlsx) → EodUploadController → StockSummaryImport
│   └── stock_prices (open, high, low, close, volume, value, frequency)
│       ⚠️ TIDAK ADA foreign_buy / foreign_sell / foreign_net
│
└── Via /admin/desk-brief form → DeskBriefController(Admin)
    └── BreadthService::calculateAndStore()
        └── Python: market_breadth.py
            ├── market_breadth_stock_detail.csv (dengan foreign_net jika ada di file)
            └── PHP membaca CSV → TOP_MOVERS → market_snapshots
                ⚠️ Jika file tidak ada kolom foreign → net_buy & net_sell kosong

Display
├── DeskBriefController::index() → getTopMovers()
│   └── DeskBriefTopMovers.vue → Tab Net Buy / Net Sell (tampil kosong)
│
├── ConfluenceService::calculateAndStore()
│   └── foreign_net = 0 (hardcode) → Python sector_confluence.py
│       └── Panel 5 Smart Money kolom selalu ● Netral
│
└── ffd (foreign_flow_divergence)
    └── Hanya berisi tot/from/to, TIDAK ada acc/dis
        └── Panel 6 → currentData.acc & .dis dari MOCK DATA
```

### Alur Data yang Diharapkan (Target State)

```
Admin Upload Ringkasan Saham (dengan kolom foreign flow)
  → StockSummaryImport (baca foreign_buy, foreign_sell, foreign_net)
  → stock_prices (+ foreign_buy, foreign_sell, foreign_net)
  → BreadthService → market_breadth_stock_detail.csv (foreign_net real)
  → TOP_MOVERS di market_snapshots (net_buy & net_sell terisi)

Display
  ├── Top Movers Net Buy/Sell → Data real dari market_snapshots
  ├── ConfluenceService → foreign_net dari stock_prices → Panel 5 Smart Money akurat
  └── getForeignFlowDivergence() → acc & dis dihitung real → Panel 6 akurat
```
