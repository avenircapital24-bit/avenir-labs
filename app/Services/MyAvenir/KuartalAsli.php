<?php

namespace App\Services\MyAvenir;

use App\Services\CurrencyExchangeService;
use App\Services\FinancialScalingService;
use App\Services\LaporanKeuangan\AngkaLaporan;
use App\Services\LaporanKeuangan\LaporanTertukar;
use App\Services\LaporanKeuangan\MataUangLaporan;
use App\Services\LaporanKeuangan\SatuanLaporan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laba rugi tiap kuartal dalam miliar rupiah, dihitung langsung dari baris emiten_financials. Yang tidak bisa dihitung dikosongkan, bukan ditaksir.
 *
 * Label satuan di tabel itu tidak bisa dipercaya: tertulis 'full' padahal isinya rupiah penuh, ribuan, atau jutaan, dan bisa berganti di tengah riwayat.
 * Jadi satuan tiap baris diputuskan SatuanLaporan dari asetnya, xlsx-nya, dan laba per sahamnya, sama dengan menu Fundamental di Terminal,
 * bukan dari besar angkanya. Laporan yang satuannya tidak punya bukti dikosongkan, tidak ditampilkan sebagai tebakan. Laporan dolar dikonversi dengan kurs CMS, rata-rata sejak awal tahun, sama dengan menu Finansial.
 */
class KuartalAsli
{
    private const AKUN = ['revenue', 'gross_profit', 'operating_profit', 'net_profit'];

    /** Angka berlabel miliar yang sebesar ini berarti Rp10.000 T, jadi labelnya yang salah */
    private const MILIAR_MUSTAHIL = 1e7;

    /** Beda paling besar, dalam pangkat sepuluh, supaya laporan tanpa bukti sendiri masih jelas satuannya sama dengan laporan lain yang berbukti: total aset, lalu pendapatan */
    private const SEBANDING = ['total_assets' => 1.0, 'revenue' => 1.4];

