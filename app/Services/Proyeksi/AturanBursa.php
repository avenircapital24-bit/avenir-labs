<?php

namespace App\Services\Proyeksi;

/** Fraksi harga dan auto rejection BEI, dipakai membulatkan dan membatasi kisaran. Harga paling rendah Rp1 di semua papan sejak 28 September 2026 (SK Kep-00136/BEI/09-2026). */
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

    /** Papan yang tidak diketahui bisa saja papan khusus, jadi batas naiknya dipakai yang lebih ketat */
    public static function atas(float $p, bool $ketat = false): int
    {
        $naik = $ketat ? min(self::naikPersen($p), config('proyeksi.ara_papan_tak_diketahui') / 100) : self::naikPersen($p);

        return $p <= 10 ? (int) $p + 1 : max((int) $p + 1, self::bulat($p * (1 + $naik), 'floor'));
    }

    public static function bawah(float $p): int
    {
        return $p < 15 ? max(1, (int) $p - 1) : self::bulat($p * (1 - config('proyeksi.arb_persen') / 100), 'ceil');
    }

    /** Batas harga sesudah sekian sesi kalau tiap hari mentok */
    public static function batas(float $p, int $sesi, bool $ketat = false): array
    {
        $a = $b = $p;
        for ($i = 0; $i < $sesi; $i++) {
            $a = self::atas($a, $ketat);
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
