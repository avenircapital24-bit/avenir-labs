<?php

namespace App\Services\Makro;

use App\Models\MacroSeries;
use Illuminate\Support\Facades\Http;

/**
 * Penutupan CSI 300 dari halaman indeks China Securities Index sendiri, tanpa akun.
 * Catatan lisensinya melarang penyebaran tanpa persetujuan CSI, jadi baru jalan bila MAKRO_IZIN memuat "csi".
 */
class SumberCsi
{
    public const NAMA = 'China Securities Index';

    private const SERI = 'idx_csi';

    public static function tarik(): int|string
    {
        if (! Kesegaran::berizin('csi')) {
            return 'dilewati, menunggu izin tayang';
        }
        $kini = now()->timestamp;
        $ada = MacroSeries::where('series_key', self::SERI)->whereNotNull('value')->orderByDesc('as_of_date')->limit(30)->get(['as_of_date', 'value'])
            ->mapWithKeys(fn ($x) => [$x->as_of_date->format('Y-m-d') => (float) $x->value])->all();
        $dari = gmdate('Ymd', max($kini - 400 * 86400, min($ada ? strtotime(max(array_keys($ada)).' UTC') : 0, $kini) - 12 * 86400));
        $isi = self::baca(Http::connectTimeout(5)->timeout(20)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AvenirResearch)', 'Referer' => 'https://www.csindex.com.cn/'])->throw()
            ->get('https://www.csindex.com.cn/csindex-home/perf/index-perf', ['indexCode' => '000300', 'startDate' => $dari, 'endDate' => now('Asia/Shanghai')->format('Ymd')])->json(), $kini);
        foreach (array_intersect_key($isi, $ada) as $d => $v) {
            if (abs($v / $ada[$d] - 1) > 0.005) {
                throw new \RuntimeException("{$d} {$v} tidak cocok dengan {$ada[$d]}, tidak dipakai");
            }
        }
        SumberIndeks::cocokkan(self::SERI, $isi, null);

        return SumberResmi::tulisBanyak(self::SERI, $isi, self::NAMA);
    }

    /** @return array<string, float> tanggal => penutupan. Hari ini baru dipakai sejam sesudah bursanya tutup pukul 15.00. */
    public static function baca(mixed $isi, int $kini): array
    {
        if (! is_array($isi) || (string) ($isi['code'] ?? '') !== '200' || ! is_array($isi['data'] ?? null)) {
            throw new \RuntimeException('jawabannya tidak dikenali');
        }
        $m = [];
        foreach ($isi['data'] as $x) {
            if (is_array($x) && ($x['indexCode'] ?? '') === '000300' && preg_match('/^(\d{4})-?(\d{2})-?(\d{2})$/', (string) ($x['tradeDate'] ?? ''), $t) && checkdate((int) $t[2], (int) $t[3], (int) $t[1]) && is_numeric($x['close'] ?? null) && $x['close'] > 0
                && (new \DateTimeImmutable("{$t[1]}-{$t[2]}-{$t[3]} 16:00", new \DateTimeZone('Asia/Shanghai')))->getTimestamp() <= $kini) {
                $m["{$t[1]}-{$t[2]}-{$t[3]}"] = round((float) $x['close'], 2);
            }
        }
        if (! $m) {
            throw new \RuntimeException('tidak ada penutupan yang terbaca');
        }
        ksort($m);

        return $m;
    }
}
