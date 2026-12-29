<?php

namespace App\Services\MyAvenir\Studio;

use App\Services\MyAvenir\DataContoh;
use App\Services\MyAvenir\Ditolak;

/** Data yang dibekukan bersama soalnya. Alat yang tidak diizinkan soalnya tidak bisa dipakai. */
class DataPotongan extends DataContoh
{
    public function __construct(private SoalUji $uji) {}

    public function fundamental(): array
    {
        return $this->ambil('fundamental');
    }

    public function teknikal(): array
    {
        return $this->ambil('teknikal');
    }

    private function ambil(string $alat): array
    {
        return in_array($alat, $this->uji->alat, true) && isset($this->uji->potongan[$alat]) ? $this->uji->potongan[$alat] : throw new Ditolak("Alat $alat tidak diizinkan di soal ini.");
    }
}
