<?php

namespace App\Http\Controllers;

use App\Services\WatchlistV3\WatchlistStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** Data halaman Watchlist yang sudah dihitung di server. Aksesnya sama dengan halamannya: auth, verified, premium:watchlist. */
class WatchlistV3Controller extends Controller
{
    public function __construct(private WatchlistStore $store) {}

    public static function tesisSegera(): bool
    {
        $flag = config('services.watchlist.tesis_coming_soon');

        return $flag !== null ? filter_var($flag, FILTER_VALIDATE_BOOLEAN) : app()->environment('production');
    }

    public static function props(array $meta): array
    {
        $segera = self::tesisSegera();
        if ($segera) {
            unset($meta['kalibrasi'], $meta['tanggalTesis']);
        }

        return ['meta' => $meta, 'tesisSegera' => $segera, 'picksFinal' => (bool) config('services.watchlist.picks.aturan_final')];
    }

    public function data(Request $request, string $bagian): Response
    {
        return $this->kirim($request, $bagian);
    }

    public function harian(Request $request, string $jenis, string $tanggal): Response
    {
        abort_if($jenis === 'tesis' && self::tesisSegera(), 404);

        return $this->kirim($request, "$jenis/$tanggal");
    }

    public function saham(string $symbol): JsonResponse
    {
        $meta = $this->store->meta();
        abort_unless($meta !== null, 404);
        $kode = strtoupper($symbol);
        $isi = Cache::remember("watchlist-v3:{$meta['versi']}:$kode", 21600, fn () => $this->store->saham($kode, $meta['days']) ?? false);
        abort_unless($isi, 404);

        return response()->json($isi)->header('Cache-Control', 'private, max-age=600');
    }

    private function kirim(Request $request, string $nama): Response
    {
        $berkas = $this->store->baca($nama);
        abort_unless($berkas !== null, 404);
        [$isi, $etag] = $berkas;

        $respons = response('', 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-cache', 'Vary' => 'Accept-Encoding']);
        $respons->setEtag($etag, true);
        if ($respons->isNotModified($request)) {
            return $respons;
        }

        return in_array('gzip', $request->getEncodings(), true)
            ? $respons->setContent($isi)->header('Content-Encoding', 'gzip')
            : $respons->setContent(gzdecode($isi));
    }
}
