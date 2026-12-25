<?php

namespace App\Services\Makro;

use App\Http\Controllers\Admin\MacroController;
use App\Models\MacroCalendar;
use App\Models\MacroSeries;

/**
 * Satu pintu untuk menulis macro_series dari rilis resmi dan sumber otomatis.
 * Angka yang diisi orang di Admin tidak pernah ditimpa, dan tidak ada baris yang dihapus.
 */
class Simpanan
{
    private const HARIAN = [
        'usdidr' => ['USD/IDR', 'domestik', 'IDR'],
        'sbn_1y' => ['SBN 1 Tahun', 'domestik', '%'],
        'sbn_2y' => ['SBN 2 Tahun', 'domestik', '%'],
        'sbn_3y' => ['SBN 3 Tahun', 'domestik', '%'],
        'sbn_5y' => ['SBN 5 Tahun', 'domestik', '%'],
        'sbn_10y' => ['SBN 10 Tahun', 'domestik', '%'],
        'sbn_15y' => ['SBN 15 Tahun', 'domestik', '%'],
        'sbn_20y' => ['SBN 20 Tahun', 'domestik', '%'],
        'sbn_30y' => ['SBN 30 Tahun', 'domestik', '%'],
        'cds_5y' => ['CDS Indonesia 5 Tahun', 'domestik', 'bp'],
        'indonia' => ['INDONIA', 'domestik', '%'],
        'ust_3m' => ['UST 3M Yield', 'global', '%'],
        'ust_2y' => ['UST 2Y Yield', 'global', '%'],
        'ust_5y' => ['UST 5Y Yield', 'global', '%'],
        'ust_10y' => ['UST 10Y Yield', 'global', '%'],
        'ust_30y' => ['UST 30Y Yield', 'global', '%'],
        't10y2y' => ['US 10Y-2Y Spread', 'global', '%'],
        'effr' => ['Fed Funds Rate (EFFR)', 'global', '%'],
    ];

    /** Seri harian yang belum punya sumber otomatis, jadi diisi tim lewat Admin. Angka di luar batas ini dianggap salah ketik. */
    public const TANGAN = [
        'sbn_1y' => [1, 25], 'sbn_2y' => [1, 25], 'sbn_3y' => [1, 25], 'sbn_5y' => [1, 25], 'sbn_10y' => [1, 25], 'sbn_15y' => [1, 25], 'sbn_20y' => [1, 25], 'sbn_30y' => [1, 25],
        'cds_5y' => [10, 1500],
    ];

    /** Tanggal paling lama yang diterima dari isian tangan, supaya salah ketik tahun tidak masuk ke grafik. */
    public const TANGAN_SEJAK = '2020-01-01';

    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** Sisipkan rilis resmi yang sudah diperiksa. Periode yang sudah punya baris dilewati. */
    public static function sisipkanRilis(?string $berkas = null): int
    {
        $n = 0;
        foreach (json_decode(file_get_contents($berkas ?? resource_path('data-makro/rilis.json')), true, 512, JSON_THROW_ON_ERROR) as $r) {
            $n += (int) self::simpan($r['seri'], $r['per'], $r['nilai'], $r['sumber'], $r['periode'], $r['lalu'], trim('Rilis '.$r['rilis'].'. '.$r['catatan'].' '.$r['url']), false);
        }
        foreach (array_filter(self::jisdor(), fn ($v, $d) => $d > '2026-12-02', ARRAY_FILTER_USE_BOTH) as $d => $v) {
            $n += (int) self::simpan('usdidr', $d, $v, 'Bank Indonesia (JISDOR)', null, null, null, false);
        }

        return $n;
    }

    /** Sisipkan riwayat per bulan, kuartal, dan hari yang sudah dicocokkan ke sumbernya, lalu jadwal RDG. Periode dan tanggal yang sudah ada dilewati. */
    public static function sisipkanRiwayat(): int
    {
        $n = 0;
        foreach (json_decode(file_get_contents(resource_path('data-makro/riwayat.json')), true, 512, JSON_THROW_ON_ERROR) as $r) {
            $lalu = null;
            foreach ($r['data'] as $bulan => $v) {
                $harian = strlen($bulan) === 10;
                $per = $harian ? $bulan : gmdate('Y-m-t', strtotime($bulan.'-01 UTC'));
                $periode = $harian ? null : ($r['seri'] === 'current_account' ? 'Q'.intdiv((int) substr($bulan, 5, 2), 3).' '.substr($bulan, 0, 4) : self::namaBulan($per));
                $n += (int) self::simpan($r['seri'], $per, $v, $r['sumber'], $periode, $lalu, trim($r['catatan'].' '.$r['url']), false);
                $lalu = $v;
            }
        }
        foreach (Domestik::RDG as [, $d]) {
            if (! MacroCalendar::whereDate('event_date', $d)->where('region', 'domestik')->where(fn ($q) => $q->where('event_name', 'like', '%RDG%')->orWhere('event_name', 'like', '%BI%Rate%'))->exists()) {
                MacroCalendar::create(['region' => 'domestik', 'event_date' => $d, 'event_name' => 'Keputusan BI Rate (RDG)', 'period_label' => self::namaBulan($d), 'impact' => 'high', 'source' => 'Bank Indonesia']);
                $n++;
            }
        }

        return $n;
    }

