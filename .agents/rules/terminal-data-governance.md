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
