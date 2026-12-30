<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use App\Services\KunciApi;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Penutupan harian indeks saham dunia dan VIX dari satu penyedia, Financial Modeling Prep.
 * Baru jalan bila kunci FMP terisi dan sumbernya dinyalakan, karena menampilkan datanya di situs perlu perjanjian tayang dengan FMP.
 * Hang Seng TECH dan CSI 300 tidak ada di daftar indeks FMP. CSI 300 ditarik SumberCsi, Hang Seng TECH tetap diisi tim lewat Admin.
 */
class SumberIndeks
{
    public const NAMA = 'Financial Modeling Prep';

    /** Kunci di tabel => [simbol FMP, zona waktu bursa, jam tutup setempat] */
    private const SIMBOL = [
        'idx_spx' => ['^GSPC', 'America/New_York', '16:00'], 'idx_ixic' => ['^IXIC', 'America/New_York', '16:00'], 'idx_dji' => ['^DJI', 'America/New_York', '16:00'], 'vix' => ['^VIX', 'America/New_York', '16:15'],
        'idx_n225' => ['^N225', 'Asia/Tokyo', '15:30'], 'idx_ks11' => ['^KS11', 'Asia/Seoul', '15:30'], 'idx_hsi' => ['^HSI', 'Asia/Hong_Kong', '16:10'], 'idx_sti' => ['^STI', 'Asia/Singapore', '17:20'], 'idx_asx' => ['^AXJO', 'Australia/Sydney', '16:15'],
        'idx_sx5e' => ['^STOXX50E', 'Europe/Berlin', '17:50'], 'idx_sxxp' => ['^STOXX', 'Europe/Berlin', '17:50'], 'idx_dax' => ['^GDAXI', 'Europe/Berlin', '17:50'], 'idx_cac' => ['^FCHI', 'Europe/Paris', '17:50'], 'idx_ftse' => ['^FTSE', 'Europe/London', '16:40'],
    ];

    /** Angka hari berjalan baru dipakai sejam sesudah bursanya tutup. */
    private const JEDA_MENIT = 60;

    /** Rincian penarikan terakhir di proses ini, untuk ditampilkan di Admin. */
    public static array $rinci = [];

    /** FMP cuma menerima kuncinya di alamat, jadi alamatnya tidak boleh dicatat tanpa KunciApi::samarkan. */
    private static function ambil(string $simbol, string $dari, string $kunci): Response
    {
        return Http::connectTimeout(5)->timeout(12)->get('https://financialmodelingprep.com/stable/historical-price-eod/light', ['symbol' => $simbol, 'from' => $dari, 'to' => now()->toDateString(), 'apikey' => $kunci]);
    }

    /** Satu panggilan untuk tombol tes di Web Settings, Kunci API. */
    public static function coba(string $kunci): Response
    {
        return self::ambil('^GSPC', now()->subDays(10)->toDateString(), $kunci);
    }

    public static function nyala(): bool
    {
        return Kesegaran::berizin('fmp') && KunciApi::nilai('fmp') !== '';
    }

    public static function tarik(): int|string
    {
        self::$rinci = [];
        if (! self::nyala()) {
            return 'dilewati, kunci FMP belum diisi atau sumbernya belum dinyalakan';
        }
        $kunci = KunciApi::nilai('fmp');
        $acuan = json_decode(file_get_contents(resource_path('data-makro/internasional.json')), true, 512, JSON_THROW_ON_ERROR)['indeks'];
        $n = 0;
        $gagal = $luar = [];
        foreach (self::SIMBOL as $k => [$simbol, $zona, $tutup]) {
            try {
                // Mundur melewati baris terakhir, supaya hari yang bolong ikut terisi dan revisi ikut terbaca.
                $akhir = substr((string) MacroSeries::where('series_key', $k)->whereNotNull('value')->max('as_of_date'), 0, 10);
                $dari = gmdate('Y-m-d', max(now()->timestamp - 400 * 86400, min($akhir ? strtotime($akhir.' UTC') : 0, now()->timestamp) - 12 * 86400));
                $r = self::ambil($simbol, $dari, $kunci);
                // 402: simbolnya di luar paket langganan. Bukan gangguan, jadi seri lain tetap dianggap sehat.
                if ($r->status() === 402) {
                    $luar[] = $k;

                    continue;
                }
                if (! $r->successful()) {
                    throw new \RuntimeException('HTTP '.$r->status());
                }
                $isi = self::baca($r->json(), $simbol, $zona, $tutup, now()->timestamp);
                self::cocokkan($k, $isi, $acuan[substr($k, 4)] ?? null);
                $n += SumberResmi::tulisBanyak($k, $isi, self::NAMA." ({$simbol})");
            } catch (\Throwable $e) {
                $gagal[] = $k;
                Log::warning("Sumber makro FMP {$simbol} gagal: ".mb_substr(KunciApi::samarkan($e->getMessage(), $kunci), 0, 200));
            }
        }

        self::$rinci = ['luar' => $luar, 'gagal' => $gagal, 'masuk' => $n];
        if ($luar) {
            Log::info('Sumber makro FMP: di luar paket langganan '.implode(', ', $luar));
        }
        if (count($luar) === count(self::SIMBOL)) {
            return 'gagal: semua indeks di luar paket langganan';
        }

        return $gagal ? 'gagal: '.implode(', ', $gagal) : $n;
    }

    /** @return array<string, float> tanggal bursa => penutupan. Hari yang bursanya belum tutup dan akhir pekan dibuang. */
    public static function baca(mixed $isi, string $simbol, string $zona, string $tutup, int $kini): array
    {
        $m = [];
        foreach (is_array($isi) ? $isi : [] as $x) {
            $d = is_array($x) ? (string) ($x['date'] ?? '') : '';
            $v = $x['price'] ?? null;
            if (($x['symbol'] ?? null) !== $simbol || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || ! is_numeric($v) || $v <= 0 || date('N', strtotime($d)) > 5) {
                continue;
            }
            if ((new \DateTimeImmutable("{$d} {$tutup}", new \DateTimeZone($zona)))->getTimestamp() + self::JEDA_MENIT * 60 <= $kini) {
                $m[$d] = round((float) $v, 2);
            }
        }
        if (! $m) {
            throw new \RuntimeException('tidak ada penutupan yang terbaca');
        }
        ksort($m);

        return $m;
    }

    /** Pakai hanya bila penutupan yang sudah kita ketahui cocok, supaya simbol yang keliru tidak pernah masuk. */
    public static function cocokkan(string $k, array $m, ?array $acuan): void
    {
        $lalu = null;
        foreach ($m as $d => $v) {
            if ($k !== 'vix' && $lalu && abs($v / $lalu - 1) > 0.25) {
                throw new \RuntimeException("{$k} {$d} melompat dari {$lalu} ke {$v}, tidak dipakai");
            }
            $lalu = $v;
        }
        $v = $m[$acuan['per'] ?? ''] ?? null;
        if ($v && abs($v / $acuan['nilai'] - 1) > 0.005) {
            throw new \RuntimeException("{$k} {$acuan['per']} {$v} tidak cocok dengan {$acuan['nilai']}, tidak dipakai");
        }
    }
}
