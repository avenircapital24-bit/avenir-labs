<?php

namespace App\Services\Proyeksi;

/**
 * Menyetarakan harga sebelum dan sesudah stock split, saham bonus, atau rights issue. Harga di stock_prices tidak disesuaikan.
 * Pembaginya diambil dari harga sebelumnya di file bursa, lalu dari jumlah saham, lalu dari rasio split yang lazim.
 * Kalau tidak ada yang cocok dengan jelas, lompatannya dibiarkan tidak dijelaskan dan tidak ditebak.
 */
class AksiKorporasi
{
    private const LAZIM = [2, 3, 4, 5, 10, 20, 25, 50, 100];

    /** Sumber yang kolom last_price-nya memang berisi harga penutupan sebelumnya */
    public const SUMBER_BURSA = ['excel_eod', 'ringkasan_saham'];

    /**
     * @param  list<array{t: string, c: float, sebelum?: ?float, saham?: ?float}>  $b  dari yang paling lama
     * @return list<?float> harga lama dibagi angka ini jadi setara dengan harga paling akhir. null: sebelum lompatan yang tidak bisa dijelaskan
     */
    public static function pembagi(array $b): array
    {
        $o = [];
        $f = 1.0;
        for ($i = count($b) - 1; $i >= 0; $i--) {
            if ($f !== null && isset($b[$i + 1])) {
                $r = self::rasio($b[$i], $b[$i + 1]);
                $f = $r === null ? null : $f * $r;
            }
            $o[$i] = $f;
        }
        ksort($o);

        return array_values($o);
    }

    /** Baris stock_prices jadi bentuk yang dibaca pembagi() */
    public static function baris(object $r): array
    {
        return ['t' => substr((string) $r->date, 0, 10), 'c' => (float) $r->close, 'saham' => (float) ($r->listed_shares ?? 0) ?: null,
            'sebelum' => in_array($r->source ?? null, self::SUMBER_BURSA, true) ? ((float) ($r->last_price ?? 0) ?: null) : null];
    }

    /** 1 kalau geraknya biasa, null kalau lompatannya tidak bisa dijelaskan */
    private static function rasio(array $a, array $b): ?float
    {
        if (! AturanBursa::janggal($a['c'], $b['c'])) {
            return 1.0;
        }
        // Sesudah disetarakan, geraknya harus masih mungkin terjadi dalam satu sesi
        $mungkin = fn (float $f) => ($r = $b['c'] * $f / $a['c']) >= 0.83 && ! AturanBursa::janggal(max(16, $a['c'] / $f), max(16, $a['c'] / $f) * $r);
        $hari = (strtotime($b['t']) - strtotime($a['t'])) / 86400;

        $sebelum = $b['sebelum'] ?? null;
        if ($sebelum && $sebelum !== $b['c'] && $hari <= 5 && AturanBursa::janggal($a['c'], $sebelum) && $mungkin($f = $a['c'] / $sebelum)) {
            return $f;
        }
        if (($a['saham'] ?? null) && ($b['saham'] ?? null) && abs(($f = $b['saham'] / $a['saham']) - 1) > 0.2 && $mungkin($f)) {
            return $f;
        }
        // Tanpa catatan pendukung, cuma dipakai kalau tepat satu rasio yang masuk akal dan sisanya gerak yang wajar
        $cocok = $hari <= 12 ? array_values(array_filter([...self::LAZIM, ...array_map(fn ($x) => 1 / $x, self::LAZIM)], $mungkin)) : [];

        return count($cocok) === 1 && abs($b['c'] * $cocok[0] / $a['c'] - 1) <= 0.12 ? (float) $cocok[0] : null;
    }
}
