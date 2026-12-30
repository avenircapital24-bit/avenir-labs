<?php

namespace App\Services\Makro;

use App\Http\Controllers\Admin\MacroController;
use App\Models\MacroSeries;
use Illuminate\Support\Collection;

/**
 * Isian tangan untuk banyak seri dan tanggal sekaligus. Yang ada di sini hanya daftar serinya dan pemeriksaannya, penyimpanannya di Cms\Menu\Makro.
 *
 * Aturan untuk tanggal yang sudah punya angka:
 * - angka isian tangan boleh diganti isian tangan yang baru
 * - angka yang bukan isian tangan (penarik otomatis dan data awal) hanya diganti bila orangnya mencentang baris itu
 * - sesudah diisi tangan, penarik otomatis tidak pernah menimpanya (lihat Simpanan)
 */
class IsianMassal
{
    /** Paling banyak sekali simpan. Isinya juga dikirim lewat alamat waktu diperiksa, jadi tidak boleh terlalu panjang. */
    public const MAKS = 150;

    /** Batas wajar seri yang belum punya batas di Simpanan::TANGAN dan SumberResmi::WAJAR. */
    private const BATAS = [
        't10y2y' => [-5, 5], 'core_cpi_yoy' => [-5, 30], 'gdp_yoy' => [-20, 30], 'cadangan_devisa' => [50, 500], 'ikk' => [30, 200], 'retail_sales' => [-50, 60], 'credit_growth' => [-20, 60], 'm2_yoy' => [-10, 50],
        'current_account' => [-15, 15], 'unemployment_rate' => [1, 25], 'pmi_manufaktur' => [20, 80], 'us_pce_yoy' => [-5, 20], 'us_retail_sales' => [-30, 30],
    ];

    /** Gerakan dari angka sebelumnya yang masih dianggap biasa: ['poin', selisih] atau ['persen', bagian]. Di atas itu minta dicentang dulu. */
    private const LONCAT = [
        'btcusd' => ['persen', 0.25], 'silver' => ['persen', 0.15], 'eurusd' => ['persen', 0.04], 'usdjpy' => ['persen', 0.05], 'bkln' => ['persen', 0.04],
        'cds_5y' => ['persen', 0.3], 'vix' => ['persen', 0.5], 'wti' => ['persen', 0.2], 'usdidr' => ['persen', 0.04], 'dxy_broad' => ['persen', 0.04],
        'trade_balance' => ['poin', 6], 'us_nfp' => ['poin', 300], 'us_nfp_12b' => ['poin', 100], 'us_sloos' => ['poin', 20], 'us_retail_yoy' => ['poin', 5], 'us_gdp_qoq' => ['poin', 5], 'us_selisih_kerja' => ['poin', 1],
    ];

    /** @return array{0: float|int, 1: float|int} */
    public static function batas(string $kunci): array
    {
        return Simpanan::TANGAN[$kunci] ?? self::BATAS[$kunci] ?? SumberResmi::WAJAR[$kunci] ?? (str_starts_with($kunci, 'ust_') ? SumberResmi::WAJAR['ust'] : throw new \InvalidArgumentException("Seri {$kunci} belum punya batas wajar."));
    }

    /** Semua seri di Dashboard Makro, harian lebih dulu. @return array<int, array<string, mixed>> */
    public static function daftar(): array
    {
        $kunci = array_unique([...Simpanan::kunciTersimpan(), ...array_column(MacroController::manualCatalog(), 'series_key')]);
        $isi = array_map(function (string $k) {
            [$nama, $wilayah, $satuan, $per] = Simpanan::keterangan($k);

            return ['id' => $k, 'nama' => $nama, 'wilayah' => $wilayah, 'satuan' => $satuan, 'per' => $per, 'batas' => self::batas($k), 'sendiri' => Simpanan::tanggalSendiri($k)];
        }, $kunci);
        usort($isi, fn ($a, $b) => self::urut($a) <=> self::urut($b));

        return $isi;
    }

