# 04. Formula & Calculation Engine Specification

[Kembali ke README Utama](../../README.md) | [03. Alur Bisnis](./03-business-flow.md) | [05. Skema Database](./05-api-and-database.md)

Dokumen ini mendokumentasikan secara rinci seluruh formula matematika, pembobotan kuantitatif, dan logika algoritma kalkulasi yang digunakan pada platform **Avenir Research**.

---

## 1. Market Intelligence Regime Scoring Engine (`ScoringEngine.php`)

Skor Rezim Pasar (*Market Regime Score*) bernilai antara **0 hingga 100**, yang menggambarkan kesehatan agregat pasar saham (IHSG).

### Composite Regime Score Formula:

$$
S_{\text{regime}} = 0.30 \cdot S_{\text{price\_trend}} + 0.25 \cdot S_{\text{breadth}} + 0.20 \cdot S_{\text{flow}} + 0.15 \cdot S_{\text{sector}} + 0.10 \cdot S_{\text{volatility}}
$$

---

### A. Price Trend Score Component ($S_{\text{price\_trend}}$, Bobot: 30%)

Komponen trend harga dihitung dari kombinasi 5 indikator teknikal dengan fungsi interpolasi linier *piecewise*:

| Indikator | Formula Matematis | Bobot Sub-komponen |
| :--- | :--- | :--- |
| **Close vs MA20** | $C_{\text{vs\_ma20}} = \frac{\text{Close}}{\text{MA20}} - 1$ | 30% |
| **MA20 vs MA60** | $M_{\text{vs\_ma60}} = \frac{\text{MA20}}{\text{MA60}} - 1$ | 25% |
| **Return 5 Hari** | $R_{\text{5d}} = \frac{\text{Close}_t - \text{Close}_{t-5}}{\text{Close}_{t-5}}$ | 20% |
| **Return 20 Hari** | $R_{\text{20d}} = \frac{\text{Close}_t - \text{Close}_{t-20}}{\text{Close}_{t-20}}$ | 15% |
| **Drawdown 20 Hari** | $DD_{\text{20d}} = \frac{\text{Close}_t - \max(\text{High}_{20\text{d}})}{\max(\text{High}_{20\text{d}})}$ | 10% |

#### Interpolasi Piecewise Price Trend:
- **Close vs MA20 Points**: `[(-15%, 5), (-10%, 12), (-7%, 22), (-3%, 38), (0%, 60), (+2%, 75), (+5%, 90), (+8%, 100)]`
- **MA20 vs MA60 Points**: `[(-15%, 5), (-10%, 15), (-7%, 25), (-3%, 40), (0%, 60), (+2%, 75), (+5%, 90), (+8%, 100)]`

---

### B. Foreign & Capital Flow Score Component ($S_{\text{flow}}$, Bobot: 20%)

Menilai kekuatan akumulasi/distribusi dana asing pada bursa saham:

$$
S_{\text{flow\_trend}} = 0.20 \cdot S_{\text{int\_1d}} + 0.50 \cdot S_{\text{int\_5d}} + 0.30 \cdot S_{\text{int\_20d}}
$$

$$
S_{\text{flow}} = \frac{0.40 \cdot S_{\text{flow\_trend}} + 0.25 \cdot S_{\text{consistency}} + 0.25 \cdot S_{\text{liquidity\_ratio}}}{0.90}
$$

- **Foreign Intensity 5d**: 

$$
I_{\text{5d}} = \frac{\sum_{t=1}^{5} \text{NetForeign}_t}{\sum_{t=1}^{5} \text{MarketValue}_t}
$$

- **Flow Consistency (0-5 Hari)**: Jumlah hari dengan akumulasi asing positif dalam 5 hari bursa terakhir.
- **Liquidity Ratio**: 

$$
LR = \frac{\text{TotalValue}_{\text{5d}}}{\text{AvgValue}_{\text{20d}} \times 5}
$$

---

### C. Market Breadth Score Component ($S_{\text{breadth}}$, Bobot: 25%)

Mengukur partisipasi kenaikan saham di bursa:

$$
\text{Advancing Ratio} = \frac{N_{\text{advancers}}}{N_{\text{advancers}} + N_{\text{decliners}} + N_{\text{stable}}}
$$

#### Skala Interpolasi Breadth:
- $\text{Ratio } 0\% \rightarrow 10$
- $\text{Ratio } 25\% \rightarrow 35$
- $\text{Ratio } 50\% \rightarrow 55$
- $\text{Ratio } 75\% \rightarrow 85$
- $\text{Ratio } 100\% \rightarrow 100$

---

### D. Volatility & Stability Score Component ($S_{\text{volatility}}$, Bobot: 10%)

Mengevaluasi stabilitas dan risiko gejolak pasar:

$$
S_{\text{volatility}} = 0.30 \cdot S_{\text{vol\_percentile}} + 0.25 \cdot S_{\text{liq\_ratio}} + 0.20 \cdot S_{\text{daily\_range}} + 0.15 \cdot S_{\text{shock}} + 0.10 \cdot S_{\text{close\_location}}
$$

- **Close Location**: 

