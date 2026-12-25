<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Admin\Cms\TulisanController;
use App\Models\User;
use App\Services\Cms\JadwalTerbit;
use App\Services\Cms\Tulisan;
use App\Services\Mitra\IsiAman;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Editor mitra (/mitra/tulis). Layar dan aturan isiannya sama dengan editor admin, haknya mengikuti controller mitra yang lama:
 * penulisnya selalu akun yang masuk, statusnya cuma draft atau menunggu persetujuan, dan isinya selalu premium.
 * Kolom milik admin yang ikut dikirim diabaikan, bukan ditolak.
 */
class TulisController extends TulisanController
{
    /** Diisi atau diatur tim waktu review, jadi tidak pernah diambil dari kiriman mitra */
    private const MILIK_TIM = ['badge', 'primary_ticker'];

    public function __construct(private IsiAman $isi) {}

    public function halaman(Request $request)
    {
        if (! config('cms.mitra_baru')) {
            return redirect()->route('mitra.articles.create');
        }
        if ($request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }
        $akun = self::akun($request->user());

        return response()->view('admin-cms.form', ['mitra' => true, 'cms' => [
            'csrf' => csrf_token(),
            'mitra' => true,
            'akun' => $akun,
            'simpanan' => 'mitra-'.$akun,
            'penulis' => ['@type' => 'Person', 'name' => $request->user()->name],
            'rute' => [
                'tulisan' => '/mitra/cms/tulisan',
                'cari' => route('mitra.cms.cari', [], false),
                'judul' => route('mitra.cms.judul', [], false),
                'emiten' => route('mitra.cms.emiten', [], false),
                'gambar' => route('mitra.cms.gambar', [], false),
            ],
        ]])->header('Cache-Control', 'no-store');
    }

    public function show(string $jenis, int $id): JsonResponse
    {
        $row = (Tulisan::JENIS[$jenis]['model'])::query()->find($id);
        abort_if($row && ! $this->milik($jenis, $row, request()->user()), 403);

        return response()->json(['baris' => $row ? $this->baris($jenis, $row) : null]);
    }

    public function simpan(Request $request, string $jenis): JsonResponse
    {
        $user = $request->user();
        if ($request->filled('akun') && $request->input('akun') !== self::akun($user)) {
            return response()->json(['message' => 'browser ini sekarang masuk dengan akun lain. Masuk lagi dengan akunmu yang tadi'], 422);
        }
        $aturan = array_diff_key($this->aturan($jenis), array_flip(self::MILIK_TIM));
        $isian = $request->validate(['status' => 'required|string'] + $aturan, self::PESAN, self::NAMA);

        [$row, $semula, $catatan, $lama] = DB::transaction(function () use ($request, $jenis, $user, $isian) {
            [$row, $ulang] = $this->ambil($request, $jenis, $user);
            abort_if($row->exists && ! $this->milik($jenis, $row, $user), 403);
            if ($row->exists && ! $ulang && $request->filled('rev') && $request->input('rev') !== Tulisan::rev($row)) {
                return [null, null, null, []];
            }
            if ($ulang && ! in_array($row->status, ['draft', ...Tulisan::MENUNGGU])) {
                return [$row, $row->status, 'Tulisan ini sudah terkirim sebelumnya dan sudah diproses tim, jadi versi di situs yang dibuka.', []];
            }
            $semula = $row->status;

            return [$row, $semula, null, $this->tulis($request, $jenis, $row, $user, $isian)];
        }, 3);
        if (! $row) {
            return response()->json(['message' => 'Tulisan ini sudah berubah di situs.'], 409);
        }

        array_map([Tulisan::class, 'hapusBerkas'], $lama);
        $row->refresh();
        $antre = $row->status === 'pending_approval';
        $baru = $antre && ! in_array($semula, Tulisan::MENUNGGU);
        if ($baru && ! $catatan) {
            // Emailnya cuma waktu tulisannya baru masuk antrean, sama seperti form lama
            app($jenis === 'artikel' ? ArticleController::class : ResearchController::class)->sendApprovalNotificationToInternalTeam($row);
        }

        return response()->json([
            'baris' => $this->baris($jenis, $row),
            'pesan' => $catatan ?: match (true) {
                $baru => 'Terkirim. Tim Avenir review dulu, baru tulisannya tayang.',
                $antre => 'Perubahanmu tersimpan. Tulisannya masih antre direview.',
                default => 'Draft tersimpan, belum dikirim ke tim.',
            },
            'catatan' => $this->isi->berubah ? 'Skrip, CSS, dan konten sematan nggak ikut tersimpan.' : '',
            'lihat' => null,
        ]);
    }

