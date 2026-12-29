<?php

namespace App\Models\MyAvenir;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tesis extends Model
{
    use HasUlids, MilikPengguna;

    protected $table = 'agen_tesis';

    protected $fillable = ['kode', 'versi'];

    public function riwayat(): HasMany
    {
        return $this->hasMany(TesisVersi::class, 'tesis_id')->orderByDesc('versi');
    }
}
