<?php

namespace App\Services\Proyeksi;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Hari bursa yang datanya lengkap. Akhir pekan, libur, unggahan yang baru sebagian, dan salinan sesi sebelumnya tidak dihitung. */
class Sesi
{
    private const DIPERIKSA = 45;

    private ?array $daftar = null;

    /** @return list<string> dari yang paling lama */
    public function daftar(): array
    {
        if ($this->daftar !== null) {
            return $this->daftar;
        }
        $rows = DB::table('stock_prices')->where('date', '>=', now()->subDays(100)->toDateString())->where('date', '<=', now()->toDateString())
            ->selectRaw('date, SUM(CASE WHEN volume > 0 THEN 1 ELSE 0 END) as aktif')->groupBy('date')->orderBy('date')->get()
            ->filter(fn ($r) => (int) $r->aktif >= config('proyeksi.min_emiten_aktif') && ! Carbon::parse($r->date)->isWeekend())->values()->slice(-self::DIPERIKSA)->values();
        $o = [];
        $lalu = null;
        foreach ($rows as $r) {
            $t = substr((string) $r->date, 0, 10);
            if ($lalu && ((int) $r->aktif < $lalu[1] / 2 || $this->salinan($t, $lalu[0], (int) $r->aktif))) {
                continue;
            }
            $o[] = $t;
            $lalu = [$t, (int) $r->aktif];
        }

        return $this->daftar = $o;
    }

    private function salinan(string $t, string $sebelum, int $aktif): bool
    {
        return DB::table('stock_prices as a')->join('stock_prices as b', fn ($j) => $j->on('b.kode', '=', 'a.kode')->where('b.date', $sebelum))
            ->where('a.date', $t)->where('a.volume', '>', 0)->whereColumn('a.volume', 'b.volume')->whereColumn('a.close', 'b.close')->count() > $aktif * 0.8;
    }

    public function terakhir(): ?string
    {
        return ($d = $this->daftar()) ? end($d) : null;
    }

    /** Proyeksi cuma dibuat sesudah penutupan sesi itu dan sebelum sesi berikutnya dibuka */
    public static function masihBerlaku(string $tanggal): bool
    {
        $tutup = Carbon::parse($tanggal.' 16:15', 'Asia/Jakarta');
        $buka = Carbon::parse($tanggal.' 08:45', 'Asia/Jakarta')->addDay();
        while ($buka->isWeekend()) {
            $buka->addDay();
        }

        return now()->between($tutup, $buka);
    }
}
