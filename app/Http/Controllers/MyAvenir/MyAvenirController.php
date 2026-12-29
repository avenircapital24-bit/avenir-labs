<?php

namespace App\Http\Controllers\MyAvenir;

use App\Http\Controllers\Controller;
use App\Models\MyAvenir\Kejadian;
use App\Services\MyAvenir\AgenContoh;
use App\Services\MyAvenir\DataContoh;
use App\Services\MyAvenir\Ditolak;
use App\Services\MyAvenir\RuangKerja;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pemilik datanya selalu akun yang sedang masuk. Tidak ada user_id yang dibaca dari permintaan. */
class MyAvenirController extends Controller
{
    public function __construct(private AgenContoh $agen, private DataContoh $data) {}

    public function halaman(Request $request): Response
    {
        return Inertia::render('V2/MyAvenir', [
            'keadaan' => $this->ruang($request)->keadaan(),
            'data' => ['fundamental' => $this->data->fundamental(), 'teknikal' => $this->data->teknikal()],
            'saran' => AgenContoh::SARAN,
        ]);
    }

    public function keadaan(Request $request): JsonResponse
    {
        return response()->json($this->ruang($request)->keadaan())->header('Cache-Control', 'no-store, private');
    }

    /** Data baca saja, bentuknya sama dengan yang nanti diisi sumber asli */
    public function data(string $kode, string $panel): JsonResponse
    {
        abort_unless(strtoupper($kode) === DataContoh::KODE, 404, 'Data emiten ini belum disambungkan.');

        return response()->json($panel === 'fundamental' ? $this->data->fundamental() : $this->data->teknikal());
    }

    public function pesan(Request $request): JsonResponse
    {
        $x = $request->validate(['isi' => ['required', 'string', 'max:'.config('my_avenir.maks_pesan')]]);

        return $this->kerjakan($request, fn (RuangKerja $r) => $this->agen->jawab($r, trim($x['isi'])));
    }

    public function status(Request $request): JsonResponse
    {
        $x = $request->validate(['status' => ['required', 'in:aktif,jeda']]);

        return $this->kerjakan($request, function (RuangKerja $r) use ($x) {
            $a = $r->agen();
            if ($a->status !== $x['status']) {
                $a->update($x);
                $r->catat('agen', $x['status'] === 'jeda' ? 'Agent dijeda' : 'Agent dilanjutkan');
            }
        });
    }

    public function misi(Request $request, string $id): JsonResponse
    {
        $x = $request->validate(['status' => ['required', 'in:berjalan,jeda,dihentikan']]);

        return $this->kerjakan($request, fn (RuangKerja $r) => $r->pindahkan($r->misi($id), $x['status']));
    }

    public function periksa(Request $request, string $id): JsonResponse
    {
        return $this->kerjakan($request, fn (RuangKerja $r) => $this->agen->periksa($r, $r->misi($id)));
    }

    public function tesis(Request $request, string $id): JsonResponse
    {
        $baris = ['present', 'array', 'max:12'];
        $x = $request->validate(['versi' => ['required', 'integer', 'min:1'], 'alasan' => ['required', 'string', 'max:300'], 'isi' => ['required', 'array:ringkas,asumsi,risiko,batal'], 'isi.ringkas' => ['required', 'string', 'max:1500'],
            'isi.asumsi' => $baris, 'isi.risiko' => $baris, 'isi.batal' => $baris, 'isi.asumsi.*' => ['required', 'string', 'max:300'], 'isi.risiko.*' => ['required', 'string', 'max:300'], 'isi.batal.*' => ['required', 'string', 'max:300']]);

        return $this->kerjakan($request, fn (RuangKerja $r) => $r->versiBaru($r->tesis($id), $x['versi'], array_map(fn ($v) => is_array($v) ? array_values($v) : $v, $x['isi']), $x['alasan']));
    }

    public function revisi(Request $request, int $id): JsonResponse
    {
        return $this->kerjakan($request, fn (RuangKerja $r) => $this->agen->revisi($r, $r->kejadian($id)));
    }

    public function dibaca(Request $request): JsonResponse
    {
        return $this->kerjakan($request, fn (RuangKerja $r) => Kejadian::milik($r->user)->where('alert', true)->whereNull('dibaca_at')->update(['dibaca_at' => now()]));
    }

    public function hapus(Request $request): JsonResponse
    {
        $request->validate(['yakin' => ['required', 'accepted']]);

        return $this->kerjakan($request, fn (RuangKerja $r) => $r->hapusSemua());
    }

    private function ruang(Request $request): RuangKerja
    {
        return new RuangKerja($request->user());
    }

    private function kerjakan(Request $request, Closure $kerja): JsonResponse
    {
        $r = $this->ruang($request);
        try {
            $kerja($r);
        } catch (Ditolak $e) {
            return response()->json(['message' => $e->getMessage(), 'keadaan' => $r->keadaan()], 409);
        }

        return $this->keadaan($request);
    }
}
