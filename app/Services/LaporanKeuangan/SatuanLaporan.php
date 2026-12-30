<?php

namespace App\Services\LaporanKeuangan;

use App\Services\FinancialScalingService;

/**
 * Satuan yang benar untuk tiap baris emiten_financials pelapor rupiah, diputuskan saat dibaca. Tidak ada tabel yang diubah dan tidak ada daftar emiten.
 *
 * Kolom unit selalu tertulis 'full', padahal isinya berganti antara rupiah penuh, ribuan, dan jutaan dari laporan ke laporan, kadang di dalam satu baris.
 * Aset satu emiten bersambung dari kuartal ke kuartal, jadi lompatan sekitar seribu atau sejuta kali berarti satuannya berganti. Satuan rantai itu lalu
 * dipastikan dari xlsx-nya, dari laba dibagi laba per saham, dan dari putusan FinancialScalingService::skalaLaporan.
 *
 * Angka yang tetap tidak bersambung dikosongkan, tidak ditebak. Baris yang satuannya tidak punya bukti ditandai ragu, jadi rasionya tidak ditampilkan.
 */
class SatuanLaporan
{
    /** Beda aset sesudah dikurangi kelipatan seribunya, dalam pangkat sepuluh. Di atas ini tidak bisa dibedakan antara ganti satuan dan perubahan sungguhan. */
    private const SAMBUNG = 0.7;
    /** Ganti satuan membuat asetnya tepat sekitar seribu kali. Aset yang naik 330 kali (MKNT 4Q25, sesudah akuisisi) bukan ganti satuan. */
    private const SAMBUNG_LOMPAT = 0.35;
    /** Aset emiten tercatat di luar rentang ini tidak ada. Yang terbesar bank dengan sekitar Rp2.500 T. */
    private const ASET_MUNGKIN = [1e8, 3.2e15];
    private const BOBOT_XLSX = 5.0, BOBOT_EPS = 1.0, BOBOT_LAMA = 2.5, BOBOT_LAMA_PECAH = 1.0, BOBOT_LAMA_RAGU = 0.5;
    /** Arus setahun lebih dari sekian kali aset hanya terjadi kalau satuannya beda. */
    private const ARUS_TERLALU_BESAR = 20;
    private const LABA_RUGI = ['revenue', 'gross_profit', 'operating_profit', 'profit_before_tax', 'net_profit', 'net_profit_parent', 'selling_expenses', 'general_admin_expenses'];

    /**
     * @param array<int, object> $baris baris kuartalan dan tahunan
     * @param array<int, float> $xlsx total aset rupiah penuh menurut xlsx, kunci tahun x 4 + kuartal
     * @param array<int, float> $laba laba bersih rupiah penuh menurut xlsx, termasuk kolom pembandingnya
     * @param array<int, array{skala: float, ragu: bool}> $lama putusan skalaLaporan, kunci sama dengan $baris
     * @return array<int, object> kunci sama; satuannya penuh. satuan_pasti = false berarti masih ragu. dikosongkan = kolom yang angkanya tidak bisa dipastikan
     */
    public static function luruskan(array $baris, array $xlsx, array $lama, ?float $kapitalisasiMiliar, ?float $saham, array $laba = []): array
    {
        $isi = [];
        foreach ($baris as $i => $r) {
            $isi[$i] = ['k' => self::ke($r), 'aset' => self::aset($r)];
        }
        uasort($isi, fn ($a, $b) => $a['k'] <=> $b['k']);

        $pangkat = $ragu = [];
        $sisa = [];
        foreach (self::rantai($isi) as $rantai) {
            [$p, $yakin] = self::pangkat($rantai, $baris, $isi, $xlsx, $lama, $kapitalisasiMiliar, $saham, $laba);
            foreach ($rantai as $i => $n) {
                $pangkat[$i] = $p - 3 * $n;
                $ragu[$i] = !$yakin;
            }
        }
        foreach (array_diff_key($isi, $pangkat) as $i => $x) {
            // Tanpa aset sama sekali: ikut laporan terdekat yang sudah pasti.
            $dekat = null;
            foreach ($pangkat as $j => $p) {
                $dekat = $dekat === null || abs($isi[$j]['k'] - $x['k']) < abs($isi[$dekat]['k'] - $x['k']) ? $j : $dekat;
            }
            $sisa[$i] = [$dekat === null ? log10(1e9 / ($lama[$i]['skala'] ?: 1e9)) : $pangkat[$dekat], $dekat === null ? !empty($lama[$i]['ragu']) : $ragu[$dekat]];
        }
        foreach ($sisa as $i => [$p, $r]) {
            [$pangkat[$i], $ragu[$i]] = [$p, $r];
        }

        $hasil = [];
        foreach ($baris as $i => $r) {
            $hasil[$i] = self::penuh($r, 10 ** $pangkat[$i], $ragu[$i], $isi[$i]['aset']);
        }

        return self::rapikanBaris($hasil, $isi);
    }

