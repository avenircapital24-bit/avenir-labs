<?php

namespace App\Services\Pasar;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Daftar pemegang saham 1% ke atas dari berkas KSEI yang ikut di kode (public/data/ownership-data.json, periode 29 Mei 2026).
 * Cuma cadangan: dipakai kalau snapshot kepemilikan emitennya tidak ada. Tanggalnya selalu ikut dikirim.
 */
class PemegangBawaan
{
    /** @return array{asof: string, holders: list<array{n: string, p: float, s: int, c: string, f: int}>}|null */
    public function untuk(string $kode): ?array
    {
        $berkas = public_path('data/ownership-data.json');
        $d = is_file($berkas) ? json_decode((string) file_get_contents($berkas), true) : null;
        $tanggal = $d['stats']['latestDate'] ?? null;
        $milik = fn (string $x) => array_values(array_filter($d[$x] ?? [], fn ($e) => $e['ticker'] === $kode));
        if (! $tanggal || ! $baris = $milik('edges')) {
            return null;
        }
        $jenis = array_filter(array_unique(array_column($d['edges'], 'classification')));
        $baris = self::betulkan($baris, $jenis, array_filter($milik('changes'), fn ($x) => $x['prevShares'] > 0 && $x['latestShares'] === 0));
        if (! $baris) {
            return null;
        }
        usort($baris, fn ($a, $b) => $b['p'] <=> $a['p']);

        return ['asof' => Carbon::parse($tanggal)->toDateString(), 'holders' => $baris];
    }

    /**
     * Di beberapa emiten, termasuk SIDO, kolom berkasnya bergeser: nama pemegangnya berisi jenis investor ("Corporate"), dan semua
     * pemegang sejenis terjumlah jadi satu baris. Pemegang aslinya tercatat keluar di bulan yang sama. Jadi baris itu dikembalikan ke
     * pemegang yang jumlah lembarnya persis sama, atau yang namanya menempel di nama emiten. Kalau tidak ketemu, emitennya tidak ditampilkan.
     */
    private static function betulkan(array $baris, array $jenis, array $keluar): ?array
    {
        $hasil = [];
        foreach ($baris as $b) {
            if ($b['classification'] !== '' || ! in_array($b['investor'], $jenis, true)) {
                $hasil[] = self::pemegang($b['investor'], $b['pct'], $b['shares'], $b['classification'], $b['local_foreign']);

                continue;
            }
            if ($cocok = self::jumlahPersis($keluar, $b['shares'])) {
                foreach ($cocok as $k) {
                    $hasil[] = self::pemegang($k['investor'], $k['prevPct'], $k['prevShares'], $k['classification'] ?: $b['investor'], $k['localForeign']);
                }
            } elseif (count($cocok = array_filter($keluar, fn ($k) => Str::endsWith(Str::upper($b['issuer']), ' '.Str::upper($k['investor'])))) === 1) {
                $hasil[] = self::pemegang(reset($cocok)['investor'], $b['pct'], $b['shares'], $b['investor'], $b['local_foreign']);
            } else {
                return null;
            }
            $keluar = array_diff_key($keluar, $cocok);
        }

        return $hasil;
    }

    /** Kumpulan pemegang yang jumlah lembarnya persis $lembar */
    private static function jumlahPersis(array $keluar, int $lembar): array
    {
        if (! $keluar || $lembar <= 0) {
            return [];
        }
        $k = array_key_first($keluar);
        $sisa = array_diff_key($keluar, [$k => 1]);
        if ($keluar[$k]['prevShares'] === $lembar) {
            return [$k => $keluar[$k]];
        }
        if ($x = self::jumlahPersis($sisa, $lembar - $keluar[$k]['prevShares'])) {
            return [$k => $keluar[$k]] + $x;
        }

        return self::jumlahPersis($sisa, $lembar);
    }

    private static function pemegang(string $nama, float $persen, int $lembar, string $jenis, string $asal): array
    {
        return ['n' => $nama, 'p' => $persen, 's' => $lembar, 'c' => $jenis ?: 'Corporate', 'f' => $asal === 'F' ? 1 : 0];
    }
}
