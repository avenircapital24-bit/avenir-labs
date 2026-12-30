<?php

namespace App\Services\LaporanKeuangan;

use App\Services\CurrencyExchangeService;
use App\Services\DynamicFinancialStatementService;
use App\Services\FinancialScalingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mata uang dan satuan yang benar untuk tiap laporan, diputuskan saat dibaca. Tidak ada tabel yang diubah.
 *
 * Label di emiten_financials kadang salah (BUMI 3Q26 tertulis IDR padahal angkanya dolar, KARW kebesaran seribu kali), jadi yang dipakai isian xlsx-nya.
 * Isian xlsx pun kadang salah tulis (ARCI 3Q26), jadi keduanya diuji dengan total aset laporan lain: salah mata uang berarti beda belasan ribu kali.
 */
class MataUangLaporan
{
    private const LOMPAT = 20;
    private const BERSAMBUNG = [0.4, 2.5];
    /** Emiten tercatat yang asetnya di bawah ini dalam rupiah hampir pasti melapor dalam dolar. */
    private const ASET_TERLALU_KECIL = 10e9;
    /** Aset di bawah ini bisa berupa dolar. Dalam rupiah berarti kurang dari Rp100 miliar. */
    private const RUPIAH_TERKECIL = 1e11;
    /** Salah satuan berarti meleset tepat kelipatan seribu. Dalam pangkat sepuluh; salah mata uang meleset 4,2 jadi tidak masuk di sini. */
    private const SAMBUNG_SATUAN = 0.35;
    /** Banyaknya laporan terdekat yang ditanya, dan bagian yang harus sepakat. */
    private const SEBELAH = 6, SEPAKAT = 2 / 3;
    private const KUARTAL = ['Q1' => 1, 'Q2' => 2, 'Q3' => 3, 'FY' => 4];

    /** @var array<string, float> kurs penutupan yang sudah dibaca untuk emiten yang sedang diperiksa */
    private static array $kurs = [];

    /** @var array<string, int> */
    private static array $geser = [];

    /** Tahun yang ditambahkan ke tahun buku di xlsx supaya sama dengan ringkasan. */
    public static function geser(string $kode): int
    {
        return self::$geser[$kode] ?? 0;
    }

