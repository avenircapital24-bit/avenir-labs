<?php

namespace App\Models\MyAvenir;

use Illuminate\Database\Eloquent\Model;

/** Dibaca lewat Tesis::riwayat(), jadi pemiliknya selalu ikut diperiksa */
class TesisVersi extends Model
{
    use CumaBertambah;

    public const UPDATED_AT = null;

    private const BOLEH_BERUBAH = [];

    protected $table = 'agen_tesis_versi';

    protected $fillable = ['versi', 'isi', 'alasan', 'kejadian_id'];

    protected function casts(): array
    {
        return ['isi' => 'array'];
    }
}
