<?php

namespace App\Services\Proyeksi;

/** Fraksi harga dan auto rejection BEI, dipakai membulatkan dan membatasi kisaran */
class AturanBursa
{
    public static function fraksi(float $p): int
    {
        return match (true) {
            $p < 200 => 1, $p < 500 => 2, $p < 2000 => 5, $p < 5000 => 10, default => 25
        };
    }

    public static function bulat(float $p, string $cara = 'round'): int
    {
        $f = self::fraksi($p);

        return max(1, (int) ($cara($p / $f) * $f));
    }

    private static function naikPersen(float $p): float
    {
        return $p <= 200 ? 0.35 : ($p <= 5000 ? 0.25 : 0.20);
    }

    public static function atas(float $p): int
    {
        return $p <= 10 ? (int) $p + 1 : max((int) $p + 1, self::bulat($p * (1 + self::naikPersen($p)), 'floor'));
    }

    public static function bawah(float $p): int
    {
        return $p < 15 ? max(1, (int) $p - 1) : self::bulat($p * (1 - config('proyeksi.arb_persen') / 100), 'ceil');
    }

    /** Batas harga sesudah sekian sesi kalau tiap hari mentok */
    public static function batas(float $p, int $sesi): array
    {
        $a = $b = $p;
        for ($i = 0; $i < $sesi; $i++) {
            $a = self::atas($a);
            $b = self::bawah($b);
        }

        return [(int) $b, (int) $a];
    }

    /** Lompatan yang tidak mungkin terjadi di pasar reguler, biasanya stock split atau aksi korporasi lain yang harganya belum disesuaikan */
    public static function janggal(float $sebelum, float $sesudah): bool
    {
        $r = $sesudah / $sebelum - 1;

        return $sebelum > 15 && ($r > self::naikPersen($sebelum) + 0.02 || $r < -self::naikPersen($sebelum) - 0.02);
    }
}
