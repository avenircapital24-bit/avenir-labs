<?php

namespace App\Services\MyAvenir\Studio;

use App\Services\MyAvenir\AgenContoh;
use App\Services\MyAvenir\Ditolak;

/**
 * Mengerjakan satu soal dengan agent aturan tetap, tanpa AI dan tanpa panggilan keluar.
 * Masukannya cuma SoalUji, jadi kunci jawaban tidak bisa ikut masuk.
 */
class MesinUji
{
    public const VERSI = AgenContoh::VERSI;

    /** @return array{isi: string, lampiran: ?array} */
    public function kerjakan(SoalUji $soal): array
    {
        try {
            $x = (new AgenContoh(new DataPotongan($soal)))->bacaan($soal->soal);
        } catch (Ditolak $e) {
            $x = [$e->getMessage(), null];
        }
        if (is_string($x)) {
            $x = ['Aku belum bisa mengerjakan soal ini.', null];
        }

        return ['isi' => $x[0], 'lampiran' => $x[1]];
    }
}
