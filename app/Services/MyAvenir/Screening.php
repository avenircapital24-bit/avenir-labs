<?php

namespace App\Services\MyAvenir;

/**
 * Menyaring dan mengurutkan seluruh pasar. Kriterianya dibaca dari kalimat pendek seperti "per < 15; roe > 15; harga > ma20", dihitung di server, dan selalu
 * ditulis lagi di hasilnya. Yang keluar "lolos kriteria", bukan rekomendasi. Saham suspensi dan yang nyaris tidak ditransaksikan tidak pernah ikut.
 */
class Screening
{
    public const MAKS = 15;

    /** Rata-rata transaksi 20 sesi di bawah ini dianggap nyaris tidak ditransaksikan. Sama dengan batas indikator di panel Teknikal. */
    private const SEPI = 1e9;

    /** kolom => [tulisan, jenis, kata lain] */
    private const KOLOM = [
        'ubah' => ['perubahan harga', 'persen', 'perubahan|change|return|kenaikan|penurunan|naik|turun|gain|perubahan harga'], 'harga' => ['harga', 'harga', 'price|close|penutupan'],
        'nilai' => ['nilai transaksi', 'uang', 'value|turnover|nilai transaksi|transaksi|likuiditas'], 'volume' => ['volume dibanding rata-rata 20 sesi', 'kali', 'volume_x|vol|rasio volume|volume ratio|lonjakan volume'],
        'asing' => ['net asing', 'uang', 'net asing|foreign|net foreign|asing bersih|foreign_net'], 'broker' => ['net 3 broker terbesar', 'uang', 'net broker|bandar|bandarmologi|akumulasi|big money|smart money'],
        'rsi' => ['RSI', 'angka', 'rsi14|rsi 14'], 'macd' => ['MACD dikurangi sinyalnya', 'persen', 'macd histogram'],
        'per' => ['PER', 'kali', 'p\/e|pe|pe ratio|per ratio'], 'pbv' => ['PBV', 'kali', 'p\/b|pb|p\/bv'], 'roe' => ['ROE', 'persen', 'return on equity'],
        'laba_yoy' => ['pertumbuhan laba', 'persen', 'laba|pertumbuhan laba|laba yoy|profit growth|laba bersih yoy|growth'], 'pendapatan_yoy' => ['pertumbuhan pendapatan', 'persen', 'pendapatan|pertumbuhan pendapatan|pendapatan yoy|revenue growth|sales growth|penjualan'],
        'kapitalisasi' => ['kapitalisasi pasar', 'uang', 'market cap|mcap|kapitalisasi pasar|market_cap'],
    ];

    /** gaya => [saringan berurutan dari yang paling ketat, kolom urutan, turun?]. Kalau yang ketat hampir kosong, dipakai yang berikutnya. */
    private const GAYA = [
        'menarik' => [['ubah > 0; volume > 1,5; asing > 0; harga > ma20; nilai > 5 B', 'ubah > 0; volume > 1,2; harga > ma20; nilai > 5 B', 'ubah > 0; nilai > 5 B'], 'nilai', true],
        'naik' => [['ubah > 0'], 'ubah', true], 'turun' => [['ubah < 0'], 'ubah', false], 'teraktif' => [[''], 'nilai', true], 'volume' => [['volume > 2', 'volume > 1'], 'volume', true],
        'asing_beli' => [['asing > 0'], 'asing', true], 'asing_jual' => [['asing < 0'], 'asing', false], 'broker_beli' => [['broker > 0'], 'broker', true], 'broker_jual' => [['broker < 0'], 'broker', false],
        'breakout' => [['breakout; volume > 1,5', 'breakout'], 'volume', true], 'tren_naik' => [['harga > ma20; ma20 > ma50; macd > 0'], 'nilai', true], 'oversold' => [['rsi < 30', 'rsi < 35'], 'rsi', false], 'overbought' => [['rsi > 70'], 'rsi', true],
        'rasio_rendah' => [['per > 0; per < 12; pbv < 1,5; roe > 8', 'per > 0; per < 15; roe > 5'], 'per', false], 'tumbuh' => [['laba_yoy > 20; pendapatan_yoy > 10', 'laba_yoy > 10'], 'laba_yoy', true], 'roe_tinggi' => [['roe > 15', 'roe > 10'], 'roe', true],
        'terbesar' => [[''], 'kapitalisasi', true],
    ];

