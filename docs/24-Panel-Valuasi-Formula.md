# Formula & Logika Panel Valuasi (Nilai Intrinsik) Avenir Terminal

Sesuai aturan pada PRD Avenir Terminal (Modul Nilai Intrinsik - Tab Fundamental `FA`), kartu nilai intrinsik wajib dihitung langsung dari data riil laporan keuangan yang ditarik dari database (`emiten_financials` & `QREAL`). 

Terdapat **3 Model Pendekatan Valuasi** utama yang digunakan pada panel ini: **DCF**, **Relative Valuation**, dan **DDM**.

---

## Sumber Data (Tabel Database)

Seluruh parameter kalkulasi dalam Panel Valuasi MURNI dimuat dari tabel database lokal yang telah dikompilasi oleh perintah `php artisan terminal:build-data`. Tabel-tabel yang digunakan adalah:

1. **`emiten_financials`**  
   Sumber utama seluruh laporan arus kas dan rasio riil. Mengambil kolom: `cfo` (Kas Operasi), `cfi` (Kas Investasi), `fcf` (Arus Kas Bebas - otomatis terhitung dari cfo+cfi jika kosong), `eps` (Laba Per Saham), `bvps` (Nilai Buku Per Saham), `div` (DPS Riil), `debt` (Total Utang), `cash` (Kas & Setara Kas), `lb` (Total Liabilitas), dan `eq` (Total Ekuitas).
2. **`stock_prices`**  
   Digunakan untuk menarik harga penutupan (`close` price) EOD terakhir. Harga saham ini mutlak diperlukan untuk menghitung *Margin of Safety* (persentase selisih Nilai Intrinsik vs Harga Pasar).
3. **`master_stocks`**  
   Berfungsi sebagai data fundamental *fallback* dan pemetaan identitas sektoral. Mengambil kolom: `sector` (Sektor Utama), `sub_industry_code` (Sub-Sektor), dan `outstanding_shares` (Saham Beredar).
4. **Agregat Sektor & Pasar (Variabel `INDDATA`)**  
   Perbandingan rata-rata P/E dan P/BV Sektor, Sub-Sektor, dan IHSG ditarik dari hasil rekapitulasi harian `pe_sektor_harian-1.py` yang digabung ke dalam variabel global terminal.

---

## 1. Arus Kas Diskonto (Discounted Cash Flow - DCF)

Metode ini memproyeksikan arus kas bebas (Free Cash Flow / FCF) emiten di masa depan lalu mendiskontokannya ke nilai saat ini.

### a. Basis Arus Kas Bebas (FCF)
Data ditarik secara dinamis dari laporan arus kas kuartalan emiten.
```text
FCF = Kas dari Aktivitas Operasi (CFO) + Kas untuk Aktivitas Investasi (CFI)
```
*(Catatan: CFO umumnya positif, CFI umumnya negatif, sehingga rumus FCF = CFO + CFI akan menghasilkan arus kas bebas sisa setelah belanja modal).*

### b. Proyeksi Nilai Kini (Present Value / PV)
Proyeksi dibagi menjadi dua fase pertumbuhan: 5 tahun pertama ($g_1$) dan tahun setelahnya ($g_2$) hingga tahun ke-$n$ (default $n=10$). Tingkat diskonto disimbolkan dengan $r$.

- **Tahun 1 sampai 5:**
  $$ PV_y = \frac{FCF \times (1 + g_1)^y}{(1 + r)^y} $$

- **Tahun ke-6 sampai n:**
  $$ PV_y = \frac{FCF_5 \times (1 + g_2)^{(y-5)}}{(1 + r)^y} $$

Total **PV Cash Flows** adalah jumlah dari seluruh $PV_y$ dari tahun 1 sampai tahun ke-$n$.

### c. Nilai Akhir (Terminal Value)
Mewakili nilai emiten hingga tak terhingga dengan tingkat pertumbuhan konstan (Terminal Growth / $tg$).

