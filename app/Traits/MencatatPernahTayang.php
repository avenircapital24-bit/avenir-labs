<?php

namespace App\Traits;

/**
 * Waktu tulisan pertama kali tayang dicatat begitu statusnya keluar dari "published".
 * Dipakai supaya alamat yang sudah pernah tayang tidak berganti waktu judulnya diubah dan tulisannya diterbitkan lagi.
 */
trait MencatatPernahTayang
{
    protected static function bootMencatatPernahTayang(): void
    {
        static::updating(function ($row) {
            if ($row->isDirty('status') && $row->getOriginal('status') === 'published' && ! $row->first_published_at) {
                $row->first_published_at = $row->getOriginal('published_at') ?? $row->getOriginal('created_at') ?? now();
            }
        });
    }
}