    /** @param array<int, object> $baris */
    private static function pangkat(array $rantai, array $baris, array $isi, array $xlsx, array $lama, ?float $kapitalisasi, ?float $saham, array $laba): array
    {
        $suara = [];
        $bukti = $putusanLama = [];
        foreach ($rantai as $i => $n) {
            $langsung = self::bukti($baris[$i], $isi[$i], $xlsx, $saham, $laba);
            foreach ($langsung as [$p, $bobot]) {
                $bukti[$p + 3 * $n] = ($bukti[$p + 3 * $n] ?? 0) + $bobot;
            }
            $putusanLama[] = [(int) round(log10(1e9 / ($lama[$i]['skala'] ?: 1e9))) + 3 * $n, !empty($lama[$i]['ragu'])];
        }
        $yakinLama = array_filter($putusanLama, fn ($x) => !$x[1]);
        $dipakai = $yakinLama ?: $putusanLama;
        $jenis = array_count_values(array_column($dipakai, 0));
        $bobot = !$yakinLama ? self::BOBOT_LAMA_RAGU : (count($jenis) === 1 ? self::BOBOT_LAMA : self::BOBOT_LAMA_PECAH);
        foreach ($jenis as $p => $jumlah) {
            $suara[$p] = $bobot * $jumlah / count($dipakai);
        }
        foreach ($bukti as $p => $b) {
            $suara[$p] = ($suara[$p] ?? 0) + $b;
        }
        $mungkin = function (int $p) use ($rantai, $isi) {
            foreach ($rantai as $i => $n) {
                $aset = $isi[$i]['aset'] * 10 ** ($p - 3 * $n);
                if ($aset < self::ASET_MUNGKIN[0] || $aset > self::ASET_MUNGKIN[1]) {
                    return false;
                }
            }

            return true;
        };
        arsort($suara);
        foreach ($suara as $p => $b) {
            if (isset($bukti[$p]) || $mungkin($p)) {
                return [$p, isset($bukti[$p]) || (bool) $yakinLama];
            }
        }
        // Putusan lama menghasilkan aset yang mustahil (DCII: jutaan dibaca miliar, asetnya jadi Rp10.000 T). Diambil satuan yang mungkin dan paling dekat dengan kapitalisasinya.
        $akhir = array_key_last($rantai);
        $calon = array_values(array_filter([0, 3, 6, 9], $mungkin));
        if (!$calon) {
            return [array_key_first($suara), false];
        }
        $jarak = fn (int $p) => $kapitalisasi > 0 ? abs(log10($isi[$akhir]['aset'] * 10 ** ($p - 3 * $rantai[$akhir]) / ($kapitalisasi * 1e9))) : -$p;
        usort($calon, fn ($a, $b) => $jarak($a) <=> $jarak($b));

        return [$calon[0], count($calon) === 1 || $kapitalisasi > 0 && $jarak($calon[1]) - $jarak($calon[0]) >= 1];
    }

    /** @return list<array{0: int, 1: float}> pangkat sepuluh pengali ke rupiah penuh, dan bobotnya */
    private static function bukti(object $r, array $x, array $xlsx, ?float $saham, array $labaXlsx = []): array
    {
        $hasil = [];
        if (($asli = $xlsx[$x['k']] ?? 0) > 0) {
            $d = log10($asli / $x['aset']);
            $p = (int) round($d / 3) * 3;
            if (abs($d - $p) <= 0.35 && abs($p) <= 9) {
                $hasil[] = [$p, self::BOBOT_XLSX];
            }
        }
        // Laba yang angkanya sama persis dengan xlsx, juga dari kolom pembandingnya (MKNT 9M25 di laporan 3Q26).
        if (($asli = $labaXlsx[$x['k']] ?? 0) && ($mentah = (float) ($r->net_profit ?? 0)) && $asli / $mentah > 0) {
            $d = log10($asli / $mentah);
            $p = (int) round($d / 3) * 3;
            if (abs($d - $p) <= 0.0005 && $p >= 0 && $p <= 9) {
                $hasil[] = [$p, self::BOBOT_XLSX];
            }
        }
        $laba = abs((float) (($r->net_profit_parent ?? null) ?: ($r->net_profit ?? 0)));
        $eps = abs((float) ($r->eps ?? 0));
        if ($laba > 0 && $eps > 0 && $saham > 0 && !self::epsSalahIsi($r)) {
            $d = -log10($laba / ($eps * $saham));
            $p = (int) round($d / 3) * 3;
            if (abs($d - $p) <= 0.5 && $p >= 0 && $p <= 6) {
                $hasil[] = [$p, self::BOBOT_EPS];
            }
        }

        return $hasil;
    }

