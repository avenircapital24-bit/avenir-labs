<?php

namespace App\Services\MyAvenir;

use App\Services\Proyeksi\Sesi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Membaca "Senin kemarin", "minggu lalu", atau "sejak awal tahun" jadi hari bursa yang datanya memang ada, menurut WIB.
 * Hari yang tidak ada datanya diganti hari bursa terdekat sebelumnya, dan itu selalu disebutkan.
 */
class RentangBursa
{
    private const HARI = ['minggu' => 0, 'ahad' => 0, 'senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, "jum'at" => 5, 'sabtu' => 6, 'sunday' => 0, 'monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6];

    private const BULAN = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];

    private const ANGKA = ['satu' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5, 'enam' => 6, 'tujuh' => 7, 'delapan' => 8, 'sembilan' => 9, 'sepuluh' => 10];

    public function __construct(private Sesi $sesi) {}

    /**
     * Hari bursa yang datanya lengkap, sekitar tujuh belas bulan terakhir. 45 sesi terakhir diperiksa Proyeksi\Sesi, termasuk salinan hari sebelumnya.
     *
     * @return list<string>
     */
    public function sesi(): array
    {
        $kini = now()->toDateString();
        $akhir = DB::table('stock_prices')->where('date', '<=', $kini)->max('date');
        $isi = $akhir ? DB::table('stock_prices')->where('date', $akhir)->selectRaw('COUNT(*) as n, SUM(volume) as v')->first() : null;

        return Cache::remember('my_avenir_sesi_v1_'.md5(json_encode([$kini, $akhir, $isi])), 3600, function () use ($kini) {
            $baru = $this->sesi->daftar();
            $lama = DB::table('stock_prices')->where('date', '>=', now()->subDays(520)->toDateString())->where('date', '<', $baru[0] ?? $kini)->where('volume', '>', 0)
                ->groupBy('date')->havingRaw('COUNT(*) >= ?', [config('proyeksi.min_emiten_aktif')])->orderBy('date')->pluck('date')
                ->map(fn ($t) => substr((string) $t, 0, 10))->filter(fn ($t) => date('N', strtotime($t)) < 6)->values()->all();

            return [...$lama, ...$baru];
        });
    }

    /** @return ?array{dari: string, sampai: string, sesi: int, nama: string, catatan: ?string, terbaca: bool} null kalau belum ada harga sama sekali */
    public function baca(?string $teks): ?array
    {
        if (! $sesi = $this->sesi()) {
            return null;
        }
        $x = $this->minta(mb_strtolower(trim((string) $teks)), $sesi);
        [$a, $b] = $x ?? [end($sesi), end($sesi)];
        $ada = array_values(array_filter($sesi, fn ($t) => $t >= $a && $t <= $b));
        if (! $ada) {
            $ada = array_slice(array_filter($sesi, fn ($t) => $t < $a), -1) ?: [$sesi[0]];
            $catatan = ($a === $b ? DataAvenir::tanggal($a) : 'Rentang itu').' tidak ada data bursanya, jadi dipakai hari bursa terdekat, '.DataAvenir::tanggal($ada[0]).'.';
        } elseif ($a !== $b && $a < $sesi[0]) {
            $catatan = 'Data hariannya baru dibaca sejak '.DataAvenir::tanggal($sesi[0]).'.';
        }
        [$dari, $sampai] = [$ada[0], end($ada)];
        $hari = fn (string $t) => CarbonImmutable::parse($t)->locale('id')->translatedFormat('l, j M Y');

        return ['dari' => $dari, 'sampai' => $sampai, 'sesi' => count($ada), 'nama' => $dari === $sampai ? $hari($sampai) : DataAvenir::tanggal($dari).' sampai '.DataAvenir::tanggal($sampai),
            'catatan' => $x === null && trim((string) $teks) !== '' ? 'Waktunya tidak terbaca, jadi dipakai sesi terakhir.' : ($catatan ?? null), 'terbaca' => $x !== null];
    }

