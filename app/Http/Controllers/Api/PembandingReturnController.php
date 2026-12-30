<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Harga penutupan beberapa emiten sekaligus dan IHSG, untuk kartu Perbandingan Return Kumulatif. Hanya membaca.
 * Harga emiten dari stock_prices tanpa diubah (pemecahan saham disesuaikan mesin Terminal), IHSG dari market_snapshots.
 */
class PembandingReturnController extends Controller
{
    public const MAKS_EMITEN = 12;

    public function __invoke(Request $request): JsonResponse
    {
        $kode = collect(explode(',', strtoupper((string) $request->query('kode'))))->map('trim')
            ->filter(fn (string $k) => preg_match('/^[A-Z0-9]{2,8}$/', $k))->unique()->take(self::MAKS_EMITEN)->values()->all();

        $harga = array_fill_keys($kode, ['t' => [], 'c' => [], 'diam' => []]);
        if ($kode !== []) {
            // `diam`: urutan hari tanpa transaksi, dipakai mesin untuk mengenali harga yang hanya disalin saat suspensi
            foreach (DB::table('stock_prices')->whereIn('kode', $kode)->where('close', '>', 0)->orderBy('kode')->orderBy('date')->cursor() as $r) {
                $h = &$harga[strtoupper((string) $r->kode)];
                if (! ((float) ($r->volume ?? 0) > 0)) {
                    $h['diam'][] = count($h['t']);
                }
                $h['t'][] = substr((string) $r->date, 0, 10);
                $h['c'][] = (float) $r->close;
                unset($h);
            }
        }

        $ihsg = DB::table('market_snapshots')->where('symbol_or_metric', 'IHSG')->where('value', '>', 0)->orderBy('date')->get(['date', 'value']);

        return response()->json([
            'harga' => (object) array_filter($harga, fn (array $h) => $h['t'] !== []),
            'ihsg' => ['t' => $ihsg->map(fn ($r) => substr((string) $r->date, 0, 10))->all(), 'c' => $ihsg->map(fn ($r) => round((float) $r->value, 2))->all()],
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
