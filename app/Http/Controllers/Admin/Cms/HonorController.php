<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Services\Honor\AgenNilai;
use App\Services\Honor\RekapHonor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Berkas pendukung honor mitra. Bukti dan rekap khusus admin, usulan nilai juga buat tim internal. */
class HonorController extends Controller
{
    public function bukti(Request $request, int $id)
    {
        abort_unless($request->user()->hasRole('admin'), 403);
        $path = DB::table('honor_batch')->where('id', $id)->value('bukti_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'bukti-transfer-'.$id.'.'.pathinfo($path, PATHINFO_EXTENSION), ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Usulan nilai dari AI buat mengisi formulir. Tidak menyimpan nilai, menyetujui, atau menerbitkan apa pun. */
    public function agen(Request $request, AgenNilai $agen, string $id)
    {
        try {
            return response()->json(['usulan' => $agen->usulkan($request->user(), $id), 'sisa' => AgenNilai::sisa()]);
        } catch (Tolak $e) {
            return response()->json(['pesan' => $e->getMessage()], 409);
        }
    }

    /** Rekap satu bulan yang siap dicetak */
    public function rekap(Request $request, RekapHonor $rekap, string $periode)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        return response()->view('admin-cms.honor-rekap', ['periode' => $periode, 'batch' => $rekap->bulan($periode)->groupBy('batch')])->header('Cache-Control', 'no-store, private');
    }
}
