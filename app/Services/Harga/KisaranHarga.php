<?php

namespace App\Services\Harga;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Hari yang harga buka, tertinggi, dan terendahnya tidak ada di data.
 *
 * Unggahan lama menulis harga buka dari penutupan kemarin dan tertinggi/terendah dari harga buka dan penutupan,
 * jadi grafiknya tinggal badan candle. Satu baris seperti itu bisa saja memang terjadi, tetapi kalau hampir semua
 * saham di tanggal yang sama tidak punya sumbu, angkanya buatan.
 */
class KisaranHarga
{
    private const KUNCI = 'harga_hari_kisaran_buatan_v1';

    /** Di hari bursa biasa sekitar 80% saham yang ditransaksikan punya sumbu. */
    private const PORSI_WAJAR = 0.1;

    private const MIN_SAHAM = 100;

    /** @return array<string, int> tanggal => urutan, supaya bisa dicek dengan isset() */
    public static function hariBuatan(): array
    {
        return Cache::remember(self::KUNCI, now()->addHours(12), fn () => DB::table('stock_prices')
            ->where('volume', '>', 0)->where('close', '>', 0)->where('open', '>', 0)->where('high', '>', 0)->where('low', '>', 0)
            ->groupBy('date')
            ->selectRaw('date, COUNT(*) as n, SUM(CASE WHEN (high > open AND high > close) OR (low < open AND low < close) THEN 1 ELSE 0 END) as sumbu')
            ->get()
            ->filter(fn ($r) => $r->n >= self::MIN_SAHAM && $r->sumbu < $r->n * self::PORSI_WAJAR)
            ->map(fn ($r) => substr((string) $r->date, 0, 10))->values()->flip()->all());
    }

    public static function lupakan(): void
    {
        Cache::forget(self::KUNCI);
    }

    public static function tanpaSumbu(float $o, float $h, float $l, float $c): bool
    {
        return $h <= max($o, $c) + 1e-6 && $l >= min($o, $c) - 1e-6;
    }

    /**
     * Harga satu hari untuk grafik. Angka yang tidak ada diganti penutupan supaya hitungan tetap jalan, dan ditandai
     * di `tanpa_buka` atau `tanpa_kisaran` supaya grafik tidak menggambarnya sebagai data.
     *
     * @return array{open: float, high: float, low: float, close: float, tanpa_buka: bool, tanpa_kisaran: bool}
     */
    public static function baris(object $r, array $hariBuatan = []): array
    {
        $c = (float) $r->close;
        [$o, $h, $l] = [(float) ($r->open ?? 0), (float) ($r->high ?? 0), (float) ($r->low ?? 0)];

        if ($o > 0 && $h > 0 && $l > 0 && isset($hariBuatan[substr((string) $r->date, 0, 10)]) && self::tanpaSumbu($o, $h, $l, $c)) {
            $o = $h = $l = 0;
        }
        $buka = $o > 0;
        $o = $buka ? $o : $c;

        return [
            'open' => $o,
            'high' => $h > 0 ? max($h, $o, $c) : max($o, $c),
            'low' => $l > 0 ? min($l, $o, $c) : min($o, $c),
            'close' => $c,
            'tanpa_buka' => ! $buka,
            'tanpa_kisaran' => ! ($h > 0 && $l > 0),
        ];
    }
}
