<?php

namespace App\Models\MyAvenir\Studio;

use App\Models\MyAvenir\CumaBertambah;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Satu kali uji, dengan semua versi yang dipakainya */
class Hasil extends Model
{
    use CumaBertambah, HasUlids;

    public const UPDATED_AT = null;

    private const BOLEH_BERUBAH = [];

    protected $table = 'studio_hasil';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['jawaban' => 'array', 'periksa' => 'array', 'soal_versi' => 'integer', 'kunci_versi' => 'integer', 'rubrik_versi' => 'integer'];
    }
}
