<?php

namespace App\Models\MyAvenir\Studio;

use App\Models\MyAvenir\CumaBertambah;
use Illuminate\Database\Eloquent\Model;

/** Catatan akses */
class Catatan extends Model
{
    use CumaBertambah;

    public const UPDATED_AT = null;

    private const BOLEH_BERUBAH = [];

    protected $table = 'studio_catatan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['boleh' => 'boolean'];
    }
}
