<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Smalot\PdfParser\Parser;

/**
 * Imbal hasil SUN seri acuan 5, 10, 15, dan 20 tahun dari Daftar Kuotasi Harga SUN Seri Benchmark, DJPPR Kementerian Keuangan.
 * Datanya harian, berkasnya diperbarui sepekan sekali. Prasyarat situs DJPPR meminta izin untuk pemakaian komersial, jadi baru jalan bila MAKRO_IZIN memuat "djppr".
 */
class SumberDjppr
{
    private const HALAMAN = 'https://api-djppr.kemenkeu.go.id/web/api/v1/page?url=daftarkuotasihargasbnseribenchmarkmingguan';

    private const BERKAS = '#^https://api-djppr\.kemenkeu\.go\.id/web/api/v1/media/[0-9A-F-]{36}$#i';

    private const BULAN = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'mei' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'agu' => 8, 'agt' => 8, 'sep' => 9, 'oct' => 10, 'okt' => 10, 'nov' => 11, 'dec' => 12, 'des' => 12];

    private const TENOR = [5 => 'sbn_5y', 10 => 'sbn_10y', 15 => 'sbn_15y', 20 => 'sbn_20y'];

    public static function tarik(): int|string
    {
        if (! Kesegaran::berizin('djppr')) {
            return 'dilewati, menunggu izin tayang';
        }
        $http = fn (string $u) => Http::connectTimeout(5)->timeout(25)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AvenirResearch)'])->throw()->get($u);
        $berkas = self::berkas((array) $http(self::HALAMAN)->json());
        // Awal Januari berkas tahun barunya bisa belum ada, dan pekan terakhir Desember baru masuk ke berkas tahun lalu.
        $tahun = now('Asia/Jakarta')->year;
        $perlu = array_filter(now('Asia/Jakarta')->dayOfYear <= 20 ? [$tahun - 1, $tahun] : [$tahun], fn ($t) => isset($berkas[$t]));
        if (! $perlu) {
            throw new \RuntimeException('berkas kuotasi tahun ini tidak ada di halamannya');
        }
        $n = 0;
        foreach ($perlu as $t) {
            $tanda = 'makro:djppr:'.$t;
            if (Cache::get($tanda) === $berkas[$t]) {
                continue;
            }
            $isi = $http($berkas[$t])->body();
            if (! str_starts_with($isi, '%PDF') || strlen($isi) > 8_000_000) {
                throw new \RuntimeException("berkas {$t} bukan PDF yang wajar");
            }
            $m = self::baca((new Parser)->parseContent($isi)->getText(), $t);
            self::periksa($m);
            $sejak = now()->subDays(60)->toDateString();
            foreach ($m as $k => $v) {
                $n += SumberResmi::tulisBanyak($k, array_filter($v, fn ($d) => $d >= $sejak, ARRAY_FILTER_USE_KEY), 'DJPPR Kementerian Keuangan');
            }
            Cache::forever($tanda, $berkas[$t]);
        }

        return $n;
    }

    /** @return array<int, string> tahun => alamat berkas SUN terbaru di halaman DJPPR */
    public static function berkas(array $isi): array
    {
        $r = [];
        $cari = function ($x) use (&$cari, &$r) {
            if (! is_array($x)) {
                return;
            }
            if (preg_match('/^\s*Daftar Kuotasi Harga SUN Seri Benchmark (\d{4})\s*$/', (string) (is_string($x['@judul'] ?? null) ? $x['@judul'] : ''), $t) && preg_match(self::BERKAS, $u = trim((string) ($x['@link'] ?? '')))) {
                $r[(int) $t[1]] ??= $u;
            }
            array_walk($x, $cari);
        };
        $cari(json_decode((string) ($isi['Data']['PageContentLive'] ?? ''), true));

        return $r;
    }

    /** Baris "23-Dec-26 92.45 8.02% 89.73 8.09% ...": tanggal, lalu harga dan imbal hasil tiap seri. @return array<string, array<string, float>> kunci => tanggal => persen */
    public static function baca(string $teks, int $tahun): array
    {
        $teks = preg_replace('/\s+/u', ' ', $teks);
        $angka = '\s*\d{2,3}[.,]\d{1,3}\s*\d{1,2}[.,]\d{1,3}\s*%';
        if (! preg_match_all("/(?<!\d)(\d{1,2})[- ]([A-Za-z]{3})[a-z]*[- ](\d{4}|\d{2})((?:{$angka}){2,6})/u", $teks, $baris, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            throw new \RuntimeException('tidak ada baris kuotasi yang terbaca');
        }
        // Tenor dibaca dari kepala tabel, karena serinya diganti tiap tahun.
        preg_match_all('/(?<![\d.,])(\d{1,2}) ?(?:Y|T|Tahun|Years?)\b/u', substr($teks, 0, $baris[0][0][1]), $kepala);
        $tenor = array_values(array_unique(array_map('intval', $kepala[1])));
        $m = [];
        foreach ($baris as $b) {
            $bulan = self::BULAN[strtolower($b[2][0])] ?? 0;
            $d = sprintf('%04d-%02d-%02d', strlen($b[3][0]) === 2 ? 2000 + (int) $b[3][0] : $b[3][0], $bulan, $b[1][0]);
            preg_match_all('/(\d{1,2}[.,]\d{1,3})\s*%/', $b[4][0], $v);
            if (count($v[1]) !== count($tenor) || (int) substr($d, 0, 4) !== $tahun || ! checkdate($bulan ?: 13, (int) $b[1][0], $tahun)) {
                throw new \RuntimeException("baris {$d} tidak sesuai kepala tabelnya");
            }
            foreach ($tenor as $i => $t) {
                if (isset(self::TENOR[$t])) {
                    $m[self::TENOR[$t]][$d] = (float) str_replace(',', '.', $v[1][$i]);
                }
            }
        }
        if (! isset($m['sbn_10y'])) {
            throw new \RuntimeException('kolom 10 tahun tidak ditemukan');
        }

        return array_map(function ($x) {
            ksort($x);

            return $x;
        }, $m);
    }

    /** Harus cocok dengan riwayat DJPPR yang sudah ada di repo, dan tidak melompat. Kalau tidak, berkasnya tidak dipakai sama sekali. */
    public static function periksa(array $m): void
    {
        foreach (Simpanan::sbn() as $k => $lama) {
            $uji = array_intersect_key($m[$k] ?? [], $lama);
            $cocok = array_filter($uji, fn ($v, $d) => abs($v - $lama[$d]) <= 0.011, ARRAY_FILTER_USE_BOTH);
            if ($uji && count($cocok) < 0.9 * count($uji)) {
                throw new \RuntimeException("{$k}: ".count($cocok).' dari '.count($uji).' hari cocok dengan riwayat, tidak dipakai');
            }
        }
        foreach ($m as $k => $x) {
            $awal = array_key_first($x);
            $lalu = MacroSeries::where('series_key', $k)->whereNotNull('value')->whereDate('as_of_date', '<', $awal)->orderByDesc('as_of_date')->value('value');
            foreach ($x as $d => $v) {
                if ($lalu && abs($v - $lalu) > 1) {
                    throw new \RuntimeException("{$k} {$d} melompat dari {$lalu} ke {$v}, tidak dipakai");
                }
                $lalu = $v;
            }
        }
    }
}
