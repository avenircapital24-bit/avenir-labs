<?php

namespace App\Models\MyAvenir\Studio;

use App\Models\MyAvenir\CumaBertambah;
use Illuminate\Database\Eloquent\Model;

/** Versi soal, rubrik, dan nilai */
class Versi extends Model
{
    use CumaBertambah;

    public const UPDATED_AT = null;

    private const BOLEH_BERUBAH = [];

    protected $table = 'studio_versi';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['isi' => 'array', 'versi' => 'integer'];
    }
}
