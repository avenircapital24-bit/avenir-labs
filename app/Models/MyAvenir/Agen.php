<?php

namespace App\Models\MyAvenir;

use Illuminate\Database\Eloquent\Model;

class Agen extends Model
{
    use MilikPengguna;

    protected $table = 'agen';

    protected $fillable = ['status'];

    protected $attributes = ['status' => 'aktif'];
}