    /**
     * Kiriman yang sama bisa datang dua kali, misalnya tombolnya ditekan dua kali atau jawabannya hilang waktu koneksi putus.
     * Kunci dari browser mencatat tulisan mana yang dibuat, jadi kiriman kedua mengubah tulisan itu dan tidak membuat kembarannya.
     *
     * @return array{0: Model, 1: bool} tulisannya, dan apakah ini kiriman ulang
     */
    private function ambil(Request $request, string $jenis, User $user): array
    {
        $model = Tulisan::JENIS[$jenis]['model'];
        if ($request->filled('id')) {
            return [$model::query()->lockForUpdate()->findOrFail($request->input('id')), false];
        }
        $kunci = $this->kunci($request);
        if (! $kunci) {
            return [new $model, false];
        }
        $cari = ['user_id' => $user->id, 'kunci' => $kunci];
        DB::table('cms_actions')->insertOrIgnore($cari + ['nama' => 'mitra.tulis.'.$jenis, 'created_at' => now(), 'updated_at' => now()]);
        $catat = DB::table('cms_actions')->where($cari)->lockForUpdate()->first();
        abort_unless($catat->nama === 'mitra.tulis.'.$jenis, 409);
        $id = json_decode((string) $catat->sebelum, true)['id'] ?? null;
        $row = $id ? $model::query()->lockForUpdate()->find($id) : null;

        return [$row ?: new $model, (bool) $row];
    }

    /** @return array cover lama yang boleh dihapus */
    private function tulis(Request $request, string $jenis, Model $row, User $user, array $isian): array
    {
        $J = Tulisan::JENIS[$jenis];
        $data = array_diff_key($isian, array_flip(['id', $J['cover'], 'pdf', 'slug', 'seo_manual']));
        $manual = $this->manual($request);
        $data['status'] = $isian['status'] === 'draft' ? 'draft' : 'pending_approval';
        $data['seo_manual'] = json_encode($manual);
        $data['slug'] = $row->exists && $row->slug && $this->alamatTetap($jenis, $row) ? $row->slug : $this->slug($request, $jenis, $row, $manual);
        $data[$J['penulis']] = $user->id;
        $data[$J['berbayar']] = true;
        if ($jenis === 'artikel') {
            $data['author'] = $user->name;
        } else {
            $data['author_role'] = DB::table('user_profiles')->where('user_id', $user->id)->value('position') ?: ($row->author_role ?: 'Research Partner');
        }
        if ($row->status === JadwalTerbit::STATUS) {
            $data[$jenis === 'artikel' ? 'published_at' : 'scheduled_at'] = null; // jadwalnya batal, tim memilih lagi waktu menyetujui
        }
        $data = $this->isi->tulisan($data);
        $lama = $this->berkas($request, $jenis, $row, $data);

        $baru = ! $row->exists;
        $row->forceFill($data)->save();
        if ($baru && $kunci = $this->kunci($request)) {
            DB::table('cms_actions')->where(['user_id' => $user->id, 'kunci' => $kunci])->update(['sebelum' => json_encode(['id' => $row->id]), 'updated_at' => now()]);
        }

        return $lama;
    }

    /** Alamat yang pernah tayang tetap. Yang ditolak sebelum sempat tayang masih boleh ikut judulnya, seperti di form lama. */
    protected function alamatTetap(string $jenis, $row): bool
    {
        return $row->status === 'published' || $row->first_published_at || ($jenis === 'artikel' && $row->status !== JadwalTerbit::STATUS && $row->published_at?->isPast());
    }

    private function milik(string $jenis, Model $row, User $user): bool
    {
        return (string) $row->{Tulisan::JENIS[$jenis]['penulis']} === (string) $user->id;
    }

    private function baris(string $jenis, Model $row): array
    {
        return array_diff_key(Tulisan::baris($jenis, $row), array_flip(['user_id', 'author_id', 'badge'])) + [
            'pernah_tayang' => $this->alamatTetap($jenis, $row),
            'terkunci' => method_exists($row, 'nilaiHonor') && $row->nilaiHonor(), // sudah dinilai, jadi penulisnya tidak bisa mengubahnya lagi
        ];
    }

    private function kunci(Request $request): ?string
    {
        $k = (string) $request->input('kunci');

        return preg_match('/^[\w-]{16,64}$/', $k) ? $k : null;
    }

    /** Tanda akun buat memisahkan simpanan di browser. Bukan nomor akunnya. */
    private static function akun(User $user): string
    {
        return substr(hash('sha256', 'editor-mitra|'.$user->id), 0, 12);
    }
}
