<?php

namespace App\Services\LaporanKeuangan;

/**
 * Pendapatan per segmen operasi dari catatan laporan keuangan resmi.
 *
 * xlsx IDX tidak memuat tabel segmen operasi, jadi angkanya disalin dari PDF laporan keuangan ke resources/data/segmen-operasi.json,
 * apa adanya dan kumulatif sejak awal tahun. Tiap baris wajib punya sumber, dan jumlah segmen + eliminasi harus sama dengan konsolidasinya.
 */
class SegmenOperasi
{
    /** @return list<array{periode: string, mata_uang: string, satuan: int, segmen: list<array{nama: string, nilai: int|float}>, eliminasi: int|float, konsolidasi: int|float, sumber: string}> */
    public static function untuk(string $kode): array
    {
        $semua = json_decode((string) @file_get_contents(resource_path('data/segmen-operasi.json')), true);

        return array_values(array_filter($semua[$kode] ?? [], [self::class, 'sah']));
    }

    public static function sah(array $x): bool
    {
        return !empty($x['sumber']) && preg_match('/^\d{4}-[1-4]$/', $x['periode'] ?? '')
            && abs(array_sum(array_column($x['segmen'] ?? [], 'nilai')) + ($x['eliminasi'] ?? 0) - $x['konsolidasi']) <= count($x['segmen']);
    }
}
