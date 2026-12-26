<?php

namespace App\Services\Harga;

use Illuminate\Support\Facades\DB;

/**
 * Dipakai jadwal harian yang membaca ulang berkas bursa. Berkas itu berisi harga asli hari itu, sedangkan harga di
 * database bisa sudah disesuaikan sesudahnya (stock split, saham bonus, rights issue). Jadi:
 * - hari yang sudah lewat dan penutupannya tidak sama dengan berkas dibiarkan utuh, dan dihitung sebagai dipertahankan;
 * - angka kosong di berkas tidak pernah menghapus angka yang sudah tersimpan.
 * Membetulkan penutupan hari lampau tetap lewat unggahan admin.
 */
class TulisHargaEod
{
    /** Jadwal harian hanya melihat sekian hari ke belakang */
    public const HARI = 7;

    /** Kolom yang nilai 0-nya berarti "tidak ada di berkas" */
    private const KOSONG_KALAU_NOL = ['open', 'high', 'low', 'last_price', 'listed_shares'];

    public static function sejak(?int $hari = null): string
    {
        return now('Asia/Jakarta')->subDays(max(0, $hari ?? self::HARI))->toDateString();
    }

    /**
     * @param  iterable<array>  $harga  baris stock_prices satu tanggal
     * @param  iterable<array>  $asing  baris foreign_flow_daily tanggal yang sama
     * @return array{ditulis: int, dipertahankan: list<string>, tanpa_penutupan: int}
     */
    public function simpan(string $tanggal, iterable $harga, iterable $asing = []): array
    {
        $lampau = $tanggal < now('Asia/Jakarta')->toDateString();
        $ada = DB::table('stock_prices')->whereDate('date', $tanggal)->get()->keyBy('kode');
        $hasil = ['ditulis' => 0, 'dipertahankan' => [], 'tanpa_penutupan' => 0];
        $lewati = [];

        DB::transaction(function () use ($tanggal, $harga, $asing, $lampau, $ada, &$hasil, &$lewati) {
            foreach ($harga as $baris) {
                $kode = $baris['kode'];
                if (! ((float) ($baris['close'] ?? 0) > 0)) {
                    $hasil['tanpa_penutupan']++;
                    $lewati[$kode] = true;

                    continue;
                }
                $lama = $ada->get($kode);
                if (! $lama) {
                    DB::table('stock_prices')->insert(['date' => $tanggal] + array_filter($baris, fn ($v) => $v !== null));
                    $hasil['ditulis']++;

                    continue;
                }
                if ($lampau && (float) $lama->close > 0 && abs((float) $lama->close - (float) $baris['close']) > 0.005) {
                    $hasil['dipertahankan'][] = $kode;
                    $lewati[$kode] = true;

                    continue;
                }
                DB::table('stock_prices')->where('id', $lama->id)->update($this->tanpaYangKosong($baris));
                $hasil['ditulis']++;
            }
            foreach ($asing as $baris) {
                if (! isset($lewati[$baris['kode']])) {
                    DB::table('foreign_flow_daily')->updateOrInsert(['date' => $tanggal, 'kode' => $baris['kode']], $baris);
                }
            }
        });
        if ($hasil['ditulis'] > 0) {
            KisaranHarga::lupakan();   // daftar hari tanpa kisaran dihitung ulang
        }

        return $hasil;
    }

    private function tanpaYangKosong(array $baris): array
    {
        unset($baris['date'], $baris['kode']);

        return array_filter($baris, fn ($v, $k) => $v !== null && ! (in_array($k, self::KOSONG_KALAU_NOL, true) && (float) $v <= 0), ARRAY_FILTER_USE_BOTH);
    }
}
