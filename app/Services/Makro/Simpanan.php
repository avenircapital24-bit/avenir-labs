<?php

namespace App\Services\Makro;

use App\Http\Controllers\Admin\MacroController;
use App\Models\MacroSeries;

/**
 * Satu pintu untuk menulis macro_series dari rilis resmi dan sumber otomatis.
 * Angka yang diisi orang di Admin tidak pernah ditimpa, dan tidak ada baris yang dihapus.
 */
class Simpanan
{
    private const HARIAN = [
        'usdidr' => ['USD/IDR', 'domestik', 'IDR'],
        'sbn_2y' => ['SBN 2 Tahun', 'domestik', '%'],
        'sbn_5y' => ['SBN 5 Tahun', 'domestik', '%'],
        'sbn_10y' => ['SBN 10 Tahun', 'domestik', '%'],
        'indonia' => ['INDONIA', 'domestik', '%'],
        'ust_3m' => ['UST 3M Yield', 'global', '%'],
        'ust_2y' => ['UST 2Y Yield', 'global', '%'],
        'ust_5y' => ['UST 5Y Yield', 'global', '%'],
        'ust_10y' => ['UST 10Y Yield', 'global', '%'],
        'ust_30y' => ['UST 30Y Yield', 'global', '%'],
        't10y2y' => ['US 10Y-2Y Spread', 'global', '%'],
        'effr' => ['Fed Funds Rate (EFFR)', 'global', '%'],
    ];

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
    private static function keterangan(string $kunci): array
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
