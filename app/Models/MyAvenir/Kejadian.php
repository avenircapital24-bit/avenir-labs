<?php

namespace App\Models\MyAvenir;

use Illuminate\Database\Eloquent\Model;

class Kejadian extends Model
{
    use CumaBertambah, MilikPengguna;

    public const UPDATED_AT = null;

    private const BOLEH_BERUBAH = ['dibaca_at'];

    protected $table = 'agen_kejadian';

    protected $fillable = ['misi_id', 'jenis', 'judul', 'rincian', 'alert', 'kunci', 'dibaca_at'];

    protected function casts(): array
    {
        return ['rincian' => 'array', 'alert' => 'boolean', 'dibaca_at' => 'datetime'];
    }
}
