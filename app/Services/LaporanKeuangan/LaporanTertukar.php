<?php

namespace App\Services\LaporanKeuangan;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan yang isinya milik emiten lain, diputuskan saat dibaca. Tidak ada tabel yang diubah dan tidak ada daftar emiten.
 *
 * Nama berkas IDX memuat kode emitennya, sampulnya juga. Kalau berbeda, belum tentu isinya salah: berkas bernama MYOH 2Q24 memang berisi laporan MTWI FY23.
 * Yang menentukan total aset di kolom pembandingnya, yang harus sama dengan laporan lain emiten di sampul. Yang tidak cocok atau tidak bisa dibandingkan ditahan.
 * Contohnya berkas SMCB 3Q23 dan GIAA 3Q25, yang isinya formulir contoh dengan sampul ARGO dan XIHD.
 */
class LaporanTertukar
{
    private const NAMA = '/FinancialStatement-\d{4}-(?:Tahunan|I{1,3}|IV)-([A-Z0-9]+)/i';
    private const URUT = ['Q1' => 1, 'Q2' => 2, 'Q3' => 3, 'FY' => 4];
    /** Beda yang masih berarti laporan yang sama, dalam pangkat sepuluh (sekitar 1%). Satuan kedua laporannya boleh berbeda. */
    private const SAMA = 0.005;
    /** Total aset di bawah ini bisa kebetulan sama. */
    private const ASET_KEBETULAN = 1000000;

    /** Kode emiten di nama berkas IDX, null kalau namanya bukan nama baku. */
    public static function kodeDiNama(?string $nama): ?string
    {
        return preg_match(self::NAMA, (string) $nama, $m) ? strtoupper($m[1]) : null;
    }

    /** @return list<int> id fs_filings yang tayang tapi tidak terbukti milik emiten ini */
    public static function ditahan(string $kode): array
    {
        if (!Schema::hasTable('fs_filings')) {
            return [];
        }
        $filing = DB::table('fs_filings as f')->join('fs_source_documents as d', 'd.id', '=', 'f.source_document_id')
            ->where('f.kode', $kode)->where('f.is_current_published', true)->get(['f.id', 'f.fiscal_year', 'f.quarter', 'd.original_filename'])->keyBy('id');
        $curiga = $filing->filter(fn ($f) => ($nama = self::kodeDiNama($f->original_filename)) !== null && $nama !== strtoupper($kode));
        if ($curiga->isEmpty()) {
            return [];
        }
        $aset = [];
        foreach (DB::table('fs_filing_sheets as s')->join('fs_source_lines as l', 'l.filing_sheet_id', '=', 's.id')->join('fs_fact_values as v', 'v.source_line_id', '=', 'l.id')
            ->whereIn('s.filing_id', $filing->keys())->where('s.statement_type', 'balance')->where('s.chosen', true)->where('l.original_label_id', 'Jumlah aset')->where('v.raw_numeric', '>', 0)
            ->get(['s.filing_id', 'v.is_comparative', 'v.raw_numeric']) as $v) {
            $aset[$v->filing_id][(int) (bool) $v->is_comparative] = (float) $v->raw_numeric;
        }
        // Total aset tiap akhir tahun menurut laporan yang nama berkasnya cocok, dari FY-nya sendiri dan dari kolom pembanding laporan setahun sesudahnya.
        $akhirTahun = [];
        foreach ($filing->diffKeys($curiga) as $id => $f) {
            if ($f->quarter === 'FY' && isset($aset[$id][0])) {
                $akhirTahun[$f->fiscal_year][] = $aset[$id][0];
            }
            if (isset($aset[$id][1])) {
                $akhirTahun[$f->fiscal_year - 1][] = $aset[$id][1];
            }
        }
        $cocok = fn (?float $a, array $daftar) => $a > 0 && array_filter($daftar, fn ($b) => abs(($d = log10($a / $b)) - 3 * round($d / 3)) <= self::SAMA);

        return $curiga->reject(fn ($f, $id) => $cocok($aset[$id][1] ?? null, $akhirTahun[$f->fiscal_year - 1] ?? [])
            || $f->quarter === 'FY' && $cocok($aset[$id][0] ?? null, $akhirTahun[$f->fiscal_year] ?? []))->keys()->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Baris emiten_financials tanpa yang angkanya milik emiten lain. Dua emiten tidak mungkin punya total aset dan laba yang sama persis, jadi yang dipakai
     * hanya yang terbukti dari xlsx emiten itu sendiri (3Q23: angka POLY juga tersimpan sebagai SGER).
     *
     * @param array<int, object>|null $laporan hasil MataUangLaporan::laporan, kalau sudah ada
     */
    public static function buang(string $kode, Collection $baris, ?array $laporan = null): Collection
    {
        $kembar = $baris->isEmpty() || !Schema::hasTable('emiten_financials') ? [] : self::kembar()[self::polos($kode)] ?? [];
        if (!$kembar || $baris->every(fn ($r) => !isset($kembar[self::ke($r)]))) {
            return $baris;
        }
        $laporan ??= MataUangLaporan::laporan($kode);

        return $baris->filter(function ($r) use ($kembar, $laporan) {
            return !isset($kembar[$k = self::ke($r)]) || (float) $r->total_assets != $kembar[$k]
                || isset($laporan[$k]) && MataUangLaporan::sama($r, $laporan[$k]);
        })->values();
    }

    /** Dalam satu proses cukup diperiksa sekali semenit: pembangunan Terminal menanyakannya untuk tiap emiten. */
    private static function kembar(): array
    {
        return Cache::store('array')->remember('laporan_kembar_semenit', 60, fn () => self::cariKembar());
    }

    /** @return array<string, array<int, float>> kode => [tahun x 4 + kuartal => total aset yang juga dimiliki emiten lain] */
    private static function cariKembar(): array
    {
        $tabel = fn () => DB::table('emiten_financials')->where('period_type', 'Quarterly')->where('total_assets', '>', self::ASET_KEBETULAN)->whereNotNull('net_profit');
        $cap = DB::table('emiten_financials')->selectRaw('count(*) as n, max(updated_at) as t')->first();

        return Cache::remember('laporan_kembar_1_' . md5("{$cap->n}|{$cap->t}"), 21600, function () use ($tabel) {
            $aset = $tabel()->groupBy('total_assets', 'net_profit')->havingRaw("count(distinct replace(kode, '.JK', '')) > 1")->pluck('total_assets');
            $hasil = [];
            foreach ($aset->isEmpty() ? [] : $tabel()->whereIn('total_assets', $aset)->get(['kode', 'year', 'quarter', 'total_assets']) as $r) {
                $hasil[self::polos($r->kode)][self::ke($r)] = (float) $r->total_assets;
            }

            return $hasil;
        });
    }

    private static function polos(string $kode): string
    {
        return strtoupper(trim(str_replace('.JK', '', $kode)));
    }

    private static function ke(object $r): int
    {
        return (int) $r->year * 4 + (preg_match('/([1-4])\s*$/', (string) ($r->quarter ?? ''), $m) ? (int) $m[1] : 4);
    }
}