    /** @return array<int, object{id: int, tahun: int, q: int, mata_uang: string, skala: int, kali: float, aset: float}> laporan xlsx yang tayang, kunci tahun x 4 + kuartal, mata uang dan satuannya sudah diluruskan. kali = pengali untuk angka yang disimpan dengan satuan sampulnya */
    public static function laporan(string $kode): array
    {
        self::$kurs = [];
        if (!Schema::hasTable('fs_filings')) {
            return [];
        }
        $laporan = [];
        $baris = DB::table('fs_filings as f')
            ->join('fs_filing_sheets as s', fn ($j) => $j->on('s.filing_id', '=', 'f.id')->where('s.statement_type', 'balance')->where('s.chosen', true))
            ->join('fs_source_lines as l', 'l.filing_sheet_id', '=', 's.id')->join('fs_fact_values as v', 'v.source_line_id', '=', 'l.id')
            ->where('f.kode', $kode)->where('f.is_current_published', true)->whereNotIn('f.id', LaporanTertukar::ditahan($kode))->where('s.parse_status', DynamicFinancialStatementService::PARSER)
            ->where('l.original_label_id', 'Jumlah aset')->where('v.raw_numeric', '>', 0)
            ->get(['f.id', 'f.fiscal_year', 'f.quarter', 'f.currency', 'f.raw_scale', 'v.raw_numeric', 'v.is_comparative']);
        $pembanding = $baris->where('is_comparative', true)->pluck('raw_numeric', 'id');
        foreach ($baris->where('is_comparative', false) as $b) {
            if ($q = self::KUARTAL[$b->quarter] ?? null) {
                $laporan[$b->fiscal_year * 4 + $q] = (object) ['id' => (int) $b->id, 'tahun' => (int) $b->fiscal_year, 'q' => $q, 'mata_uang' => $b->currency === 'USD' ? 'USD' : 'IDR', 'skala' => (int) $b->raw_scale ?: 1, 'kali' => 1.0, 'aset' => (float) $b->raw_numeric];
            }
        }
        $laporan = self::luruskanSatuan($laporan, $pembanding->all());
        $lama = $laporan && Schema::hasTable('emiten_financials')
            ? DB::table('emiten_financials')->where('kode', $kode)->where('period_type', 'Quarterly')->whereNotNull('total_assets')->get(['year', 'quarter', 'currency', 'total_assets', 'total_equity']) : collect();
        // Tahun buku yang tidak berakhir Desember: xlsx menulis tahun awalnya, ringkasan tahun akhirnya (AMOR). Ketahuan dari total aset yang sama persis setahun sesudahnya.
        $sama = fn (int $geser) => count(array_filter($laporan, fn ($l, $k) => $lama->contains(fn ($r) => (int) $r->year * 4 + self::kuartal($r) === $k + $geser && self::faktor($r, $l) !== null), ARRAY_FILTER_USE_BOTH));
        self::$geser[$kode] = count($laporan) >= 2 && $lama->isNotEmpty() && $sama(0) === 0 && $sama(4) >= 2 ? 1 : 0;
        if (self::$geser[$kode]) {
            $laporan = array_combine(array_map(fn ($k) => $k + 4, array_keys($laporan)), array_map(function ($l) {
                $l->tahun++;

                return $l;
            }, $laporan));
        }
        $tersembunyi = $laporan && self::dolarTersembunyi($lama);

        $ganti = [];
        foreach ($laporan as $k => $l) {
            if ($tersembunyi && $l->mata_uang === 'IDR' && $l->aset * $l->skala < self::RUPIAH_TERKECIL) {
                $ganti[$k] = 'USD';
                continue;
            }
            $lain = array_diff_key($laporan, [$k => 1]);
            $balik = $l->mata_uang === 'USD' ? 'IDR' : 'USD';
            $kataLama = $lama->contains(fn ($r) => (int) $r->year === $l->tahun && self::kuartal($r) === $l->q && self::dolar($r) === ($balik === 'USD') && self::faktor($r, $l) !== null);
            if (!$kataLama && !array_filter($lain, fn ($x) => $x->mata_uang === $balik)) {
                continue;
            }
            $kini = self::rupiah($l->aset * $l->skala, $l->mata_uang, $l->tahun, $l->q);
            if ($lain) {
                $acuan = self::median(array_map(fn ($x) => self::rupiah($x->aset * $x->skala, $x->mata_uang, $x->tahun, $x->q), $lain));
                $salah = ($kataLama || count($lain) > 1) && self::lompat($kini, $acuan) && !self::lompat(self::rupiah($l->aset * $l->skala, $balik, $l->tahun, $l->q), $acuan);
            } else {
                $salah = $balik === 'USD' && $kini < self::ASET_TERLALU_KECIL;
            }
            if ($salah) {
                $ganti[$k] = $balik;
            }
        }
        foreach ($ganti as $k => $mataUang) {
            $laporan[$k]->mata_uang = $mataUang;
        }

        return $laporan;
    }

