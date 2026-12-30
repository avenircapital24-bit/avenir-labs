<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LaporanKeuangan\PembacaLaporan;
use App\Services\LaporanKeuangan\PengisiLaporan;
use App\Services\LaporanKeuangan\RincianPendapatan;
use App\Services\LaporanKeuangan\SegmenOperasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Isi menu Finansial Terminal: tiga laporan sekaligus, akun per akun dari xlsx IDX. */
class LaporanKeuanganController extends Controller
{
    public function show(Request $request, string $symbol, PembacaLaporan $pembaca, PengisiLaporan $pengisi): JsonResponse
    {
        $kode = strtoupper($symbol);
        $data = $pembaca->ambil($kode, (string) $request->query('periode', 'tahunan'), strtoupper((string) $request->query('mata_uang')));
        if (!$data['ada_xlsx']) {
            // Filenya sudah ada di arsip tapi belum giliran dibaca, supaya layar tidak bilang "tidak ada".
            $data['sedang_dimasukkan'] = $pengisi->tersedia() && DB::table('fs_fill_items')->where('kode', $kode)->where('status', 'menunggu')->exists();
            if ($data['sedang_dimasukkan'] && $request->user()?->hasAnyRole(['admin', 'tim_internal']) && ($sebab = $pengisi->sebabBerhenti())) {
                $data['catatan_admin'] = "Pengisian berhenti: {$sebab}.";
            }
        } elseif ($data['periode'] === 'kumulatif' && ($segmen = SegmenOperasi::untuk($kode))) {
            $data['segmen_operasi'] = $segmen;
        }

        if ($data['ada_xlsx'] && $data['periode'] === 'kumulatif' && ($jenis = RincianPendapatan::untuk($kode))) {
            $data['jenis_pendapatan'] = $jenis;
        }

        // Tanpa xlsx, segmennya tetap dikirim supaya bisa ikut diagram dari ringkasan kuartalan.
        if (!$data['ada_xlsx'] && $request->query('periode') === 'kumulatif' && ($segmen = SegmenOperasi::untuk($kode))) {
            $data['segmen_operasi'] = $segmen;
        }

        return response()->json($data)->header('Cache-Control', 'private, max-age=300');
    }
}
