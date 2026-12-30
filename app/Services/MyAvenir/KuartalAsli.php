<?php

namespace App\Services\MyAvenir;

use App\Services\CurrencyExchangeService;
use App\Services\FinancialScalingService;
use App\Services\LaporanKeuangan\AngkaLaporan;
use App\Services\LaporanKeuangan\MataUangLaporan;
use App\Services\LaporanKeuangan\SatuanLaporan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laba rugi tiap kuartal dalam miliar rupiah, dihitung langsung dari baris emiten_financials. Yang tidak bisa dihitung dikosongkan, bukan ditaksir.
 *
 * Label satuan di tabel itu tidak bisa dipercaya: tertulis 'full' padahal isinya rupiah penuh, ribuan, atau jutaan, dan bisa berganti di tengah riwayat.
 * Jadi satuan tiap baris diputuskan SatuanLaporan dari asetnya, xlsx-nya, dan laba per sahamnya, sama dengan menu Fundamental di Terminal,
 * bukan dari besar angkanya. Laporan dolar dikonversi dengan kurs CMS, rata-rata sejak awal tahun, sama dengan menu Finansial.
 */
class KuartalAsli
{
    private const AKUN = ['revenue', 'gross_profit', 'operating_profit', 'net_profit'];

    /** Angka berlabel miliar yang sebesar ini berarti Rp10.000 T, jadi labelnya yang salah */
    private const MILIAR_MUSTAHIL = 1e7;

    /** @return list<object> dari yang terbaru: year, quarter, data_source, satuan_pasti, dan keempat akunnya */
    public function untuk(string $kode): array
    {
        $kuartalan = $this->baris($kode, 'Quarterly');
        if ($kuartalan->isEmpty()) {
            return [];
        }
        $tahunan = $this->baris($kode, 'Annual');
        $angka = AngkaLaporan::untuk($kode);
        $dalamDolar = MataUangLaporan::dalamDolar($kode, $kuartalan, $tahunan);
        [$kuartalan, $tahunan] = $dalamDolar ?? $this->rupiahPenuh($kode, $kuartalan, $tahunan, $angka->aset());
        $dolar = $dalamDolar !== null;
        $baris = $angka->lengkapi($kuartalan->values())->groupBy('year')->map(fn ($x) => $x->keyBy('ke'));
        $setahun = $angka->lengkapi($tahunan->values(), true)->keyBy('year');

        return $baris->flatMap(function ($isi, $tahun) use ($setahun, $angka, $dolar) {
            // Kuartal yang barisnya tidak ada tapi angkanya ada di xlsx ikut menghitung selisih, tanpa tampil sebagai kuartal sendiri
            $hitung = $isi->all();
            for ($q = 1; $q < $isi->keys()->max(); $q++) {
                if (! isset($hitung[$q]) && $x = $angka->baris($tahun, $q, $dolar)) {
                    $hitung[$q] = $x;
                }
            }
            $hasil = [];
            foreach (self::AKUN as $akun) {
                $hasil[$akun] = $this->kuartal(array_map(fn ($r) => self::nilai($r, $akun), $hitung), array_map(self::sendiri(...), $hitung), isset($setahun[$tahun]) ? self::nilai($setahun[$tahun], $akun) : null, $tahun, $dolar);
            }
            // Pendapatan kumulatif yang turun berarti disajikan ulang atau salah satunya keliru, jadi kuartal itu tidak diketahui
            foreach (array_keys(array_filter($hasil['revenue'], fn ($x) => $x < 0)) as $q) {
                unset($hasil['revenue'][$q], $hasil['gross_profit'][$q]);
            }

            return $isi->map(fn ($r, $q) => (object) (['year' => $tahun, 'quarter' => "Q$q", 'data_source' => $r->data_source ?? null, 'satuan_pasti' => $dolar || $r->satuan_pasti]
                + array_map(fn ($x) => isset($x[$q]) ? round($x[$q] / 1e9, 2) : null, $hasil)))->values();
        })->sortByDesc(fn ($r) => $r->year * 10 + $r->quarter[1])->values()->all();
    }

    /** Satu baris per periode, yang isinya paling lengkap */
    private function baris(string $kode, string $jenis): Collection
    {
        $lengkap = fn (object $r) => count(array_filter(self::AKUN, fn ($k) => isset($r->$k))) + (empty($r->source_document_id) ? 0 : 1);

        return DB::table('emiten_financials')->where('kode', $kode)->where('period_type', $jenis)->orderBy('year')->orderBy('id')->get()->map(function ($r) use ($jenis) {
            $r->year = (int) $r->year;
            $r->ke = $jenis === 'Annual' ? 4 : DataAvenir::kuartal($r->quarter ?: $r->period);
            $r->quarter = $jenis === 'Annual' ? $r->quarter : "Q{$r->ke}";
            // Label miliar disamakan dulu jadi rupiah penuh, supaya baris yang tidak punya aset tidak ikut satuan laporan sebelahnya
            if (strtolower((string) $r->unit) === 'billion' || $r->data_source === 'yfinance_tv') {
                $kali = ! MataUangLaporan::dolar($r) && abs((float) ($r->total_assets ?: $r->revenue)) < self::MILIAR_MUSTAHIL ? 1e9 : 1;
                foreach ($kali === 1 ? [] : FinancialScalingService::posUang() as $pos) {
                    $r->$pos = isset($r->$pos) ? (float) $r->$pos * $kali : null;
                }
                $r->unit = 'full';
                $r->berlabel = $kali !== 1;
            }

            return $r;
        })->filter(fn ($r) => $r->ke)->groupBy(fn ($r) => $r->year * 10 + $r->ke)->map(fn ($x) => $x->sortByDesc($lengkap)->first())->values();
    }