    /** @return list<object> dari yang terbaru: year, quarter, data_source, satuan_pasti, dan keempat akunnya */
    public function untuk(string $kode): array
    {
        $kuartalan = LaporanTertukar::buang($kode, $this->baris($kode, 'Quarterly'));
        if ($kuartalan->isEmpty()) {
            return [];
        }
        $tahunan = $this->baris($kode, 'Annual');
        $dalamDolar = MataUangLaporan::dalamDolar($kode, $kuartalan, $tahunan);
        $angka = AngkaLaporan::untuk($kode);
        // Tahun buku yang tidak berakhir Desember: baris tahunannya memakai tahun awal, kuartalannya tahun akhir (AMOR)
        if ($geser = MataUangLaporan::geser($kode)) {
            ($dalamDolar[1] ?? $tahunan)->each(fn ($r) => $r->year += $geser);
        }
        [$saham, $harga, $buku] = $this->saham($kode);
        [$kuartalan, $tahunan] = $dalamDolar ? $this->dolarPenuh(...$dalamDolar, saham: $saham, harga: $harga) : $this->rupiahPenuh($kuartalan, $tahunan, $angka, $saham, $harga, $buku);
        $dolar = $dalamDolar !== null;
        $baris = $angka->lengkapi($kuartalan->map(self::kosongkanRagu(...))->values())->groupBy('year')->map(fn ($x) => $x->keyBy('ke'));
        $setahun = $angka->lengkapi($tahunan->map(self::kosongkanRagu(...))->values(), true)->keyBy('year');

        return $baris->flatMap(function ($isi, $tahun) use ($setahun, $angka, $dolar) {
            // Kuartal yang barisnya tidak ada tapi angkanya ada di xlsx ikut menghitung selisih, tanpa tampil sebagai kuartal sendiri
            $hitung = $isi->all();
            for ($q = 1; $q < $isi->keys()->max(); $q++) {
                if (! isset($hitung[$q]) && $x = $angka->baris($tahun, $q, $dolar)) {
                    $hitung[$q] = $x;
                }
            }
            // Selisih laporan yang disajikan ulang dengan yang belum bukan angka satu kuartal
            $ulang = fn (int $q) => ! empty($hitung[$q]->dari_pembanding);
            $beda = array_filter([2, 3, 4], fn ($q) => ($ulang($q) || $ulang($q - 1)) && ! AngkaLaporan::dasarSama($angka->dasar($tahun, $q, $ulang($q)), $angka->dasar($tahun, $q - 1, $ulang($q - 1))));
            $hasil = [];
            foreach (self::AKUN as $akun) {
                $hasil[$akun] = $this->kuartal(array_map(fn ($r) => self::nilai($r, $akun), $hitung), array_map(self::sendiri(...), $hitung), isset($setahun[$tahun]) ? self::nilai($setahun[$tahun], $akun) : null, $tahun, $dolar, $beda);
            }
            // Pendapatan kumulatif yang turun berarti disajikan ulang atau salah satunya keliru, jadi kuartal itu tidak diketahui
            foreach (array_keys(array_filter($hasil['revenue'], fn ($x) => $x < 0)) as $q) {
                unset($hasil['revenue'][$q], $hasil['gross_profit'][$q]);
            }

            return $isi->map(fn ($r, $q) => (object) (['year' => $tahun, 'quarter' => "Q$q", 'data_source' => $r->data_source ?? null, 'satuan_pasti' => $r->satuan_pasti]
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

    /** @return array{0: ?float, 1: ?float, 2: float} jumlah saham, harga terakhir, dan nilai buku per saham */
    private function saham(string $kode): array
    {
        $emiten = DB::table('master_stocks')->where('code', $kode)->first();
        $harga = DB::table('stock_prices')->where('kode', $kode)->where('close', '>', 0)->orderByDesc('date')->value('close');
        $saham = DB::table('stock_prices')->where('kode', $kode)->where('listed_shares', '>', 0)->orderByDesc('date')->value('listed_shares') ?: ($emiten->listed_shares ?? 0);

        return [(float) $saham ?: null, (float) $harga ?: null, (float) ($emiten->book_value ?? 0)];
    }

    /** @return array{0: Collection, 1: Collection} */
    private function rupiahPenuh(Collection $kuartalan, Collection $tahunan, AngkaLaporan $angka, ?float $saham, ?float $harga, float $buku): array
    {
        $kapitalisasi = $harga && $saham ? $harga * $saham / 1e9 : null;
        $acuan = max($kapitalisasi ?? 0, $buku * ($saham ?? 0) / 1e9) ?: null;
        $semua = $kuartalan->concat($tahunan)->values()->all();
        if (! array_filter($semua, fn ($r) => (float) ($r->total_assets ?? 0) || (float) ($r->total_equity ?? 0) || (float) ($r->total_liabilities ?? 0))) {
            return [$kuartalan->map(fn ($r) => self::tanpaNeraca($r, $saham)), $tahunan->map(fn ($r) => self::tanpaNeraca($r, $saham))];
        }
        $aset = $angka->aset();
        $lurus = SatuanLaporan::luruskan($semua, $aset, FinancialScalingService::skalaLaporan($semua, $acuan, $kapitalisasi, $saham), $kapitalisasi, $saham, $angka->laba());
        ksort($lurus);
        $bukti = [];
        foreach ($lurus as $i => $r) {
            $a = $aset[$r->year * 4 + $r->ke] ?? 0;
            $label = ($r->berlabel ?? false) && self::beda($r->total_assets ?? $r->revenue ?? null, $semua[$i]->total_assets ?? $semua[$i]->revenue ?? null) === 0.0;
            $xlsx = ($d = self::beda($r->total_assets ?? null, $a)) !== null && abs($d) <= 0.35;
            $bukti[$i] = $label || $xlsx ? true : self::cocok($r, $saham, $kapitalisasi ? $kapitalisasi * 1e9 : null);
        }

        return self::pisah(self::tandai($lurus, $bukti), $kuartalan->count());
    }

    /**
     * Pelapor dolar. Yang angkanya sama dengan xlsx sudah pasti. Sisanya diuji dengan laba per saham dan nilai buku, karena sebagian tersimpan dalam ribuan dolar
     * dan tanpa diuji tampil seribu kali kekecilan. Dikalikan seribu cuma kalau laba per saham dan nilai bukunya sama-sama bilang begitu.
     *
     * @return array{0: Collection, 1: Collection}
     */
    private function dolarPenuh(Collection $kuartalan, Collection $tahunan, ?float $saham, ?float $harga): array
    {
        $bukti = $ribuan = [];
        $semua = $kuartalan->concat($tahunan)->values()->all();
        foreach ($semua as $i => $r) {
            $nilaiPasar = $saham && $harga ? $harga * $saham / CurrencyExchangeService::getQuarterRates($r->year, "Q{$r->ke}")['closing'] : null;
            $bukti[$i] = ($r->satuan_pasti ?? false) ?: self::cocok($r, $saham, $nilaiPasar);
            if ($bukti[$i] === false && self::cocok($kali = self::kali($r, 1e3), $saham, $nilaiPasar) && self::cocokLaba($kali, $saham) === 0 && self::cocokBuku($kali, $nilaiPasar)) {
                $ribuan[$i] = $kali;
            }
        }
        // Satuan sesama laporannya sudah disamakan MataUangLaporan, jadi satu yang terbukti ribuan berlaku untuk semuanya, asal tidak ada yang membantah
        if ($ribuan && ! array_filter($bukti)) {
            $semua = array_map(fn ($r) => self::kali($r, 1e3), $semua);
            $bukti = array_map(fn ($i) => isset($ribuan[$i]) ? true : null, array_keys($semua));
        }

        return self::pisah(self::tandai(array_map(fn ($r) => clone $r, $semua), $bukti), $kuartalan->count());
    }

    private static function pisah(array $semua, int $kuartalan): array
    {
        return [collect(array_slice($semua, 0, $kuartalan)), collect(array_slice($semua, $kuartalan))];
    }

    /**
     * Laporan tanpa bukti sendiri ikut pasti kalau besarnya sebanding dengan laporan terdekat yang berbukti. Yang buktinya membantah tidak pernah pasti.
     *
     * @param  array<int, ?bool>  $bukti  null berarti tidak ada bukti, false berarti buktinya membantah
     */
    private static function tandai(array $semua, array $bukti): array
    {
        $pasti = array_intersect_key($semua, array_filter($bukti));
        foreach ($semua as $i => $r) {
            $ikut = false;
            foreach ($bukti[$i] === null ? self::SEBANDING : [] as $pos => $batas) {
                $beda = array_filter(array_map(fn ($x) => self::beda($r->$pos ?? null, $x->$pos ?? null), $pasti), fn ($x) => $x !== null);
                if ($beda) {
                    uksort($beda, fn ($a, $b) => abs($semua[$a]->year * 4 + $semua[$a]->ke - $r->year * 4 - $r->ke) <=> abs($semua[$b]->year * 4 + $semua[$b]->ke - $r->year * 4 - $r->ke));
                    $ikut = abs(reset($beda)) <= $batas;
                    break;
                }
            }
            $r->satuan_pasti = $bukti[$i] || $ikut;
        }

        return $semua;
    }

    /** true: laba per saham atau nilai bukunya cocok. false: laba per sahamnya bilang angkanya kekecilan ribuan kali. null: tidak ada buktinya. */
    private static function cocok(object $r, ?float $saham, ?float $nilaiPasar): ?bool
    {
        $laba = self::cocokLaba($r, $saham);

        return match (true) {
            $laba === 0 => true,
            $laba !== null && $laba < 0 => false,
            default => self::cocokBuku($r, $nilaiPasar) ? true : null,
        };
    }

    /** Laba terhadap laba per saham kali jumlah saham, dalam kelipatan seribu. 0 berarti satuannya sama, null berarti tidak bisa dibandingkan. */
    private static function cocokLaba(object $r, ?float $saham): ?int
    {
        $d = self::beda(($r->net_profit_parent ?? null) ?: ($r->net_profit ?? null), (float) ($r->eps ?? 0) * (float) $saham);

        return $d === null || abs($d - 3 * round($d / 3)) > 0.5 ? null : (int) round($d / 3);
    }

    /** Harga dibagi nilai buku antara 0,1 dan 20 kali. Salah satuan berarti meleset seribu kali, jadi keluar dari rentang ini. */
    private static function cocokBuku(object $r, ?float $nilaiPasar): bool
    {
        $pbv = $nilaiPasar && (float) ($r->total_equity ?? 0) > 0 ? $nilaiPasar / $r->total_equity : 0;

        return $pbv >= 0.1 && $pbv <= 20;
    }

    /** Selisih besarnya dalam pangkat sepuluh, null kalau salah satunya kosong atau nol */
    private static function beda(mixed $a, mixed $b): ?float
    {
        return (float) $a && (float) $b ? log10(abs((float) $a / (float) $b)) : null;
    }

    private static function kali(object $r, float $kali): object
    {
        $r = clone $r;
        foreach (FinancialScalingService::posUang() as $pos) {
            $r->$pos = isset($r->$pos) ? (float) $r->$pos * $kali : null;
        }

        return $r;
    }

    /** Laporan yang satuannya belum pasti tidak ikut dihitung. Dikosongkan sebelum dilengkapi, jadi yang ada di xlsx tetap terisi dari sana. */
    private static function kosongkanRagu(object $r): object
    {
        $r = clone $r;
        foreach ($r->satuan_pasti ? [] : [...self::AKUN, 'net_profit_parent', 'selling_expenses', 'general_admin_expenses', 'eps'] as $pos) {
            $r->$pos = null;
        }

        return $r;
    }

    /** Tanpa neraca sama sekali, buktinya tinggal laba dibagi laba per saham. Kalau itu pun tidak ada, satuannya tidak bisa dipastikan. */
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

        return $r->satuan_pasti && $p ? self::kali($r, 10 ** $p) : $r;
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

    /**
     * @param  list<int>  $beda  kuartal yang dasar laporannya tidak sama dengan kuartal sebelumnya
     * @return array<int, float> kuartal yang memang bisa dihitung, dalam rupiah penuh
     */
    private function kuartal(array $v, array $sendiri, ?float $tahun, int $ke, bool $dolar, array $beda): array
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
        foreach ($beda as $q) {
            $s[$q] = ($sendiri[$q] ?? false) ? $s[$q] : null;
        }
        // Satu kuartal yang kosong adalah sisa setahun dari tiga kuartal lainnya
        $kosong = array_keys(array_filter($s, fn ($x) => $x === null));
        $setahun = $tahun ?? $kum[4];
        if (count($kosong) === 1 && $setahun !== null && ! $beda) {
            $s[$kosong[0]] = $setahun - array_sum($s);
        }

        return array_filter($s, fn ($x) => $x !== null);
    }
}
