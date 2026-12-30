<?php

namespace App\Services\LaporanKeuangan;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pendapatan per jenis dari catatan xlsx IDX (lembar "Revenue By Type", atau "Interest and Sharia Income" untuk bank), kumulatif sejak awal tahun.
 *
 * Asuransi, pembiayaan, dan sekuritas tidak punya lembar ini. Jenis pendapatannya sudah menjadi akun sendiri di laba rugi.
 */
class RincianPendapatan
{
    public const COCOK = 'cocok';

    /**
     * @param  array<string, mixed>  $catatan  hasil "notes" dari pembaca xlsx
     * @param  array<string, float|null>  $labaRugi  kunci akun laba rugi => angka periode berjalan, seperti tertulis di file
     * @return array{hasil: string, lembar: ?string, jenis: list<array{nama: string, nilai: float}>, total: ?float, pendapatan: ?float}
     */
    public static function susun(array $catatan, array $labaRugi): array
    {
        $bank = isset($catatan['pendapatan_bunga']);
        $pendapatan = $bank
            ? self::jumlahkan($labaRugi, ['pendapatan_bunga', 'pendapatan_pengelolaan_dana_oleh_bank_sebagai_mudharib'])
            : self::jumlahkan($labaRugi, ['penjualan_dan_pendapatan_usaha']);
        $calon = $bank ? ['pendapatan_bunga'] : ['pendapatan_jenis', 'pendapatan_sumber'];
        $terbaik = null;
        foreach ($calon as $k) {
            if (!isset($catatan[$k])) {
                continue;
            }
            $jenis = $bank ? self::bunga($catatan[$k]['berjalan']) : self::jenis($catatan[$k]['berjalan']);
            $total = $jenis ? array_sum(array_column($jenis, 'nilai')) : null;
            $hasil = match (true) {
                !$jenis => 'lembar kosong',
                $pendapatan === null => 'pendapatan tidak ada',
                // Selisih pembulatan tiap baris, dan paling banyak seperseribu dari pendapatannya.
                abs($total - $pendapatan) <= max(count($jenis), abs($pendapatan) * 1e-3) => self::COCOK,
                default => 'jumlahnya beda',
            };
            $ini = ['hasil' => $hasil, 'lembar' => $catatan[$k]['lembar'], 'jenis' => $jenis, 'total' => $total, 'pendapatan' => $pendapatan];
            if ($hasil === self::COCOK) {
                return $ini;
            }
            $terbaik = $terbaik && $terbaik['jenis'] ? $terbaik : $ini;
        }

        return $terbaik ?? ['hasil' => 'tidak ada lembarnya', 'lembar' => null, 'jenis' => [], 'total' => null, 'pendapatan' => $pendapatan];
    }

    private static function jumlahkan(array $labaRugi, array $kunci): ?float
    {
        $ada = array_filter(array_intersect_key($labaRugi, array_flip($kunci)), fn ($v) => $v !== null);

        return $ada ? (float) array_sum($ada) : null;
    }