$$ Terminal\_Value = \frac{FCF_n \times (1 + tg)}{r - tg} $$
$$ Terminal\_PV = \frac{Terminal\_Value}{(1 + r)^n} $$

### d. Nilai Intrinsik Per Saham (Fair Value)
- **Nilai Perusahaan (Firm Value)** = PV Cash Flows + Terminal PV
- **Utang Bersih (Net Debt)** = Total Utang (Debt) - Kas & Setara Kas (Cash). *(Fallback jika tidak ada data Debt: Total Liabilitas - Kas).*
- **Nilai Ekuitas (Equity Value)** = Firm Value - Net Debt
- **Nilai Intrinsik Per Saham** = Nilai Ekuitas / Jumlah Saham Beredar (Outstanding Shares)

---

## 2. Pembanding Industri (Relative Valuation)

Metode ini menilai emiten dengan mengalikan matriks fundamental riil emiten (EPS & BVPS) terhadap rata-rata rasio (P/E & P/BV) kelompok industrinya (Sub-sektor, Sektor, dan IHSG).

### a. Daftar Pendekatan (Pengali vs Dasar)
Setiap rasio industri (`mult`) akan dikalikan dengan data dasar emiten (`base`) untuk menghasilkan nilai target saham berdasarkan pendekatan tersebut:
1. **P/E Sub-Sektor** $\times$ Laba Per Saham (EPS Emiten)
2. **P/BV Sub-Sektor** $\times$ Nilai Buku Per Saham (BVPS Emiten)
3. **P/E Sektor Utama** $\times$ EPS Emiten
4. **P/BV Sektor Utama** $\times$ BVPS Emiten
5. **P/E Pasar (IHSG)** $\times$ EPS Emiten
6. **P/BV Pasar (IHSG)** $\times$ BVPS Emiten

### b. Nilai Intrinsik Akhir
Sistem akan membuang pengali yang tidak valid (misal: EPS negatif atau rasio sektor bernilai _null_), lalu merata-ratakan seluruh hasil pendekatan yang tersisa:
$$ Nilai\_Intrinsik = \frac{\sum (Pengali \times Dasar)}{Jumlah\_Pendekatan\_Valid} $$

---

## 3. Diskonto Dividen (Dividend Discount Model - DDM)

Model pertumbuhan Gordon (Gordon Growth Model) yang cocok untuk emiten mature yang rutin membagikan dividen.

### a. Identifikasi DPS (Dividend Per Share)
- DPS ditarik dari riwayat pembayaran dividen riil per lembar saham (`Q.div`).
- **Fallback Rule:** Jika riwayat dividen kosong namun emiten memiliki laba positif (EPS > 0), maka sistem akan mengasumsikan Payout Ratio sebesar 35%.
  $$ DPS\_Estimasi = EPS \times 35\% $$

### b. Formula DDM
Dengan $g$ adalah estimasi pertumbuhan dividen dan $r$ adalah Imbal hasil yang diminta (Required Rate of Return):

- **Dividen Tahun Depan ($D_1$):**
  $$ D_1 = DPS \times (1 + g) $$

- **Nilai Intrinsik Per Saham:**
  $$ Nilai\_Intrinsik = \frac{D_1}{r - g} $$

*(Syarat mutlak formula DDM: Imbal hasil yang diminta $r$ harus lebih besar daripada tingkat pertumbuhan $g$).*

---

## Aturan Tampilan Antarmuka (UX)

Sesuai kode pada `avenir-terminal-engine.js`, setiap kartu valuasi akan selalu menampilkan kesimpulan instan (Verdict) perbandingan antara Nilai Intrinsik vs Harga Pasar saat ini:
- **Hijau (Undervalued):** Margin of safety > 15% (Harga saham di bawah perkiraan nilai intrinsik).
- **Merah (Overvalued):** Margin > 15% berlebih (Harga saham kemahalan / di atas perkiraan).
- **Kuning (Fairly Valued):** Selisih berada di rentang $\pm 15\%$ (Harga mendekati wajar). 

