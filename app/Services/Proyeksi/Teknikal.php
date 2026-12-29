<?php

namespace App\Services\Proyeksi;

use Illuminate\Support\Facades\DB;

/** Semua angka proyeksi dihitung di sini dari harga harian sampai tanggalnya. Model AI tidak pernah menulis harga. */
class Teknikal
{
    private const RIWAYAT = 270;

    /** Lebar kisaran: 80% kemungkinan kalau gerak hariannya seperti 60 sesi terakhir */
    private const Z = 1.2816;

    /** Setengah lebar skenario dasar */
    private const Z_DASAR = 0.43;

    /** Satu tingkat condong menggeser titik tengah sebesar ini kali volatilitas horizonnya */
    private const GESER = 0.25;

    /** Hari yang rentangnya hilang, per tanggal. Dibaca sekali untuk semua emiten. */
    private array $rusak = [];

    /** @return array{ok: false, sebab: string}|array{ok: true, ...} */
    public function untuk(string $kode, string $tanggal): array
    {
        $rows = DB::table('stock_prices')->where('kode', $kode)->where('date', '<=', $tanggal)->where('close', '>', 0)->where('volume', '>', 0)
            ->orderByDesc('date')->limit(self::RIWAYAT)->get(['date', 'open', 'high', 'low', 'close', 'volume', 'value', 'foreign_net', 'last_price', 'listed_shares', 'source'])->reverse()->values();
        if ($rows->isEmpty() || substr((string) $rows->last()->date, 0, 10) !== $tanggal) {
            return ['ok' => false, 'sebab' => 'Tidak ada transaksi di sesi terakhir'];
        }
        $papan = self::papan($kode);
        if ($papan !== null && preg_match('/pemantauan|akselerasi/i', $papan)) {
            return ['ok' => false, 'sebab' => "Tercatat di Papan $papan, yang punya batas harga sendiri. Kalau sudah pindah, perbarui papannya di Profil Emiten"];
        }

        $rusak = array_flip($this->rusak[$tanggal] ??= Sesi::tanpaRentang(date('Y-m-d', strtotime($tanggal.' -400 days')), $tanggal));

        return $this->hitung($rows->map(function ($r) use ($rusak) {
            $c = (float) $r->close;

            // foreign_net dicatat dalam lembar saham, jadi dikali harga penutupannya
            return AksiKorporasi::baris($r) + ['h' => max($c, (float) $r->high ?: $c), 'l' => min($c, (float) $r->low ?: $c), 'v' => (float) $r->volume, 'n' => (float) ($r->value ?: $c * $r->volume), 'f' => $r->foreign_net === null ? null : $r->foreign_net * $c,
                'rusak' => isset($rusak[substr((string) $r->date, 0, 10)]),
                'polos' => (float) $r->high <= max((float) $r->open, $c) && ((float) $r->low <= 0 || (float) $r->low >= min((float) $r->open ?: $c, $c))];
        })->all(), $papan);
    }

    /**
     * Papan pencatatan yang tersimpan: isian Profil Emiten, atau daftar emiten bawaan situs. null kalau tidak ada.
     * Keduanya tidak bertanggal dan tidak ikut berubah sendiri waktu BEI memindahkan emitennya.
     */
    public static function papan(string $kode): ?string
    {
        $t = DB::table('tickers')->where('symbol', $kode)->first(['papan_pencatatan', 'company_profile']);
        $p = trim((string) ($t->papan_pencatatan ?? '')) ?: (json_decode((string) ($t->company_profile ?? ''), true)['papan_pencatatan'] ?? null);

        return is_string($p) && preg_match('/utama|pengembangan|ekonomi baru|pemantauan|akselerasi/i', $p) ? trim(preg_replace('/^papan\s+/i', '', trim($p))) : null;
    }

