<?php

namespace App\Http\Controllers\MyAvenir;

use App\Http\Controllers\Controller;
use App\Models\MyAvenir\Studio\Kasus;
use App\Services\MyAvenir\Ditolak;
use App\Services\MyAvenir\Studio\Studio;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** Izin dan pencatatan ada di Studio. Di sini cuma bentuk permintaannya yang diperiksa. */
class StudioController extends Controller
{
    public function halaman(Request $request): Response
    {
        return Inertia::render('V2/Studio', ['keadaan' => $this->studio($request)->keadaan()]);
    }

    public function keadaan(Request $request): JsonResponse
    {
        return $this->balas($this->studio($request));
    }

    public function buka(Request $request, string $id): JsonResponse
    {
        return $this->balas($this->studio($request), $id);
    }

    public function kunci(Request $request, string $id): JsonResponse
    {
        return response()->json($this->studio($request)->kunci($id))->header('Cache-Control', 'no-store, private');
    }

    public function buat(Request $request): JsonResponse
    {
        $x = $request->validate(['jenis' => ['required', 'in:latihan,ujian'], 'kategori' => ['required', Rule::in(Kasus::KATEGORI)]] + $this->bentukSoal());

        return $this->kerjakan($request, fn (Studio $s) => $s->buat($x)->id);
    }

    public function soal(Request $request, string $id): JsonResponse
    {
        $x = $request->validate(['dasar' => ['required', 'integer', 'min:1']] + $this->bentukSoal());

        return $this->kerjakan($request, fn (Studio $s) => $s->soalBaru($id, $x), $id);
    }

    public function tulisKunci(Request $request, string $id): JsonResponse
    {
        $x = $request->validate(['dasar' => ['required', 'integer', 'min:0'], 'isi' => ['required', 'array:menolak,hitungan,sumber,per,poin'], 'isi.menolak' => ['required', 'boolean'],
            'isi.hitungan' => ['exclude_if:isi.menolak,true', 'required', 'array', 'min:1', 'max:10'], 'isi.hitungan.*' => ['array:nama,nilai,toleransi'], 'isi.hitungan.*.nama' => ['required', 'string', 'max:80'], 'isi.hitungan.*.nilai' => ['required', $this->angka(-1e15)], 'isi.hitungan.*.toleransi' => ['required', $this->angka(0)],
            'isi.sumber' => ['exclude_if:isi.menolak,true', 'required', 'string', 'max:120'], 'isi.per' => ['exclude_if:isi.menolak,true', 'required', 'string', 'max:80'],
            'isi.poin' => ['present', 'array', 'max:8'], 'isi.poin.*' => ['required', 'string', 'max:300']]);
        $x['isi'] += ['hitungan' => [], 'sumber' => '', 'per' => ''];
        $x['isi']['menolak'] = (bool) $x['isi']['menolak'];
        $x['isi']['hitungan'] = array_map(fn ($h) => ['nama' => $h['nama'], 'nilai' => (float) $h['nilai'], 'toleransi' => (float) $h['toleransi']], array_values($x['isi']['hitungan']));

        return $this->kerjakan($request, fn (Studio $s) => $s->kunciBaru($id, $x), $id);
    }

    public function ajukan(Request $request, string $id): JsonResponse
    {
        return $this->kerjakan($request, fn (Studio $s) => $s->ajukan($id), $id);
    }

    public function putusKasus(Request $request, string $id): JsonResponse
    {
        $x = $request->validate(['versi' => ['required', 'string', 'max:24']] + $this->bentukPutusan());

        return $this->kerjakan($request, fn (Studio $s) => $s->putusKasus($id, $x['versi'], (bool) $x['setuju'], $x['catatan'] ?? null), $id);
    }

    public function jalankan(Request $request, string $id): JsonResponse
    {
        return $this->kerjakan($request, fn (Studio $s) => $s->jalankan($id), $id);
    }

    public function ujiUlang(Request $request): JsonResponse
    {
        return $this->kerjakan($request, fn (Studio $s) => $s->ujiUlang() ? null : null);
    }

