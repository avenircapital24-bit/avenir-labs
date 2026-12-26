<?php

namespace App\Services\Makro;

/** Hitungan statistik untuk Dashboard Makro. */
class Statistik
{
    public static function rata(array $a): float
    {
        return array_sum($a) / count($a);
    }

    /** Simpangan baku. $kurang = derajat bebas yang dikurangkan dari jumlah data. */
    public static function simpangan(array $a, int $kurang = 1): float
    {
        $m = self::rata($a);

        return sqrt(array_sum(array_map(fn ($x) => ($x - $m) ** 2, $a)) / (count($a) - $kurang));
    }

    public static function kovarian(array $a, array $b): float
    {
        [$a, $b] = [array_values($a), array_values($b)];
        [$ma, $mb] = [self::rata($a), self::rata($b)];
        $n = 0;
        foreach ($a as $i => $x) {
            $n += ($x - $ma) * ($b[$i] - $mb);
        }

        return $n / (count($a) - 1);
    }

    public static function korelasi(array $a, array $b): float
    {
        return self::kovarian($a, $b) / (self::simpangan($a) * self::simpangan($b));
    }

    /** Return logaritmik antartitik berurutan. */
    public static function imbal(array $v): array
    {
        $v = array_values($v);
        $r = [];
        for ($i = 1, $n = count($v); $i < $n; $i++) {
            $r[] = log($v[$i] / $v[$i - 1]);
        }

        return $r;
    }

    /** Volatilitas tahunan dalam persen dari $n return terakhir. */
    public static function volatilitas(array $r, int $n): float
    {
        return self::simpangan(array_slice($r, -$n)) * sqrt(252) * 100;
    }

    public static function persentil(array $a, float $x): float
    {
        return 100 * count(array_filter($a, fn ($v) => $v <= $x)) / count($a);
    }

    /** AR(1): kemiringan dan simpangan galat (dua parameter). */
    public static function ar1(array $x): array
    {
        $a = array_slice($x, 0, -1);
        $b = array_slice($x, 1);
        $phi = self::kovarian($a, $b) / self::simpangan($a) ** 2;
        $c = self::rata($b) - $phi * self::rata($a);
        $galat = array_map(fn ($p, $q) => $q - $c - $phi * $p, $a, $b);

        return [$phi, self::simpangan($galat, 2)];
    }

    /**
     * Regresi logistik dengan regularisasi L2 0,01 pada dua kemiringannya: penurunan gradien 20.000 langkah, laju 0,5.
     *
     * @param  array<array{0: float, 1: float}>  $x
     * @param  array<int>  $y
     */
    public static function logit(array $x, array $y): array
    {
        $w = [0.0, 0.0, 0.0];
        $n = count($y);
        for ($k = 0; $k < 20000; $k++) {
            $g0 = $g1 = $g2 = 0.0;
            foreach ($x as $i => [$a, $b]) {
                $d = 1 / (1 + exp(-($w[0] + $w[1] * $a + $w[2] * $b))) - $y[$i];
                $g0 += $d;
                $g1 += $d * $a;
                $g2 += $d * $b;
            }
            $u = [$g0 / $n, $g1 / $n + 0.01 * $w[1], $g2 / $n + 0.01 * $w[2]];
            $w = [$w[0] - 0.5 * $u[0], $w[1] - 0.5 * $u[1], $w[2] - 0.5 * $u[2]];
            if (max(abs($u[0]), abs($u[1]), abs($u[2])) < 1e-9) {
                break;
            }
        }

        return $w;
    }

    public static function peluang(array $w, float $a, float $b): float
    {
        return 100 / (1 + exp(-($w[0] + $w[1] * $a + $w[2] * $b)));
    }
}