    /**
     * Laporan yang asetnya bersambung, dengan jumlah lompatan seribu kali terhadap laporan pertamanya. Satu laporan yang rusak di tengah tidak memutus rantainya.
     *
     * @return list<array<int, int>> indeks baris => lompatan
     */
    private static function rantai(array $isi): array
    {
        $hasil = [];
        foreach ($isi as $i => $x) {
            if (!$x['aset']) {
                continue;
            }
            $cocok = null;
            foreach ($hasil as $n => $rantai) {
                foreach (array_reverse(array_keys($rantai)) as $urut => $j) {
                    if ($urut > 1) {
                        break;
                    }
                    $d = log10($x['aset'] / $isi[$j]['aset']);
                    $lompat = (int) round($d / 3);
                    $beda = abs($d - 3 * $lompat);
                    // Yang waktunya paling dekat dulu, lalu yang asetnya paling mirip.
                    $jarak = [abs($x['k'] - $isi[$j]['k']), $beda];
                    if ($beda <= ($lompat ? self::SAMBUNG_LOMPAT : self::SAMBUNG) && ($cocok === null || $jarak < $cocok[0])) {
                        $cocok = [$jarak, $n, $rantai[$j] + $lompat];
                    }
                }
            }
            $cocok ? $hasil[$cocok[1]][$i] = $cocok[2] : $hasil[] = [$i => 0];
        }

        return $hasil;
    }

    /** Total aset mentah. Kalau tidak cocok dengan liabilitas ditambah ekuitas (ANTM 2Q23 tertulis 36), yang dipakai jumlah keduanya. */
    private static function aset(object $r): ?float
    {
        $aset = (float) ($r->total_assets ?? 0);
        $kewajiban = (float) ($r->total_liabilities ?? 0);
        $ekuitas = (float) ($r->total_equity ?? 0);
        $jumlah = $kewajiban > 0 && $ekuitas != 0 ? $kewajiban + $ekuitas : 0;
        if ($aset > 0 && $jumlah > 0 && max($aset / $jumlah, $jumlah / $aset) > 5 && $kewajiban < abs($ekuitas) * 100 && $kewajiban > abs($ekuitas) / 100) {
            return $jumlah;
        }

        return $aset > 0 ? $aset : ($jumlah > 0 ? $jumlah : ($ekuitas > 0 ? $ekuitas : null));
    }

    private static function penuh(object $r, float $kali, bool $ragu, ?float $aset): object
    {
        $r = clone $r;
        foreach ($kali == 1.0 ? [] : FinancialScalingService::posUang() as $pos) {
            if (isset($r->$pos) && is_numeric($r->$pos)) {
                $r->$pos = (float) $r->$pos * $kali;
            }
        }
        if ($aset && isset($r->total_assets) && (float) $r->total_assets > 0 && abs($r->total_assets / ($aset * $kali) - 1) > 0.5) {
            $r->total_assets = $aset * $kali;
        }
        if (self::epsSalahIsi($r)) {
            $r->eps = null;
        }
        $r->unit = 'full';
        $r->satuan_pasti = !$ragu;
        $r->dikosongkan = [];

        return $r;
    }

    /** Laba per saham yang isinya laba, bukan laba per saham (MENN 2Q26). */
    private static function epsSalahIsi(object $r): bool
    {
        $eps = abs((float) ($r->eps ?? 0));
        foreach (['net_profit', 'net_profit_parent'] as $pos) {
            $laba = abs((float) ($r->$pos ?? 0));
            if ($eps > 1000 && $laba > 0 && abs($eps / $laba - 1) < 1e-4) {
                return true;
            }
        }

        return $eps > 1e7;
    }

