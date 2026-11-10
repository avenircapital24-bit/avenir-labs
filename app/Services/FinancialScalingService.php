<?php

namespace App\Services;

class FinancialScalingService
{
    /**
     * Tentukan faktor pembagi (scale factor) untuk menormalisasi nilai keuangan
     * dari format input ke format standar sistem Avenir: MILIAR IDR.
     *
     * Formula akhir: Nilai_Miliar = Nilai_Input / Scale_Factor
     *
     * @param string|null $unit Satuan yang dilaporkan ('full', 'miliar', 'b', 'juta', 'ribu', dll.)
     * @param string|null $currency Mata uang ('IDR', 'USD', dll.)
     * @param float $anchorVal Nilai acuan untuk heuristik (biasanya abs(total_assets ?: revenue))
     * @param float|null $expectedCapOrEquity Ekspektasi kapitalisasi pasar atau ekuitas dalam Miliar IDR
     * @return float Faktor pembagi
     */
    public static function determineScaleFactor(?string $unit, ?string $currency, float $anchorVal, ?float $expectedCapOrEquity = null): float
    {
        $curr = strtoupper(trim((string)$currency)) ?: 'IDR';
        $unitLower = strtolower(trim((string)$unit));
        $isUsd = str_contains($curr, 'USD') || str_contains($curr, 'DOLLAR');

        if ($isUsd) {
            // Laporan berdenominasi USD
            if ($anchorVal >= 1e6) {
                return 1.0; // Full USD (>= $1.000.000)
            } elseif ($anchorVal >= 50) {
                return 1e-3; // Ribuan USD ($50 s.d. $999.999) -> dikalikan 1.000
            } else {
                return 1e-6; // Jutaan USD (< $50) -> dikalikan 1.000.000
            }
        }

        // 1. Prioritas Utama: Deteksi Unit Eksplisit
        if ($unitLower !== '') {
            // Satuan Penuh Rupiah (Full IDR)
            if (in_array($unitLower, ['full', 'rupiah', 'idr', 'satuan penuh', 'satuan', 'rp', 'full rupiah'], true)) {
                // Cross-check: Banyak emiten IDX salah melabeli unit sebagai 'full', padahal aslinya dilaporkan dalam
                // Jutaan IDR (1e3), Ribuan IDR (1e6), atau Miliar IDR (1.0).
                // Contoh: BBCA aset 1.660.579.336 (1.66e9) adalah Jutaan IDR (1.660 Triliun / 1.660.579 Miliar),
                // ASII aset 514.517 adalah Miliar IDR (514 Triliun), ANTM aset 61.272.871 adalah Jutaan IDR (61 Triliun).
                if ($expectedCapOrEquity !== null && $expectedCapOrEquity > 0 && $anchorVal > 0) {
                    $candidates = [1.0, 1e3, 1e6, 1e9];
                    $bestScale = 1e9;
                    $bestScore = PHP_FLOAT_MAX;
                    foreach ($candidates as $cand) {
                        $val = $anchorVal / $cand;
                        $ratio = $val / $expectedCapOrEquity;
                        if ($ratio > 0) {
                            // Rasio aset terhadap ekuitas umumnya berkisar 0.5x s.d. 15.0x
                            // Penalti berat jika rasio < 0.2 (aset terlalu kerdil) atau > 50.0 (aset meledak)
                            $score = ($ratio < 0.2) 
                                ? (100.0 / $ratio) 
                                : (($ratio > 50.0) ? ($ratio * 10.0) : abs(log($ratio)));
                            if ($score < $bestScore) {
                                $bestScore = $score;
                                $bestScale = $cand;
                            }
                        }
                    }
                    return $bestScale;
                }

                if ($anchorVal > 0 && $anchorVal < 1e9) {
                    if ($anchorVal >= 1e5) {
                        return 1e3; // Angka puluhan/ratusan juta (misal 31.000.000) adalah Jutaan IDR
                    } elseif ($anchorVal >= 1e3) {
                        return 1e3; // Aslinya Jutaan IDR
                    } else {
                        return 1.0; // Aslinya Miliar IDR
                    }
                }
                return 1e9; // 1 Miliar = 1.000.000.000 Rupiah Penuh
            }

            // Satuan Triliun
            if (str_contains($unitLower, 'triliun') || str_contains($unitLower, 'trillion') || $unitLower === 't') {
                return 1e-3; // 1 Triliun = 1.000 Miliar -> bagi 1e-3 (sama dengan x 1.000)
            }

            // Satuan Miliar / Billion
            if (str_contains($unitLower, 'miliar') || str_contains($unitLower, 'billion') || in_array($unitLower, ['b', 'bio', 'bn'], true)) {
                return 1.0; // Sudah dalam Miliar
            }

            // Satuan Ribuan (Thousand)
            if (str_contains($unitLower, 'ribu') || str_contains($unitLower, 'thousand') || in_array($unitLower, ['k', 'rb'], true)) {
                // Cross-check: jika angka mentah >= 1e10 (misal 50 Miliar Full Rupiah tapi keliru dilabeli 'ribu'),
                // jika dibagi 1e6 akan menjadi 50.000 Miliar (50 T). Jika expectedCapOrEquity < 10.000 Miliar, ini pasti Full IDR (1e9)!
                if ($anchorVal >= 1e10 && $expectedCapOrEquity !== null && $expectedCapOrEquity < 10000.0) {
                    return 1e9;
                }
                return 1e6; // 1 Miliar = 1.000.000 Ribu
            }

            // Satuan Jutaan (Million)
            if (str_contains($unitLower, 'juta') || str_contains($unitLower, 'million') || in_array($unitLower, ['mio', 'mn'], true)) {
                return 1e3; // 1 Miliar = 1.000 Juta
            }

            // Penanganan Khusus Unit Ambigu: 'm' / 'M'
            // Di Indonesia 'M' sering berarti MILIAR, sedangkan secara global 'M' berarti MILLION.
            if ($unitLower === 'm') {
                // Jika angka mentah < 50.000 dan bernilai wajar untuk skala emiten IDX (misal puluhan/ratusan Miliar),
                // maka 'M' berarti MILIAR (scale 1.0).
                if ($anchorVal < 50000 && ($expectedCapOrEquity === null || ($expectedCapOrEquity > 0 && abs($anchorVal - $expectedCapOrEquity) < abs($anchorVal / 1e3 - $expectedCapOrEquity)))) {
                    return 1.0; // Diperlakukan sebagai Miliar
                }
                return 1e3; // Diperlakukan sebagai Million (Juta)
            }
        }

        // 2. Heuristik Fallback Berdasarkan Nilai Acuan ($anchorVal)
        // Kasus: Kuadriliun Rupiah (misal BBCA Full Rupiah 1.4e15)
        if ($anchorVal >= 1e14) {
            return 1e12; // Scaled full IDR
        }

        // Kasus: Full Rupiah (>= Rp 1 Miliar Full Rupiah: 1e9 s.d. 1e14)
        // FIX KRITIS: Batas diturunkan dari 1e11 ke 1e9 agar emiten dengan aset Rp 1 M - 99 M Full Rupiah
        // TIDAK salah masuk ke Ribuan (1e6) yang menyebabkan nilainya meledak 1000x menjadi Triliunan!
        if ($anchorVal >= 1e9) {
            return 1e9; // Full IDR
        }

        // Kasus: Ambang Antara 1e5 s.d. 1e9
        if ($anchorVal >= 1e5) {
            // Bisa berupa Ribuan Rupiah (1e6) atau Jutaan Rupiah (1e3)
            if ($expectedCapOrEquity !== null && $expectedCapOrEquity > 0) {
                $asRibu = $anchorVal / 1e6;
                $asJuta = $anchorVal / 1e3;
                $diffRibu = abs($asRibu - $expectedCapOrEquity);
                $diffJuta = abs($asJuta - $expectedCapOrEquity);
                return ($diffRibu <= $diffJuta) ? 1e6 : 1e3;
            }

            // Jika hasil dibagi 1e6 menghasilkan angka aset wajar IDX (10 M s.d. 50.000 M), gunakan 1e6 (Ribu)
            $valAsRibu = $anchorVal / 1e6;
            if ($valAsRibu >= 10.0 && $valAsRibu <= 50000.0) {
                return 1e6; // Ribuan IDR
            }

            return 1e6; // Default Ribuan IDR
        }

        // Kasus: Jutaan IDR (1.000 s.d. 100.000)
        if ($anchorVal >= 1e3) {
            if ($expectedCapOrEquity !== null && $expectedCapOrEquity > 500.0 && $anchorVal <= 10000.0) {
                // Jika emiten berkapitalisasi besar dan angka mentah 1.000 - 10.000, kemungkinan sudah dalam Miliar!
                return 1.0;
            }
            return 1e3; // Jutaan IDR
        }

        // Kasus: Angka < 1.000 sudah dalam satuan MILIAR IDR
        return 1.0;
    }

