<?php

namespace App\Services\LaporanKeuangan;

/** Laba per saham yang ditulis per 1.000 saham (BUMI) atau ikut dibagi pembulatan, dikenali dari laba dibagi jumlah saham beredar. */
class LabaPerSaham
{
    /** Pengali supaya EPS cocok dengan labanya. Selain kelipatan 1.000 yang jelas, hasilnya 1 dan angkanya dibiarkan. */
    public static function pengali(?float $eps, ?float $laba, ?float $saham): float
    {
        if (!$eps || !$laba || !$saham || $saham <= 0 || $eps * $laba < 0) {
            return 1.0;
        }
        $rasio = $laba / $saham / $eps;
        $pangkat = (int) round(log10($rasio) / 3);
        $sisa = $rasio / 1000 ** $pangkat;

        // Jumlah saham periode lama bisa berbeda karena pemecahan dan penerbitan saham, jadi masih diberi ruang. EPS yang tertulis per 1.000 saham diberi
        // ruang lebih ke bawah: saham BUMI bertambah lima kali sejak 2021, dan perbandingan sejauh itu tidak punya arti lain.
        return $pangkat && $sisa >= ($pangkat < 0 ? 0.04 : 0.2) && $sisa <= 5 ? 1000.0 ** $pangkat : 1.0;
    }
}
