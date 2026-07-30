# Dokumentasi Teknis & Panduan Pengembang: Panel 5 (Signal Confluence)

Dokumen ini disusun sebagai **panduan teknis standar** bagi tim pengembang (*developer / engineer*) untuk memelihara dan mengembangkan fitur **Desk Brief Intelligence — Panel 5 (Signal Confluence)** di masa mendatang.

---

## 1. Ringkasan Fitur & Arsitektur

Panel 5 menggabungkan **5 sinyal independen** untuk 11 sektor resmi IDX menjadi satu **Skor Confluence** ($\in [-5, +5]$):

```
┌─────────────────────────────────────────────────────────────────────────┐
│                           PANEL 5 PIPELINE                              │
├─────────────┬─────────────┬─────────────┬───────────────┬───────────────┤
│  1. ROTASI  │  2. SMART   │ 3. VALUASI  │ 4. LIKUIDITAS │  5. MOMENTUM  │
│  (Panel 7)  │    MONEY    │   HARIAN    │               │               │
└──────┬──────┴──────┬──────┴──────┬──────┴───────┬───────┴───────┬───────┘
       │             │             │              │               │
       └─────────────┴─────────────┼──────────────┴───────────────┘
                                   ▼
              Python Engine: scripts/python/sector_confluence.py
                                   ▼
              Database: market_snapshots (metric = SIGNAL_CONFLUENCE)
                                   ▼
              Frontend: resources/js/Pages/DeskBrief/Partials/DeskBriefPanel5.vue
```

---

## 2. Lima Sinyal & Formula Matematis

### ① Sinyal Rotasi (dari Panel 7 RRG)
- **Sumber**: Kuadran RRG sektor terakhir (`rrg_sector.json`).
- **Skor**:
  - `LEADING` $\to \text{▲ (+1)}$
  - `LAGGING` $\to \text{▼ (-1)}$
  - `IMPROVING` / `WEAKENING` $\to \text{● (0)}$ *(ditampilkan dengan ikon ◥ / ◢)*.

---

### ② Sinyal Smart Money (Arus Asing)
- **Sumber**: `stock_prices` / `foreign_flow_daily` (kumulatif 10 sesi trading terakhir).
- **Formula**:
  $$\text{Intensitas Asing} = \left( \frac{\text{Net Asing 10 Sesi}}{\text{Nilai Transaksi 10 Sesi}} \right) \times 100\%$$
- **Skor**:
  - $\text{Intensitas} > +0.5\% \to \text{▲ (+1)}$
  - $\text{Intensitas} < -0.5\% \to \text{▼ (-1)}$
  - Else $\to \text{● (0)}$

---

### ③ Sinyal Valuasi Harian (Official Industry Baseline + Dynamic EOD)

> [!IMPORTANT]
> **Standar Rujukan Baseline**: Valuasi harian dijangkarkan (*anchored*) pada **`Summary Financial Ratio by Industry - Jun 2026.xlsx`** (basis **30 Juni 2026**).

#### Baseline Rasio Industri Resmi (Basis 30 Juni 2026):
| Sektor | Base P/E | Base P/BV | EPS | Book Value |
| :--- | :---: | :---: | :---: | :---: |
| **Energy** | 10.44 | 1.76 | 15.27 | 218.82 |
| **Basic Materials** | 10.72 | 1.26 | 10.81 | 306.94 |
| **Industrials** | 12.27 | 0.85 | 6.24 | 132.25 |
| **Consumer Non-Cyclicals** | 10.29 | 1.41 | 15.44 | 149.83 |
| **Consumer Cyclicals** | 12.01 | 1.33 | 1.12 | 106.14 |
| **Healthcare** | 15.62 | 3.17 | 14.10 | 224.22 |
| **Financials** | 11.88 | 1.25 | 15.58 | 363.37 |
| **Properties & Real Estate** | 18.12 | 0.98 | 1.55 | 189.24 |
| **Technology** | 16.85 | 3.57 | 1.34 | 94.49 |
| **Infrastructures** | 14.86 | 2.68 | 5.16 | 205.61 |
| **Transportation & Logistic** | 11.74 | 1.86 | 3.94 | 131.03 |

#### Formula EOD Dynamic Scaling:
Untuk setiap tanggal EOD $t$:
$$\text{Sector Return}_{t_0 \to t} = \frac{\text{Rerata Close Sektor}_t}{\text{Rerata Close Sektor}_{t_0}}$$

$$\text{P/E}_t = \text{Base P/E} \times \text{Sector Return}_{t_0 \to t}$$
$$\text{P/BV}_t = \text{Base P/BV} \times \text{Sector Return}_{t_0 \to t}$$