    public function __construct(private PasarHarian $pasar, private RentangBursa $bursa) {}

    public static function gaya(): array
    {
        return array_keys(self::GAYA);
    }

    /**
     * @param  array{periode?: string, gaya?: string, saringan?: string, urut?: string, sektor?: string, indeks?: string, jumlah?: string}  $x
     * @return array{kosong: ?string, ...} hasil untuk agent, dan baris kartunya
     */
    public function cari(array $x): array
    {
        if (! $r = $this->bursa->baca($x['periode'] ?? '')) {
            return ['kosong' => 'Harga hariannya belum ada di data Avenir.'];
        }
        $catatan = [$r['catatan']];
        $gaya = self::kenali($x['gaya'] ?? '');
        $saringan = trim($x['saringan'] ?? '');
        $urut = trim($x['urut'] ?? '');
        $gaya ??= $saringan === '' && $urut === '' ? 'menarik' : null;
        [$tingkat, $kolom, $turun] = self::GAYA[$gaya] ?? [[''], 'nilai', true];
        if ($urut !== '') {
            [$k, $arah] = self::urutan($urut);
            if ($k) {
                [$kolom, $turun] = [$k, $arah ?? ! in_array($k, ['per', 'pbv'], true)];
            } else {
                $catatan[] = "Urutan \"$urut\" tidak dikenal, jadi diurutkan menurut ".self::KOLOM[$kolom][0].'.';
            }
        }
        [$tambahan, $asing] = self::baca($saringan);
        if ($asing) {
            $catatan[] = 'Kriteria yang tidak bisa dibaca: '.implode(', ', $asing).'.';
        }

        $semua = $this->pasar->tabel($r['dari'], $r['sampai'])['emiten'];
        $dasar = array_filter($semua, fn ($e) => $e['nilai20'] >= self::SEPI);
        $lingkup = [];
        if (($s = trim($x['sektor'] ?? '')) !== '') {
            if ($nama = PasarHarian::sektor($s)) {
                $dasar = array_filter($dasar, fn ($e) => $e['sektor'] === $nama);
                $lingkup[] = "sektor $nama";
            } else {
                $catatan[] = "Sektor \"$s\" tidak dikenal, jadi semua sektor ikut. Yang ada: ".implode(', ', PasarHarian::daftarSektor()).'.';
            }
        }
        if (($i = trim($x['indeks'] ?? '')) !== '') {
            [$dasar, $lingkup[], $catatan[]] = $this->indeks($dasar, $semua, $i);
        }
        if (in_array($gaya, ['menarik', 'tren_naik', 'rasio_rendah', 'tumbuh', 'roe_tinggi'], true)) {
            $dasar = array_filter($dasar, fn ($e) => ! $e['khusus']);
            $lingkup[] = 'di luar papan pemantauan khusus';
        }

        foreach ($tingkat as $n => $t) {
            $syarat = [...self::baca($t)[0], ...$tambahan];
            $hasil = $this->saring($dasar, $syarat, $kolom, $r);
            if (count($hasil) >= 3) {
                break;
            }
        }
        if ($n > 0) {
            $catatan[] = 'Kriteria yang lebih ketat cuma meloloskan kurang dari tiga emiten, jadi dilonggarkan.';
        }
        uasort($hasil, fn ($a, $b) => $turun ? $b[$kolom] <=> $a[$kolom] : $a[$kolom] <=> $b[$kolom]);
        $kriteria = [...array_map(self::kalimat(...), $syarat), ...array_filter($lingkup), 'rata-rata transaksi 20 sesi minimal Rp1 B'];
        $dipakai = array_unique([$kolom, ...array_column($syarat, 0), ...array_filter(array_column($syarat, 2), 'is_string')]);
        if (array_intersect($dipakai, ['broker']) && ($per = $this->broker($r)['per']) && ! str_contains($per, DataAvenir::tanggal($r['sampai']))) {
            $catatan[] = "Broker summary terakhir yang ada: $per.";
        }

        return ['kosong' => null, 'gaya' => $gaya, 'periode' => $r['nama'], 'rentang' => $r, 'jumlah' => count($hasil), 'kriteria' => implode(', ', $kriteria), 'urutan' => self::KOLOM[$kolom][0].($turun ? ', tertinggi dulu' : ', terendah dulu'),
            'kolom' => array_values(array_intersect($dipakai, array_keys(self::KOLOM))), 'isi' => array_slice($hasil, 0, max(1, min(self::MAKS, (int) ($x['jumlah'] ?? 0) ?: 8)), true), 'catatan' => implode(' ', array_filter($catatan)) ?: null];
    }