$$
CL = \frac{\text{Close} - \text{Low}}{\text{High} - \text{Low}}
$$

*(Mengukur seberapa kuat dorongan beli menjelang penutupan bursa).*

---

## 2. Sector Confluence Scoring (`ConfluenceService.php`)

Perhitungan sinyal konfluensi untuk setiap sektor dihitung dari penjumlahan 4 matriks indikator sektoral:

$$
\text{Confluence Total} = S_{\text{rotation}} + S_{\text{smart\_money}} + S_{\text{valuation}} + S_{\text{event}}
$$

Setiap sub-skor bernilai antara **-1, 0, atau +1** (Total Skor: -4 s.d. +4).

### Klasifikasi Label Konfluensi:
- **Skor $\ge +3$**: `Strong` (Sektor sangat prospektif)
- **Skor $+2$**: `Building` (Tren akumulasi mulai terbentuk)
- **Skor $+1$**: `Watch` (Perlu pengawasan)
- **Skor $\le 0$**: `Avoid` (Sektor berada dalam tekanan distribusi/penurunan)

---

## 3. Frontend Financial Composables (`useFinancialFormulas.js`)

Rumus rasio finansial terstandar yang digunakan pada komponen Vue 3:

### 1. Price to Earnings Ratio (PER)
$$
\text{PER} = \frac{\text{Price}}{\text{EPS}}
$$
*Di mana $\text{Price}$ adalah Harga Saham Terakhir (IDR) dan $\text{EPS}$ adalah Laba Bersih per Saham (IDR).*

### 2. Price to Book Value (PBV)
$$
\text{PBV} = \frac{\text{Price}}{\text{BVPS}}
$$
*Di mana $\text{BVPS}$ adalah Nilai Buku per Lembar Saham.*

### 3. Return on Equity (ROE) & Return on Assets (ROA)
$$
\text{ROE} = \left( \frac{\text{Net Profit}}{\text{Total Equity}} \right) \times 100\%
$$

$$
\text{ROA} = \left( \frac{\text{Net Profit}}{\text{Total Assets}} \right) \times 100\%
$$

### 4. Net Profit Margin (NPM) & Debt to Equity Ratio (DER)
$$
\text{NPM} = \left( \frac{\text{Net Profit}}{\text{Revenue}} \right) \times 100\%
$$

$$
\text{DER} = \frac{\text{Total Liabilities}}{\text{Total Equity}}
$$

### 5. Composite Financial Quality Score (0 - 100)
Formula pembobotan skor fundamental emiten:

$$
S_{\text{fundamental}} = W_{\text{roe}} \cdot S(\text{ROE}) + W_{\text{npm}} \cdot S(\text{NPM}) + W_{\text{der}} \cdot S(\text{DER}) + W_{\text{pbv}} \cdot S(\text{PBV}) + W_{\text{yield}} \cdot S(\text{Yield})
$$

| Indikator | Bobot | Formula Skor Sub-Komponen |
| :--- | :--- | :--- |
| **ROE** | **30%** | $\min\left(30, \frac{\text{ROE}}{25} \times 30\right)$ |
| **NPM** | **25%** | $\min\left(25, \frac{\text{NPM}}{20} \times 25\right)$ |
| **DER** | **20%** | $\min\left(20, \frac{2.5 - \min(2.5, \text{DER})}{2.5} \times 20\right)$ |
| **PBV** | **15%** | $\min\left(15, \frac{5.0 - \min(5.0, \text{PBV})}{5.0} \times 15\right)$ |
| **Dividend Yield** | **10%** | $\min\left(10, \frac{\text{Yield}}{8} \times 10\right)$ |

---

## 4. Watchlist Screener Engine Rules (`watchlist_engine.py`)

Engine Python memproses **29 Screener Technical** dan **10 Screener Fundamental** berdasarkan aturan spesifikasi PRD:

### Kriteria Screener Unggulan:

1. **Quiet Volume Strong Close**:
   - $\text{Close} \ge \text{High} \times 0.98$ (Tutup dekat titik tertinggi harian)
   - $\text{Volume} < \text{AvgVolume}_{20\text{d}}$ (Volume transaksi di bawah rata-rata / tenang)
2. **Resistance Breakout on Volume**:
   - $\text{Close} > \max(\text{High}_{20\text{d}})$ (Harga menembus puncak 20 hari)
   - $\text{Volume} \ge 1.5 \times \text{AvgVolume}_{20\text{d}}$ (Lonjakan volume tinggi)
3. **Compounding Earnings Growth (Investing)**:
   - $\text{EPS Growth YoY} > 20\%$
   - $\text{EPS 3-Year CAGR} > 20\%$
   - $\text{ROE} > 15\%$
4. **Defensive Value Screen**:
   - $\text{PER} \le 15.0$
   - $\text{PBV} \le 1.5$
   - $\text{DER} \le 1.0$
   - $\text{Net Profit} > 0$
5. **Sinyal Kehati-hatian (Earnings Without Cash)**:
   - $\text{Net Profit} > 0$
   - $\text{Operating Cash Flow} < 0.5 \times \text{Net Profit}$ (Laba bersih tidak ditopang arus kas masuk riil).
