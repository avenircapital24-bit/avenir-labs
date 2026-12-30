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

    /** Nama utuh atau singkatan bakunya saja, supaya "market", "jangan", dan "sepi" tidak terbaca bulan. Yang dipakai tiga huruf awalnya. */
    private const NAMA_BULAN = '(?:jan(?:uari|uary)?|feb(?:ruari|ruary)?|mar(?:et|ch)?|apr(?:il)?|mei|may|jun[ie]?|jul[iy]?|agu(?:stus|s)?|ag[st]t?|aug(?:ust)?|sep(?:tember|t)?|okt(?:ober)?|oct(?:ober)?|nov(?:ember)?|des(?:ember)?|dec(?:ember)?)';

    private const NAMA_HARI = "(?:ahad|senin|selasa|rabu|kamis|jum'?at|sabtu|sunday|monday|tuesday|wednesday|thursday|friday|saturday)";

    private const BULAN = ['ags' => 8, 'agt' => 8, 'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];

    private const ANGKA = ['satu' => 1, 'dua' => 2, 'tiga' => 3, 'empat' => 4, 'lima' => 5, 'enam' => 6, 'tujuh' => 7, 'delapan' => 8, 'sembilan' => 9, 'sepuluh' => 10];

    private bool $utuh = false; // rentangnya terbaca dari kedua ujungnya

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

    /** @return ?array{dari: string, sampai: string, sesi: int, nama: string, catatan: ?string, terbaca: bool} terbaca: ada keterangan waktunya. null kalau belum ada harga sama sekali */
    public function baca(?string $teks): ?array
    {
        if (! $sesi = $this->sesi()) {
            return null;
        }
        $t = mb_strtolower(trim((string) $teks));
        $this->utuh = false;
        $x = $this->minta($t, $sesi);
        [$a, $b] = $x ?? [end($sesi), end($sesi)];
        $kini = now()->toDateString();
        $ada = array_values(array_filter($sesi, fn ($t) => $t >= $a && $t <= $b));
        if (! $ada) {
            $ada = array_slice(array_filter($sesi, fn ($t) => $t < $a), -1) ?: [$sesi[0]];
            $catatan = ($a === $b ? DataAvenir::tanggal($a) : 'Rentang itu').' tidak ada data bursanya, jadi dipakai hari bursa terdekat, '.DataAvenir::tanggal($ada[0]).'.';
        } elseif ($a !== $b && $a < $sesi[0]) {
            $catatan = 'Data hariannya baru dibaca sejak '.DataAvenir::tanggal($sesi[0]).'.';
        }
        [$dari, $sampai] = [$ada[0], end($ada)];
        if (! isset($catatan)) {
            $catatan = match (true) {
                ! $this->utuh && self::adaRentang($t, $a === $b) => 'Rentang waktunya tidak terbaca utuh, jadi yang dipakai '.($dari === $sampai ? 'cuma ' : DataAvenir::tanggal($dari).' sampai ').DataAvenir::tanggal($sampai).'.',
                preg_match('/\b(?:depan|besok|mendatang)\b/u', $t) && preg_match('/\b(?:'.self::NAMA_HARI.'|minggu|pekan|bulan|tahun|besok)\b/u', $t) => 'Yang belum terjadi tidak ada datanya, jadi dipakai '.DataAvenir::tanggal($sampai).'.',
                $sampai < $kini && $a === $b && preg_match('/\b(?:hari ini|today|barusan|tadi)\b/u', $t) => 'Data hari ini belum ada, jadi dipakai hari bursa terakhir, '.DataAvenir::tanggal($sampai).'.',
                $b > $kini => 'Rentangnya belum selesai, jadi baru sampai '.DataAvenir::tanggal($sampai).'.',
                $x === null && $t !== '' => 'Waktunya tidak terbaca, jadi dipakai sesi terakhir.',
                default => null,
            };
        }
        $hari = fn (string $t) => CarbonImmutable::parse($t)->locale('id')->translatedFormat('l, j M Y');

        return ['dari' => $dari, 'sampai' => $sampai, 'sesi' => count($ada), 'nama' => $dari === $sampai ? $hari($sampai) : DataAvenir::tanggal($dari).' sampai '.DataAvenir::tanggal($sampai),
            'catatan' => $catatan, 'terbaca' => $x !== null || ($t !== '' && $catatan !== 'Waktunya tidak terbaca, jadi dipakai sesi terakhir.')];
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
        if ($x = $this->dariSampai($t, $kini, $sesi)) {
            $this->utuh = true;

            return $x;
        }
        if (preg_match('/\b(\d{1,2})[\/-](\d{1,2})(?:[\/-](\d{4}))?\b/', $t, $m) && checkdate((int) $m[2], (int) $m[1], (int) ($m[3] ?? 2024))) {
            return $satu($this->lewat($kini, (int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : null));
        }
        if (preg_match('/\b(\d{1,2}) ('.self::NAMA_BULAN.')\b(?: (\d{4}))?/u', $t, $m) && checkdate(self::bulan($m[2]), (int) $m[1], (int) ($m[3] ?? 2024))) {
            return $satu($this->lewat($kini, (int) $m[1], self::bulan($m[2]), isset($m[3]) ? (int) $m[3] : null));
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
        if (preg_match('/\\b('.self::NAMA_HARI.')\b/u', $t, $m)) {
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
        if (preg_match('/\b('.self::NAMA_BULAN.')\b(?: (\d{4}))?/u', $t, $m)) {
            $x = $this->lewat($kini, 1, self::bulan($m[1]), isset($m[2]) ? (int) $m[2] : null);

            return [$x->toDateString(), $x->endOfMonth()->toDateString()];
        }

        return null;
    }

    private static function bulan(string $x): int
    {
        return self::BULAN[substr($x, 0, 3)];
    }

    /** Satu ujung rentang: tanggal, hari, bulan, atau "hari ini" */
    private static function ujung(): string
    {
        return '(?:(?:hari|tanggal|tgl|bulan) )?(?:hari ini|sekarang|kemarin|akhir tahun|\d{1,2}[\/-]\d{1,2}(?:[\/-]\d{4})?|\d{1,2}(?: '.self::NAMA_BULAN.'\b(?: \d{4}\b)?)?|'.self::NAMA_BULAN.'\b(?: \d{4}\b)?|'.self::NAMA_HARI.'\b(?: (?:minggu )?(?:lalu|kemarin|ini)\b)?)';
    }

    /** Ada kata rentang yang menempel ke keterangan waktu. "PER antara 5 dan 10" bukan. */
    private static function adaRentang(string $t, bool $sejak): bool
    {
        $waktu = '(?:'.self::NAMA_BULAN.'|'.self::NAMA_HARI.'|minggu|pekan|bulan|tahun|kemarin|hari ini|\d{1,2}[\/-]\d{1,2}|tanggal|tgl)';
        $kata = '(?:sampai|hingga|antara|s\/d|sd|until|till|between'.($sejak ? '|sejak|semenjak' : '').')';

        return preg_match("/\\b$kata\\b(?: \\d{1,2}(?: dan \\d{1,2})?)? $waktu\\b|\\b$waktu\\b(?: (?:\\d{4}|lalu|kemarin))? $kata\\b/u", $t) === 1;
    }

    /**
     * "1 sampai 15 Desember", "antara 21 dan 23 Desember", "Senin sampai Rabu minggu lalu", "Oktober sampai Desember", "sejak 1 Desember".
     *
     * @return ?array{string, string}
     */
    private function dariSampai(string $t, CarbonImmutable $kini, array $sesi): ?array
    {
        if (preg_match('/\b(?:sejak|semenjak|mulai|dari|since) ((?:minggu|bulan|tahun) (?:lalu|kemarin))\b(?! (?:sampai|hingga))/u', $t, $m)) {
            return [$this->minta($m[1], $sesi)[0], $kini->toDateString()];
        }
        $u = self::ujung();
        if (preg_match("/(?<![\\d\/-])(antara |between )?($u)(?: ?(?:-|–|—|s\/d) ?| (?:sampai(?: dengan)?|sd|s\.d\.?|hingga|until|till|to|ke) | (dan|and|sama) )($u)(?![\\d\/-])/u", $t, $m) && ($m[3] === '' || $m[1] !== '')) {
            [$kiri, $kanan] = [trim($m[2]), trim($m[4])];
        } elseif (preg_match("/\\b(?:sejak|semenjak|mulai(?: dari)?|dari|since|from) ($u)(?![\\d\/-])(?! (?:sampai|hingga|ke|terakhir|hari|sesi|minggu|bulan|tahun))/u", $t, $m)) {
            [$kiri, $kanan] = [trim($m[1]), 'hari ini'];
        } else {
            return null;
        }
        [$a, $b] = [$this->pecah($kiri), $this->pecah($kanan)];
        // Angka saja meminjam bulan dari ujung satunya. Dua-duanya angka saja berarti bukan tanggal.
        if (isset($a['d']) && ! isset($a['m'])) {
            $a = isset($b['m'], $b['d']) ? ['d' => $a['d'], 'm' => $b['m'], 'y' => $b['y']] : null;
        } elseif (isset($b['d']) && ! isset($b['m'])) {
            $b = isset($a['m'], $a['d']) ? ['d' => $b['d'], 'm' => $a['m'], 'y' => $a['y']] : null;
        }
        if (! $a || ! $b) {
            return null;
        }
        if (isset($a['h']) || isset($b['h'])) {
            return $this->antarHari($kiri, $kanan, $a, $b, $kini, $sesi);
        }
        $buat = fn (array $x, int $y, bool $akhir) => ! isset($x['d']) ? ($akhir ? CarbonImmutable::create($y, $x['m'], 1)->endOfMonth()->startOfDay() : CarbonImmutable::create($y, $x['m'], 1))
            : (checkdate($x['m'], $x['d'], $y) ? CarbonImmutable::create($y, $x['m'], $x['d']) : null);
        $relatif = fn (array $x) => $x['r'] === 'kemarin' ? $kini->subDay() : ($x['r'] === 'akhir tahun' ? $kini->endOfYear()->startOfDay() : $kini);
        // Tanpa tahun: ujung kiri yang terakhir sudah lewat, ujung kanan yang pertama sesudahnya
        $akhir = isset($b['r']) ? $relatif($b) : (isset($b['y']) ? $buat($b, $b['y'], true) : null);
        if (isset($b['y']) && ! $akhir) {
            return null;
        }
        $awal = isset($a['r']) ? $relatif($a) : (isset($a['y']) ? $buat($a, $a['y'], false) : null);
        for ($y = ($akhir ?? $kini)->year; ! $awal && $y > ($akhir ?? $kini)->year - 5; $y--) {
            $x = $buat($a, $y, false);
            $awal = $x && $x->lte($akhir ?? $kini) ? $x : null;
        }
        for ($y = $awal?->year; $awal && ! $akhir && $y < $awal->year + 5; $y++) {
            $x = $buat($b, $y, true);
            $akhir = $x && $x->gte($awal) ? $x : null;
        }

        return $awal && $akhir ? [min($awal, $akhir)->toDateString(), max($awal, $akhir)->toDateString()] : null;
    }

    /** @return ?array{d?: int, m?: int, y?: ?int, h?: int, r?: string} */
    private function pecah(string $x): ?array
    {
        $x = preg_replace('/^(?:hari|tanggal|tgl|bulan) (?!ini)/u', '', $x);
        if (preg_match('/^(\d{1,2})[\/-](\d{1,2})(?:[\/-](\d{4}))?$/', $x, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) ($m[3] ?? 2024)) ? ['d' => (int) $m[1], 'm' => (int) $m[2], 'y' => isset($m[3]) ? (int) $m[3] : null] : null;
        }
        if (preg_match('/^(\d{1,2})(?: ('.self::NAMA_BULAN.')(?: (\d{4}))?)?$/u', $x, $m)) {
            return isset($m[2]) ? (checkdate(self::bulan($m[2]), (int) $m[1], (int) ($m[3] ?? 2024)) ? ['d' => (int) $m[1], 'm' => self::bulan($m[2]), 'y' => isset($m[3]) ? (int) $m[3] : null] : null) : ['d' => (int) $m[1]];
        }
        if (preg_match('/^('.self::NAMA_BULAN.')(?: (\d{4}))?$/u', $x, $m)) {
            return ['m' => self::bulan($m[1]), 'y' => isset($m[2]) ? (int) $m[2] : null];
        }

        return preg_match('/^('.self::NAMA_HARI.')/u', $x, $m) ? ['h' => self::HARI[$m[1]]] : ['r' => $x === 'sekarang' ? 'hari ini' : $x];
    }

    /** "Senin sampai Rabu minggu lalu": keterangan minggunya berlaku untuk dua-duanya, dan kiri selalu sebelum kanan */
    private function antarHari(string $kiri, string $kanan, array $a, array $b, CarbonImmutable $kini, array $sesi): ?array
    {
        $satu = fn (string $x) => ($r = $this->minta($x, $sesi)) ? CarbonImmutable::parse($r[1]) : null;
        $akhir = ($b['r'] ?? null) === 'hari ini' ? $kini : $satu($kanan);
        if (! $akhir) {
            return null;
        }
        if (isset($a['h'], $b['h']) && ! str_contains($kiri, ' ')) {
            $awal = $akhir->subDays(($b['h'] - $a['h'] + 7) % 7);
        } else {
            $awal = isset($a['m'], $a['d']) || isset($a['r']) || isset($a['h']) ? $satu($kiri) : null;
        }

        return $awal ? [min($awal, $akhir)->toDateString(), max($awal, $akhir)->toDateString()] : null;
    }

    /** Tanpa tahun berarti yang terakhir sudah lewat: "28 Desember" di bulan Januari adalah tahun lalu */
    private function lewat(CarbonImmutable $kini, int $hari, int $bulan, ?int $tahun): CarbonImmutable
    {
        $x = CarbonImmutable::create($tahun ?? $kini->year, $bulan, $hari);

        return $tahun === null && $x->gt($kini) ? $x->subYearNoOverflow() : $x;
    }
}