    /**
     * Pembulatan di sampul kadang salah tulis: IMJS FY24 dan TINS 1Q25 tertulis satuan penuh padahal isinya jutaan. Ketahuan dari total aset yang meleset
     * tepat seribu atau sejuta kali dari laporan sekitarnya. Aset yang memang melonjak tidak kena, karena kolom pembanding di berkas yang sama ikut kecil.
     *
     * @param array<int, object> $laporan
     * @param array<int, mixed> $pembanding total aset akhir tahun sebelumnya di berkas yang sama, kunci id fs_filings
     * @return array<int, object>
     */
    private static function luruskanSatuan(array $laporan, array $pembanding): array
    {
        $ganti = [];
        foreach ($laporan as $k => $l) {
            $lain = array_filter($laporan, fn ($x, $n) => $n !== $k && $x->mata_uang === $l->mata_uang, ARRAY_FILTER_USE_BOTH);
            $lalu = (float) ($pembanding[$l->id] ?? 0);
            if (count($lain) < 2 || ($lalu > 0 && self::lompat($l->aset, $lalu))) {
                continue;
            }
            uksort($lain, fn ($a, $b) => abs($a - $k) <=> abs($b - $k));
            $lain = array_slice($lain, 0, self::SEBELAH);
            $suara = [];
            foreach ($lain as $x) {
                $d = log10($l->aset * $l->skala / ($x->aset * $x->skala));
                $n = (int) round($d / 3);
                if ($n && abs($d - 3 * $n) <= self::SAMBUNG_SATUAN) {
                    $suara[$n] = ($suara[$n] ?? 0) + 1;
                }
            }
            arsort($suara);
            $n = array_key_first($suara);
            if ($n && $suara[$n] >= max(2, count($lain) * self::SEPAKAT) && in_array($skala = (int) round($l->skala * 1000 ** -$n), [1, 1000, 1000000], true)) {
                $ganti[$k] = $skala;
            }
        }
        foreach ($ganti as $k => $skala) {
            $laporan[$k]->kali = $skala / $laporan[$k]->skala;
            $laporan[$k]->skala = $skala;
        }

        return $laporan;
    }

    /** @return array<int, string> mata uang yang benar, kunci id fs_filings */
    public static function perFiling(string $kode): array
    {
        return array_column(self::laporan($kode), 'mata_uang', 'id');
    }

    /**
     * Baris ringkasan emiten pelapor dolar dalam satuan penuh dan mata uang yang benar. Emiten yang tidak pernah melapor dolar tidak disentuh.
     *
     * Yang angkanya sama dengan xlsx periode itu mengikuti xlsx-nya. Sisanya diuji dari periode yang paling dekat dengan yang sudah pasti: kalau total asetnya
     * tidak bersambung, dicoba dibaca sebagai dolar atau rupiah dalam satuan lain. Yang melompat lebih dari 20 kali dan tetap tidak bersambung dibuang.
     *
     * @return array{0: Collection, 1: Collection} baris kuartalan dan baris tahunan
     */
    public static function luruskan(string $kode, iterable $kuartalan, iterable $tahunan = []): array
    {
        $laporan = self::laporan($kode);
        $asli = [LaporanTertukar::buang($kode, collect($kuartalan)->values(), $laporan), collect($tahunan)->values()];
        $baris = $asli[0]->concat($asli[1])->values()->all();
        if (!array_filter($laporan, fn ($l) => $l->mata_uang === 'USD') && !array_filter($asli[0]->all(), fn ($r) => self::dolar($r)) && !self::dolarTersembunyi($asli[0])) {
            return $asli;
        }

        $pasti = array_map(fn ($l) => self::rupiah($l->aset * $l->skala, $l->mata_uang, $l->tahun, $l->q), $laporan); // periode => total aset dalam rupiah
        $skala = FinancialScalingService::skalaLaporan($baris, null, null, null);
        $antre = [];
        foreach ($baris as $i => $r) {
            if ((float) ($r->total_assets ?? 0) > 0) {
                [$tahun, $q] = [(int) $r->year, self::kuartal($r)];
                $kali = (self::dolar($r) ? 1 : 1e9) / ($skala[$i]['skala'] ?: 1);
                $antre[$i] = ['r' => $r, 'k' => $tahun * 4 + $q, 'tahun' => $tahun, 'q' => $q, 'kali' => $kali, 'rupiah' => self::rupiah($r->total_assets * $kali, self::dolar($r) ? 'USD' : 'IDR', $tahun, $q)];
            }
        }
        $adaXlsx = (bool) $pasti;
        if (!$adaXlsx && $antre) {
            // Tanpa satu pun xlsx, pegangannya periode terbaru yang besarnya seperti kebanyakan periode lain.
            $tengah = self::median(array_column($antre, 'rupiah'));
            $wajar = array_filter($antre, fn ($a) => $a['rupiah'] >= $tengah / 4 && $a['rupiah'] <= $tengah * 4);
            $terbaru = array_reduce($wajar, fn ($x, $a) => $x && $x['k'] >= $a['k'] ? $x : $a);
            $pasti[$terbaru['k']] = $terbaru['rupiah'];
        }

        while ($antre) {
            $dekat = null;
            foreach ($antre as $i => $a) {
                foreach ($pasti as $k => $aset) {
                    if (!$dekat || abs($k - $a['k']) < $dekat[2]) {
                        $dekat = [$i, $aset, abs($k - $a['k'])];
                    }
                }
            }
            [$i, $acuan] = $dekat;
            $a = $antre[$i];
            unset($antre[$i]);
            $l = $laporan[$a['k']] ?? null;
            if ($l && ($kali = self::faktor($a['r'], $l)) !== null) {
                $baris[$i] = self::penuh($a['r'], $l->mata_uang, $kali);
                continue;
            }
            // Bacaan sekarang dulu. Rentang BERSAMBUNG kurang dari 16 kali, jadi paling banyak satu bacaan lain yang masuk.
            $bacaan = [[self::dolar($a['r']) ? 'USD' : 'IDR', $a['kali'], $a['rupiah']]];
            foreach (['USD', 'IDR'] as $mataUang) {
                foreach ([1e-3, 1, 1e3, 1e6] as $kali) {
                    $bacaan[] = [$mataUang, $kali, self::rupiah($a['r']->total_assets * $kali, $mataUang, $a['tahun'], $a['q'])];
                }
            }
            $cocok = array_values(array_filter($bacaan, fn ($b) => $b[2] >= $acuan * self::BERSAMBUNG[0] && $b[2] <= $acuan * self::BERSAMBUNG[1]))[0]
                ?? (self::lompat($a['rupiah'], $acuan) ? null : $bacaan[0]);
            $baris[$i] = $cocok ? self::penuh($a['r'], $cocok[0], $cocok[1], $adaXlsx) : null;
            if ($cocok) {
                $pasti[$a['k']] ??= $cocok[2];
            }
        }

        return [collect(array_slice($baris, 0, $asli[0]->count()))->filter()->values(), collect(array_slice($baris, $asli[0]->count()))->filter()->values()];
    }

