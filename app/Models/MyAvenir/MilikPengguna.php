<?php

namespace App\Models\MyAvenir;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Baris yang cuma boleh dilihat pemiliknya.
 * Baca lewat milik($user) dan buat lewat buatUntuk($user, ...). user_id tidak bisa diisi dari luar dan tidak bisa berpindah.
 */
trait MilikPengguna
{
    public static function bootMilikPengguna(): void
    {
        static::creating(fn ($m) => $m->user_id ?: throw new LogicException('Pemiliknya belum ada.'));
        static::updating(fn ($m) => $m->isDirty('user_id') ? throw new LogicException('Pemiliknya tidak bisa diganti.') : null);
    }

    public function scopeMilik(Builder $q, User $user): void
    {
        $q->where($this->qualifyColumn('user_id'), $user->getKey());
    }

    public static function buatUntuk(User $user, array $isi = []): static
    {
        $m = new static($isi);
        $m->user_id = $user->getKey();
        $m->save();

        return $m;
    }
}