    /**
     * Baris rinci ("Pendapatan dari jasa 1") diikuti jumlah kategorinya ("Pendapatan dari jasa"), lalu jumlah semuanya ("Tipe pendapatan").
     * Yang dipakai baris rincinya. Kategorinya dipakai kalau rinciannya tidak diisi, tidak diberi nama, atau tidak pas dengan jumlahnya, jadi tidak ada yang dihitung dua kali.
     */
    private static function jenis(array $baris): array
    {
        $hasil = $rinci = [];
        $tutup = function (?string $kategori, ?float $jumlah) use (&$hasil, &$rinci) {
            $bernama = array_filter($rinci, fn ($r) => $r['nama'] !== null);
            $total = array_sum(array_column($rinci, 'nilai'));
            $jumlah ??= $total;
            if ($bernama && abs($total - $jumlah) <= max(count($rinci), abs($jumlah) * 1e-3)) {
                $sisa = $total - array_sum(array_column($bernama, 'nilai'));
                $hasil = array_merge($hasil, array_values($bernama), $sisa != 0 ? [['nama' => 'Lainnya', 'nilai' => $sisa]] : []);
            } elseif ($jumlah != 0) {
                $hasil[] = ['nama' => $kategori ?? 'Pendapatan', 'nilai' => $jumlah];
            }
            $rinci = [];
        };
        $kelompok = null;
        foreach ($baris as [, $label, $nama, $nilai]) {
            if (preg_match('/^(tipe|sumber|jumlah|total)\b/iu', $label)) {
                // Laporan yang hanya mengisi jumlah seluruhnya tidak punya rincian.
                continue;
            }
            $lainnya = (bool) preg_match('/lainnya$/iu', $label);
            if ($lainnya || preg_match('/\d+$/', $label)) {
                $induk = trim(preg_replace('/\s*(\d+|lainnya)$/iu', '', $label));
                $induk = str_contains($induk, ' dari ') ? $induk : preg_replace('/^Pendapatan /u', 'Pendapatan dari ', $induk);
                if ($rinci && $kelompok !== $induk) {
                    $tutup($kelompok, null);
                }
                $kelompok = $induk;
                $rinci[] = ['nama' => self::rapikan($nama) ?? ($lainnya ? $label : null), 'nilai' => (float) $nilai];
            } else {
                $tutup($label, (float) $nilai);
                $kelompok = null;
            }
        }
        if ($rinci) {
            $tutup($kelompok, null);
        }

        return $hasil;
    }

    private static function bunga(array $baris): array
    {
        $hasil = $rinci = [];
        foreach ($baris as [, $label, , $nilai]) {
            if (preg_match('/^subjumlah/iu', $label)) {
                $syariah = (bool) preg_match('/syariah/iu', $label);
                $total = array_sum(array_column($rinci, 'nilai'));
                if ($rinci && abs($total - $nilai) <= max(count($rinci), abs($nilai) * 1e-3)) {
                    $hasil = array_merge($hasil, array_map(fn ($r) => ['nama' => preg_match('/^lain-lain$/iu', $r['nama']) ? ($syariah ? 'Pendapatan syariah lainnya' : 'Pendapatan bunga lainnya') : $r['nama']] + $r, $rinci));
                } elseif ($nilai != 0) {
                    $hasil[] = ['nama' => $syariah ? 'Pendapatan syariah' : 'Pendapatan bunga', 'nilai' => (float) $nilai];
                }
                $rinci = [];
            } elseif (!preg_match('/^jumlah/iu', $label)) {
                $rinci[] = ['nama' => $label, 'nilai' => (float) $nilai];
            }
        }

        return array_merge($hasil, $rinci);
    }

    private static function rapikan(?string $nama): ?string
    {
        $nama = trim(preg_replace('/\s+/u', ' ', (string) $nama));

        return preg_match('/\pL/u', $nama) ? mb_substr($nama, 0, 160) : null;
    }

    /** @return list<array> rincian tiap laporan yang tayang, terbaru dulu, hanya yang jumlahnya sama dengan pendapatan di laba ruginya */
    public static function untuk(string $kode): array
    {
        if (!Schema::hasTable('fs_notes')) {
            return [];
        }

        return DB::table('fs_notes as n')->join('fs_filings as f', 'f.id', '=', 'n.filing_id')->where('f.kode', $kode)->where('f.is_current_published', true)->where('n.hasil', self::COCOK)
            ->get(['f.fiscal_year', 'f.quarter', 'f.currency', 'f.raw_scale', 'n.rincian', 'n.total', 'n.pendapatan', 'n.lembar_rincian'])
            ->map(fn ($r) => ['periode' => $r->fiscal_year . '-' . (['Q1' => 1, 'Q2' => 2, 'Q3' => 3][$r->quarter] ?? 4), 'mata_uang' => $r->currency, 'satuan' => (int) $r->raw_scale ?: 1,
                'jenis' => json_decode($r->rincian, true), 'total' => (float) $r->total, 'pendapatan' => (float) $r->pendapatan, 'lembar' => $r->lembar_rincian])
            ->sortByDesc('periode')->values()->all();
    }
}
