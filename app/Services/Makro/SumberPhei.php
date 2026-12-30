<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Imbal hasil SBN 1, 2, 3, dan 30 tahun dari kurva IGSYC di halaman HPW dan Imbal Hasil PHEI, terbit tiap sore hari kerja.
 * Sangkalan situsnya melarang publikasi ulang tanpa persetujuan tertulis PHEI, jadi baru jalan bila MAKRO_IZIN memuat "phei".
 * Tenor 5, 10, 15, dan 20 tahun tetap dari DJPPR, supaya riwayatnya satu cara hitung.
 */
class SumberPhei
{
    public const NAMA = 'PHEI';

    private const TENOR = [1 => 'sbn_1y', 2 => 'sbn_2y', 3 => 'sbn_3y', 30 => 'sbn_30y'];

    public static function tarik(): int|string
    {
        if (! Kesegaran::berizin('phei')) {
            return 'dilewati, menunggu izin tayang';
        }
        $html = Http::connectTimeout(5)->timeout(25)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AvenirResearch)'])->throw()->get('https://www.phei.co.id/Data/HPW-dan-Imbal-Hasil')->body();
        [$per, $kurva] = self::baca($html);
        if ($per > now('Asia/Jakarta')->toDateString()) {
            throw new \RuntimeException("tanggal tabelnya {$per}, sesudah hari ini");
        }
        $kemarin = self::kemarin($per);
        $isi = [];
        foreach (self::TENOR as $t => $k) {
            $lalu = MacroSeries::where('series_key', $k)->whereNotNull('value')->whereDate('as_of_date', '<', $per)->orderByDesc('as_of_date')->first(['as_of_date', 'value']);
            if ($lalu && abs($kurva[$t][0] - (float) $lalu->value) > 1.5) {
                throw new \RuntimeException("{$k} {$per} melompat dari {$lalu->value} ke {$kurva[$t][0]}, tidak dipakai");
            }
            $isi[$k] = [$per => $kurva[$t][0]];
            // Kolom Yesterday hanya mengisi hari yang memang belum punya angka.
            if ($kemarin && (! $lalu || $lalu->as_of_date->format('Y-m-d') < $kemarin)) {
                $isi[$k][$kemarin] = $kurva[$t][1];
            }
        }
        $n = 0;
        foreach ($isi as $k => $x) {
            $n += SumberResmi::tulisBanyak($k, $x, self::NAMA.' (IGSYC)');
        }

        return $n;
    }

    /** Halamannya tidak menulis tanggal kolom Yesterday. Dipakai hanya bila hari kerja sebelumnya juga hari bursa, jadi tidak ada libur di antaranya. */
    private static function kemarin(string $per): ?string
    {
        $t = strtotime($per.' UTC');
        $d = gmdate('Y-m-d', $t - (gmdate('N', $t) === '1' ? 3 : 1) * 86400);

        return DB::table('market_snapshots')->where('symbol_or_metric', 'IHSG')->where('value', '>', 0)->whereDate('date', $d)->exists() ? $d : null;
    }

    /** @return array{0: string, 1: array<int, array{0: float, 1: float}>} tanggal tabel, lalu tenor => [hari ini, sebelumnya] */
    public static function baca(string $html): array
    {
        $teks = html_entity_decode(preg_replace(['#<(script|style)\b.*?</\1>#is', '#<[^>]*>#'], ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $teks = (string) preg_replace('/[\s\x{00A0}]+/u', ' ', $teks);
        if (! preg_match('/Indonesia Government Securities Yield Curve per (\d{1,2})[- ](\p{L}{3})\p{L}*[- ](\d{4})(.*)$/u', $teks, $k) || ! preg_match('/Tenor Year Today Yesterday/i', $k[4])) {
            throw new \RuntimeException('tabel IGSYC tidak ditemukan');
        }
        $bulan = (SumberDjppr::BULAN + ['nop' => 11])[strtolower($k[2])] ?? 13;
        if (! checkdate($bulan, (int) $k[1], (int) $k[3]) || date('N', strtotime($per = sprintf('%04d-%02d-%02d', $k[3], $bulan, $k[1]))) > 5) {
            throw new \RuntimeException('tanggal tabel IGSYC tidak wajar');
        }
        preg_match_all('/(?<![\d.,])(\d{1,2})[.,](\d)\s(\d{1,2}[.,]\d{2,4})\s(\d{1,2}[.,]\d{2,4})(?![\d.,])/u', $k[4], $baris, PREG_SET_ORDER);
        $m = [];
        $lalu = -1.0;
        foreach ($baris as $b) {
            $t = (float) "{$b[1]}.{$b[2]}";
            // Tabel berikutnya di halaman yang sama mulai lagi dari tenor pendek.
            if ($t <= $lalu) {
                break;
            }
            $lalu = $t;
            if ($b[2] === '0') {
                $m[(int) $b[1]] = [round((float) str_replace(',', '.', $b[3]), 4), round((float) str_replace(',', '.', $b[4]), 4)];
            }
        }
        if (array_diff(range(1, 30), array_keys($m))) {
            throw new \RuntimeException('tenor di tabel IGSYC tidak lengkap');
        }

        return [$per, $m];
    }
}
