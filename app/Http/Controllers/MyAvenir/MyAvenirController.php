<?php

namespace App\Http\Controllers\MyAvenir;

use App\Http\Controllers\Controller;
use App\Services\MyAvenir\AgenAvenir;
use App\Services\MyAvenir\AgenContoh;
use App\Services\MyAvenir\AiTidakBisa;
use App\Services\MyAvenir\DataAvenir;
use App\Services\MyAvenir\DataContoh;
use App\Services\MyAvenir\DataMakro;
use App\Services\MyAvenir\DataRiset;
use App\Services\MyAvenir\Ditolak;
use App\Services\MyAvenir\JatahAi;
use App\Services\MyAvenir\OtakAi;
use App\Services\MyAvenir\RuangKerja;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as JawabanHttp;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Pemilik datanya selalu akun yang sedang masuk. Tidak ada user_id yang dibaca dari permintaan. */
class MyAvenirController extends Controller
{
    public function __construct(private AgenContoh $contoh, private AgenAvenir $avenir, private DataContoh $data, private DataAvenir $asli) {}

    public function halaman(Request $request): Response|JawabanHttp
    {
        $asli = DataAvenir::boleh($request->user());
        // Izin mikrofon menempel di dokumen yang dimuat penuh, jadi pindah lewat tautan Inertia dimuat ulang sekali
        if ($asli && $request->header('X-Inertia') && ! $request->header('X-Inertia-Partial-Component')) {
            return Inertia::location($request->fullUrl());
        }
        $request->attributes->set('izin_mikrofon', $asli);
        $keadaan = $this->ruang($request)->keadaan();
        $pantauan = $asli ? $this->asli->pantauan($request->user()) : [];

        return Inertia::render('V2/MyAvenir', [
            'keadaan' => $keadaan,
            'data' => $asli ? $this->asli->emiten($this->asli->awal($keadaan['misi'], $pantauan)) : $this->isiContoh(),
            'asli' => $asli,
            'pantauan' => $pantauan,
        ]);
    }

    public function keadaan(Request $request): JsonResponse
    {
        return response()->json($this->ruang($request)->keadaan())->header('Cache-Control', 'no-store, private');
    }

    /** Data satu emiten, baca saja. DEMO untuk semua yang boleh membuka halaman ini, emiten sungguhan cuma untuk admin. */
    public function data(Request $request, string $kode): JsonResponse
    {
        $kode = strtoupper($kode);
        $contoh = $kode === DataContoh::KODE;
        abort_unless($contoh || (DataAvenir::boleh($request->user()) && $this->asli->nama($kode) !== null), 404, 'Data emiten ini belum disambungkan.');

        return response()->json($contoh ? $this->isiContoh() : $this->asli->emiten($kode))->header('Cache-Control', 'no-store, private');
    }

    /** Broker summary dan big money satu emiten. Diminta waktu bagian Flow dibuka, karena kirimannya besar. */
    public function flow(Request $request, string $kode): JsonResponse
    {
        $kode = strtoupper($kode);
        abort_unless(DataAvenir::boleh($request->user()) && $this->asli->nama($kode) !== null, 404, 'Data emiten ini belum disambungkan.');

        return response()->json($this->asli->flow($kode))->header('Cache-Control', 'no-store, private');
    }

    /** Tulisan Avenir yang sudah terbit untuk satu emiten, sesuai hak akses akunnya */
    public function riset(Request $request, DataRiset $riset, string $kode): JsonResponse
    {
        $kode = strtoupper($kode);
        abort_unless(DataAvenir::boleh($request->user()) && $this->asli->nama($kode) !== null, 404, 'Data emiten ini belum disambungkan.');

        return response()->json($riset->untuk($request->user(), $kode))->header('Cache-Control', 'no-store, private');
    }

    public function cari(Request $request): JsonResponse
    {
        abort_unless(DataAvenir::boleh($request->user()), 404);
        $x = $request->validate(['q' => ['required', 'string', 'max:40']]);

        return response()->json($this->asli->cari($x['q']))->header('Cache-Control', 'no-store, private');
    }

    /** Angka Dashboard Makro, baca saja. Diminta terpisah supaya halamannya tidak menunggu. */
    public function makro(Request $request, DataMakro $makro): JsonResponse
    {
        abort_unless(DataAvenir::boleh($request->user()), 404);

        return response()->json($makro->isi())->header('Cache-Control', 'no-store, private');
    }