    /**
     * @param  bool  $perbarui  baris otomatis dengan tanggal yang sama boleh diperbarui (revisi dari sumbernya)
     * @return bool ada baris yang ditulis
     */
    public static function simpan(string $kunci, string $per, float $nilai, string $sumber, ?string $periode = null, ?float $lalu = null, ?string $catatan = null, bool $perbarui = true): bool
    {
        [$nama, $wilayah, $satuan, $frekuensi] = self::keterangan($kunci);
        $ada = MacroSeries::where('series_key', $kunci)->whereDate('as_of_date', $per)->first();
        if (! $ada && $periode && $frekuensi !== 'daily' && $kunci !== 'bi_rate') {
            $ada = MacroSeries::where('series_key', $kunci)->where('period_label', $periode)->first();
        }
        if ($ada && (! $perbarui || $ada->status !== 'live' || $ada->updated_by !== null || abs((float) $ada->value - $nilai) < 0.00005)) {
            return false;
        }
        $lalu ??= MacroSeries::where('series_key', $kunci)->whereNotNull('value')->whereDate('as_of_date', '<', $per)->orderByDesc('as_of_date')->value('value');
        ($ada ?? new MacroSeries)->fill([
            'series_key' => $kunci, 'label' => $nama, 'region' => $wilayah, 'frequency' => $frekuensi, 'unit' => $satuan,
            'period_label' => $periode ?? $per, 'as_of_date' => $per, 'value' => $nilai, 'previous_value' => $lalu,
            'source' => $sumber, 'status' => 'live', 'is_optional' => false, 'notes' => $catatan ? mb_substr($catatan, 0, 255) : null,
        ])->save();

        return true;
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} nama, wilayah, satuan, frekuensi */
    public static function keterangan(string $kunci): array
    {
        if (isset(self::HARIAN[$kunci])) {
            return [...self::HARIAN[$kunci], 'daily'];
        }
        $k = collect(MacroController::manualCatalog())->firstWhere('series_key', $kunci) ?? throw new \InvalidArgumentException("Seri {$kunci} tidak dikenal.");

        return [$k['label'], $k['region'], $k['unit'], $k['frequency']];
    }

    public static function namaBulan(string $per): string
    {
        return self::BULAN[(int) substr($per, 5, 2) - 1].' '.substr($per, 0, 4);
    }

    /**
     * Imbal hasil penutupan SUN seri acuan 5, 10, 15, dan 20 tahun, 31 Desember 2025 sampai 18 Desember 2026 (DJPPR).
     *
     * @return array<string, array<string, float>> kunci seri => tanggal => persen
     */
    public static function sbn(): array
    {
        $isi = [];
        foreach (array_slice(file(resource_path('data-makro/sbn.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1) as $baris) {
            $v = explode(',', $baris);
            foreach (['sbn_5y', 'sbn_10y', 'sbn_15y', 'sbn_20y'] as $i => $k) {
                if ($v[$i + 1] !== '') {
                    $isi[$k][$v[0]] = (float) $v[$i + 1];
                }
            }
        }

        return $isi;
    }

    /**
     * Penutupan IHSG dan beli bersih asing (Rp miliar) 1 September 2025 sampai 2 Desember 2026.
     *
     * @return array{ihsg: array<string, float>, asing: array<string, float>}
     */
    public static function bursa(): array
    {
        $isi = ['ihsg' => [], 'asing' => []];
        foreach (array_slice(file(resource_path('data-makro/bursa.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1) as $baris) {
            [$d, $i, $a] = explode(',', $baris);
            $isi['ihsg'][$d] = (float) $i;
            $isi['asing'][$d] = (float) $a;
        }

        return $isi;
    }

    /** Kurs JISDOR harian sejak Agustus 2025 yang ikut di repo. @return array<string, float> */
    public static function jisdor(): array
    {
        $isi = [];
        foreach (array_slice(file(resource_path('data-makro/jisdor.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1) as $baris) {
            [$d, $v] = explode(',', $baris);
            $isi[$d] = (float) $v;
        }

        return $isi;
    }
}