#### Filter Outlier (PRD Section 5.4 Standard):
Saat menghitung median per emiten/sektor, **WAJIB** menerapkan filter berikut:
- $0 < \text{P/E} < 100$
- $0 < \text{P/BV} < 20$
- $-100\% \le \text{ROE} \le 100\%$
- $\text{FS Date} \ge \text{30-Sep-2025}$ *(emiten dengan laporan basi dikecualikan)*

#### Skor Valuasi (Composite Percentile):
$$\text{Skor Valuasi} = 0.35 \times \text{Percentile}(\text{P/E, inverted}) + 0.35 \times \text{Percentile}(\text{P/BV, inverted}) + 0.30 \times \text{Percentile}(\text{ROE})$$
- $\text{Skor} \ge 60\% \to \text{▲ (+1)}$ *(Murah / Undervalued)*
- $\text{Skor} \le 40\% \to \text{▼ (-1)}$ *(Mahal / Overvalued)*
- Else $\to \text{● (0)}$

---

### ④ Sinyal Likuiditas
- **Formula**:
  $$\text{Perubahan Likuiditas} = \left( \frac{\text{Rerata Nilai Transaksi 10 Sesi}}{\text{Rerata Nilai Transaksi 22 Sesi}} \right) - 1.0$$
- **Skor**:
  - $> +5.0\% \to \text{▲ (+1)}$
  - $< -5.0\% \to \text{▼ (-1)}$
  - Else $\to \text{● (0)}$

---

### ⑤ Sinyal Momentum
- **Formula**:
  $$\text{Relative Return} = \text{Return Sektor 10 Sesi} - \text{Return Benchmark IHSG 10 Sesi}$$
- **Skor**:
  - $> +1.5\% \to \text{▲ (+1)}$
  - $< -1.5\% \to \text{▼ (-1)}$
  - Else $\to \text{● (0)}$

---

## 3. Total Skor Confluence & Labeling

$$\text{Total Confluence} = \sum_{i=1}^5 \text{Signal}_i \quad \in [-5, +5]$$

| Range Total | Label | CSS Class | Keterangan |
| :---: | :---: | :---: | :---: |
| $\ge +3$ | **STRONG** | `cs-strong` | Mayoritas sinyal positif memicu aksi beli/overweight |
| $+1 \text{ s/d } +2$ | **BUILDING** | `cs-mod` | Sinyal positif mulai terbentuk |
| $0 \text{ s/d } -1$ | **NEUTRAL** | `cs-neu` | Sinyal campur aduk atau berlawanan |
| $-2$ | **CAUTION** | `cs-avoid` | Sinyal negatif mendominasi |
| $\le -3$ | **AVOID** | `cs-avoid` | Mayoritas sinyal negatif (hindari sektor ini) |

---

## 4. Struktur File & Lokasi Kode Utama

1. **Backend Service (Laravel)**:
   - File: [ConfluenceService.php](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/app/Services/MarketIntelligence/ConfluenceService.php)
   - Fungsi: Mempersiapkan payload JSON `stock_prices`, `master_stocks`, `rrg_sector`, dan `ihsg` snapshot, mengeksekusi Python bridge, dan menyimpannya ke `market_snapshots`.

2. **Python Calculation Engine**:
   - File: [sector_confluence.py](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/scripts/python/sector_confluence.py)
   - Fungsi: Menghitung 5 sinyal, median P/E & P/BV EOD, sparkline tren P/E 22 sesi, dan total skor.

3. **Frontend Component (Vue 3 / Inertia)**:
   - File: [DeskBriefPanel5.vue](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/resources/js/Pages/DeskBrief/Partials/DeskBriefPanel5.vue)
   - Fungsi: Me-render tabel Signal Confluence, sparkline CSS, tooltip interaktif, dan narasi otomatis.

4. **Mock Data Fallback**:
   - File: [MockDataPanel567.js](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/resources/js/Pages/DeskBrief/Partials/MockDataPanel567.js) (`export const CONF`)
   - Fungsi: Menyediakan data *fallback* lokal saat backend service dalam mode offline/testing.

---

## 5. SOP Pengujian & Perawatan (*Maintenance*)

1. **Re-calculating Payload via CLI**:
   Untuk memperbarui payload Panel 5 pada tanggal tertentu secara manual:
   ```bash
   php artisan tinker --execute="app(\App\Services\MarketIntelligence\ConfluenceService::class)->calculateAndStore('2026-07-29');"
   ```

2. **Pembersihan Cache Python**:
   Setiap kali meng-import data EOD baru:
   ```bash
   php artisan python:clear-cache
   ```

3. **Update Baseline Industri Baru (Masa Depan)**:
   Jika kelak diterbitkan file *Summary Financial Ratio by Industry* periode baru (misal Kuartal III/IV):
   - Cukup perbarui dictionary `OFFICIAL_INDUSTRY_RATIOS` di [sector_confluence.py](file:///home/hasan/Documents/hasanarofid/avenir/default-avenir/scripts/python/sector_confluence.py) dengan `pe_base` & `pbv_base` yang baru.
