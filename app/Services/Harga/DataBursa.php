<?php

namespace App\Services\Harga;

/** Transaksi asing, nilai, dan frekuensi satu hari dari stock_prices, untuk indikator di grafik Technical. */
class DataBursa
{
    /**
     * Beli dan jual asing dicatat bursa dalam lembar, lalu dikali harga rata-rata hari itu supaya jadi rupiah, sama dengan menu Smart Money.
     * Akhir pekan dan baris yang isinya salinan hari sebelumnya (libur) dikosongkan supaya tidak terhitung dua kali.
     *
     * @return array{asing_beli: ?int, asing_jual: ?int, nilai: ?int, frek: ?int}
     */
    public static function baris(object $r, ?object $sebelum = null): array
    {
        $kosong = ['asing_beli' => null, 'asing_jual' => null, 'nilai' => null, 'frek' => null];
        $volume = (float) ($r->volume ?? 0);
        $nilai = (float) ($r->value ?? 0);
        $salinan = $sebelum !== null && $volume > 0
            && [(float) $r->close, $volume, $nilai] == [(float) $sebelum->close, (float) ($sebelum->volume ?? 0), (float) ($sebelum->value ?? 0)];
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