    /**
     * Baris ringkasan pelapor dolar dalam dolar penuh, supaya semua layar mengalikannya dengan kurs CMS yang sama. Null kalau emiten ini melapor rupiah.
     *
     * @return array{0: Collection, 1: Collection}|null
     */
    public static function dalamDolar(string $kode, iterable $kuartalan, iterable $tahunan = []): ?array
    {
        [$q, $t] = self::luruskan($kode, $kuartalan, $tahunan);
        if (!$q->concat($t)->contains(fn ($r) => self::dolar($r)) && !in_array('USD', self::perFiling($kode), true)) {
            return null;
        }
        // Baris tahunan rupiah memakai kurs lain lagi, jadi diganti laporan Q4-nya kalau ada.
        $adaQ4 = $q->filter(fn ($r) => self::kuartal($r) === 4)->map(fn ($r) => (int) $r->year)->all();
        $t = $t->reject(fn ($r) => !self::dolar($r) && in_array((int) $r->year, $adaQ4, true))->values();
        $skala = FinancialScalingService::skalaLaporan($semua = $q->concat($t)->values()->all(), null, null, null);
        $semua = array_map(fn ($r, $s) => self::dolar($r) ? $r : FinancialScalingService::kembalikanDolar($r, isset($r->satuan_pasti) ? 1e9 : $s['skala']), $semua, $skala);

        return [collect(array_slice($semua, 0, $q->count())), collect(array_slice($semua, $q->count()))];
    }

    /** Salinan baris dalam satuan penuh. satuan_pasti = pegangannya xlsx, bukan sesama ringkasan. */
    private static function penuh(object $r, string $mataUang, float $kali, bool $pasti = true): object
    {
        $r = clone $r;
        foreach ($kali == 1 ? [] : FinancialScalingService::posUang() as $pos) {
            if (isset($r->$pos) && is_numeric($r->$pos)) {
                $r->$pos = (float) $r->$pos * $kali;
            }
        }
        $r->currency = $mataUang;
        $r->unit = 'full';
        $r->satuan_pasti = $pasti;

        return $r;
    }

