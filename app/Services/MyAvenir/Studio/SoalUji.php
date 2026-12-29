<?php

namespace App\Services\MyAvenir\Studio;

use App\Models\MyAvenir\Studio\Versi;

/** Satu-satunya yang diterima mesin uji. Tidak ada tempat untuk kunci, rubrik, jenis kasus, atau nama pembuatnya. */
final readonly class SoalUji
{
    public function __construct(public string $soal, public array $alat, public array $potongan) {}

    public static function dari(Versi $soal): self
    {
        return new self($soal->isi['soal'], $soal->isi['alat'], $soal->isi['potongan']);
    }
}
