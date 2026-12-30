<?php

namespace App\Models\MyAvenir;

use LogicException;

/** Baris yang sudah dicatat tidak bisa diubah, kecuali kolom yang disebut di BOLEH_BERUBAH */
trait CumaBertambah
{
    public static function bootCumaBertambah(): void
    {
        static::updating(fn ($m) => array_diff(array_keys($m->getDirty()), static::BOLEH_BERUBAH) ? throw new LogicException('Catatan ini tidak bisa diubah.') : null);
        static::deleting(fn () => throw new LogicException('Catatan ini tidak bisa dihapus satu per satu.'));
    }
}