Pada metode DCF dan DDM, disediakan elemen _Slider Dinamis_ untuk menyesuaikan parameter asumsi (Tingkat Diskonto, Growth, dsb.) di mana nilai intrinsik pada kanvas akan dihitung ulang secara interaktif.

---

## 4. Implementasi Kodingan Frontend (Javascript Engine)

Perhitungan di atas diimplementasikan secara dinamis di sisi klien (_client-side_) pada file `public/js/avenir-terminal-engine.js`. Berikut adalah potongan _source code_ aktual dari fungsi kalkulasi masing-masing pendekatan valuasi:

### A. Fungsi Kalkulasi DCF (`ivDCF`)
```javascript
function ivDCF(code) {
  const Q = (typeof QREAL !== 'undefined' && QREAL[code]) ? QREAL[code] : (typeof window !== 'undefined' && window.__TERMINAL_DB && window.__TERMINAL_DB.QREAL ? window.__TERMINAL_DB.QREAL[code] : null);
  const meta = (typeof byCode !== 'undefined' && byCode.has(code)) ? byCode.get(code) : null;
  const src = ivFCF(code); // Mengambil basis fcf = cfo + cfi
  if (!src) return null;

  let sh = null, liab = null, equity = null, debt = null, cash = null;

  if (Q) {
    const i = ivLast(Q.eps || Q.rev || Q.cfo || [0]);
    if (i >= 0) {
      sh = Q.sh ? Q.sh[i] : null;
      liab = Q.lb ? Q.lb[i] : null;
      equity = Q.eq ? Q.eq[i] : null;
      debt = Q.debt ? Q.debt[i] : null;
      cash = Q.cash ? Q.cash[i] : null;
    }
  }

  // Fallback ke master_stocks (meta) jika data riil kosong
  if (!sh && meta) {
    if (meta.eq && meta.bv && meta.bv > 0) sh = (meta.eq * 1e9) / meta.bv;
    else if (meta.sl) sh = meta.sl;
  }
  if (!liab && meta) liab = meta.lb;
  if (!equity && meta) equity = meta.eq;

  if (!sh || sh <= 0) return null;

  // Utang bersih (Net Debt)
  let autoNetDebt = 0;
  if (debt != null && cash != null) {
    autoNetDebt = Math.round(debt - cash);
  } else if (liab != null && cash != null) {
    autoNetDebt = Math.round(liab - cash);
  }

  const P = window.IV.dcf;
  if (window.IV.activeCode !== code) {
    window.IV.activeCode = code;
    P.net = autoNetDebt;
    P.base = null;
  }

  const r = P.disc / 100, g1 = P.g1 / 100, g2 = P.g2 / 100, tg = P.term / 100;
  if (r <= tg) return { err: 'Tingkat diskonto harus lebih besar daripada pertumbuhan akhir.' };

  const base = (P.base != null && isFinite(P.base)) ? P.base : src.fcf;
  let pv = 0, cf = base, rows = [];
  
  // Proyeksi Diskonto Cash Flows
  for (let y = 1; y <= P.yrs; y++) {
    cf = cf * (1 + (y <= 5 ? g1 : g2));
    const d = cf / Math.pow(1 + r, y);
    pv += d;
    if (y <= 3 || y === P.yrs) rows.push({ y, cf, d });
  }
  
  // Perhitungan Terminal Value
  const term = cf * (1 + tg) / (r - tg);
  const termPV = term / Math.pow(1 + r, P.yrs);
  const firm = pv + termPV;
  const eq = firm - P.net;
  
  // Nilai per Saham
  const shM = (sh < 1e5) ? sh : (sh / 1e9);
  const val = (eq * 1e9) / (shM * 1e9);

  return {
    fcf: base, fcfAuto: src.fcf, cfo: src.cfo, cfi: src.cfi, label: src.label,
    pv, term, termPV, firm, eq, sh: shM, val,
    rows, liab, equity,
  };
}
```

