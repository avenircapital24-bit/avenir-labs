# Avenir Terminal Financial Data Integrity & Governance Rules

## 1. Identitas & Standar Kualitas Data
- Avenir Terminal menyajikan data finansial untuk 985+ emiten terdaftar di BEI (IDX).
- Semua data rasio, laporan keuangan, dan valuasi harus konsisten secara matematika dan akuntansi untuk SELURUH emiten, bukan hanya emiten tertentu.

## 2. Aturan Konversi Unit (Scaling Guardrails)
- Laporan keuangan IDX memiliki 3 format unit: **Full IDR** (dalam Rupiah penuh), **Jutaan IDR** (dalam Jutaan Rupiah), dan **Ribuan IDR** (dalam Ribuan Rupiah).
- Untuk angka dalam **Jutaan IDR** (seperti ICBP, INDF, ASII, TLKM), konversi ke **Miliar IDR** harus dibagi dengan `1e3` (1.000), BUKAN `1e6`.
- Untuk angka dalam **Full IDR** (seperti AMMN), konversi ke **Miliar IDR** harus dibagi dengan `1e9` (1.000.000.000).
- **Sanity Guardrail**: P/E TTM positif untuk emiten sehat tidak boleh secara tidak wajar bernilai > 500x akibat kesalahan pembagi skala.

## 3. Aturan EBITDA & Laporan Keuangan
- **Formula EBITDA**: $EBITDA = Operating\ Profit (Laba Usaha) + Depreciation\ \&\ Amortization$.
- Jika Depresiasi `NULL` atau `0` di laporan kuartalan, EBITDA minimal bernilai sama dengan Operating Profit.
- Data kuartalan wajib di-*unaccumulate* dari nilai YTD kumulatif menjadi nilai diskrit kuartalan sebelum menghitung TTM (4 kuartal terakhir).

## 4. Prosedur Verifikasi Wajib (Automated Testing Workflow)
- Setiap kali memodifikasi `app/Console/Commands/BuildTerminalDataCommand.php` atau skema data terminal, AI/Developer **WAJIB** menjalankan:
  1. `php artisan terminal:build-data` (Generate dataset)
  2. `php artisan terminal:validate-data` (Audit integritas data 985+ emiten)
- Jangan pernah mengklaim tugas selesai sebelum `terminal:validate-data` mengonfirmasi 0 fatal anomaly.

## 5. Larangan Normalisasi & Standar Valuasi Emiten Rugi (Zero-Normalization Rule)
- **Data As-Is (Apa Adanya)**: Dilarang keras melakukan normalisasi buatan (seperti log-compression, transformasi Math.abs, atau pembelokan nilai negatif). Semua data keuangan disajikan murni apa adanya sesuai EPS kuartal bersangkutan.
- **Emiten Rugi (EPS $\le$ 0)**:
  - Dilarang melakukan pencarian mundur (*backward-fallback*) ke kuartal lampau untuk mencari EPS positif.
  - Nilai P/E harian untuk sesi kuartal rugi wajib bernilai `null` (garis grafik terputus/kosong).
  - Tampilan header KPI wajib menyajikan **`N/A (Rugi)`** dengan status **`Rugi`** berwarna merah (`#ff5c72`).
- **Pemisahan Price & P/E Sektor vs Sub-Sektor**:
  - Sektor (Level 1) dan Sub-Sektor (Level 4) wajib dipisahkan perhitungannya secara independen.
  - Perhitungan pergerakan harga dan agregat P/E wajib menggunakan metode **Free Float Market Capitalization Weighted** (`Weight For Index`), di mana emiten berkapitalisasi free float besar menjadi penggerak (*driver*) utama.

## 6. Basis Waktu EPS untuk Rasio P/E (TTM & Annualized 12-Bulan)
- Rasio P/E secara universal membandingkan harga saham (kapitalisasi pasar penuh) terhadap **laba 12 bulan (tahunan)**.
- Dilarang membagi harga saham dengan laba 3-bulan murni tanpa annualisasi, karena akan menghasilkan rasio P/E $4\times$ lebih tinggi dari realitas pasar dan memicu lonjakan tebing vertikal (*cliff jumps / square waves*) pada periode pelaporan kuartal interim.
- Laporan kuartal interim wajib dihitung pada basis 12 bulan (TTM 4-kuartal diskrit, atau Annualized Factor: $Q1 \times 4$, $Q2 \times 2$, $Q3 \times \frac{4}{3}$, $FY \times 1$). Angka EPS tetap apa adanya tanpa normalisasi/manipulasi artifisial, namun konsisten pada dimensi waktu tahunan.

## 7. Arsitektur Unit Testing per Panel (Panel-by-Panel Integrity Tests)
- Pengujian kebenaran data di Avenir Terminal dibagi ke dalam test suite terisolasi di `tests/Unit/Terminal/`:
  1. **`FundamentalPanelTest` (FA)**: Validasi persamaan neraca ($A = L + E$), EBITDA non-negatif terhadap laba operasional, discrete quarter unaccumulated arithmetic, P/E TTM vs handling rugi ($EPS \le 0 \implies P/E = null$), DCF/DDM formula.
  2. **`RawFinancialPanelTest` (FS)**: Validasi konversi kurs denominasi USD ke IDR, scaling Jutaan/Ribuan ke Miliar IDR, serta integritas tabel laporan keuangan mentah.
  3. **`TechnicalRiskPanelTest` (TA)**: Validasi perhitungan return harian, histogram frekuensi return, kurtosis/skewness, VaR 95/99%, MA, volatilitas historis 20/60/252 hari.
  4. **`TransactionPanelTest` (TX)**: Validasi konsistensi volume vs value transaksi harian, konsentrasi broker top 3/5/10.
  5. **`PatternPanelTest` (PT)**: Validasi swing high/low Dow Theory, level support/resistance tanpa lookahead bias.
  6. **`AlgoPanelTest` (AL)**: Validasi scoring regime komposit, evaluasi sinyal kuantitatif.
  7. **`QuantPanelTest` (QT)**: Validasi simulasi Monte Carlo, parameter GARCH-t, uji Random Walk, matriks pola musiman bulanan.
  8. **`FlowPanelTest` (FL)**: Validasi klasifikasi Big Money Lapis A & B, Lot Blok $V_{i,t}$, Lot Pindah Tangan $PT_t$, LPM Weighted $W_t$, DTE, dan konfirmasi 5-sesi 7 Fase Wyckoff.
  9. **`ProfilePanelTest` (PF)**: Validasi integrasi master emiten IDX-IC dan batas kepemilikan $\ge 5\%$.