    /** @return array{0: Collection, 1: Collection} */
    private function rupiahPenuh(string $kode, Collection $kuartalan, Collection $tahunan, array $aset): array
    {
        $emiten = DB::table('master_stocks')->where('code', $kode)->first();
        $harga = DB::table('stock_prices')->where('kode', $kode)->where('close', '>', 0)->orderByDesc('date')->first(['close']);
        $saham = (float) (DB::table('stock_prices')->where('kode', $kode)->where('listed_shares', '>', 0)->orderByDesc('date')->value('listed_shares') ?: ($emiten->listed_shares ?? 0)) ?: null;
        $kapitalisasi = $harga && $saham ? $harga->close * $saham / 1e9 : null;
        $acuan = max($kapitalisasi ?? 0, (float) ($emiten->book_value ?? 0) * ($saham ?? 0) / 1e9) ?: null;
        $semua = $kuartalan->concat($tahunan)->values()->all();
        if (! array_filter($semua, fn ($r) => (float) ($r->total_assets ?? 0) || (float) ($r->total_equity ?? 0) || (float) ($r->total_liabilities ?? 0))) {
            return [$kuartalan->map(fn ($r) => self::tanpaNeraca($r, $saham)), $tahunan->map(fn ($r) => self::tanpaNeraca($r, $saham))];
        }
        $lurus = SatuanLaporan::luruskan($semua, $aset, FinancialScalingService::skalaLaporan($semua, $acuan, $kapitalisasi, $saham), $kapitalisasi, $saham);
        ksort($lurus);

        return [collect(array_slice($lurus, 0, $kuartalan->count())), collect(array_slice($lurus, $kuartalan->count()))];
    }

    /** Tanpa neraca sama sekali, buktinya tinggal laba dibagi laba per saham. Kalau itu pun tidak ada, label rupiah penuhnya diikuti dan ditandai belum pasti. */
    private static function tanpaNeraca(object $r, ?float $saham): object
    {
        if ($r->berlabel ?? false) {
            $r->satuan_pasti = true;

            return $r;
        }
        [$laba, $eps] = [abs((float) ($r->net_profit_parent ?? $r->net_profit ?? 0)), abs((float) ($r->eps ?? 0))];
        $d = $laba && $eps && $saham ? log10($eps * $saham / $laba) : null;
        $p = (int) round(($d ?? 0) / 3) * 3;
        $r->satuan_pasti = $d !== null && $p >= 0 && $p <= 6 && abs($d - $p) <= 0.5;
        foreach ($r->satuan_pasti && $p ? FinancialScalingService::posUang() : [] as $pos) {
            $r->$pos = isset($r->$pos) ? (float) $r->$pos * 10 ** $p : null;
        }

        return $r;
    }

    /** Dalam satuan penuh, mata uang laporannya */
    private static function nilai(object $r, string $akun): ?float
    {
        $x = $r->$akun ?? null;
        if ($x === null && $akun === 'operating_profit' && isset($r->gross_profit) && (isset($r->selling_expenses) || isset($r->general_admin_expenses))) {
            $x = $r->gross_profit - abs((float) ($r->selling_expenses ?? 0)) - abs((float) ($r->general_admin_expenses ?? 0));
        }

        return $x === null ? null : (float) $x;
    }

    /** Barisnya berisi satu kuartal, bukan jumlah sejak awal tahun */
    private static function sendiri(object $r): bool
    {
        return ($r->data_source ?? null) === 'yfinance_tv';
    }

    /** @return array<int, float> kuartal yang memang bisa dihitung, dalam rupiah penuh */
    private function kuartal(array $v, array $sendiri, ?float $tahun, int $ke, bool $dolar): array
    {
        $kurs = fn (int $q) => $dolar ? CurrencyExchangeService::rataSejakAwalTahun($ke, $q) : 1;
        $tahun = $tahun === null ? null : $tahun * $kurs(4);
        $s = [];
        $kum = [0 => 0.0]; // jumlah sejak awal tahun, null kalau tidak diketahui
        for ($q = 1; $q <= 4; $q++) {
            $x = $v[$q] ?? null;
            $lalu = $kum[$q - 1];
            if ($x === null) {
                $x = $q === 4 ? $tahun : null;
                [$s[$q], $kum[$q]] = [$x === null || $lalu === null ? null : $x - $lalu, $x];
            } elseif ($sendiri[$q]) {
                $x *= $dolar ? CurrencyExchangeService::getQuarterRates($ke, "Q$q")['avg'] : 1;
                [$s[$q], $kum[$q]] = [$x, $lalu === null ? null : $lalu + $x];
            } else {
                $x *= $kurs($q);
                [$s[$q], $kum[$q]] = [$lalu === null ? null : $x - $lalu, $x];
            }
        }
        // Satu kuartal yang kosong adalah sisa setahun dari tiga kuartal lainnya
        $kosong = array_keys(array_filter($s, fn ($x) => $x === null));
        $setahun = $tahun ?? $kum[4];
        if (count($kosong) === 1 && $setahun !== null) {
            $s[$kosong[0]] = $setahun - array_sum($s);
        }

        return array_filter($s, fn ($x) => $x !== null);
    }
}