### B. Fungsi Kalkulasi Relative Valuation (`ivRel`)
```javascript
function ivRel(code) {
  const Q = (typeof QREAL !== 'undefined' && QREAL[code]) ? QREAL[code] : (typeof window !== 'undefined' && window.__TERMINAL_DB && window.__TERMINAL_DB.QREAL ? window.__TERMINAL_DB.QREAL[code] : null);
  const meta = (typeof byCode !== 'undefined' && byCode.has(code)) ? byCode.get(code) : null;
  if (!Q && !meta) return null;

  const i = Q ? ivLast(Q.eps || Q.rev || [0]) : -1;
  const eps = (i >= 0 && Q.eps && Q.eps[i] != null) ? Q.eps[i] : (meta ? meta.eps : null);
  const bvps = (i >= 0 && Q.bvps && Q.bvps[i] != null) ? Q.bvps[i] : (meta ? meta.bv : null);

  const subSector = meta ? (meta.si || meta.s) : null;
  const mainSector = meta ? meta.s : null;

  const subCode = (typeof getIndCode === 'function') ? getIndCode(subSector) : null;
  const secCode = (typeof getIndCode === 'function') ? getIndCode(mainSector) : null;

  const IN = (typeof INDDATA !== 'undefined' && INDDATA.ind && subCode) ? INDDATA.ind[subCode] : null;
  const SEC = (typeof INDDATA !== 'undefined' && INDDATA.ind && secCode) ? INDDATA.ind[secCode] : null;
  const j = (typeof INDDATA !== 'undefined' && INDDATA.periods) ? INDDATA.periods.length - 1 : -1;

  if (j < 0) return null;

  const out = [];
  const add = (nm, mult, base, unit) => {
    if (mult == null || base == null || !isFinite(mult) || !isFinite(base) || base <= 0) return;
    out.push({ n: nm, mult, base, val: mult * base, unit });
  };

  // 1. Pembanding Sub-Sektor
  if (IN && IN.pe && IN.pbv) {
    add('P/E sub-sektor ' + IN.n, IN.pe[j], eps, 'laba per saham');
    add('P/BV sub-sektor ' + IN.n, IN.pbv[j], bvps, 'nilai buku per saham');
  }
  // 2. Pembanding Sektor Utama
  if (SEC && SEC !== IN && SEC.pe && SEC.pbv) {
    add('P/E sektor ' + SEC.n, SEC.pe[j], eps, 'laba per saham');
    add('P/BV sektor ' + SEC.n, SEC.pbv[j], bvps, 'nilai buku per saham');
  }
  // 3. Pembanding Pasar (IHSG)
  if (typeof INDDATA !== 'undefined' && INDDATA.market && INDDATA.market.per && INDDATA.market.pbv) {
    add('P/E pasar IDX', INDDATA.market.per[j], eps, 'laba per saham');
    add('P/BV pasar IDX', INDDATA.market.pbv[j], bvps, 'nilai buku per saham');
  }

  if (!out.length) return null;
  
  // Averaging hasil pendekatan valid
  const avg = out.reduce((a, b) => a + b.val, 0) / out.length;
  
  return { rows: out, avg, eps, bvps, period: INDDATA.periods[j] };
}
```

