<?php

namespace App\Models\MyAvenir;

use Illuminate\Database\Eloquent\Model;

class Pesan extends Model
{
    use CumaBertambah, MilikPengguna;

    public const UPDATED_AT = null;

    private const BOLEH_BERUBAH = [];

    protected $table = 'agen_pesan';

    protected $fillable = ['misi_id', 'peran', 'isi', 'lampiran'];

    protected function casts(): array
    {
        return ['lampiran' => 'array'];
    }
}