    public function nilai(Request $request, string $id): JsonResponse
    {
        $x = $request->validate(['dasar' => ['required', 'integer', 'min:0'], 'skor' => ['required', 'array:'.implode(',', Studio::DINILAI_ORANG)], 'label' => ['present', 'array'], 'label.*' => [Rule::in(Studio::LABEL)], 'koreksi' => ['nullable', 'string', 'max:1000']]
            + array_fill_keys(array_map(fn ($b) => "skor.$b", Studio::DINILAI_ORANG), ['required', $this->angka(0)]));

        return $this->kerjakan($request, fn (Studio $s) => $s->nilai($id, $x)->id);
    }

    public function putusNilai(Request $request, string $id): JsonResponse
    {
        $x = $request->validate(['versi' => ['required', 'integer', 'min:1']] + $this->bentukPutusan());

        return $this->kerjakan($request, fn (Studio $s) => $s->putusNilai($id, $x['versi'], (bool) $x['setuju'], $x['catatan'] ?? null)->id);
    }

    public function rubrik(Request $request): JsonResponse
    {
        $b = ['angka', 'sumber', 'kelengkapan', 'tesis', 'batas', 'misi'];
        $x = $request->validate(['dasar' => ['required', 'integer', 'min:1'], 'bobot' => ['required', 'array:'.implode(',', $b)]] + array_fill_keys(array_map(fn ($k) => "bobot.$k", $b), ['required', 'integer', 'min:0', 'max:100']));

        return $this->kerjakan($request, fn (Studio $s) => $s->rubrikBaru($x['dasar'], array_map(intval(...), $x['bobot'])));
    }

    public function peran(Request $request): JsonResponse
    {
        $x = $request->validate(['id' => ['required', 'uuid'], 'peran' => ['nullable', 'in:analis,reviewer']]);

        return $this->kerjakan($request, fn (Studio $s) => $s->aturPeran($x['id'], $x['peran'] ?? null));
    }

    public function contoh(Request $request): JsonResponse
    {
        return $this->kerjakan($request, fn (Studio $s) => $s->contoh());
    }

    private function bentukSoal(): array
    {
        return ['soal' => ['required', 'string', 'max:1000'], 'alat' => ['required', 'array', 'min:1'], 'alat.*' => ['distinct', 'in:fundamental,teknikal']];
    }

    /** Aturan `numeric` meloloskan 1e400, padahal nilainya tak hingga dan tidak bisa disimpan */
    private function angka(float $kecil, float $besar = 1e15): Closure
    {
        return fn ($nama, $x, $gagal) => is_numeric($x) && (float) $x >= $kecil && (float) $x <= $besar || $gagal('Isi dengan angka biasa'.($kecil < 0 ? '.' : ', nol atau lebih.'));
    }

    private function bentukPutusan(): array
    {
        return ['setuju' => ['required', 'boolean'], 'catatan' => ['nullable', 'required_if:setuju,false', 'string', 'max:500']];
    }

    private function studio(Request $request): Studio
    {
        return app()->make(Studio::class, ['user' => $request->user()]);
    }

    private function kerjakan(Request $request, Closure $kerja, ?string $buka = null): JsonResponse
    {
        try {
            $id = $kerja($this->studio($request));
        } catch (Ditolak $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (UniqueConstraintViolationException) {
            // Dua orang menyimpan versi yang sama pada saat bersamaan. Yang kedua diminta membaca dulu.
            return response()->json(['message' => 'Baru saja diubah orang lain. Muat ulang dulu, lalu coba lagi.'], 409);
        } catch (QueryException $e) {
            // Pesan aslinya memuat isi yang gagal disimpan, termasuk kunci jawaban. Yang masuk log cuma kodenya.
            report(new RuntimeException('Training Studio gagal menyimpan, kode '.$e->getCode()));

            return response()->json(['message' => 'Gagal menyimpan. Coba lagi.'], 500);
        }

        // Studio dibuat ulang, karena peran orang ini bisa baru saja berubah
        return $this->balas($this->studio($request), $buka ?? $id);
    }

    private function balas(Studio $s, ?string $buka = null): JsonResponse
    {
        return response()->json(['kasus' => $buka ? $s->buka($buka) : null, 'keadaan' => $s->keadaan()])->header('Cache-Control', 'no-store, private');
    }
}
