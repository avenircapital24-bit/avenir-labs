<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman mitra yang lama diarahkan ke workspace yang baru, supaya tautan, bookmark, dan editor lama membuka yang baru.
 * ?lama=1 tetap membuka yang lama. /mitra/dashboard sendiri diurus Mitra\Cms\HalamanController.
 */
class BukaMitraBaru
{
    private const HALAMAN = [
        'mitra.articles.index' => '#tulisan-artikel',
        'mitra.researches.index' => '#tulisan-riset',
        'mitra.profile' => '#profil',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $ke = self::HALAMAN[$request->route()?->getName()] ?? null;
        if (! $ke || ! config('cms.mitra_baru') || $request->boolean('lama') || ! $request->isMethod('GET') || $this->masihDiHalamanLama($request)) {
            return $next($request);
        }
        $request->session()->reflash(); // pesan dari editor lama ditampilkan halaman barunya

        return Inertia::location(route('mitra.dashboard').$ke);
    }

    /** Halaman lama yang dibuka dengan ?lama=1 tetap bisa dicari, diganti halamannya, dan dihapus isinya. Permintaan itu tidak membawa ?lama=1. */
    private function masihDiHalamanLama(Request $request): bool
    {
        return $request->header('X-Inertia') && parse_url((string) $request->headers->get('referer'), PHP_URL_PATH) === '/'.$request->path();
    }
}
