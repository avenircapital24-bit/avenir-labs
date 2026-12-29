<?php

namespace App\Models\MyAvenir;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Misi extends Model
{
    use HasUlids, MilikPengguna;

    /** Status sekarang => status yang boleh dituju */
    public const PINDAH = [
        'usulan' => ['berjalan', 'dihentikan'],
        'berjalan' => ['jeda', 'dihentikan'],
        'jeda' => ['berjalan', 'dihentikan'],
        'dihentikan' => [],
    ];

    protected $table = 'agen_misi';

    protected $fillable = ['kode', 'tujuan', 'pemicu', 'status', 'dikonfirmasi_at'];

    protected $attributes = ['status' => 'usulan'];

    protected function casts(): array
    {
        return ['pemicu' => 'array', 'dikonfirmasi_at' => 'datetime'];
    }
}