    /** Kolom yang murah disaring dulu, jadi indikator dan laporannya cuma dihitung untuk yang tersisa */
    private function saring(array $e, array $syarat, string $urut, array $r): array
    {
        $perlu = [$urut, ...array_column($syarat, 0), ...array_filter(array_column($syarat, 2), 'is_string')];
        $e = array_map(fn ($x) => ['volume' => $x['volume_x']] + $x, $e);
        $lolos = fn (array $e, array $kolom) => array_filter($e, function ($x) use ($syarat, $kolom) {
            foreach ($syarat as [$k, $op, $v]) {
                if (! in_array($k, $kolom, true) || (is_string($v) && ! in_array($v, $kolom, true))) {
                    continue;
                }
                [$a, $b] = [$x[$k] ?? null, is_string($v) ? ($x[$v] ?? null) : $v];
                if ($a === null || $b === null || ! match ($op) {
                    '<' => $a < $b, '>' => $a > $b, '<=' => $a <= $b, '>=' => $a >= $b, default => $a == $b
                }) {
                    return false;
                }
            }

            return true;
        });
        $kolom = ['ubah', 'harga', 'nilai', 'volume', 'asing', 'breakout', 'kapitalisasi'];
        $e = $lolos($e, $kolom);
        if (in_array('broker', $perlu, true)) {
            $b = $this->broker($r)['emiten'];
            foreach ($e as $k => $x) {
                $e[$k] = $x + ['broker' => $b[$k]['net'] ?? null];
            }
            $e = $lolos($e, [...$kolom, 'broker']);
        }
        if (array_intersect($perlu, ['per', 'pbv', 'roe', 'laba_yoy', 'pendapatan_yoy'])) {
            $l = $this->pasar->laporan(array_keys($e));
            foreach ($e as $k => $x) {
                $e[$k] = $x + PasarHarian::rasio($x['kapitalisasi'], $l[$k] ?? null);
            }
            $e = $lolos($e, [...$kolom, 'per', 'pbv', 'roe', 'laba_yoy', 'pendapatan_yoy']);
        }
        if (array_intersect($perlu, ['rsi', 'macd', 'ma20', 'ma50', 'ma200'])) {
            $t = $this->pasar->teknikal(array_keys($e), $r['sampai']);
            foreach ($e as $k => $x) {
                $e[$k] = $x + ($t[$k] ?? []);
            }
            $e = $lolos($e, [...$kolom, 'rsi', 'macd', 'ma20', 'ma50', 'ma200']);
        }

        return array_filter($e, fn ($x) => ($x[$urut] ?? null) !== null);
    }

    private function broker(array $r): array
    {
        return $this->pasar->broker($r['dari'], $r['sampai']);
    }

    /** Anggota indeks belum tersimpan di situs. Untuk LQ45 dan sejenisnya dipakai kapitalisasi terbesar, dan itu dikatakan. */
    private function indeks(array $dasar, array $semua, string $i): array
    {
        if (preg_match('/syariah|jii|issi|sharia/i', $i)) {
            return [array_filter($dasar, fn ($e) => $e['syariah']), 'tercatat syariah di data Avenir', preg_match('/jii/i', $i) ? 'Anggota JII belum ada di data, jadi dipakai semua saham syariah.' : null];
        }
        if (preg_match('/ihsg|composite|semua/i', $i)) {
            return [$dasar, null, null];
        }
        $n = preg_match('/(\d{2,3})/', $i, $m) ? min(200, (int) $m[1]) : 45;
        $besar = array_filter(array_map(fn ($e) => $e['kapitalisasi'], $semua));
        arsort($besar);

        return [array_intersect_key($dasar, array_slice($besar, 0, $n, true)), "$n kapitalisasi terbesar", 'Daftar anggota '.mb_strtoupper(mb_substr($i, 0, 20))." belum ada di data Avenir, jadi dipakai $n emiten berkapitalisasi terbesar."];
    }