    public function pesan(Request $request): JsonResponse
    {
        $x = $request->validate(['isi' => ['required', 'string', 'max:'.config('my_avenir.maks_pesan')], 'kode' => ['nullable', 'string', 'regex:/^[A-Z]{4}$/']]);
        // Emiten yang sedang dibuka di layar cuma dipakai kalau memang ada di daftar
        $layar = isset($x['kode']) && DataAvenir::boleh($request->user()) && $this->asli->nama($x['kode']) !== null ? $x['kode'] : null;

        return $this->kerjakan($request, fn (RuangKerja $r) => $this->agen($request)->jawab($r, trim($x['isi']), $layar));
    }

    /**
     * Pesan admin, dijawab selagi ditulis. Tiap baris satu JSON: teks, tahap, ulang (yang sudah tampil dibuang), lalu selesai dengan keadaan terakhir.
     * AI yang tidak bisa dipakai diganti aturan tetap, dan sebabnya ikut ditulis di jawabannya.
     */
    public function alir(Request $request, OtakAi $otak): StreamedResponse
    {
        abort_unless(DataAvenir::boleh($request->user()), 404);
        $x = $request->validate(['isi' => ['required', 'string', 'max:'.config('my_avenir.maks_pesan')], 'kode' => ['nullable', 'string', 'regex:/^[A-Z]{4}$/'], 'suara' => ['nullable', 'boolean']]);
        [$isi, $layar] = [trim($x['isi']), isset($x['kode']) && $this->asli->nama($x['kode']) !== null ? $x['kode'] : null];
        $r = $this->ruang($request);

        return response()->stream(function () use ($r, $isi, $layar, $x, $otak) {
            ignore_user_abort(true); // jawaban yang sudah dibayar tetap disimpan walau halamannya ditutup
            @set_time_limit(120);
            $kirim = function (array $b) {
                echo json_encode($b, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };
            $galat = null;
            try {
                if (! AgenAvenir::perluAturan($isi)) {
                    try {
                        $otak->jawab($r, $isi, $layar, (bool) ($x['suara'] ?? false), $kirim);

                        return $kirim(['t' => 'selesai', 'keadaan' => $r->keadaan()]);
                    } catch (AiTidakBisa $e) {
                        $kirim(['t' => 'ulang']);
                        $r->sebabAturan = $e->getMessage();
                    }
                }
                $this->avenir->jawab($r, $isi, $layar);
            } catch (Ditolak $e) {
                $galat = $e->getMessage();
            } catch (Throwable $e) {
                report($e);
                $galat = 'Ada yang gagal di server. Coba lagi.';
            }
            $kirim(['t' => 'selesai', 'keadaan' => $r->keadaan()] + ($galat ? ['galat' => $galat] : []));
        }, 200, ['Content-Type' => 'application/x-ndjson; charset=utf-8', 'Cache-Control' => 'no-store, private', 'X-Accel-Buffering' => 'no']);
    }

    /** Menyalakan atau mematikan AI untuk semua admin */
    public function ai(Request $request, JatahAi $jatah): JsonResponse
    {
        abort_unless(DataAvenir::boleh($request->user()), 404);
        $x = $request->validate(['nyala' => ['required', 'boolean']]);

        return $this->kerjakan($request, function (RuangKerja $r) use ($x, $jatah) {
            $jatah->saklar($nyala = (bool) $x['nyala']);
            $r->catat('agen', $nyala ? 'Jawaban AI dinyalakan' : 'Jawaban AI dimatikan');
        });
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
        return $this->kerjakan($request, fn (RuangKerja $r) => $this->agen($request)->periksa($r, $r->misi($id)));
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
        return $this->kerjakan($request, fn (RuangKerja $r) => $this->contoh->revisi($r, $r->kejadian($id)));
    }

    public function dibaca(Request $request): JsonResponse
    {
        return $this->kerjakan($request, fn (RuangKerja $r) => $r->kejadianTerlihat()->where('alert', true)->whereNull('dibaca_at')->update(['dibaca_at' => now()]));
    }

    public function hapus(Request $request): JsonResponse
    {
        $request->validate(['yakin' => ['required', 'accepted']]);

        return $this->kerjakan($request, fn (RuangKerja $r) => $r->hapusSemua());
    }

    private function agen(Request $request): AgenContoh
    {
        return DataAvenir::boleh($request->user()) ? $this->avenir : $this->contoh;
    }

    private function isiContoh(): array
    {
        return ['kode' => DataContoh::KODE, 'nama' => 'PT Contoh Nusantara', 'contoh' => true, 'saran' => AgenContoh::SARAN, 'fundamental' => $this->data->fundamental(), 'teknikal' => $this->data->teknikal()];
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
