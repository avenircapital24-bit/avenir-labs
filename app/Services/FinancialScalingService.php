<?php

namespace App\Services;

class FinancialScalingService
{
    /** Pos yang tidak ditaksir dari kuartal lain: kalau laporannya belum terbaca, kuartal itu dibiarkan kosong. */
    public const TANPA_TAKSIRAN = ['capex', 'free_cash_flow'];

    /** Di atas ini P/E dan P/BV hanya masuk akal kalau labanya sudah dibagi seribu. Contoh 29 Des 2026: POLU 1.189 kali (penuh), SSMS 4.458 kali (ribuan). */
    private const PER_WAJAR = 2300.0;
    private const PBV_WAJAR = 100.0;

    /** Di bawah Rp10 miliar, angka berlabel 'full' hampir pasti ribuan atau jutaan, jadi tidak diperiksa ulang. */
    private const ACUAN_PENUH = 1e10;

    /** Aset Rp300 T ke atas hanya dimiliki bank besar dan ASII, dan mereka melapor dalam jutaan. Jadi angka mentah sebesar ini bukan ribuan. */
    private const BATAS_RIBUAN = 3e11;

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
                    if ($anchorVal >= 5e5) {
                        return 1e3; // Ratusan ribu s.d. ratusan juta (misal AMRT 63.812.732 atau BBCA 1.660.579.336) adalah Jutaan IDR -> bagi 1.000 untuk jadi Miliar IDR
                    } elseif ($anchorVal >= 1e3) {
                        // Ambang 1.000 s.d. 500.000: Ini adalah rentang khas emiten Miliar IDR (1 Triliun s.d. 500 Triliun IDR).
                        // Contoh: ASII aset 514.517 Miliar IDR, TLKM aset 287.042 Miliar IDR, BMRI aset 2.100.000 Miliar IDR.
                        return 1.0; // Aslinya Miliar IDR
                    } else {
                        return 1.0; // Aslinya Miliar IDR (< 1.000 Miliar)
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
     * Petunjuk satuan dari satu laporan berlabel 'full', dihitung seolah angkanya rupiah penuh:
     * 'penuh'   laba dibagi laba per saham sama dengan jumlah saham, dan P/E-nya masuk akal.
     * 'dibagi'  laba dibagi laba per saham hanya seperseribu jumlah saham atau kurang, jadi angkanya ribuan atau jutaan.
     * 'mahal'   P/E dan P/BV dua-duanya terlalu besar. Biasanya ribuan (AKRA, laba per sahamnya ikut dibagi), tapi emiten yang harganya
     *           sangat tinggi juga bisa begini (CLAY), jadi petunjuk ini kalah dari dua yang di atas.
     * null      tidak ada petunjuk.
     *
     * Aset terhadap kapitalisasi saja tidak cukup: PGUN (rupiah penuh, harganya jauh di atas asetnya) terlihat sama dengan BVIC (bank kecil, ribuan).
     */
    public static function petunjukSatuan(object $r, ?float $kapitalisasiMiliar, ?float $saham): ?string
    {
        $laba = abs((float) (($r->net_profit_parent ?? null) ?: ($r->net_profit ?? 0)));
        if (!$kapitalisasiMiliar || $kapitalisasiMiliar <= 0 || !$saham || $saham <= 0 || $laba == 0.0) {
            return null;
        }
        $eps = abs((float) ($r->eps ?? 0));
        $pangkat = $eps > 0 ? log10($laba / ($eps * $saham)) : null;
        if ($pangkat !== null && $pangkat <= -2.5) {
            return 'dibagi';
        }
        $kuartal = self::urutanLaporan($r) % 10;
        if ($kapitalisasiMiliar / ($laba / 1e9 * 4 / $kuartal) > self::PER_WAJAR) {
            $ekuitas = (float) ($r->total_equity ?? 0);

            return $ekuitas > 0 && $kapitalisasiMiliar / ($ekuitas / 1e9) > self::PBV_WAJAR ? 'mahal' : null;
        }

        return $pangkat !== null && abs($pangkat) <= 1.2 ? 'penuh' : null;
    }

    /** Tahun dan kuartal sebagai satu angka yang bisa diurutkan, misalnya 20263. Laporan tahunan dihitung sebagai kuartal 4. */
    private static function urutanLaporan(object $r): int
    {
        $q = strtolower((string) ($r->period_type ?? '')) === 'annual' ? 4 : (int) preg_replace('/\D/', '', (string) ($r->quarter ?? ''));

        return (int) ($r->year ?? 0) * 10 + ($q >= 1 && $q <= 4 ? $q : 4);
    }

    /**
     * Pembagi tiap laporan satu emiten, dengan kunci yang sama seperti $laporan. 'ragu' berarti satuannya tidak bisa dipastikan,
     * jadi P/E dan P/BV-nya tidak boleh ditampilkan.
     *
     * Hanya laporan berlabel 'full' yang oleh determineScaleFactor dianggap bukan rupiah penuh yang diperiksa ulang. Yang lain tidak berubah.
     * Laporan yang berurutan dengan aset sebesar itu juga pasti bersatuan sama (beda satuan berarti beda seribu kali), jadi diputuskan bersama
     * supaya angka 12 bulan tidak mencampur satuan.
     *
     * @return array<int|string, array{skala: float, ragu: bool}>
     */
    public static function skalaLaporan(iterable $laporan, ?float $expectedCapOrEquity, ?float $kapitalisasiMiliar, ?float $saham): array
    {
        $hasil = $periksa = [];
        foreach ($laporan as $k => $r) {
            $acuan = abs((float) (($r->total_assets ?? 0) ?: (($r->total_equity ?? 0) ?: ($r->revenue ?? 0))));
            $skala = self::determineScaleFactor($r->unit ?? null, $r->currency ?? 'IDR', $acuan, $expectedCapOrEquity);
            $hasil[$k] = ['skala' => $skala, 'ragu' => false];
            $mataUang = strtoupper((string) ($r->currency ?? 'IDR'));
            if (strtolower(trim((string) ($r->unit ?? ''))) === 'full' && !str_contains($mataUang, 'USD') && !str_contains($mataUang, 'DOLLAR') && $acuan >= self::ACUAN_PENUH) {
                $periksa[$k] = ['urutan' => self::urutanLaporan($r), 'acuan' => $acuan,
                    // Kalau ribuan, asetnya jadi lebih dari seratus kali kapitalisasi. Itu tidak masuk akal, jadi pasti rupiah penuh.
                    'petunjuk' => $skala >= 1e9 ? 'penuh' : self::petunjukSatuan($r, $kapitalisasiMiliar, $saham)];
            }
        }
        foreach (self::putuskanSatuan($periksa) as $k => [$penuh, $ragu]) {
            if ($hasil[$k]['skala'] < 1e9) {
                $hasil[$k] = ['skala' => $penuh ? 1e9 : $hasil[$k]['skala'], 'ragu' => $ragu];
            }
        }

        return $hasil;
    }

    /**
     * Keputusan tiap laporan: [rupiah penuh?, masih ragu?].
     *
     * @param array<int|string, array{urutan: int, acuan: float, petunjuk: ?string}> $periksa
     */
    public static function putuskanSatuan(array $periksa): array
    {
        $hasil = $belum = [];
        foreach (self::kelompokkan($periksa) as $kelompok) {
            $isi = array_intersect_key($periksa, array_flip($kelompok));
            $jumlah = array_count_values(array_filter(array_column($isi, 'petunjuk')));
            $selisih = ($jumlah['penuh'] ?? 0) <=> ($jumlah['dibagi'] ?? 0);
            // Satu kuartal yang labanya luar biasa bisa terlihat rupiah penuh, padahal kuartal lainnya jelas ribuan (SMRA, AKRA). Yang terbanyak yang dipakai.
            if (!isset($jumlah['dibagi']) && ($jumlah['mahal'] ?? 0) > ($jumlah['penuh'] ?? 0) && isset($jumlah['penuh']) && max(array_column($isi, 'acuan')) < self::BATAS_RIBUAN) {
                foreach ($kelompok as $k) $hasil[$k] = [false, false];
                continue;
            }
            // Dalam ribuan, aset sebesar BATAS_RIBUAN berarti ratusan triliun.
            if ($selisih !== 0 || max(array_column($isi, 'acuan')) >= self::BATAS_RIBUAN) {
                foreach ($kelompok as $k) $hasil[$k] = [$selisih >= 0, false];
            } else {
                $belum[] = [$isi, isset($jumlah['mahal'])];
            }
        }
        $penuh = array_intersect_key($periksa, array_filter($hasil, fn ($h) => $h[0]));

        foreach ($belum as [$isi, $mahal]) {
            $kali = self::kaliTerdekat($isi, $penuh);
            if ($kali !== null && $kali >= 200 && $kali <= 5000) {
                $putusan = [false, false];                 // Laporan sebelah yang rupiah penuh sekitar seribu kali lebih besar: di sini satuannya berganti.
            } elseif ($kali !== null) {
                $putusan = [true, true];                   // Emiten ini memang melapor rupiah penuh, tapi asetnya tidak bersambung dengan laporan sebelahnya.
            } elseif ($mahal) {
                $putusan = [false, false];
            } else {
                $putusan = [max(array_column($isi, 'acuan')) >= 1e11, true];
            }
            foreach ($isi as $k => $_) $hasil[$k] = $putusan;
        }

        return $hasil;
    }

    /** Berapa kali aset laporan rupiah penuh yang waktunya paling dekat, dibanding laporan di kelompok ini. */
    private static function kaliTerdekat(array $isi, array $penuh): ?float
    {
        $dekat = null;
        $ke = fn ($p) => intdiv($p['urutan'], 10) * 4 + $p['urutan'] % 10;
        foreach ($isi as $a) {
            foreach ($penuh as $b) {
                $jarak = abs($ke($a) - $ke($b));
                if ($dekat === null || $jarak < $dekat[0]) $dekat = [$jarak, $b['acuan'] / $a['acuan']];
            }
        }

        return $dekat[1] ?? null;
    }

    /** Kelompokkan laporan yang asetnya bersambung dari kuartal ke kuartal (beda di bawah sepuluh kali dari laporan terakhir di kelompoknya). */
    private static function kelompokkan(array $periksa): array
    {
        uasort($periksa, fn ($a, $b) => $a['urutan'] <=> $b['urutan']);
        $kelompok = $ujung = [];
        foreach ($periksa as $k => $p) {
            $cocok = null;
            foreach ($ujung as $n => $acuan) {
                $jarak = abs(log10($p['acuan'] / $acuan));
                if ($jarak < 1 && ($cocok === null || $jarak < $cocok[1])) $cocok = [$n, $jarak];
            }
            $n = $cocok[0] ?? count($kelompok);
            $kelompok[$n][] = $k;
            $ujung[$n] = $p['acuan'];
        }

        return $kelompok;
    }

    /**
     * Dapatkan kurs referensi USD ke IDR berdasarkan tahun dan kuartal/periode.
     * Mengembalikan Kurs Penutupan (Closing) untuk kompatibilitas.
     */
    public static function getHistoricalUsdRate(?int $year = null, $quarter = null, ?string $period = null): float
    {
        return self::getHistoricalUsdClosingRate($year, $quarter, $period);
    }

    /**
     * Dapatkan Kurs Penutupan (Closing Rate) USD ke IDR (untuk Neraca / Balance Sheet).
     */
    public static function getHistoricalUsdClosingRate(?int $year = null, $quarter = null, ?string $period = null): float
    {
        $rates = CurrencyExchangeService::getQuarterRates((int)($year ?: 2026), $quarter, $period);
        return (float)$rates['closing'];
    }

    /**
     * Dapatkan Kurs Rata-Rata (Average Rate) USD ke IDR (untuk Laba Rugi / Income Statement & Arus Kas / Cash Flow).
     */
    public static function getHistoricalUsdAvgRate(?int $year = null, $quarter = null, ?string $period = null): float
    {
        $rates = CurrencyExchangeService::getQuarterRates((int)($year ?: 2026), $quarter, $period);
        return (float)$rates['avg'];
    }

    /** Kurs bulat yang dulu dipakai menyimpan laporan dolar sebagai rupiah, per tahun laporan. Terbaca dari xlsx-nya: 15.000, 15.400, 15.800, lalu 16.000. */
    public static function kursLama(int $tahun): float
    {
        return [2022 => 15000.0, 2023 => 15400.0, 2024 => 15800.0][$tahun] ?? ($tahun < 2022 ? 14500.0 : 16000.0);
    }

    /**
     * Baris rupiah milik emiten pelapor dolar dikembalikan ke dolar, supaya semua kuartalnya dirupiahkan dengan kurs yang sama caranya.
     * Tanpa ini neraca lama memakai kurs bulat dan neraca baru kurs penutupan, jadi asetnya terlihat naik sekitar 12% padahal hanya beda kurs.
     *
     * Kurs lama hanya dipakai kalau hampir semua angka di baris itu memang kelipatannya. Baris lain, dan angka lain di baris yang sama (misalnya capex
     * dari sumber lain), dianggap sudah memakai kurs periodenya, jadi nilai rupiahnya tidak berubah.
     *
     * @param float|null $skala pembagi ke miliar rupiah dari skalaLaporan
     */
    public static function kembalikanDolar(object $r, ?float $skala): object
    {
        $d = clone $r;
        $tahun = (int) ($r->year ?? 0);
        $q = self::urutanLaporan($r) % 10;
        $lama = self::kursLama($tahun);
        $kurs = ['neraca' => CurrencyExchangeService::getQuarterRates($tahun, "Q{$q}")['closing'], 'arus' => CurrencyExchangeService::rataSejakAwalTahun($tahun, $q)];
        $kali = 1e9 / ($skala ?: 1e9);
        $bulat = function (float $v) use ($lama) {
            $sisa = fmod(abs($v), $lama);

            return min($sisa, $lama - $sisa) < 0.5;
        };
        $isi = array_filter(array_map(fn ($pos) => (float) ($r->$pos ?? 0) * $kali, array_combine($semua = array_merge(self::POS_NERACA, self::POS_ARUS), $semua)));
        $barisLama = ($uji = array_diff_key($isi, ['capex' => 1, 'free_cash_flow' => 1])) && count(array_filter($uji, $bulat)) >= 0.8 * count($uji);
        foreach ($isi as $pos => $v) {
            $d->$pos = $v / ($barisLama && $bulat($v) ? $lama : $kurs[in_array($pos, self::POS_NERACA, true) ? 'neraca' : 'arus']);
        }
        foreach (['eps' => 'arus', 'bvps' => 'neraca'] as $pos => $jenis) {
            if (isset($r->$pos) && is_numeric($r->$pos)) {
                $d->$pos = (float) $r->$pos / ($barisLama ? $lama : $kurs[$jenis]);
            }
        }
        if (isset($d->operating_cash_flow, $d->capex, $r->free_cash_flow)) {
            $d->free_cash_flow = $d->operating_cash_flow - abs($d->capex);
        }
        $d->currency = 'USD';
        $d->unit = 'full';

        return $d;
    }

    /** Semua kolom emiten_financials yang berisi uang, tanpa angka per saham. */
    public static function posUang(): array
    {
        return array_merge(self::POS_NERACA, self::POS_ARUS);
    }

    /** Kolom kumulatif sejak awal tahun: laba rugi dan arus kas. */
    public static function posArus(): array
    {
        return self::POS_ARUS;
    }

    /** Kolom posisi akhir periode. */
    public static function posNeraca(): array
    {
        return self::POS_NERACA;
    }

    private const POS_NERACA = [
        'total_assets', 'cash_and_equivalents', 'inventory', 'accounts_receivable', 'receivables', 'current_assets', 'non_current_assets',
        'total_liabilities', 'short_term_liabilities', 'long_term_liabilities', 'interest_bearing_debt', 'total_equity',
    ];

    private const POS_ARUS = [
        'revenue', 'gross_profit', 'operating_profit', 'ebitda', 'ebitda_reported', 'profit_before_tax', 'net_profit', 'net_profit_parent',
        'selling_expenses', 'general_admin_expenses', 'other_operating_income', 'other_operating_expenses', 'interest_expense', 'finance_income', 'finance_cost',
        'share_profit_associate', 'share_profit_jv', 'final_tax_expense', 'other_non_operating_income', 'other_non_operating_expense',
        'depreciation', 'depreciation_ppe', 'depreciation_rou', 'amortization_intangible', 'depletion', 'da_total',
        'operating_cash_flow', 'investing_cash_flow', 'financing_cash_flow', 'capex', 'free_cash_flow',
    ];

    /**
     * Konversi seluruh atribut keuangan objek record ke satuan MILIAR IDR.
     */
    public static function convertRecord(object $record, ?callable $getUsdRate = null, ?float $expectedCapOrEquity = null, ?float $skala = null): object
    {
        $fClone = clone $record;
        $curr = $fClone->currency ?? 'IDR';
        $unit = $fClone->unit ?? null;
        $year = $fClone->year ?? null;
        $quarter = $fClone->quarter ?? null;
        $period = $fClone->period ?? null;
        $isUsd = str_contains(strtolower((string)$curr), 'usd') || str_contains(strtolower((string)$curr), 'dollar');

        $anchorVal = abs((float)($fClone->total_assets ?: ($fClone->total_equity ?: ($fClone->revenue ?: 0))));
        $rowScale = $skala ?? self::determineScaleFactor($unit, $curr, $anchorVal, $expectedCapOrEquity);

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

        $qRates = CurrencyExchangeService::getQuarterRates((int)$year, $quarter, $period);
        $resolvedUsdClosingRate = $qRates['closing'];
        // Laba rugi dan arus kas di sini kumulatif sejak awal tahun. Angka per kuartal dihitung buildDiscreteUsdStandaloneMap dengan kurs kuartalnya.
        $resolvedUsdAvgRate = $isUsd && $year ? CurrencyExchangeService::rataSejakAwalTahun((int) $year, self::urutanLaporan($fClone) % 10) : $qRates['avg'];

        if ($getUsdRate !== null) {
            $userRate = $getUsdRate($year, $quarter, $period);
            if ($userRate !== null && $userRate > 0) {
                $resolvedUsdClosingRate = (float)$userRate;
                $resolvedUsdAvgRate = (float)$userRate;
            }
        } elseif (isset($fClone->exchange_rate) && (float)$fClone->exchange_rate > 0) {
            $resolvedUsdClosingRate = (float)$fClone->exchange_rate;
            $resolvedUsdAvgRate = (float)$fClone->exchange_rate;
        }

        $balanceSheetFields = [
            'total_assets', 'cash_and_equivalents', 'inventory', 'accounts_receivable', 'receivables',
            'current_assets', 'non_current_assets', 'total_liabilities', 'short_term_liabilities',
            'long_term_liabilities', 'interest_bearing_debt', 'total_equity'
        ];

        foreach ($fieldsToConvert as $fld) {
            if (isset($fClone->$fld) && $fClone->$fld !== null) {
                $f = (float)$fClone->$fld;
                if ($f == 0.0) {
                    $fClone->$fld = 0.0;
                    continue;
                }

                if ($isUsd) {
                    // Neraca -> kurs penutupan (closing), Laba Rugi & Arus Kas -> kurs rata-rata (avg)
                    $rateToUse = in_array($fld, $balanceSheetFields, true) ? $resolvedUsdClosingRate : $resolvedUsdAvgRate;
                    $usdFull = ($rowScale > 0) ? ($f / $rowScale) : $f;
                    $fClone->$fld = round(($usdFull * $rateToUse) / 1e9, 2);
                } else {
                    $valInBillion = ($rowScale > 0) ? ($f / $rowScale) : $f;

                    // Guardrail Anti-Overscale 1000x:
                    // Hanya aktif jika emiten benar-benar small-cap (< 5.000 Miliar / 5 T)
                    // dan nilai melebihi 25.000 Miliar SERTA > 50x kapitalisasi/ekuitasnya.
                    // Jangan pernah memotong emiten mid-large cap (seperti AMRT, ASII, INDF) yang omzetnya memang > 100 T!
                    if (in_array($fld, ['total_assets', 'revenue', 'gross_profit'], true)) {
                        if ($expectedCapOrEquity !== null && $expectedCapOrEquity < 5000.0) {
                            if (abs($valInBillion) > 25000.0 && abs($valInBillion) > ($expectedCapOrEquity * 50.0)) {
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
            if (isset($fClone->eps) && $fClone->eps !== null && is_numeric($fClone->eps)) {
                $fClone->eps = round((float)$fClone->eps * $resolvedUsdAvgRate, 4);
            }
            if (isset($fClone->bvps) && $fClone->bvps !== null && is_numeric($fClone->bvps)) {
                $fClone->bvps = round((float)$fClone->bvps * $resolvedUsdClosingRate, 4);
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

    /**
     * Normalisasi nilai field mentah record (USD atau legacy IDR basis 16.000) ke satuan Full USD.
     */
    private static function toFullUsdValue(object $record, string $field, ?float $expectedCapOrEquity = null): ?float
    {
        if (!isset($record->$field) || $record->$field === null) {
            return null;
        }
        $val = (float)$record->$field;
        if ($val == 0.0) {
            return 0.0;
        }

        $curr = (string)($record->currency ?? 'USD');
        $unit = $record->unit ?? null;
        $isRecUsd = str_contains(strtolower($curr), 'usd') || str_contains(strtolower($curr), 'dollar');
        $anchorVal = abs((float)($record->total_assets ?: ($record->total_equity ?: ($record->revenue ?: 0))));

        if ($isRecUsd) {
            // Yang satuannya sudah pasti tidak ditebak lagi: baris dari kolom pembanding tidak punya aset, dan pendapatannya bisa nol (EMAS 1Q25).
            $rowScale = (!empty($record->satuan_pasti) ? $record->skala_laporan ?? null : null) ?? self::determineScaleFactor($unit, $curr, $anchorVal, $expectedCapOrEquity);
            return ($rowScale > 0) ? ($val / $rowScale) : $val;
        }

        // Legacy record berlabel IDR yang sebelumnya tersimpan hasil konversi basis 16.000
        $idrScale = $record->skala_laporan ?? self::determineScaleFactor($unit, $curr, $anchorVal, $expectedCapOrEquity);
        $valInBillionIdr = ($idrScale > 0) ? ($val / $idrScale) : $val;
        return ($valInBillionIdr * 1e9) / 16000.0;
    }

    /**
     * Hitung kuartal diskrit (standalone) dalam mata uang USD mentah terlebih dahulu,
     * lalu konversikan setiap kuartal ke Miliar IDR menggunakan kurs rata-rata (rate_avg) kuartal masing-masing (PSAK 10 / IAS 21).
     *
     * @param array<int, array<int, object>> $qByYearRaw
     * @param array<int, object> $annByYearRaw
     * @param array<int, string> $flowFields
     * @param float|null $expectedCapOrEquity
     * @param callable|null $rateResolver fn(int $year, int $quarter): array{closing?: float, avg?: float}
     * @return array<int, array<int, array<string, float>>>
     */
    public static function buildDiscreteUsdStandaloneMap(
        array $qByYearRaw,
        array $annByYearRaw,
        array $flowFields,
        ?float $expectedCapOrEquity = null,
        ?callable $rateResolver = null
    ): array {
        $standaloneMap = [];

        foreach ($qByYearRaw as $year => $quarters) {
            $annRec = $annByYearRaw[$year] ?? null;

            // Ekstrak seluruh field arus kas & laba rugi ke Full USD per kuartal (kumulatif YTD)
            $usdByQ = [];
            foreach ([1, 2, 3, 4] as $qIdx) {
                if (!isset($quarters[$qIdx])) {
                    continue;
                }
                foreach ($flowFields as $fld) {
                    $usdVal = self::toFullUsdValue($quarters[$qIdx], $fld, $expectedCapOrEquity);
                    if ($usdVal !== null) {
                        $usdByQ[$qIdx][$fld] = $usdVal;
                    }
                }
            }

            $annUsd = [];
            if ($annRec) {
                foreach ($flowFields as $fld) {
                    $usdVal = self::toFullUsdValue($annRec, $fld, $expectedCapOrEquity);
                    if ($usdVal !== null) {
                        $annUsd[$fld] = $usdVal;
                    }
                }
            }

            // Pre-pass D&A dalam USD mentah jika interim hilang
            $annDa = $annUsd['da_total'] ?? ($usdByQ[4]['da_total'] ?? null);
            $q3Da = $usdByQ[3]['da_total'] ?? null;
            $q2Da = $usdByQ[2]['da_total'] ?? null;
            $q1Da = $usdByQ[1]['da_total'] ?? null;

            if ($q1Da === null && isset($quarters[1])) {
                if ($q2Da !== null) $q1Da = $q2Da / 2;
                elseif ($q3Da !== null) $q1Da = $q3Da / 3;
                elseif ($annDa !== null) $q1Da = $annDa / 4;
                if ($q1Da !== null) {
                    $usdByQ[1]['da_total'] = $q1Da;
                    $usdByQ[1]['depreciation'] = $q1Da;
                }
            }
            if ($q2Da === null && isset($quarters[2])) {
                if ($q3Da !== null) $q2Da = ($q3Da / 3) * 2;
                elseif ($annDa !== null) $q2Da = ($annDa / 4) * 2;
                elseif ($q1Da !== null) $q2Da = $q1Da * 2;
                if ($q2Da !== null) {
                    $usdByQ[2]['da_total'] = $q2Da;
                    $usdByQ[2]['depreciation'] = $q2Da;
                }
            }
            if ($q3Da === null && isset($quarters[3])) {
                if ($annDa !== null) $q3Da = ($annDa / 4) * 3;
                elseif ($q2Da !== null && $q1Da !== null) $q3Da = $q2Da + ($q2Da - $q1Da);
                elseif ($q1Da !== null) $q3Da = $q1Da * 3;
                if ($q3Da !== null) {
                    $usdByQ[3]['da_total'] = $q3Da;
                    $usdByQ[3]['depreciation'] = $q3Da;
                }
            }
            if (isset($quarters[4]) && !isset($usdByQ[4]['da_total']) && $annDa !== null) {
                $usdByQ[4]['da_total'] = $annDa;
                $usdByQ[4]['depreciation'] = $annDa;
            }

            // Ambil rate_avg per kuartal (1..4)
            $rateAvgByQ = [];
            foreach ([1, 2, 3, 4] as $qIdx) {
                $rates = $rateResolver
                    ? $rateResolver((int)$year, $qIdx)
                    : CurrencyExchangeService::getQuarterRates((int)$year, $qIdx);
                $rateAvgByQ[$qIdx] = (float)($rates['avg'] ?? $rates['closing'] ?? 16000.0) ?: 16000.0;
            }

            // Hitung kuartal diskrit dalam Full USD terlebih dahulu, lalu konversi ke Miliar IDR dengan rate_avg
            foreach ($flowFields as $fld) {
                $v1Raw = $usdByQ[1][$fld] ?? null;
                $v2Raw = $usdByQ[2][$fld] ?? null;
                $v3Raw = $usdByQ[3][$fld] ?? null;
                $v4Raw = $usdByQ[4][$fld] ?? null;
                $annVal = $annUsd[$fld] ?? null;

                if (!in_array($fld, self::TANPA_TAKSIRAN, true)) {
                    if ($v1Raw === null && $v2Raw !== null) $v1Raw = $v2Raw / 2;
                    elseif ($v1Raw === null && $v3Raw !== null) $v1Raw = $v3Raw / 3;
                    elseif ($v1Raw === null && ($v4Raw !== null || $annVal !== null)) $v1Raw = ($v4Raw ?: $annVal) / 4;

                    if ($v2Raw === null && $v3Raw !== null && $v1Raw !== null) $v2Raw = $v1Raw + ($v3Raw - $v1Raw) / 2;
                    elseif ($v2Raw === null && ($v4Raw !== null || $annVal !== null)) $v2Raw = (($v4Raw ?: $annVal) / 4) * 2;

                    if ($v3Raw === null && ($v4Raw !== null || $annVal !== null) && $v2Raw !== null) $v3Raw = $v2Raw + (($v4Raw ?: $annVal) - $v2Raw) / 2;
                }

                $s1 = $v1Raw;
                if ($fld === 'revenue' && $s1 !== null && $s1 < 0) $s1 = 0.0;
                if ($s1 !== null) {
                    $standaloneMap[$year][1][$fld] = round(($s1 * $rateAvgByQ[1]) / 1e9, 2);
                }

                $s2 = null;
                if ($v2Raw !== null && $v1Raw !== null) $s2 = $v2Raw - $v1Raw;
                if ($fld === 'revenue' && $s2 !== null && $s2 < 0) $s2 = null;
                if ($s2 !== null) {
                    $standaloneMap[$year][2][$fld] = round(($s2 * $rateAvgByQ[2]) / 1e9, 2);
                }

                $s3 = null;
                if ($v3Raw !== null && $v2Raw !== null) $s3 = $v3Raw - $v2Raw;
                if ($fld === 'revenue' && $s3 !== null && $s3 < 0) $s3 = null;
                if ($s3 !== null) {
                    $standaloneMap[$year][3][$fld] = round(($s3 * $rateAvgByQ[3]) / 1e9, 2);
                }

                $s4 = null;
                if ($v4Raw !== null && $v3Raw !== null) {
                    $s4 = $v4Raw - $v3Raw;
                } elseif ($annVal !== null && $v3Raw !== null) {
                    $s4 = $annVal - $v3Raw;
                } elseif ($annVal !== null && $s1 !== null && $s2 !== null && $s3 !== null) {
                    $s4 = $annVal - ($s1 + $s2 + $s3);
                }
                if ($fld === 'revenue' && $s4 !== null && $s4 < 0) $s4 = null;
                if ($s4 !== null) {
                    $standaloneMap[$year][4][$fld] = round(($s4 * $rateAvgByQ[4]) / 1e9, 2);
                }
            }
        }

        return $standaloneMap;
    }
}
