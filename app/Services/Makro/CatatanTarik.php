<?php

namespace App\Services\Makro;

use Illuminate\Support\Facades\Cache;

/** Hasil penarikan terakhir tiap sumber, supaya sumber yang gagal terlihat di Admin, Data Makro, Seri harian. */
class CatatanTarik
{
    private const KUNCI = 'makro:tarik';

    /** @param array<string, int|string> $hasil sumber => jumlah baris baru, atau pesan 'gagal: ...' dan 'dilewati, ...' */
    public static function simpan(array $hasil): void
    {
        $lama = Cache::get(self::KUNCI, []);
        $kini = now()->timestamp;
        foreach ($hasil as $nama => $h) {
            $lama[$nama] = [
                'waktu' => $kini,
                'hasil' => is_int($h) ? 'berhasil' : (str_starts_with($h, 'dilewati') ? 'dilewati' : 'gagal'),
                'baris' => is_int($h) ? $h : 0,
                'pesan' => is_int($h) ? '' : mb_substr($h, 0, 200),
                'sukses' => is_int($h) ? $kini : ($lama[$nama]['sukses'] ?? null),
            ];
        }
        Cache::forever(self::KUNCI, $lama);
    }

    /** @return array<int, array{nama: string, waktu: int, hasil: string, baris: int, pesan: string, sukses: ?int}> */
    public static function semua(): array
    {
        return collect(Cache::get(self::KUNCI, []))->map(fn ($x, $nama) => ['nama' => $nama] + $x)->values()->all();
    }
}