    private static function urut(array $x): int
    {
        return ($x['per'] === 'daily' ? 0 : 4) + (str_starts_with($x['id'], 'idx_') ? 2 : ($x['wilayah'] === 'domestik' ? 0 : 1));
    }

    /**
     * Periksa tanpa menyimpan apa pun.
     *
     * @param  array<int, array{id: string, per: string, nilai: float|int|string}>  $baris  per: tanggal untuk seri harian, periode untuk bulanan dan kuartalan
     * @return array<int, array<string, mixed>> urutannya sama dengan masukannya. st: baru, ganti, otomatis, sama, atau tolak
     */
    public static function periksa(array $baris): array
    {
        $kini = now('Asia/Jakarta')->toDateString();
        $hasil = [];
        foreach ($baris as $i => $b) {
            $hasil[$i] = ['id' => (string) $b['id'], 'per' => (string) $b['per'], 'nilai' => $b['nilai'], 'st' => 'baru', 'pesan' => null, 'loncat' => false, 'lama' => null, 'sumberLama' => null, 'banding' => null, 'bandingPer' => null];
            try {
                $hasil[$i] = self::bentuk($hasil[$i], $kini) + $hasil[$i];
            } catch (\InvalidArgumentException $e) {
                $hasil[$i] = ['st' => 'tolak', 'pesan' => $e->getMessage()] + $hasil[$i];
            }
        }
        foreach (collect($hasil)->filter(fn ($x) => $x['st'] !== 'tolak')->groupBy('id', true) as $kunci => $grup) {
            foreach (self::bandingkan((string) $kunci, $grup->sortBy('per')) as $i => $x) {
                $hasil[$i] = $x;
            }
        }

        return $hasil;
    }

    /** Seri, angka, dan tanggalnya dibaca, lalu dicocokkan dengan aturan serinya. */
    private static function bentuk(array $x, string $kini): array
    {
        [$nama, , $satuan, $frekuensi] = Simpanan::keterangan($x['id']);
        if (! is_numeric($x['nilai'])) {
            throw new \InvalidArgumentException('Nilainya belum terbaca.');
        }
        $nilai = round((float) $x['nilai'], 4);
        [$min, $maks] = self::batas($x['id']);
        if ($nilai < $min || $nilai > $maks) {
            throw new \InvalidArgumentException('Nilainya di luar batas wajar, '.self::tulis($min).' sampai '.self::tulis($maks).'.');
        }
        $per = trim($x['per']);
        $tanggal = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $per, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        $periode = $per;
        if (in_array($frekuensi, ['daily', 'weekly'], true)) {
            if (! $tanggal) {
                throw new \InvalidArgumentException('Tanggalnya belum terbaca. Tulis seperti 30/12/2026.');
            }
            if ($frekuensi === 'daily' && date('N', strtotime($per)) > 5) {
                throw new \InvalidArgumentException('Tanggalnya akhir pekan, pasar tutup.');
            }
        } elseif (Simpanan::tanggalSendiri($x['id'])) {
            if (! $tanggal) {
                throw new \InvalidArgumentException('Seri ini memakai tanggal berlakunya, bukan periode. Tulis seperti 16/12/2026.');
            }
            [$periode, $per] = Simpanan::rapikan($x['id'], $frekuensi, Simpanan::namaPeriode($frekuensi, $per), $per);
        } else {
            $label = $tanggal ? Simpanan::namaPeriode($frekuensi, $per) : $per;
            $akhir = Simpanan::akhirPeriode($frekuensi, $label);
            if ($tanggal && $akhir !== $per) {
                throw new \InvalidArgumentException('Tulis periodenya, bukan tanggal rilisnya. Contohnya '.($frekuensi === 'quarterly' ? '3Q26.' : 'Nov 2026.'));
            }
            [$periode, $per] = Simpanan::rapikan($x['id'], $frekuensi, $label, $akhir ?? $kini);
        }
        if ($per > $kini) {
            throw new \InvalidArgumentException('Tanggalnya belum lewat.');
        }
        if ($per < Simpanan::TANGAN_SEJAK) {
            throw new \InvalidArgumentException('Tanggalnya terlalu lama, cek lagi tahunnya.');
        }

        return ['nama' => $nama, 'satuan' => $satuan, 'per' => $per, 'periode' => $periode, 'nilai' => $nilai, 'frekuensi' => $frekuensi];
    }

