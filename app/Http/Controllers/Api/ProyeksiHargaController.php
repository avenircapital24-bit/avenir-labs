<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Proyeksi\RekamJejak;
use App\Services\Proyeksi\Setelan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Proyeksi harga AI satu emiten. Cuma membaca, tidak pernah memanggil AI. */
class ProyeksiHargaController extends Controller
{
    public function show(Request $request, string $symbol, RekamJejak $rekam): JsonResponse
    {
        $kode = preg_replace('/\.JK$/', '', strtoupper(trim($symbol)));
        abort_unless(preg_match('/^[A-Z0-9-]{2,20}$/', $kode) === 1, 422, 'Kode saham tidak valid.');
        // Selama mati, member tidak melihat apa pun. Tim melihat contoh tampilannya.
        if (! Setelan::ambil()['aktif']) {
            return response()->json(['aktif' => false, 'tim' => $request->user()->hasAnyRole(['admin', 'tim_internal'])]);
        }
        $p = DB::table('proyeksi_harga')->where('kode', $kode)->where('status', 'selesai')->orderByDesc('tanggal')->first();

        return response()->json(['aktif' => true, 'kode' => $kode, 'proyeksi' => $p ? $this->proyeksi($p) : null, 'rekam' => ['emiten' => $rekam->ringkas($kode), 'semua' => $rekam->ringkas()], 'cukup' => config('proyeksi.min_dinilai')]);
    }

    private function proyeksi(object $p): array
    {
        $h = json_decode($p->hasil, true);
        $tanggal = substr((string) $p->tanggal, 0, 10);
        $harga = DB::table('stock_prices')->where('kode', $p->kode)->where('close', '>', 0)->where('volume', '>', 0)->orderByDesc('date')->limit(60)->get(['date', 'close'])->reverse()->map(fn ($r) => [substr((string) $r->date, 0, 10), (float) $r->close])->values();
        $sesudah = $harga->filter(fn ($r) => $r[0] > $tanggal);
        $tembus = $sesudah->first(fn ($r) => (isset($h['batal']['bawah']) && $r[1] < $h['batal']['bawah']['v']) || (isset($h['batal']['atas']) && $r[1] > $h['batal']['atas']['v']));

        return [
            'tanggal' => $tanggal, 'harga' => $h['harga'], 'keyakinan' => $h['keyakinan'], 'horizon' => $h['horizon'], 'batal' => $h['batal'], 'tembus' => $tembus[0] ?? null, 'sesi_lewat' => $sesudah->count(),
            'teknikal' => $h['teknikal'], 'risiko' => $h['risiko'], 'tesis_status' => $h['tesis_status'],
            // Kutipan tulisan premium tidak ikut dikirim ke browser
            'tesis' => array_map(fn ($x) => array_diff_key($x, ['kutipan' => 1]), $h['tesis']),
            'model' => config('proyeksi.model')[$p->model]['nama'] ?? $p->model, 'deret' => $harga->filter(fn ($r) => $r[0] <= $tanggal)->slice(-40)->values(), 'nyata' => $sesudah->values(),
        ];
    }
}
