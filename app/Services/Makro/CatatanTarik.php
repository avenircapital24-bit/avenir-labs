<?php

namespace App\Services\Makro;

use Illuminate\Support\Facades\Storage;

/**
 * Hasil penarikan terakhir tiap sumber, supaya sumber yang gagal terlihat di Admin, Data Makro, Seri harian.
 * Disimpan di berkas, bukan cache, karena pemasangan versi baru mengosongkan cache.
 */
class CatatanTarik
{
    private const BERKAS = 'makro/tarik.json';

    /**
     * @param  array<string, int|string>  $hasil  sumber => jumlah baris baru, atau pesan 'gagal: ...' dan 'dilewati, ...'
     * @param  array<string, array<string, mixed>>  $rinci  sumber => seri yang di luar paket langganan, yang gagal, dan jumlah yang tetap masuk
     */
    public static function simpan(array $hasil, array $rinci = []): void
    {
        $lama = self::baca();
        $kini = now()->timestamp;
        foreach ($hasil as $nama => $h) {
            $lama[$nama] = [
                'waktu' => $kini,
                'hasil' => is_int($h) ? 'berhasil' : (str_starts_with($h, 'dilewati') ? 'dilewati' : 'gagal'),
                'baris' => is_int($h) ? $h : 0,
                'pesan' => is_int($h) ? '' : mb_substr($h, 0, 200),
                'rinci' => $rinci[$nama] ?? null,
                'sukses' => is_int($h) ? $kini : ($lama[$nama]['sukses'] ?? null),
            ];
        }
        Storage::disk('local')->put(self::BERKAS, json_encode($lama, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private static function baca(): array
    {
        return json_decode((string) Storage::disk('local')->get(self::BERKAS), true) ?: [];
    }

    /** @return array<int, array{nama: string, waktu: int, hasil: string, baris: int, pesan: string, sukses: ?int}> */
    public static function semua(): array
    {
        return collect(self::baca())->map(fn ($x, $nama) => ['nama' => $nama] + $x)->values()->all();
    }
}