    /** @return ?array{string, string} rentang tanggal yang diminta, sebelum disesuaikan ke hari bursa */
    private function minta(string $t, array $sesi): ?array
    {
        $kini = CarbonImmutable::now()->startOfDay();
        $satu = fn (CarbonImmutable $x) => [$x->toDateString(), $x->toDateString()];
        $t = strtr(preg_replace('/\s+/u', ' ', $t), ['pekan' => 'minggu', 'terakhir ini' => 'terakhir']);
        $t = preg_replace_callback('/\b('.implode('|', array_keys(self::ANGKA)).')\b(?= (?:hari|sesi|minggu|bulan|tahun))/u', fn ($m) => self::ANGKA[$m[1]], $t);
        $t = preg_replace('/\bse(hari|minggu|bulan|tahun)\b/u', '1 $1', $t);

        if (preg_match('/(\d{4}-\d\d-\d\d)(?:.*?(\d{4}-\d\d-\d\d))?/', $t, $m) && strtotime($m[1]) && (! isset($m[2]) || strtotime($m[2]))) {
            return [min($m[1], $m[2] ?? $m[1]), max($m[1], $m[2] ?? $m[1])];
        }
        if (preg_match('/\b(\d{1,2})[\/-](\d{1,2})(?:[\/-](\d{4}))?\b/', $t, $m) && checkdate((int) $m[2], (int) $m[1], (int) ($m[3] ?? 2024))) {
            return $satu($this->lewat($kini, (int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : null));
        }
        $bulan = implode('|', array_keys(self::BULAN));
        if (preg_match("/\\b(\\d{1,2}) ($bulan)[a-z]*(?: (\\d{4}))?/u", $t, $m) && checkdate(self::BULAN[$m[2]], (int) $m[1], (int) ($m[3] ?? 2024))) {
            return $satu($this->lewat($kini, (int) $m[1], self::BULAN[$m[2]], isset($m[3]) ? (int) $m[3] : null));
        }
        if (preg_match('/\b(?:ytd|awal tahun|tahun berjalan|(?:1 )?tahun ini|year to date)\b/u', $t)) {
            return [$kini->startOfYear()->toDateString(), $kini->toDateString()];
        }
        if (preg_match('/\btahun (?:lalu|kemarin)\b/u', $t) && ! preg_match('/\d tahun/', $t)) {
            return [$kini->subYear()->startOfYear()->toDateString(), $kini->subYear()->endOfYear()->toDateString()];
        }
        if (preg_match('/\b(?:awal )?bulan ini\b/u', $t)) {
            return [$kini->startOfMonth()->toDateString(), $kini->toDateString()];
        }
        if (preg_match('/(?<!\d )\bbulan (?:lalu|kemarin)\b/u', $t)) {
            return [$kini->startOfMonth()->subMonth()->toDateString(), $kini->startOfMonth()->subDay()->toDateString()];
        }
        if (preg_match('/\bminggu ini\b/u', $t)) {
            return [$kini->startOfWeek()->toDateString(), $kini->toDateString()];
        }
        if (preg_match('/(\d{1,3}) (hari|sesi|minggu|bulan|tahun)\b(?: (?:bursa|terakhir|belakangan))?( (?:yang )?lalu)?/u', $t, $m)) {
            $n = max(1, (int) $m[1]);
            if (isset($m[3]) && in_array($m[2], ['hari', 'sesi'], true)) {
                return $satu($m[2] === 'hari' ? $kini->subDays($n) : CarbonImmutable::parse($sesi[max(0, count($sesi) - 1 - $n)]));
            }

            return [match ($m[2]) {
                'hari', 'sesi' => $sesi[max(0, count($sesi) - $n)], 'minggu' => $kini->subWeeks($n)->addDay()->toDateString(),
                'bulan' => $kini->subMonthsNoOverflow($n)->addDay()->toDateString(), 'tahun' => $kini->subYearsNoOverflow($n)->addDay()->toDateString(),
            }, $kini->toDateString()];
        }
        // "Senin kemarin" dan "Senin" hari Senin terakhir yang sudah lewat, "Senin minggu lalu" di minggu sebelumnya
        if (preg_match("/\\b(ahad|senin|selasa|rabu|kamis|jum'?at|sabtu|sunday|monday|tuesday|wednesday|thursday|friday|saturday)\\b/u", $t, $m)) {
            $h = self::HARI[$m[1]];
            if (preg_match('/\bminggu (?:lalu|kemarin)\b/u', $t)) {
                return $satu($kini->startOfWeek()->subWeek()->addDays(($h + 6) % 7));
            }
            $mundur = ($kini->dayOfWeek - $h + 7) % 7;

            return $satu($kini->subDays($mundur === 0 && preg_match('/\b(?:kemarin|lalu)\b/u', $t) ? 7 : $mundur));
        }
        if (preg_match('/\bminggu (?:lalu|kemarin)\b/u', $t)) {
            return [$kini->startOfWeek()->subWeek()->toDateString(), $kini->startOfWeek()->subDay()->toDateString()];
        }
        if (preg_match('/\b(?:kemarin (?:lusa|dulu)|2 hari lalu)\b/u', $t)) {
            return $satu($kini->subDays(2));
        }
        if (preg_match('/\b(?:kemarin|kemaren|yesterday)\b/u', $t)) {
            return $satu($kini->subDay());
        }
        if ($t === '' || preg_match('/\b(?:hari ini|sekarang|saat ini|terakhir|terbaru|terkini|today|latest|tadi)\b/u', $t)) {
            return $satu(CarbonImmutable::parse(end($sesi)));
        }
        if (preg_match("/\\b($bulan)[a-z]*(?: (\\d{4}))?\\b/u", $t, $m)) {
            $x = $this->lewat($kini, 1, self::BULAN[$m[1]], isset($m[2]) ? (int) $m[2] : null);

            return [$x->toDateString(), $x->endOfMonth()->toDateString()];
        }

        return null;
    }

    /** Tanpa tahun berarti yang terakhir sudah lewat: "28 Desember" di bulan Januari adalah tahun lalu */
    private function lewat(CarbonImmutable $kini, int $hari, int $bulan, ?int $tahun): CarbonImmutable
    {
        $x = CarbonImmutable::create($tahun ?? $kini->year, $bulan, $hari);

        return $tahun === null && $x->gt($kini) ? $x->subYearNoOverflow() : $x;
    }
}
