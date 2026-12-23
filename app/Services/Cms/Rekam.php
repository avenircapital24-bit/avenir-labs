<?php

namespace App\Services\Cms;

use Illuminate\Support\Facades\DB;

/**
 * Mencatat isi baris sebelum dan sesudah diubah, supaya tindakan di dashboard bisa dibatalkan.
 * Pembatalan ditolak kalau barisnya sudah diubah lagi oleh orang lain setelah tindakan itu.
 */
class Rekam
{
    public array $catatan = [];

    /** Jalankan $ubah, lalu catat kolom yang berubah di baris $where. Baris yang belum ada dicatat sebagai baris baru. */
    public function baris(string $tabel, array $where, callable $ubah)
    {
        $lama = (array) DB::table($tabel)->where($where)->lockForUpdate()->first();
        $hasil = $ubah();
        $baru = (array) DB::table($tabel)->where($where)->first();
        if (! $lama && ! $baru) {
            return $hasil;
        }
        $beda = array_keys(array_filter($baru, fn ($v, $k) => $k !== 'updated_at' && (! $lama || $v !== $lama[$k]), ARRAY_FILTER_USE_BOTH));
        if ($beda || ! $lama) {
            $this->catatan[] = ['t' => $tabel, 'w' => $where, 'lama' => $lama ? array_intersect_key($lama, array_flip($beda)) : null, 'baru' => $lama ? array_intersect_key($baru, array_flip($beda)) : []];
        }

        return $hasil;
    }

    public function ubah(string $tabel, array $where, array $data)
    {
        return $this->baris($tabel, $where, fn () => DB::table($tabel)->where($where)->update($data + ['updated_at' => now()]));
    }

    /** @return bool false kalau ada baris yang sudah berubah lagi, tidak ada yang disentuh */
    public static function kembalikan(array $catatan): bool
    {
        foreach ($catatan as $c) {
            $kini = (array) DB::table($c['t'])->where($c['w'])->lockForUpdate()->first();
            if (! $kini) {
                return false;
            }
            foreach ($c['baru'] as $k => $v) {
                if ((string) $kini[$k] !== (string) $v) {
                    return false;
                }
            }
        }
        foreach (array_reverse($catatan) as $c) {
            $c['lama'] === null ? DB::table($c['t'])->where($c['w'])->delete() : DB::table($c['t'])->where($c['w'])->update($c['lama'] + (array_key_exists('updated_at', (array) DB::table($c['t'])->where($c['w'])->first()) ? ['updated_at' => now()] : []));
        }

        return true;
    }
}