    /**
     * Pengali supaya baris ringkasan jadi satuan penuh, null kalau angkanya bukan angka laporan itu.
     * Seperseribu: pengunggah lama mengalikan seribu lagi laporan dolar penuh yang asetnya di bawah US$50 juta.
     */
    private static function faktor(object $r, object $l): ?float
    {
        $sama = fn (float $x) => abs((float) $r->total_assets - $x) <= max(1, $x * 1e-6);
        $penuh = $l->aset * $l->skala;

        return match (true) {
            $sama($penuh) => 1,
            $sama($l->aset) => $l->skala,
            $sama($penuh * 1000) => 1e-3,
            default => null,
        };
    }

    /** Baris ringkasan ini memang angka laporan itu, juga kalau dolarnya sudah dirupiahkan dengan kurs lain. */
    public static function sama(object $r, object $l): bool
    {
        $rasio = (float) $r->total_assets / self::rupiah($l->aset * $l->skala, $l->mata_uang, $l->tahun, $l->q);

        return self::faktor($r, $l) !== null || abs(($d = log10($rasio)) - 3 * round($d / 3)) <= 0.05;
    }

    /**
     * Ada laporan dolar yang tertulis rupiah (KRAS 3Q26: ribuan dolar, laporan sebelumnya sudah dirupiahkan). Tandanya aset laporan itu tidak bersambung dengan
     * laporan sebelah dan sesudahnya dalam satuan rupiah mana pun, tapi pas kalau dibaca dolar. Labanya harus ikut pas, supaya aset yang memang berubah tidak kena.
     */
    public static function dolarTersembunyi(iterable $kuartalan): bool
    {
        $isi = [];
        foreach ($kuartalan as $r) {
            if ((float) ($r->total_assets ?? 0) > 0) {
                $isi[] = $r;
            }
        }
        usort($isi, fn ($a, $b) => [$a->year, self::kuartal($a)] <=> [$b->year, self::kuartal($b)]);
        $jauh = fn (float $rasio, float $kurs) => ($d = log10($rasio * $kurs)) - 3 * round($d / 3);
        foreach ($isi as $i => $r) {
            foreach ([$i - 1, $i + 1] as $j) {
                if (!($s = $isi[$j] ?? null) || abs($r->year * 4 + self::kuartal($r) - $s->year * 4 - self::kuartal($s)) > 2 || $s->total_assets < self::RUPIAH_TERKECIL || $r->total_assets >= self::RUPIAH_TERKECIL) {
                    continue;
                }
                $kurs = self::$kurs["{$r->year}-" . self::kuartal($r)] ??= CurrencyExchangeService::getQuarterRates((int) $r->year, 'Q' . self::kuartal($r))['closing'];
                if (abs($jauh($r->total_assets / $s->total_assets, 1)) < 1.05 || abs($jauh($r->total_assets / $s->total_assets, $kurs)) > 0.15) {
                    continue;
                }
                $a = (float) ($r->total_equity ?? 0);
                $b = (float) ($s->total_equity ?? 0);
                if ($a > 0 && $b > 0 && abs($jauh($a / $b, $kurs)) <= 0.3) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function dolar(object $r): bool
    {
        return (bool) preg_match('/usd|dollar/i', (string) ($r->currency ?? ''));
    }

    private static function kuartal(object $r): int
    {
        return preg_match('/Q([1-4])/i', (string) ($r->quarter ?? ''), $m) ? (int) $m[1] : 4;
    }

    private static function rupiah(float $penuh, string $mataUang, int $tahun, int $q): float
    {
        return $penuh * ($mataUang === 'USD' ? self::$kurs["{$tahun}-{$q}"] ??= CurrencyExchangeService::getQuarterRates($tahun, "Q{$q}")['closing'] : 1);
    }

    private static function lompat(float $a, float $b): bool
    {
        return $a > $b * self::LOMPAT || $b > $a * self::LOMPAT;
    }

    private static function median(array $x): float
    {
        sort($x);

        return $x[intdiv(count($x), 2)];
    }
}