    /** @param Collection<int, array<string, mixed>> $grup baris satu seri, dari tanggal terlama */
    private static function bandingkan(string $kunci, Collection $grup): array
    {
        $awal = $grup->first()['per'];
        $akhir = $grup->last()['per'];
        $isi = fn () => MacroSeries::where('series_key', $kunci)->whereNotNull('as_of_date');
        $ada = $isi()->whereDate('as_of_date', '>=', $awal)->whereDate('as_of_date', '<=', $akhir)->get()->keyBy(fn ($x) => $x->as_of_date->format('Y-m-d'));
        $lengkap = $ada->filter(fn ($x) => $x->value !== null)->map(fn ($x) => (float) $x->value)->all();
        foreach ([$isi()->whereNotNull('value')->whereDate('as_of_date', '<', $awal)->orderByDesc('as_of_date')->first(), $isi()->whereNotNull('value')->whereDate('as_of_date', '>', $akhir)->orderBy('as_of_date')->first()] as $x) {
            if ($x) {
                $lengkap[$x->as_of_date->format('Y-m-d')] = (float) $x->value;
            }
        }
        $dipakai = $hasil = [];
        foreach ($grup as $i => $x) {
            $d = $x['per'];
            if (isset($dipakai[$d])) {
                $hasil[$i] = ['st' => 'tolak', 'pesan' => 'Tanggal ini ditulis dua kali untuk seri yang sama.'] + $x;

                continue;
            }
            $dipakai[$d] = true;
            $lama = $ada->get($d);
            if ($lama && $lama->value !== null) {
                $x['lama'] = (float) $lama->value;
                $x['sumberLama'] = (string) $lama->source;
                $x['st'] = abs($x['lama'] - $x['nilai']) < 0.00005 ? 'sama' : ($lama->status === 'live' && $lama->updated_by === null ? 'otomatis' : 'ganti');
            }
            // Dibandingkan dengan tanggal terdekat sebelumnya. Kalau belum ada, dengan yang terdekat sesudahnya.
            $lain = array_diff_key($lengkap, [$d => 0]);
            $sebelum = array_filter(array_keys($lain), fn ($t) => $t < $d);
            $dekat = $sebelum ? max($sebelum) : ($lain ? min(array_keys($lain)) : null);
            if ($dekat !== null) {
                $x['banding'] = $lain[$dekat];
                $x['bandingPer'] = $dekat;
                $x['loncat'] = $x['st'] !== 'sama' && self::loncat($kunci, $x['frekuensi'], $x['satuan'], $x['nilai'], $lain[$dekat], abs(strtotime($d) - strtotime($dekat)) / 86400);
            }
            $lengkap[$d] = $x['nilai'];
            $hasil[$i] = $x;
        }

        return $hasil;
    }

    /** Jarak harian yang lebih dari sepuluh hari diberi kelonggaran dua kali lipat. */
    public static function loncat(string $kunci, string $frekuensi, string $satuan, float $nilai, float $lalu, float $hari = 1): bool
    {
        $harian = $frekuensi === 'daily';
        [$jenis, $batas] = self::LONCAT[$kunci] ?? match (true) {
            str_starts_with($satuan, '%'), $satuan === 'pp' => ['poin', $harian ? 0.5 : 3],
            default => ['persen', $harian ? 0.1 : 0.2],
        };
        $batas *= $harian && $hari > 10 ? 2 : 1;
        $gerak = abs($nilai - $lalu);

        return $gerak > ($jenis === 'poin' ? $batas : abs($lalu) * $batas) + 1e-9;
    }

    private static function tulis(float|int $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }
}
