<?php

namespace App\Models\MyAvenir\Studio;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Kasus extends Model
{
    use HasUlids;

    public const KATEGORI = ['fundamental', 'teknikal', 'simulasi', 'batas'];

    protected $table = 'studio_kasus';

    protected $attributes = ['status' => 'draf', 'soal_versi' => 0, 'kunci_versi' => 0];

    protected $fillable = ['nomor', 'jenis', 'kategori', 'status', 'soal_versi', 'kunci_versi', 'pembuat_id'];

    protected function casts(): array
    {
        return ['soal_versi' => 'integer', 'kunci_versi' => 'integer'];
    }

    public function versi(): string
    {
        return $this->soal_versi.'.'.$this->kunci_versi;
    }
}
