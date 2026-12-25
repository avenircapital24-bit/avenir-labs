<?php

namespace App\Services\Cms;

use App\Models\Article;
use App\Models\News;
use App\Models\Research;
use Illuminate\Support\Facades\Cache;

/**
 * Tulisan terjadwal disimpan dengan status "scheduled". Semua halaman publik hanya membaca status "published",
 * jadi tulisannya tidak bocor sebelum waktunya. Perintah cms:terbitkan-terjadwal memanggil kelas ini tiap menit.
 */
class JadwalTerbit
{
    public const STATUS = 'scheduled';

    public function terbitkan(): int
    {
        $n = 0;

        foreach ([Article::class => 'published_at', News::class => 'published_at', Research::class => 'scheduled_at'] as $model => $kolom) {
            foreach ($model::query()->where('status', self::STATUS)->whereNotNull($kolom)->where($kolom, '<=', now())->get() as $row) {
                $row->status = 'published';
                if ($model === Research::class) {
                    $row->created_at = $row->scheduled_at; // katalog diurutkan dan diberi tanggal dari created_at
                    $row->scheduled_at = null;
                }
                $row->save();
                $n++;
            }
        }

        if ($n) {
            Cache::flush(); // sama seperti approve riset: daftar publik langsung menampilkan tulisan barunya
        }

        return $n;
    }
}