    private static function kenali(string $x): ?string
    {
        $x = str_replace([' ', '-'], '_', mb_strtolower(trim($x)));

        return isset(self::GAYA[$x]) ? $x : ['top_gainer' => 'naik', 'gainer' => 'naik', 'top_gainers' => 'naik', 'top_loser' => 'turun', 'loser' => 'turun', 'top_losers' => 'turun', 'aktif' => 'teraktif', 'most_active' => 'teraktif', 'murah' => 'rasio_rendah', 'undervalued' => 'rasio_rendah', 'value' => 'rasio_rendah', 'growth' => 'tumbuh', 'asing' => 'asing_beli', 'bandar' => 'broker_beli', 'broker' => 'broker_beli', 'uptrend' => 'tren_naik', 'momentum' => 'menarik'][$x] ?? null;
    }

    /** @return array{?string, ?bool} kolom, dan true kalau dari yang terbesar */
    private static function urutan(string $x): array
    {
        $x = mb_strtolower($x);
        $arah = preg_match('/\b(?:terbesar|tertinggi|terbanyak|menurun|desc|turun dari)\b/u', $x) ? true : (preg_match('/\b(?:terkecil|terendah|menaik|asc)\b/u', $x) ? false : null);

        return [self::kolom(trim(preg_replace('/\b(?:terbesar|tertinggi|terbanyak|terkecil|terendah|menurun|menaik|desc|asc|dari|yang)\b/u', '', $x))), $arah];
    }

    private static function kolom(string $x): ?string
    {
        $x = trim($x);
        if (isset(self::KOLOM[$x])) {
            return $x;
        }
        foreach (self::KOLOM as $k => $v) {
            if (preg_match('/^(?:'.$v[2].')$/u', $x)) {
                return $k;
            }
        }

        return null;
    }

    /** @return array{list<array{string, string, float|string}>, list<string>} syarat [kolom, tanda, nilai atau kolom], dan yang tidak terbaca */
    public static function baca(string $s): array
    {
        [$syarat, $asing] = [[], []];
        foreach (preg_split('/\s*(?:;|\n|&&|,(?!\d)|\bdan\b|\band\b)\s*/iu', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY) as $b) {
            $b = trim(strtr($b, ['≥' => '>=', '≤' => '<=', 'di atas' => '>', 'di bawah' => '<', 'lebih dari' => '>', 'kurang dari' => '<', 'minimal' => '>=', 'maksimal' => '<=']));
            if ($b === '') {
                continue;
            }
            if (preg_match('/^(?:breakout|tembus tertinggi.*|new high)(?:\s*=.*)?$/u', $b)) {
                $syarat[] = ['breakout', '=', 1.0];
            } elseif (preg_match('/^macd\s*(?:=|:)?\s*(positif|negatif|golden cross|di atas sinyal|> sinyal)$/u', $b, $m)) {
                $syarat[] = ['macd', $m[1] === 'negatif' ? '<' : '>', 0.0];
            } elseif (preg_match('/^(harga|ma ?20|ma ?50|ma ?200)\s*(<=|>=|<|>)\s*(ma ?20|ma ?50|ma ?200)$/u', $b, $m)) {
                $syarat[] = [str_replace(' ', '', $m[1]), $m[2], str_replace(' ', '', $m[3])];
            } elseif (preg_match('/^(.+?)\s*(<=|>=|<|>|=)\s*(?:rp\.?\s*)?(-?\d[\d.,]*)\s*(%|x|kali|k|m|b|t|ribu|juta|miliar|milyar|triliun)?$/u', $b, $m) && $k = self::kolom($m[1])) {
                $n = PenjagaJawaban::angka($m[3])[0][0] * (str_starts_with($m[3], '-') ? -1 : 1);
                $satuan = ['k' => 1e3, 'ribu' => 1e3, 'm' => 1e6, 'juta' => 1e6, 'b' => 1e9, 'miliar' => 1e9, 'milyar' => 1e9, 't' => 1e12, 'triliun' => 1e12][$m[4] ?? ''] ?? null;
                // Uang tanpa satuan dibaca miliar, karena tidak ada yang menyaring transaksi beberapa ratus rupiah
                $syarat[] = [$k, $m[2], $n * ($satuan ?? (self::KOLOM[$k][1] === 'uang' && abs($n) < 1e6 ? 1e9 : 1))];
            } else {
                $asing[] = mb_substr($b, 0, 40);
            }
        }

        return [$syarat, $asing];
    }