### C. Fungsi Kalkulasi DDM (`ivDDM`)
```javascript
function ivDDM(code) {
  const Q = (typeof QREAL !== 'undefined' && QREAL[code]) ? QREAL[code] : (typeof window !== 'undefined' && window.__TERMINAL_DB && window.__TERMINAL_DB.QREAL ? window.__TERMINAL_DB.QREAL[code] : null);
  if (Q) {
    let dpsFound = false;
    if (Q.div) {
      const i = ivLast(Q.div);
      if (i >= 0 && Q.div[i] > 0 && window.IV.activeDdmCode !== code) {
        window.IV.ddm.dps = Q.div[i];
        window.IV.activeDdmCode = code;
        dpsFound = true;
      }
    }
    // Jika data dividen riil belum terisi di Excel/Database, namun emiten memiliki EPS positif, 
    // estimasikan DPS (35% Payout Ratio)
    if (!dpsFound && (!window.IV.ddm.dps || window.IV.activeDdmCode !== code) && Q.eps) {
      const lastEps = ivLast(Q.eps);
      if (lastEps > 0) {
        window.IV.ddm.dps = Math.round(lastEps * 0.35);
        window.IV.activeDdmCode = code;
      }
    }
  }
  
  const P = window.IV.ddm;
  const r = P.req / 100, g = P.g / 100;
  
  // Validasi parameter wajib (Required Rate > Growth Rate)
  if (r <= g) return { err: 'Imbal hasil yang diminta harus lebih besar daripada pertumbuhan dividen.' };
  if (!P.dps) return { kosong: true };
  
  // Perhitungan DDM (Gordon Growth)
  return { 
    val: P.dps * (1 + g) / (r - g), 
    d1: P.dps * (1 + g) 
  };
}
```

---

## 5. Valuasi Historis (Pita P/E & P/BV Band)

Selain 3 model valuasi utama di atas, Avenir Terminal juga menampilkan grafik pergerakan **Valuasi Historis (P/E dan P/BV Band)** yang membandingkan posisi valuasi emiten saat ini terhadap riwayat masa lalunya (1y, 3y, 5y, All-Time) menggunakan pendekatan statistik pita standar deviasi (*Standard Deviation Bands*).

### a. Logika Trimming & Normalisasi Outlier
Untuk mencegah anomali ekstrem (misalnya P/E melonjak >1.000x saat laba perusahaan anjlok nyaris nol/turnaround), sistem melakukan penyesuaian:
1. **Penyaringan Rugi:** Semua P/E atau P/BV yang bernilai negatif (periode rugi) atau `<= 0` diabaikan dari kalkulasi pita.
2. **Normalisasi Logaritmik (> 70x):** Khusus P/E, jika nilainya di atas 70x, nilainya akan dikompresi menggunakan skala logaritmik alamiah `70 + Math.log(v - 69)` agar lonjakan semu tidak merusak rata-rata.
3. **10% Trimmed Mean:** Memotong 10% data tertinggi (puncak ekstrem) dan 10% data terendah (dasar ekstrem) untuk mendapatkan distribusi wajar yang tidak bias.

### b. Formula Rata-Rata (Mean) dan Pita Standar Deviasi (SD Bands)
Setelah data riwayat valuasi diurutkan dan dipotong (trim), nilai rata-rata (Mean) dan deviasi standar (SD) dihitung:
- **Mean (Rata-rata wajar):** Nilai rerata dari populasi *trimmed*.
- **Standard Deviation (SD):** Akar dari varian sampel populasi *trimmed*, yang kemudian dikoreksi menggunakan faktor pembagi `0.70` (koreksi deviasi standar sampel untuk normalisasi populasi yang dipotong 10%).
- **Kisaran Wajar (Band):** Area di antara `(Mean - 1 SD)` hingga `(Mean + 1 SD)`.

### c. Penentuan Status Valuasi (Verdict)
Posisi nilai P/E atau P/BV terbaru (*Current*) dievaluasi terhadap pita yang terbentuk:
- **Sangat Murah (Hijau Gelap):** Current < (Mean - 2 SD)
- **Murah (Hijau Terang):** Current < (Mean - 1 SD)
- **Wajar (Kuning Cokelat):** Di dalam rentang Mean $\pm$ 1 SD
- **Mahal (Oranye):** Current > (Mean + 1 SD)
- **Sangat Mahal (Merah):** Current > (Mean + 2 SD)
- **Turnaround / Rugi:** Jika emiten tidak memiliki data riwayat laba yang cukup (kurang dari 15 sesi).