    public function hitung(array $b, ?string $papan = null): array
    {
        // Harga sebelum split disetarakan. Yang tidak bisa dijelaskan dibuang, jadi hitungannya mulai sesudahnya.
        $setara = [];
        foreach (AksiKorporasi::pembagi($b) as $i => $f) {
            if ($f === null) {
                $putus = true;
            } else {
                $setara[] = ['c' => $b[$i]['c'] / $f, 'h' => $b[$i]['h'] / $f, 'l' => $b[$i]['l'] / $f, 'v' => $b[$i]['v'] * $f] + $b[$i];
            }
        }
        $b = $setara;
        $n = count($b);
        if ($n < config('proyeksi.min_sesi')) {
            return ['ok' => false, 'sebab' => isset($putus) ? 'Ada lompatan harga yang perlu dicek, mungkin aksi korporasi' : 'Riwayat harganya belum cukup'];
        }
        $c = array_column($b, 'c');
        $harga = end($c);
        $rata = fn (array $a) => array_sum($a) / count($a);
        $nilai = $rata(array_column(array_slice($b, -20), 'n'));
        if ($nilai < config('proyeksi.min_nilai_harian')) {
            return ['ok' => false, 'sebab' => 'Transaksinya terlalu sepi'];
        }
        // 20 sesi menentukan ATR, 120 sesi menentukan level
        $maks = config('proyeksi.maks_tanpa_rentang');
        foreach ([20, 120] as $k) {
            $akhir = array_slice($b, -$k);
            $polos = array_filter($akhir, fn ($x) => $x['polos'] ?? false);
            $rusak = count(array_filter($polos, fn ($x) => $x['rusak']));
            if ($rusak > $maks['rusak'] * count($akhir)) {
                return ['ok' => false, 'sebab' => "Data harga tertinggi dan terendah belum ada di $rusak dari ".count($akhir).' sesi terakhir, jadi kisarannya akan terlalu sempit'];
            }
            // Bukan salah unggahannya: sahamnya sendiri yang hampir selalu ditutup di harga tertinggi atau terendahnya
            if (count($polos) > $maks['emiten'] * count($akhir)) {
                return ['ok' => false, 'sebab' => 'Harganya hampir tidak bergerak dalam sehari di '.count($polos).' dari '.count($akhir).' sesi terakhir, jadi kisarannya tidak bisa dihitung dengan wajar'];
            }
        }

        $ret = [];
        for ($i = max(1, $n - 60); $i < $n; $i++) {
            $ret[] = log($c[$i] / $c[$i - 1]);
        }
        $m = $rata($ret);
        $sigma = sqrt(array_sum(array_map(fn ($r) => ($r - $m) ** 2, $ret)) / (count($ret) - 1));
        $atr = $this->atr($b);
        $sigma = max($sigma, 0.5 * $atr / $harga);
        if ($sigma <= 0) {
            return ['ok' => false, 'sebab' => 'Harganya tidak bergerak'];
        }

        $ma = fn (int $k) => $n >= $k ? $rata(array_slice($c, -$k)) : null;
        $lalu = fn (int $k) => $n > $k ? ($harga / $c[$n - 1 - $k] - 1) * 100 : null;
        $setahun = array_slice($b, -250);
        [$atas, $bawah] = [max(array_column($setahun, 'h')), min(array_column($setahun, 'l'))];
        $v = array_column($b, 'v');
        $asing = array_filter(array_column(array_slice($b, -20), 'f'), fn ($x) => $x !== null);
        $ukuran = [
            'harga' => ['Harga', $harga, 'harga'], 'ma20' => ['Rata-rata 20 sesi', $ma(20), 'harga'], 'ma50' => ['Rata-rata 50 sesi', $ma(50), 'harga'], 'ma200' => ['Rata-rata 200 sesi', $ma(200), 'harga'],
            'ret5' => ['Perubahan 5 sesi', $lalu(5), 'persen'], 'ret20' => ['Perubahan 20 sesi', $lalu(20), 'persen'],
            'rsi14' => ['RSI 14', $this->rsi($c), 'angka'], 'macd' => ['MACD dikurangi sinyalnya', $this->macd($c) / $harga * 100, 'persen'],
            'volatilitas' => ['Gerak harian biasa', $sigma * 100, 'lebar'], 'atr14' => ['ATR 14', $atr / $harga * 100, 'lebar'],
            'volume' => ['Volume 5 sesi dibanding 20 sesi', $rata(array_slice($v, -5)) / max(1, $rata(array_slice($v, -20))), 'kali'],
            'posisi' => ['Posisi di rentang setahun', $atas > $bawah ? ($harga - $bawah) / ($atas - $bawah) * 100 : null, 'porsi'],
            'asing20' => ['Beli bersih asing 20 sesi', count($asing) >= 15 ? array_sum($asing) : null, 'uang'],
        ];
        $ukuran = array_map(fn ($u) => ['l' => $u[0], 'v' => $u[2] === 'harga' ? AturanBursa::bulat($u[1]) : round($u[1], $u[2] === 'uang' ? 0 : 2), 'j' => $u[2]], array_filter($ukuran, fn ($u) => $u[1] !== null));

        return ['ok' => true, 'tanggal' => end($b)['t'], 'harga' => (int) round($harga), 'sigma' => round($sigma, 6), 'atr' => round($atr, 2), 'nilai' => round($nilai), 'sesi' => $n, 'papan' => $papan, 'ukuran' => $ukuran, 'level' => $this->level($b, $harga, $atr, $ma(20), $ma(50))];
    }

    /** Kisaran dan tiga skenario satu horizon. Condong -2 sampai 2 dari model, selebihnya hitungan. */
    public static function kisaran(int $harga, float $sigma, int $sesi, int $condong, bool $ketat = false): array
    {
        $s = $sigma * sqrt($sesi);
        $tengah = $condong * self::GESER * $s;
        [$min, $max] = AturanBursa::batas($harga, $sesi, $ketat);
        $p = fn (float $x) => max($min, min($max, AturanBursa::bulat($harga * exp($tengah + $x * $s))));

        return ['sesi' => $sesi, 'condong' => $condong, 'bawah' => $p(-self::Z), 'dasar_bawah' => $p(-self::Z_DASAR), 'tengah' => $p(0), 'dasar_atas' => $p(self::Z_DASAR), 'atas' => $p(self::Z)];
    }

