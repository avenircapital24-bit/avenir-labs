<?php

namespace App\Models\MyAvenir\Studio;

use App\Models\MyAvenir\CumaBertambah;
use Illuminate\Database\Eloquent\Model;

/** Kunci jawaban. Cuma dibaca lewat Studio::kunci() dan Pemeriksa, tidak pernah oleh MesinUji. */
class Kunci extends Model
{
    use CumaBertambah;

    public const UPDATED_AT = null;

    private const BOLEH_BERUBAH = [];

    protected $table = 'studio_kunci';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['isi' => 'array', 'versi' => 'integer'];
    }
}
