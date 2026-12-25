<?php

namespace App\Http\Controllers\Mitra\Cms;

use App\Http\Controllers\Admin\Cms\PakaiLama;
use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Mitra\ArticleController;
use App\Http\Controllers\Mitra\ResearchController;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Research;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tindakan dari workspace mitra. Aturannya tetap di controller mitra yang lama, di sini cuma pemeriksaan pemilik,
 * pengaman kirim dua kali, dan pencatatan. Tidak ada tindakan yang bisa menerbitkan tulisan.
 */
class TindakanController extends Controller
{
    use PakaiLama;

    private const AKSI = ['tulisan.delete' => 'hapus', 'artikel.pilihan' => 'pilihan'];

    public function jalankan(Request $request, string $nama)
    {
        $metode = self::AKSI[$nama] ?? abort(404);
        $kunci = (string) $request->input('kunci');
        if (strlen($kunci) < 8 || strlen($kunci) > 64) {
            return $this->gagal('Permintaannya nggak lengkap. Muat ulang halaman, lalu coba lagi.');
        }
        $aksi = 'mitra.'.$nama;
        $user = $request->user();

        try {
            $ref = DB::transaction(function () use ($request, $metode, $aksi, $kunci, $user) {
                /* Kunci yang sama berarti tindakan yang sama dikirim ulang, misalnya karena koneksi putus. Jawabannya diulang, tindakannya tidak. */
                $masuk = DB::table('cms_actions')->insertOrIgnore(['user_id' => $user->id, 'kunci' => $kunci, 'nama' => $aksi, 'created_at' => now(), 'updated_at' => now()]);
                $ref = DB::table('cms_actions')->where('user_id', $user->id)->where('kunci', $kunci)->first();
                if (! $masuk) {
                    return $ref->nama === $aksi ? $ref->id : throw new Tolak('Permintaannya nggak cocok. Muat ulang halaman, lalu coba lagi.');
                }
                $catatan = $this->{$metode}($request);
                ActivityLog::create(['user_id' => $user->id, 'action' => 'cms.'.$aksi, 'description' => Str::limit($catatan, 380), 'ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 250)]);

                return $ref->id;
            });
        } catch (Tolak $e) {
            return $this->gagal($e->getMessage(), 409);
        } catch (ValidationException $e) {
            return $this->gagal(collect($e->errors())->flatten()->first() ?: 'Isiannya belum benar.');
        }

        return response()->json(['ref' => $ref, 'urung' => false]);
    }

    private function gagal(string $pesan, int $kode = 422)
    {
        return response()->json(['pesan' => $pesan], $kode);
    }

    /** Tulisan yang diminta, dikunci. Ada satu saja milik orang lain, semuanya ditolak. */
    private function milik(string $t, array $ids): Collection
    {
        [$model, $penulis] = $t === 'a' ? [Article::class, 'user_id'] : [Research::class, 'author_id'];
        $rows = $model::query()->whereIn('id', $ids)->lockForUpdate()->get();
        abort_if($rows->contains(fn ($x) => (string) $x->$penulis !== (string) auth()->id()), 403);
        if ($rows->count() !== count(array_unique($ids))) {
            throw new Tolak('Tulisannya sudah nggak ada. Muat ulang data buat lihat yang terbaru.');
        }

        return $rows;
    }

    private function hapus(Request $r): string
    {
        $v = $this->cek($r, ['ids' => 'required|array|max:100', 'ids.*' => ['string', 'regex:/^[ar]\d{1,18}$/']], ['ids' => 'Tulisan', 'ids.*' => 'Tulisan']);
        $per = collect($v['ids'])->unique()->groupBy(fn ($x) => $x[0])->map(fn ($l) => $l->map(fn ($x) => (int) substr($x, 1))->values()->all());
        $rows = $per->map(fn ($ids, $t) => $this->milik($t, $ids));
        /* Controller lama membuang cover sebelum barisnya. Yang versinya terkunci karena sudah dinilai ditolak lebih dulu, supaya covernya tidak ikut hilang. */
        foreach ($rows->flatten(1) as $x) {
            if (method_exists($x, 'nilaiHonor') && $x->nilaiHonor()) {
                throw new Tolak('“'.Str::limit($x->title, 80).'” sudah dinilai dan versinya terkunci, jadi nggak bisa dihapus. Kabari editor kalau perlu.');
            }
        }
        foreach ($per as $t => $ids) {
            $this->lama($t === 'a' ? ArticleController::class : ResearchController::class, 'bulkDestroy', ['ids' => $ids], [], [], 'DELETE');
        }

        return 'Menghapus tulisan: '.$rows->flatten(1)->pluck('title')->implode(', ').' ('.implode(', ', $v['ids']).')';
    }

    /**
     * Tombol Pilihan Editor yang sudah ada di daftar artikel mitra. Perilakunya tetap dari controller lama: badge apa pun yang ada dilepas,
     * dan kalau kosong diisi "Pilihan Editor". Layar mengirim hasil yang diminta, jadi layar yang ketinggalan tidak membalik keadaannya.
     */
    private function pilihan(Request $r): string
    {
        $v = $this->cek($r, ['id' => ['required', 'string', 'regex:/^a\d{1,18}$/'], 'pilihan' => 'required|boolean']);
        $a = $this->milik('a', [(int) substr($v['id'], 1)])->first();
        if ((bool) $a->badge !== (bool) $v['pilihan']) {
            $this->lama(ArticleController::class, 'toggleEditorPick', [], ['article' => $a], [], 'PATCH');
        }

        return ($v['pilihan'] ? 'Memasang' : 'Melepas').' Pilihan Editor: '.$a->title.' ('.$v['id'].')';
    }
}
