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

    /**
     * Hari yang harga tertinggi dan terendahnya hilang waktu diunggah: sebagian besar emiten ramai cuma punya candle tanpa sumbu.
     * Emiten yang memang sepi atau mentok seharian tidak membuat harinya dianggap rusak.
     *
     * @return list<string>
     */
    public static function tanpaRentang(string $sejak, string $sampai): array
    {
        return DB::table('stock_prices')->whereBetween('date', [$sejak, $sampai])->where('volume', '>', 0)->where('close', '>', 0)->whereRaw('COALESCE(value, close * volume) >= ?', [config('proyeksi.min_nilai_harian')])->groupBy('date')
            ->selectRaw('date, COUNT(*) as n, SUM(CASE WHEN (COALESCE(high, 0) <= COALESCE(open, 0) OR COALESCE(high, 0) <= close) AND (COALESCE(low, 0) <= 0 OR low >= open OR low >= close) THEN 1 ELSE 0 END) as polos')
            ->get()->filter(fn ($r) => $r->polos > $r->n * 0.6)->map(fn ($r) => substr((string) $r->date, 0, 10))->values()->all();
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
