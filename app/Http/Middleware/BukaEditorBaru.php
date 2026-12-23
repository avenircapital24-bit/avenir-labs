<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tombol tambah dan ubah di halaman lama diarahkan ke editor baru. Alamat lamanya tetap ada,
 * dan ?lama=1 membuka form yang lama kalau sewaktu-waktu dibutuhkan.
 */
class BukaEditorBaru
{
    private const RUTE = [
        'admin.articles.create' => ['artikel', null],
        'admin.articles.edit' => ['artikel', 'article'],
        'admin.katalog-riset.create' => ['katalog', null],
        'admin.katalog-riset.edit' => ['katalog', 'katalog_riset'],
        'admin.news.create' => ['news', null],
        'admin.news.edit' => ['news', 'news'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $r = self::RUTE[$request->route()?->getName()] ?? null;
        if (! $r || ! config('cms.admin_baru') || $request->boolean('lama')) {
            return $next($request);
        }

        $id = $r[1] ? $request->route($r[1]) : 'baru';
        $id = is_object($id) ? $id->getKey() : $id;

        // Inertia::location memuat ulang halaman penuh, karena editornya bukan halaman Inertia
        return Inertia::location(route('admin.cms.tulis')."#{$r[0]}/{$id}");
    }
}