### D. Kodingan Frontend (Javascript Engine) untuk P/E Band
```javascript
// Membuang nilai null, tidak berhingga, dan <= 0 (periode rugi)
const valid = arr.filter(x => x != null && isFinite(x) && x > 0);
const cur = arr[arr.length - 1]; // Nilai terbaru
const isLoss = (M === 'pe' && (cur == null || cur <= 0));

// Fungsi kompresi outlier untuk P/E > 70
const normVal = (v) => {
  if (v == null || !isFinite(v) || v <= 0) return null;
  if (M === 'pe' && v > 70) return 70 + Math.log(v - 69);
  return v;
};

// Filter outlier mentah awal
const cleanValid = (M === 'pe') ? valid.filter(x => x <= 100) : valid;
const effectiveValid = cleanValid.length >= 10 ? cleanValid : valid;

// 10% Trimmed Populasi
const sortedNorm = effectiveValid.map(normVal).filter(x => x != null && isFinite(x)).sort((a, b) => a - b);
let trimmed = sortedNorm;
if (sortedNorm.length >= 10) {
  const drop = Math.floor(sortedNorm.length * 0.10);
  if (drop > 0) {
    trimmed = sortedNorm.slice(drop, sortedNorm.length - drop);
  }
}

// Perhitungan Rata-rata & Standar Deviasi
const mean = trimmed.length ? trimmed.reduce((a, b) => a + b, 0) / trimmed.length : null;
const sdTrim = trimmed.length > 1 ? Math.sqrt(trimmed.reduce((a, b) => a + (b - mean) ** 2, 0) / (trimmed.length - 1)) : null;

// Koreksi deviasi standar sample 10% trimmed normal distribution
const sd = sdTrim != null ? (sdTrim / 0.70) : null;
const curNorm = normVal(cur);

// Klasifikasi Status Valuasi
let valStatus = 'Wajar';
if (isLoss) {
  valStatus = 'Rugi';
} else if (valid.length < 15) {
  valStatus = (cur != null && cur > 0) ? 'Turnaround' : 'Rugi';
} else if (curNorm != null && mean != null && sd != null) {
  if (curNorm > mean + 2 * sd) {
    valStatus = 'Sangat Mahal';
  } else if (curNorm > mean + sd) {
    valStatus = 'Mahal';
  } else if (curNorm < mean - 2 * sd) {
    valStatus = 'Sangat Murah';
  } else if (curNorm < mean - sd) {
    valStatus = 'Murah';
  } else {
    valStatus = 'Wajar';
  }
```

---

## 6. Standar Zero-Normalization & Pemisahan Sektor/Sub-Sektor Free Float

### a. Larangan Keras Normalisasi (As-Is Rule)
- Data disajikan apa adanya sesuai EPS laporan keuangan kuartal berlaku.
- **DILARANG** melakukan pencarian mundur (*backward-fallback*) ke kuartal lampau yang mencatatkan laba positif saat emiten sedang merugi.
- Jika kuartal aktif mencatatkan laba minus (EPS $\le$ 0):
  - Garis P/E harian di kanvas bernilai `null` (garis terputus/kosong pada sesi rugi).
  - Header KPI P/E TTM dan Status menampilkan **`N/A (Rugi)`** dengan warna merah (`#ff5c72`).
  - Kisaran wajar dan persentil bernilai `—`.

### b. Pemisahan Perhitungan Price & P/E Sektor vs Sub-Sektor
- Sektor (Level 1) dan Sub-Sektor / Sub-Industri (Level 4) diproses secara independen, tidak meminjam kurva IHSG atau level target statis.
- Metodologi perhitungan menggunakan **Free Float Market Capitalization Weighted** berbasis kolom `Weight For Index`:
  $$ \text{P/E}_{\text{agregat}} = \frac{\sum_{i, \text{EPS}_i > 0} (\text{Harga}_i \times \text{Weight For Index}_i)}{\sum_{i, \text{EPS}_i > 0} (\text{EPS}_i \times \text{Weight For Index}_i)} $$
- Emiten dengan kapitalisasi free float terbesar secara otomatis menjadi penggerak (*driver*) utama dinamika pergerakan harian sektor dan sub-sektor bersangkutan.
