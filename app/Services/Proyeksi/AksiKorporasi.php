<?php

namespace App\Services\Proyeksi;

/**
 * Menyetarakan harga sebelum dan sesudah stock split, saham bonus, atau rights issue. Harga di stock_prices tidak disesuaikan.
 * Pembaginya diambil dari harga sebelumnya di file bursa, lalu dari jumlah saham, lalu dari rasio split yang lazim.
 * Kalau tidak ada yang cocok dengan jelas, lompatannya tidak ditebak dan ditandai perlu dicek. Situs belum menyimpan daftar aksi korporasi.
 */
class AksiKorporasi
{
    private const LAZIM = [2, 3, 4, 5, 10, 20, 25, 50, 100];

    /** Sumber yang kolom last_price-nya memang berisi harga penutupan sebelumnya */
    public const SUMBER_BURSA = ['excel_eod', 'ringkasan_saham'];

    /**
     * @param  list<array{t: string, c: float, sebelum?: ?float, saham?: ?float}>  $b  dari yang paling lama
     * @return list<?float> harga lama dibagi angka ini jadi setara dengan harga paling akhir. null: sebelum lompatan yang perlu dicek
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

    /** 1 kalau geraknya biasa, null kalau lompatannya perlu dicek */
    private static function rasio(array $a, array $b): ?float
    {
        $hari = (int) round((strtotime($b['t']) - strtotime($a['t'])) / 86400);
        $gerak = $b['c'] / $a['c'];
        // Sesudah disetarakan, geraknya harus masih mungkin terjadi dalam satu sesi
        $mungkin = fn (float $f) => $gerak * $f >= 0.83 && ! AturanBursa::janggal(max(16, $a['c'] / $f), max(16, $a['c'] / $f) * $gerak * $f);
        $janggal = AturanBursa::janggal($a['c'], $b['c']) || ($hari <= 5 && $a['c'] > 15 && $gerak < 1 - self::turunWajar($b['t']));

        // Harga sebelumnya di file bursa sudah disesuaikan BEI. Untuk beda yang kecil cuma dipercaya kalau dua sesinya pasti berurutan.
        $sebelum = $b['sebelum'] ?? null;
        $berurutan = $hari === 1 || ($hari === 3 && date('N', strtotime($b['t'])) === '1');
        if ($sebelum && $sebelum !== $b['c'] && abs(($f = $a['c'] / $sebelum) - 1) > 0.02 && ($berurutan || ($janggal && $hari <= 5)) && $mungkin($f)) {
            return $f;
        }
        $f = ($a['saham'] ?? null) && ($b['saham'] ?? null) ? $b['saham'] / $a['saham'] : 1.0;
        if (! $janggal) {
            // Jumlah sahamnya bertambah persis waktu harganya turun: mungkin saham bonus, mungkin kebetulan
            return $sebelum === null && $f >= 1.1 && $gerak <= 0.92 && abs($gerak * $f - 1) <= 0.1 ? null : 1.0;
        }
        if (abs($f - 1) > 0.05 && $mungkin($f)) {
            return $f;
        }
        // Tanpa catatan pendukung, cuma dipakai kalau tepat satu rasio yang masuk akal dan sisanya gerak yang wajar
        $cocok = $hari <= 12 ? array_values(array_filter([...self::LAZIM, ...array_map(fn ($x) => 1 / $x, self::LAZIM)], $mungkin)) : [];

        return count($cocok) === 1 && abs($b['c'] * $cocok[0] / $a['c'] - 1) <= 0.12 ? (float) $cocok[0] : null;
    }

    /** Turun lebih dari ini dalam satu sesi melewati auto rejection bawah, dengan sedikit kelonggaran. Papan khusus dan harga kecil bisa turun sampai 10%. */
    private static function turunWajar(string $tanggal): float
    {
        return ($tanggal < '2027-01-01' ? 15 : max(10, config('proyeksi.arb_persen'))) / 100 + 0.02;
    }
}
