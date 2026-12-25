<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Editor lama mitra diarahkan ke editor yang baru, supaya tautan di email revisi, bookmark, dan daftar lama membuka yang baru.
 * ?lama=1 tetap membuka yang lama.
 */
class BukaTulisMitra
{
    private const RUTE = [
        'mitra.articles.create' => ['artikel', null],
        'mitra.articles.edit' => ['artikel', 'article'],
        'mitra.researches.create' => ['katalog', null],
        'mitra.researches.edit' => ['katalog', 'research'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $r = self::RUTE[$request->route()?->getName()] ?? null;
        if (! $r || ! config('cms.mitra_baru') || $request->boolean('lama') || ! $request->isMethod('GET')) {
            return $next($request);
        }
        $id = $r[1] ? $request->route($r[1]) : 'baru';
        $id = is_object($id) ? $id->getKey() : ($r[1] ? (int) $id : $id);

        // Inertia::location memuat ulang halaman penuh, karena editornya bukan halaman Inertia
        return Inertia::location(route('mitra.cms.tulis')."#{$r[0]}/{$id}");
    }
}
