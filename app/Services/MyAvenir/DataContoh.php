<?php

namespace App\Services\MyAvenir;

use App\Services\Proyeksi\Teknikal;

/**
 * Data karangan untuk My Avenir. Emiten DEMO tidak ada di bursa, dan angkanya dibuat rumus di file ini.
 * Cuma dibaca. Nanti diganti sumber asli dengan bentuk yang sama, sesudah hak pakai datanya dipastikan.
 */
class DataContoh
{
    public const KODE = 'DEMO';

    public const SUMBER = 'Data contoh, bukan emiten nyata';

    /** periode, pendapatan, bahan baku, beban pokok lain, beban usaha, laba bersih. Rp miliar */
    private const KUARTAL = [
        ['4Q24', 820, 262, 189, 172, 154], ['1Q25', 845, 272, 192, 176, 160], ['2Q25', 870, 283, 196, 181, 164], ['3Q25', 905, 297, 201, 187, 172],
        ['4Q25', 880, 299, 198, 185, 154], ['1Q26', 915, 322, 204, 191, 154], ['2Q26', 940, 338, 209, 196, 154], ['3Q26', 965, 357, 216, 201, 149],
    ];

    public function __construct(private Teknikal $teknikal) {}

    public function fundamental(): array
    {
        $b = array_map(function ($k) {
            $kotor = $k[1] - $k[2] - $k[3];

            return ['periode' => $k[0], 'pendapatan' => $k[1], 'bahan_baku' => $k[2], 'laba_kotor' => $kotor, 'laba_bersih' => $k[5], 'margin_kotor' => round($kotor / $k[1] * 100, 1)];
        }, self::KUARTAL);

        return $this->bungkus(['satuan' => 'Rp B', 'kuartal' => $b], 'sampai '.end($b)['periode']);
    }

    public function teknikal(): array
    {
        $b = self::harga();
        $h = $this->teknikal->hitung($b, 'Utama');
        $c = array_column($b, 'c');
        $ma = fn (int $k) => array_map(fn ($i) => $i + 1 < $k ? null : round(array_sum(array_slice($c, $i + 1 - $k, $k)) / $k, 1), array_keys($c));

        return $this->bungkus([
            'harga' => $h['harga'], 'ubah' => round(($c[count($c) - 1] / $c[count($c) - 2] - 1) * 100, 2),
            'seri' => array_map(fn ($x, $m) => ['s' => $x['s'], 'c' => $x['c'], 'v' => $x['v'], 'ma20' => $m], $b, $ma(20)),
            'ukuran' => array_intersect_key($h['ukuran'], array_flip(['ma20', 'ma50', 'rsi14', 'macd', 'atr14', 'volume'])),
            'level' => $h['level'],
        ], 'penutupan sesi contoh ke-'.count($b));
    }

    /** Laba kotor kuartal terakhir kalau harga bahan baku berubah sekian persen dan yang lain tetap */
    public function simulasiBahanBaku(float $persen): array
    {
        $q = $this->fundamental()['kuartal'];
        $q = end($q);
        $tambah = $q['bahan_baku'] * $persen / 100;
        $kotor = $q['laba_kotor'] - $tambah;

        return $this->bungkus([
            'judul' => 'Bahan baku '.($persen < 0 ? 'turun ' : 'naik ').self::angka(abs($persen)).'%',
            'baris' => [
                ['Bahan baku', $q['bahan_baku'], round($q['bahan_baku'] + $tambah, 1), 'uang'],
                ['Laba kotor', $q['laba_kotor'], round($kotor, 1), 'uang'],
                ['Margin kotor', $q['margin_kotor'], round($kotor / $q['pendapatan'] * 100, 1), 'persen'],
            ],
            'asumsi' => ['Pendapatan dan volume penjualan tetap', 'Kenaikan biaya tidak diteruskan ke harga jual', 'Beban pokok lain tetap'],
        ], $q['periode']);
    }

    /** @return list<array> 90 sesi, dari yang paling lama. Bentuknya sama dengan yang dibaca Proyeksi\Teknikal */
    private static function harga(): array
    {
        $o = [];
        $lalu = 1180.0;
        for ($i = 0; $i < 90; $i++) {
            // Naik pelan, lalu melemah di 25 sesi terakhir. Tanpa angka acak supaya selalu sama.
            $arah = $i < 65 ? 2.6 : -5.2;
            $c = round(($lalu + $arah + 11 * sin($i * 1.7) + 7 * cos($i * 0.61)) / 5) * 5;
            $goyang = 8 + 6 * abs(sin($i * 2.3));
            $o[] = ['s' => $i + 1, 't' => date('Y-m-d', 86400 * (4 + $i)), 'c' => $c, 'h' => max($lalu, $c) + $goyang, 'l' => min($lalu, $c) - $goyang,
                'v' => (float) round(9e6 * (1 + 0.45 * sin($i * 0.9) + ($i > 80 ? 0.5 : 0))), 'n' => $c * 9e6, 'f' => null, 'rusak' => false, 'polos' => false];
            $lalu = $c;
        }

        return $o;
    }

    public static function angka(float $x, int $d = 1): string
    {
        $s = number_format($x, $d, ',', '.');

        return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
    }

    private function bungkus(array $isi, string $per): array
    {
        return ['kode' => self::KODE, 'nama' => 'PT Contoh Nusantara', 'contoh' => true, 'sumber' => self::SUMBER, 'per' => $per] + $isi;
    }
}
