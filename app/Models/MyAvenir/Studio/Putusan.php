<?php

namespace App\Models\MyAvenir\Studio;

use App\Models\MyAvenir\CumaBertambah;
use Illuminate\Database\Eloquent\Model;

/** Setuju atau dikembalikan, untuk satu versi */
class Putusan extends Model
{
    use CumaBertambah;

    public const UPDATED_AT = null;

    private const BOLEH_BERUBAH = [];

    protected $table = 'studio_putusan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['setuju' => 'boolean'];
    }
}