    /** Kolom yang satuannya berbeda dari kolom lain di baris yang sama (RALS 1Q24: pendapatan rupiah penuh, sisanya jutaan). */
    private static function rapikanBaris(array $hasil, array $isi): array
    {
        // Neraca yang seimbang sudah pasti sesatuan. Liabilitasnya bisa ratusan kali asetnya (GLOB), jadi ukuran perusahaannya diambil dari yang terbesar.
        $seimbang = fn (object $r) => isset($r->total_liabilities, $r->total_equity) && abs($r->total_liabilities + $r->total_equity - $r->total_assets) <= $r->total_assets * 0.02;
        $besar = fn (object $r) => $seimbang($r) ? max((float) $r->total_assets, abs((float) $r->total_liabilities)) : (float) $r->total_assets;
        $porsi = fn (object $r, string $pos, int $q) => isset($r->$pos) && (float) $r->$pos != 0 && ($r->total_assets ?? 0) > 0 ? abs((float) $r->$pos) * 4 / $q / $besar($r) : null;
        $wajar = [];
        foreach (FinancialScalingService::posArus() as $pos) {
            $semua = array_filter(array_map(fn ($i) => $porsi($hasil[$i], $pos, self::kuartal($hasil[$i])), array_keys($hasil)), fn ($v) => $v !== null && $v <= self::ARUS_TERLALU_BESAR);
            sort($semua);
            $wajar[$pos] = $semua ? $semua[intdiv(count($semua), 2)] : null;
        }

        foreach ($hasil as $r) {
            $aset = (float) ($r->total_assets ?? 0);
            if ($aset <= 0) {
                continue;
            }
            $q = self::kuartal($r);
            foreach ($seimbang($r) ? [] : FinancialScalingService::posNeraca() as $pos) {
                if ($pos !== 'total_assets' && isset($r->$pos) && ($v = abs((float) $r->$pos)) > $aset * 100) {
                    $kali = array_values(array_filter([1e-3, 1e-6], fn ($c) => $v * $c <= $aset * 1.2 && $v * $c >= $aset * 1e-3))[0] ?? null;
                    self::ubah($r, $pos, $kali);
                }
            }
            foreach (FinancialScalingService::posArus() as $pos) {
                if (($t = $porsi($r, $pos, $q)) !== null && $t > self::ARUS_TERLALU_BESAR && $t > 30 * ($wajar[$pos] ?? 0.3)) {
                    $kali = null;
                    foreach ([1e-3, 1e-6] as $c) {
                        $jauh = abs(log10($t * $c / ($wajar[$pos] ?? 0.3)));
                        if ($jauh <= 1.3 && ($kali === null || $jauh < $kali[1])) {
                            $kali = [$c, $jauh];
                        }
                    }
                    self::ubah($r, $pos, $kali[0] ?? null);
                }
            }
            // Laba ruginya ribuan sedangkan neracanya penuh: semua posnya kekecilan sebesar kelipatan seribu yang sama.
            $kurang = [];
            foreach (self::LABA_RUGI as $pos) {
                if (($t = $porsi($r, $pos, $q)) !== null && $wajar[$pos]) {
                    $d = log10($t / $wajar[$pos]);
                    $n = (int) round($d / 3);
                    $kurang[$pos] = $n < 0 && abs($d - 3 * $n) <= 1 ? $n : 0;
                }
            }
            $n = $kurang ? min($kurang) : 0;
            if ($n < 0 && count($kurang) >= 3 && count(array_keys($kurang, $n, true)) >= count($kurang) * 0.75) {
                foreach (array_diff(FinancialScalingService::posArus(), ['operating_cash_flow', 'investing_cash_flow', 'financing_cash_flow', 'capex', 'free_cash_flow']) as $pos) {
                    if (isset($r->$pos) && is_numeric($r->$pos)) {
                        $r->$pos = (float) $r->$pos * 1000 ** -$n;
                    }
                }
            }
        }

        // Pendapatan kumulatif tidak mungkin tinggal seperlima puluh dari kuartal sebelumnya di tahun yang sama.
        $lalu = null;
        foreach (array_keys($isi) as $i) {
            $r = $hasil[$i];
            if (strtolower((string) ($r->period_type ?? '')) === 'annual' || ($r->data_source ?? null) === 'yfinance_tv') {
                continue;
            }
            $q = self::kuartal($r);
            if ($lalu && (int) $lalu->year === (int) $r->year && ($a = (float) ($lalu->revenue ?? 0)) > 0 && ($b = (float) ($r->revenue ?? 0)) > 0 && $b * 50 < $a) {
                $harus = $a * $q / self::kuartal($lalu);
                // Laba kotor minus di samping pendapatan sekecil itu berarti barisnya yang keliru (TGUK 2Q24: pendapatan bunga dan beban bunga), bukan satuannya.
                if (($r->gross_profit ?? 0) < 0) {
                    $r->revenue = $r->gross_profit = $r->operating_profit = null;
                    $r->salah_baris = true;
                    $lalu = $r;
                    continue;
                }
                self::ubah($r, 'revenue', array_values(array_filter([1e3, 1e6], fn ($c) => abs(log10($b * $c / $harus)) <= 0.5))[0] ?? null);
            }
            $lalu = $r;
        }

        return $hasil;
    }

    private static function ubah(object $r, string $pos, ?float $kali): void
    {
        $r->$pos = $kali ? (float) $r->$pos * $kali : null;
        if (!$kali) {
            $r->dikosongkan[] = $pos;
        }
    }

    private static function kuartal(object $r): int
    {
        return strtolower((string) ($r->period_type ?? '')) !== 'annual' && preg_match('/([1-4])/', (string) ($r->quarter ?? ''), $m) ? (int) $m[1] : 4;
    }

    private static function ke(object $r): int
    {
        return (int) ($r->year ?? 0) * 4 + self::kuartal($r);
    }
}