    /** Kriteria berangka yang ditulis di kalimat biasa: "PER di bawah 10", "roe minimal 15%", "RSI antara 30 dan 50" */
    public static function dariKalimat(string $t): string
    {
        $kolom = implode('|', array_map(fn ($k, $v) => "$k|{$v[2]}", array_keys(self::KOLOM), self::KOLOM));
        $n = '(-?\d[\d.,]*\s*(?:%|(?:persen|x|kali|k|m|b|t|ribu|juta|miliar|milyar|triliun)\b)?)';
        $t = preg_replace('/(?<=\d)\s*persen\b/u', '%', mb_strtolower($t));
        preg_match_all("/(?<![\\p{L}])($kolom)(?:-?nya)?\\s+(?:yang |yg |masih |sudah |tumbuh |naik |turun )*(?:(<=|>=|<|>|di atas|di bawah|lebih dari|kurang dari|minimal|maksimal|paling tinggi|paling rendah|minimum|maksimum|lebih besar dari|lebih kecil dari)\\s*(?:rp\\.?\\s*)?$n|antara\\s+(?:rp\\.?\\s*)?$n\\s+(?:dan|sampai|hingga|-)\\s+(?:rp\\.?\\s*)?$n)/u", $t, $m, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        return implode('; ', array_map(fn ($x) => $x[2] !== null
            ? $x[1].' '.strtr($x[2], ['paling tinggi' => '<=', 'paling rendah' => '>=', 'minimum' => '>=', 'maksimum' => '<=', 'minimal' => '>=', 'maksimal' => '<=', 'di atas' => '>', 'di bawah' => '<', 'lebih besar dari' => '>', 'lebih kecil dari' => '<', 'lebih dari' => '>', 'kurang dari' => '<']).' '.trim($x[3])
            : "{$x[1]} >= ".trim($x[4])."; {$x[1]} <= ".trim($x[5]), $m));
    }

    private static function kalimat(array $s): string
    {
        [$k, $op, $v] = $s;
        if ($k === 'breakout') {
            return 'ditutup di atas harga tertinggi 20 sesi sebelumnya';
        }
        $nama = fn (string $x) => self::KOLOM[$x][0] ?? 'MA'.substr($x, 2);
        if (is_string($v)) {
            return $nama($k).' '.($op[0] === '>' ? 'di atas ' : 'di bawah ').$nama($v);
        }
        $arah = ['<' => 'di bawah', '>' => 'di atas', '<=' => 'paling tinggi', '>=' => 'minimal', '=' => 'sama dengan'][$op];

        return $nama($k).' '.($v == 0 && in_array($k, ['asing', 'broker', 'macd', 'ubah'], true) ? (['asing' => ['beli bersih', 'jual bersih'], 'broker' => ['beli bersih', 'jual bersih'], 'macd' => ['positif', 'negatif'], 'ubah' => ['positif', 'negatif']][$k][$op[0] === '<' ? 1 : 0]) : "$arah ".self::tulis($k, $v));
    }

    /** Angka satu kolom, dengan satuannya */
    public static function tulis(string $k, ?float $v): ?string
    {
        return $v === null ? null : match (self::KOLOM[$k][1]) {
            'persen' => DataContoh::angka($v, 2).'%', 'harga' => 'Rp'.DataContoh::angka($v, 0), 'kali' => DataContoh::angka($v, 2).'x', 'angka' => DataContoh::angka($v, 1),
            default => in_array($k, ['asing', 'broker'], true) ? AgenAvenir::bersih($v) : AgenAvenir::rupiah($v),
        };
    }

    public static function nama(string $k): string
    {
        return self::KOLOM[$k][0];
    }
}