    /** Gerak yang masih dianggap datar waktu menilai arahnya */
    public static function datar(float $sigma, int $sesi): float
    {
        return self::Z_DASAR * $sigma * sqrt($sesi);
    }

    private function atr(array $b, int $k = 14): float
    {
        $a = null;
        $tr = [];
        for ($i = 1; $i < count($b); $i++) {
            // Hari yang rentangnya hilang tidak ikut, supaya tidak menyempitkan rata-ratanya
            if ($b[$i]['rusak'] ?? false) {
                continue;
            }
            $x = max($b[$i]['h'] - $b[$i]['l'], abs($b[$i]['h'] - $b[$i - 1]['c']), abs($b[$i]['l'] - $b[$i - 1]['c']));
            if ($a === null) {
                $tr[] = $x;
                $a = count($tr) === $k ? array_sum($tr) / $k : null;
            } else {
                $a = ($a * ($k - 1) + $x) / $k;
            }
        }

        return (float) $a;
    }

    private function rsi(array $c, int $k = 14): float
    {
        $naik = $turun = 0.0;
        for ($i = 1; $i < count($c); $i++) {
            $d = $c[$i] - $c[$i - 1];
            [$u, $t] = [max($d, 0), max(-$d, 0)];
            if ($i <= $k) {
                $naik += $u / $k;
                $turun += $t / $k;
            } else {
                $naik = ($naik * ($k - 1) + $u) / $k;
                $turun = ($turun * ($k - 1) + $t) / $k;
            }
        }

        return $turun > 0 ? 100 - 100 / (1 + $naik / $turun) : ($naik > 0 ? 100 : 50);
    }

    private function macd(array $c): float
    {
        $ema = function (array $a, int $k) {
            $o = [$a[0]];
            for ($i = 1; $i < count($a); $i++) {
                $o[] = $o[$i - 1] + 2 / ($k + 1) * ($a[$i] - $o[$i - 1]);
            }

            return $o;
        };
        $m = array_map(fn ($x, $y) => $x - $y, $ema($c, 12), $ema($c, 26));

        return end($m) - (($s = $ema($m, 9)) ? end($s) : 0);
    }

    /** Dua support dan dua resistance terdekat dari titik balik 120 sesi dan rata-rata harga. Yang berdekatan digabung. */
    private function level(array $b, float $harga, float $atr, ?float $ma20, ?float $ma50): array
    {
        $n = count($b);
        $calon = array_filter([['Rata-rata 20 sesi', $ma20], ['Rata-rata 50 sesi', $ma50]], fn ($x) => $x[1] !== null);
        // Hari yang rentangnya hilang tidak jadi puncak atau lembah. Harga penutupannya tetap pembanding bagi hari di sekitarnya.
        $b = array_map(fn ($x) => ($x['rusak'] ?? false) ? ['h' => $x['c'], 'l' => $x['c']] + $x : $x, $b);
        for ($i = max(3, $n - 120); $i < $n - 3; $i++) {
            if ($b[$i]['rusak'] ?? false) {
                continue;
            }
            $jendela = array_slice($b, $i - 3, 7);
            if ($b[$i]['h'] >= max(array_column($jendela, 'h'))) {
                $calon[] = ['Puncak', $b[$i]['h']];
            }
            if ($b[$i]['l'] <= min(array_column($jendela, 'l'))) {
                $calon[] = ['Lembah', $b[$i]['l']];
            }
        }
        $o = [];
        foreach (['S' => -1, 'R' => 1] as $k => $arah) {
            $sisi = array_values(array_filter($calon, fn ($x) => ($x[1] - $harga) * $arah >= 0.5 * $atr));
            usort($sisi, fn ($x, $y) => ($x[1] - $y[1]) * $arah <=> 0);
            $ambil = [];
            foreach ($sisi as $x) {
                if (count($ambil) < 2 && (! $ambil || abs($x[1] - end($ambil)[1]) >= 0.75 * $atr)) {
                    $ambil[] = $x;
                }
            }
            // Harga di puncak atau dasar baru tidak punya titik balik di sisi itu: dipakai jarak gerak hariannya
            for ($i = count($ambil); $i < 2; $i++) {
                $ambil[] = ['Jarak '.($i ? 4 : 2).' kali ATR', max(1, $harga + $arah * $atr * ($i ? 4 : 2))];
            }
            usort($ambil, fn ($x, $y) => ($x[1] - $y[1]) * $arah <=> 0);
            foreach ($ambil as $i => $x) {
                $o[$k.($i + 1)] = ['l' => $x[0], 'v' => AturanBursa::bulat($x[1])];
            }
        }

        return $o;
    }
}
