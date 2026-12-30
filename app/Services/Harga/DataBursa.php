<?php

namespace App\Services\Harga;

use Illuminate\Support\Facades\DB;

/** Transaksi asing, nilai, dan frekuensi satu hari dari stock_prices, untuk indikator di grafik Technical. */
class DataBursa
{
    private const PEMBANDING = ['close', 'volume', 'value', 'frequency', 'foreign_buy', 'foreign_sell'];

    /**
     * Seluruh riwayat satu emiten. Asing dan nilai dalam rupiah, frekuensi dalam kali transaksi; null berarti tidak ada datanya.
     *
     * @return array{dates: list<string>, asingBeli: list<?int>, asingJual: list<?int>, nilai: list<?int>, frek: list<?int>}
     */
    public static function deret(string $kode): array
    {
        $h = ['dates' => [], 'asingBeli' => [], 'asingJual' => [], 'nilai' => [], 'frek' => []];
        $sebelum = null;
        foreach (DB::table('stock_prices')->where('kode', $kode)->where('close', '>', 0)->orderBy('date')->get(['date', ...self::PEMBANDING]) as $r) {
            $x = self::baris($r, $sebelum);
            $sebelum = $r;
            $h['dates'][] = substr((string) $r->date, 0, 10);
            $h['asingBeli'][] = $x['asing_beli'];
            $h['asingJual'][] = $x['asing_jual'];
            $h['nilai'][] = $x['nilai'];
            $h['frek'][] = $x['frek'];
        }

        return $h;
    }

    /**
     * Beli dan jual asing dicatat bursa dalam lembar, lalu dikali harga rata-rata hari itu supaya jadi rupiah, sama dengan menu Smart Money.
     * Akhir pekan dan baris yang isinya salinan hari sebelumnya (libur) dikosongkan supaya tidak terhitung dua kali. Disebut salinan
     * hanya kalau frekuensi dan asingnya juga sama, karena saham sepi bisa bervolume dan berharga sama dua hari berturut-turut.
     *
     * @return array{asing_beli: ?int, asing_jual: ?int, nilai: ?int, frek: ?int}
     */
    public static function baris(object $r, ?object $sebelum = null): array
    {
        $kosong = ['asing_beli' => null, 'asing_jual' => null, 'nilai' => null, 'frek' => null];
        $volume = (float) ($r->volume ?? 0);
        $nilai = (float) ($r->value ?? 0);
        $isi = fn (object $x) => array_map(fn ($k) => isset($x->{$k}) ? (float) $x->{$k} : null, self::PEMBANDING);
        $salinan = $sebelum !== null && $isi($r) === $isi($sebelum);
        if ($volume <= 0 || $salinan || (int) date('N', strtotime(substr((string) $r->date, 0, 10))) > 5) {
            return $kosong;
        }
        $nilai = $nilai > 0 ? $nilai : $volume * (float) $r->close;
        $asing = isset($r->foreign_buy, $r->foreign_sell);

        return [
            'asing_beli' => $asing ? (int) round((float) $r->foreign_buy * $nilai / $volume) : null,
            'asing_jual' => $asing ? (int) round((float) $r->foreign_sell * $nilai / $volume) : null,
            'nilai' => (int) round($nilai),
            'frek' => (float) ($r->frequency ?? 0) > 0 ? (int) $r->frequency : null,
        ];
    }
}
