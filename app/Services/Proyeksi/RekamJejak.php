<?php

namespace App\Services\Proyeksi;

use Illuminate\Support\Facades\DB;

/** Membandingkan proyeksi lama dengan harga yang benar-benar terjadi. Patokannya tebakan paling sederhana: harganya tetap. */
class RekamJejak
{
    public function __construct(private Sesi $sesi) {}

    /** Menilai yang sudah jatuh tempo. Yang sudah dinilai tidak dihitung ulang. */
    public function nilai(): int
    {
        $sesi = $this->sesi->daftar();
        $urutan = array_flip($sesi);
        $n = 0;
        $horizon = config('proyeksi.horizon');
        $q = DB::table('proyeksi_harga as p')->where('p.status', 'selesai')->whereIn('p.tanggal', $sesi)
            ->whereRaw('(SELECT COUNT(*) FROM proyeksi_harga_nilai n WHERE n.proyeksi_id = p.id) < ?', [count($horizon)])->select('p.id', 'p.kode', 'p.tanggal', 'p.hasil');
        foreach ($q->lazyById(200, 'p.id', 'id') as $p) {
            $awal = $urutan[substr((string) $p->tanggal, 0, 10)] ?? null;
            $sudah = DB::table('proyeksi_harga_nilai')->where('proyeksi_id', $p->id)->pluck('horizon')->all();
            $hasil = json_decode($p->hasil, true);
            foreach ($hasil['horizon'] as $h) {
                if ($awal !== null && ! in_array($h['sesi'], $sudah) && ($t = $sesi[$awal + $h['sesi']] ?? null)) {
                    $n += DB::table('proyeksi_harga_nilai')->insertOrIgnore(['proyeksi_id' => $p->id, 'horizon' => $h['sesi'], 'tanggal' => $t, 'created_at' => now(), 'updated_at' => now()] + $this->hitung($p->kode, substr((string) $p->tanggal, 0, 10), $t, $hasil, $h));
                }
            }
        }

        return $n;
    }

    private function hitung(string $kode, string $dari, string $sampai, array $hasil, array $h): array
    {
        $kosong = ['harga' => null, 'arah_benar' => null, 'dalam_kisaran' => null, 'meleset_persen' => null, 'patokan_persen' => null];
        $rows = DB::table('stock_prices')->where('kode', $kode)->whereBetween('date', [$dari, $sampai])->where('close', '>', 0)->orderBy('date')->get(['date', 'close', 'volume', 'last_price', 'listed_shares', 'source']);
        $akhir = $rows->last();
        if (! $akhir || substr((string) $akhir->date, 0, 10) !== $sampai || ! $akhir->volume) {
            return ['dilewati' => 'Tidak ada transaksi di hari penilaian'] + $kosong;
        }
        // Harga sesudah split disetarakan dulu dengan skala waktu proyeksinya dibuat
        $b = $rows->map(fn ($r) => AksiKorporasi::baris($r))->all();
        if ($b[0]['t'] !== $dari) {
            array_unshift($b, ['t' => $dari, 'c' => (float) $hasil['harga']]);
        }
        $f = AksiKorporasi::pembagi($b)[0];
        if ($f === null) {
            return ['dilewati' => 'Ada lompatan harga yang perlu dicek, mungkin aksi korporasi'] + $kosong;
        }
        $nyata = round((float) $akhir->close * self::skala((float) $hasil['harga'], $b[0]['c'], $f), 2);
        $gerak = $nyata / $hasil['harga'] - 1;
        $datar = Teknikal::datar($hasil['sigma'], $h['sesi']);

        return [
            'harga' => $nyata, 'dilewati' => null,
            'arah_benar' => $h['condong'] === 0 ? abs($gerak) <= $datar : $gerak * $h['condong'] > 0,
            'dalam_kisaran' => $nyata >= $h['bawah'] && $nyata <= $h['atas'],
            'meleset_persen' => round(abs($h['tengah'] / $nyata - 1) * 100, 3), 'patokan_persen' => round(abs($hasil['harga'] / $nyata - 1) * 100, 3),
        ];
    }

    /**
     * Berapa kali harga waktu proyeksi dibuat dibanding harga yang sama di skala sekarang. 1 kalau tidak ada aksi korporasi.
     * $kini harga hari itu yang tersimpan sekarang, $pembagi hasil AksiKorporasi. Selisih besar tanpa pembagi berarti riwayatnya sudah disesuaikan sumbernya.
     */
    public static function skala(float $dulu, float $kini, float $pembagi): float
    {
        return abs($pembagi - 1) > 0.01 || abs($dulu / $kini - 1) > 0.05 ? $dulu * $pembagi / $kini : 1.0;
    }

    /** @return list<array> satu baris per horizon */
    public function ringkas(?string $kode = null): array
    {
        $r = DB::table('proyeksi_harga_nilai as n')->join('proyeksi_harga as p', 'p.id', '=', 'n.proyeksi_id')->whereNull('n.dilewati')->when($kode, fn ($q) => $q->where('p.kode', $kode))
            ->groupBy('n.horizon')->selectRaw('n.horizon, COUNT(*) as n, SUM(CASE WHEN n.arah_benar THEN 1 ELSE 0 END) as arah, SUM(CASE WHEN n.dalam_kisaran THEN 1 ELSE 0 END) as kisaran, AVG(n.meleset_persen) as meleset, AVG(n.patokan_persen) as patokan')->get()->keyBy('horizon');

        return array_map(fn ($h) => ['sesi' => $h, 'n' => (int) ($r[$h]->n ?? 0), 'arah' => (int) ($r[$h]->arah ?? 0), 'kisaran' => (int) ($r[$h]->kisaran ?? 0), 'cukup' => ($r[$h]->n ?? 0) >= config('proyeksi.min_dinilai')]
            + (isset($r[$h]) ? ['meleset' => round((float) $r[$h]->meleset, 2), 'patokan' => round((float) $r[$h]->patokan, 2)] : ['meleset' => null, 'patokan' => null]), config('proyeksi.horizon'));
    }
}
