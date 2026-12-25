<?php

namespace App\Http\Controllers;

use App\Services\WatchlistV3\DatasetExporter;
use App\Services\WatchlistV3\WatchlistStore;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Data halaman Watchlist yang sudah dihitung di server. Aksesnya sama dengan halamannya: auth, verified, premium:watchlist. */
class WatchlistV3Controller extends Controller
{
    public function __construct(private WatchlistStore $store) {}

    public static function tesisSegera(): bool
    {
        $flag = config('services.watchlist.tesis_coming_soon');

        return $flag !== null ? filter_var($flag, FILTER_VALIDATE_BOOLEAN) : app()->environment('production') && ! WatchlistStore::diDemo();
    }

    public static function props(?array $meta): array
    {
        $segera = self::tesisSegera();
        if ($segera) {
            unset($meta['kalibrasi'], $meta['tanggalTesis']);
        }

        return ['meta' => $meta, 'tesisSegera' => $segera, 'picksFinal' => (bool) config('services.watchlist.picks.aturan_final')];
    }

    public function keadaan(Request $request): JsonResponse
    {
        $keadaan = $this->store->keadaan();
        if ($keadaan['gagal'] && ! $this->pengelola($request)) {
            unset($keadaan['gagal']['pesan']);
        }

        return response()->json($keadaan)->header('Cache-Control', 'no-store');
    }

    /**
     * Penyusunan pertama, diminta oleh halaman yang belum punya data. Sesudah itu dikerjakan watchlist:calculate.
     * Sesudah gagal, pengunjung biasa baru bisa memicunya lagi sepuluh menit kemudian.
     */
    public function susun(Request $request, DatasetExporter $exporter): JsonResponse
    {
        abort_unless(WatchlistStore::dipakai(), 404);
        $keadaan = $this->store->keadaan();
        $tunggu = $keadaan['gagal'] && ! $this->pengelola($request) && Carbon::parse($keadaan['gagal']['jam'])->gt(now()->subMinutes(10));

        if (! $keadaan['siap'] && ! $keadaan['berjalan'] && ! $tunggu) {
            ignore_user_abort(true);
            @set_time_limit(600);
            @ini_set('memory_limit', '1024M');
            try {
                $this->store->susun($exporter);
            } catch (Throwable $e) {
                if ($e->getCode() !== WatchlistStore::SEDANG_BERJALAN) {
                    report($e);
                }
            }
        }

        return $this->keadaan($request);
    }

    private function pengelola(Request $request): bool
    {
        return (bool) $request->user()?->hasAnyRole(['admin', 'tim_internal']);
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