    /**
     * Dapatkan kurs referensi USD ke IDR berdasarkan tahun dan kuartal/periode.
     * Standar pasar modal / Stockbit / Bank Indonesia (JISDOR):
     * Menggunakan kurs penutupan transaksi Bank Indonesia pada akhir periode pelaporan kuartal bersangkutan.
     */
    public static function getHistoricalUsdRate(?int $year = null, $quarter = null, ?string $period = null): float
    {
        $y = (int)($year ?: 2026);
        $qStr = strtoupper(trim((string)$quarter));
        $pStr = trim((string)$period);

        $q = 4;
        if (str_contains($qStr, '1') || str_contains($pStr, '-03-31') || str_contains($pStr, 'Q1')) $q = 1;
        elseif (str_contains($qStr, '2') || str_contains($pStr, '-06-30') || str_contains($pStr, 'Q2')) $q = 2;
        elseif (str_contains($qStr, '3') || str_contains($pStr, '-09-30') || str_contains($pStr, 'Q3')) $q = 3;
        elseif (str_contains($qStr, '4') || str_contains($pStr, '-12-31') || str_contains($pStr, 'Q4') || strtolower($pStr) === 'fy') $q = 4;

        // Kurs Penutupan JISDOR / Bank Indonesia historis per kuartal (Data Acuan Baku Pasar Modal / Stockbit)
        $rates = [
            2026 => [1 => 16858.0, 2 => 17545.0, 3 => 17869.0, 4 => 17870.0],
            2025 => [1 => 16400.0, 2 => 16350.0, 3 => 16500.0, 4 => 16668.0],
            2024 => [1 => 15873.0, 2 => 16394.0, 3 => 15140.0, 4 => 16100.0],
            2023 => [1 => 14977.0, 2 => 15000.0, 3 => 15487.0, 4 => 15416.0],
            2022 => [1 => 14349.0, 2 => 14848.0, 3 => 15247.0, 4 => 15731.0],
            2021 => [1 => 14572.0, 2 => 14496.0, 3 => 14307.0, 4 => 14269.0],
        ];

        // Prioritas Utama: Baca dari tabel exchange_rates jika sudah disinkronkan oleh php artisan currency:sync-jisdor
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('exchange_rates')) {
                $dbRate = \Illuminate\Support\Facades\DB::table('exchange_rates')
                    ->where('currency', 'USD')
                    ->where('target_currency', 'IDR')
                    ->where('year', $y)
                    ->where('quarter', $q)
                    ->value('rate');
                if ($dbRate !== null && (float)$dbRate > 0) {
                    return (float)$dbRate;
                }
            }
        } catch (\Throwable $e) {
            // fallback to in-memory rates array
        }

        if (isset($rates[$y][$q])) {
            return $rates[$y][$q];
        }

        if ($y >= 2027) return 17870.0;
        if ($y >= 2025) return 16668.0;
        if ($y === 2024) return 16100.0;
        if ($y === 2023) return 15416.0;
        if ($y === 2022) return 15731.0;
        return 14500.0;
    }

    /**
     * Konversi seluruh atribut keuangan objek record ke satuan MILIAR IDR.
     */
    public static function convertRecord(object $record, ?callable $getUsdRate = null, ?float $expectedCapOrEquity = null): object
    {
        $fClone = clone $record;
        $curr = $fClone->currency ?? 'IDR';
        $unit = $fClone->unit ?? null;
        $year = $fClone->year ?? null;
        $quarter = $fClone->quarter ?? null;
        $period = $fClone->period ?? null;
        $isUsd = str_contains(strtolower((string)$curr), 'usd') || str_contains(strtolower((string)$curr), 'dollar');

        $anchorVal = abs((float)($fClone->total_assets ?: ($fClone->total_equity ?: ($fClone->revenue ?: 0))));
        $rowScale = self::determineScaleFactor($unit, $curr, $anchorVal, $expectedCapOrEquity);

        $fieldsToConvert = [
            'revenue', 'gross_profit', 'operating_profit', 'ebitda', 'ebitda_reported', 'profit_before_tax', 
            'net_profit', 'net_profit_parent', 'total_assets', 'cash_and_equivalents', 
            'inventory', 'accounts_receivable', 'current_assets', 'non_current_assets', 
            'total_liabilities', 'short_term_liabilities', 'long_term_liabilities', 
            'interest_bearing_debt', 'total_equity', 'selling_expenses', 
            'general_admin_expenses', 'other_operating_income', 'other_operating_expenses',
            'interest_expense', 'finance_income', 'finance_cost',
            'share_profit_associate', 'share_profit_jv', 'final_tax_expense',
            'other_non_operating_income', 'other_non_operating_expense',
            'depreciation', 'depreciation_ppe', 'depreciation_rou', 'amortization_intangible', 'depletion', 'da_total',
            'operating_cash_flow', 'investing_cash_flow', 'financing_cash_flow', 
            'capex', 'free_cash_flow'
        ];

        $resolvedUsdRate = self::getHistoricalUsdRate((int)$year, $quarter, $period);
        if ($getUsdRate !== null) {
            $userRate = $getUsdRate($year, $quarter, $period);
            if ($userRate !== null && $userRate > 0) {
                $resolvedUsdRate = (float)$userRate;
            }
        } elseif (isset($fClone->exchange_rate) && (float)$fClone->exchange_rate > 0) {
            $resolvedUsdRate = (float)$fClone->exchange_rate;
        }

        foreach ($fieldsToConvert as $fld) {
            if (isset($fClone->$fld) && $fClone->$fld !== null) {
                $f = (float)$fClone->$fld;
                if ($f == 0.0) {
                    $fClone->$fld = 0.0;
                    continue;
                }

                if ($isUsd) {
                    $rate = $resolvedUsdRate;
                    $usdFull = ($rowScale > 0) ? ($f / $rowScale) : $f;
                    $fClone->$fld = round(($usdFull * $rate) / 1e9, 2);
                } else {
                    $valInBillion = ($rowScale > 0) ? ($f / $rowScale) : $f;

                    // Guardrail Anti-Overscale 1000x:
                    // Jika nilai Aset / Revenue > 100.000 Miliar (100 Triliun) untuk emiten berkapitalisasi < 20.000 Miliar (< 20 T),
                    // ATAU jika nilai > 100x dari expectedCapOrEquity dan > 25.000 Miliar,
                    // ini adalah anomali pembagi salah skala 1000x ("ratusan M jadi ratusan T"). Otomatis koreksi dengan bagi 1000!
                    if (in_array($fld, ['total_assets', 'revenue', 'gross_profit'], true)) {
                        if ($expectedCapOrEquity !== null && $expectedCapOrEquity < 20000.0) {
                            if (abs($valInBillion) > 100000.0 || (abs($valInBillion) > 25000.0 && abs($valInBillion) > ($expectedCapOrEquity * 100.0))) {
                                $valInBillion = $valInBillion / 1000.0;
                            }
                        }
                    }

                    $fClone->$fld = round($valInBillion, 2);
                }
            }
        }

        // Konversi per-share metrics (EPS & BVPS) jika mata uang asing (USD)
        if ($isUsd) {
            $rate = $resolvedUsdRate;

            if (isset($fClone->eps) && $fClone->eps !== null && is_numeric($fClone->eps)) {
                $fClone->eps = round((float)$fClone->eps * $rate, 4);
            }
            if (isset($fClone->bvps) && $fClone->bvps !== null && is_numeric($fClone->bvps)) {
                $fClone->bvps = round((float)$fClone->bvps * $rate, 4);
            }
            $fClone->is_usd_converted = true;
        }

        // Tandai bahwa record ini sudah dinormalisasi ke standar Miliar IDR
        $fClone->currency = 'IDR';
        $fClone->unit = 'billion';

        return $fClone;
    }

    /**
     * Format nilai dalam Miliar IDR ke label tampilan profesional (B vs T).
     *
     * Aturan:
     * - Nilai < 1.000 Miliar (Billion): Tampilkan dengan akhiran 'B' (atau 'Miliar')
     * - Nilai >= 1.000 Miliar (Billion): Tampilkan dalam satuan Triliun dengan akhiran 'T'
     *
     * Contoh:
     * - 450.00 Miliar  -> "450 B" (BUKAN "450 T")
     * - 2.500.00 Miliar -> "2,50 T"
     */
    public static function formatDisplay(float $valueInBillion, int $decimals = 2, bool $useIndonesianSymbol = false): string
    {
        $abs = abs($valueInBillion);
        if ($abs >= 1000.0) {
            $inTriliun = $valueInBillion / 1000.0;
            $formatted = number_format($inTriliun, $decimals, ',', '.');
            return $formatted . ($useIndonesianSymbol ? ' T' : ' T');
        }

        $formatted = number_format($valueInBillion, $decimals, ',', '.');
        return $formatted . ($useIndonesianSymbol ? ' Miliar' : ' B');
    }

    /**
     * Audit kewajaran skala nilai emiten untuk mendeteksi kesalahan 1000x ("Ratusan M jadi Ratusan T").
     *
     * @return array List of issues (warnings / errors)
     */
    public static function auditSanity(string $ticker, ?float $marketCapBillion, ?float $assetsBillion, ?float $revenueBillion): array
    {
        $issues = [];
        $bigCapExceptions = [
            'BBCA', 'BBRI', 'BMRI', 'BBNI', 'TLKM', 'ASII', 'BYAN', 'ADRO', 'BREN', 'AMMN', 'TPIA',
            'AADI', 'AMRT', 'ANTM', 'BBTN', 'BDMN', 'BJBR', 'BJTM', 'BNII', 'BNLI', 'PNBN', 'NISP', 'BRIS', 'MEGA'
        ];
        $isBigCap = in_array(strtoupper($ticker), $bigCapExceptions, true)
            || ($marketCapBillion !== null && $marketCapBillion >= 20000.0);

        // 1. Cek Apakah Aset Meledak Jadi Ratusan Triliun pada Emiten Kecil/Menengah
        if ($assetsBillion !== null && $assetsBillion > 100000.0 && !$isBigCap) {
            $tVal = round($assetsBillion / 1000.0, 1);
            $issues[] = [
                'type' => 'error',
                'code' => 'SCALE_OVERSHOOT_1000X',
                'message' => "[{$ticker}] Aset terdeteksi {$tVal} T ({$assetsBillion} Miliar). Anomali skala 1000x: kemungkinan ratusan Miliar terhitung sebagai ratusan Triliun."
            ];
        }

        // 2. Cek Apakah Revenue Meledak Jadi Ratusan Triliun pada Emiten Kecil/Menengah
        if ($revenueBillion !== null && $revenueBillion > 50000.0 && !$isBigCap) {
            $tVal = round($revenueBillion / 1000.0, 1);
            $issues[] = [
                'type' => 'error',
                'code' => 'REVENUE_OVERSHOOT_1000X',
                'message' => "[{$ticker}] Revenue terdeteksi {$tVal} T ({$revenueBillion} Miliar). Anomali skala 1000x: revenue seharusnya satuan B (Miliar), bukan T (Triliun)."
            ];
        }

        // 3. Cek Rasio Aset terhadap Market Cap
        if ($marketCapBillion !== null && $marketCapBillion > 0 && $assetsBillion !== null) {
            $ratio = $assetsBillion / $marketCapBillion;
            // Untuk perusahaan non-bank, aset > 50x Market Cap adalah indikasi kuat kesalahan satuan 1000x
            if ($ratio > 100.0 && !$isBigCap) {
                $issues[] = [
                    'type' => 'warning',
                    'code' => 'ASSET_MC_RATIO_DISTORTION',
                    'message' => "[{$ticker}] Rasio Aset terhadap Market Cap menyimpang ({$ratio}x). Periksa apakah satuan data keuangan tertukar 1000x."
                ];
            }
        }

        return $issues;
    }
}
