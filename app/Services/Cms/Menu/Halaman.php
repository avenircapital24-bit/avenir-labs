<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\PageController;
use App\Models\Page;
use App\Models\Section;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Halaman statis (/p/...) dan isi tiap bagiannya. Tampil di Web Settings, bagian Halaman statis. */
class Halaman extends Modul
{
    public const MENU = 'halaman';

    public const TIM = false;

    public const AKSI = [
        'page.create' => ['buat', false, true],
        'page.update' => ['ubah', false, true],
        'page.section' => ['bagian', false, true],
        'page.delete' => ['hapus', false, false],
    ];

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        if ($request->has('id')) {
            $id = (int) $request->query('id');
            abort_unless(DB::table('pages')->where('id', $id)->exists(), 404);

            return ['bagian' => DB::table('sections')->where('page_id', $id)->orderBy('order')->orderBy('id')->get()->map(function ($x) {
                $isi = json_decode((string) $x->content, true);

                /* Isi yang bukan objek JSON dikirim apa adanya, supaya admin melihatnya sebelum menimpa */
                return ['id' => (string) $x->id, 'kunci' => $x->key, 'nama' => (string) $x->title, 'aktif' => (bool) $x->is_active, 'isi' => (object) (is_array($isi) ? $isi : []), 'mentah' => is_array($isi) || $x->content === null ? '' : (string) $x->content];
            })->all()];
        }
        $n = DB::table('sections')->selectRaw('page_id, count(*) as n')->groupBy('page_id')->pluck('n', 'page_id');

        return ['rows' => DB::table('pages')->orderBy('title')->get()->map(fn ($x) => [
            'id' => (string) $x->id, 'nama' => $x->title, 'slug' => $x->slug, 'seo' => (string) $x->meta_description, 'aktif' => (bool) $x->is_active, 'bagian' => (int) ($n[$x->id] ?? 0), 'day' => $this->data->hari($x->updated_at ?: $x->created_at),
        ])->all()];
    }

    public function buat(Request $r): void
    {
        $v = $this->isian($r);
        $this->lama(PageController::class, 'store', $v);
        $id = (int) DB::table('pages')->where('slug', $v['slug'])->value('id');
        $this->rekam->catatan[] = ['t' => 'pages', 'w' => ['id' => $id], 'lama' => null, 'baru' => []];
        $this->balasan = ['id' => (string) $id, 'slug' => $v['slug']];
        $this->sasaran[] = 'halaman #'.$id;
        $this->segarkan = true;
    }

    public function ubah(Request $r): void
    {
        $p = $this->halaman($r);
        $v = $this->isian($r, $p) + ['is_active' => (bool) $this->cek($r, ['aktif' => 'required|boolean'])['aktif']];
        $this->rekam->baris('pages', ['id' => $p->id], fn () => $this->lama(PageController::class, 'update', $v, ['page' => $p], [], 'PUT'));
        $this->balasan = ['slug' => $v['slug']];
        $this->sasaran[] = 'halaman #'.$p->id;
        $this->segarkan = true;
    }

    public function bagian(Request $r): void
    {
        $p = $this->halaman($r);
        $v = $this->cek($r, ['bagian' => 'required|integer', 'nama' => 'nullable|string|max:100', 'isi' => 'required|array', 'aktif' => 'required|boolean'], ['nama' => 'Nama bagian', 'isi' => 'Isinya']);
        $s = Section::query()->where('page_id', $p->id)->lockForUpdate()->find((int) $v['bagian']) ?: throw new Tolak('Bagiannya sudah nggak ada. Muat ulang data dulu.');
        $this->rekam->baris('sections', ['id' => $s->id], fn () => $this->lama(PageController::class, 'updateSection', ['title' => $v['nama'] ?? null, 'content' => $r->input('isi'), 'is_active' => (bool) $v['aktif']], ['page' => $p, 'section' => $s], [], 'PUT'));
        $this->sasaran[] = 'halaman #'.$p->id.' bagian '.$s->key;
        $this->segarkan = true;
    }

    public function hapus(Request $r): void
    {
        $p = $this->halaman($r);
        $this->sasaran[] = 'halaman #'.$p->id.', /p/'.$p->slug;
        $this->lama(PageController::class, 'destroy', [], ['page' => $p], [], 'DELETE');
        $this->segarkan = true;
    }

    private function halaman(Request $r): Page
    {
        return Page::query()->lockForUpdate()->find((int) $this->cek($r, ['id' => 'required|integer'])['id']) ?: throw new Tolak('Halamannya sudah nggak ada. Muat ulang data dulu.');
    }

    /** Alamatnya dirapikan sebelum diperiksa. Controller lama merapikannya sesudah diperiksa, jadi alamat kembar baru ketahuan waktu disimpan. */
    private function isian(Request $r, ?Page $p = null): array
    {
        $r->merge(['slug' => Str::slug((string) ($r->input('slug') ?: $r->input('nama')))]);
        $v = $this->cek($r, ['nama' => 'required|string|max:100', 'slug' => 'required|string|max:100|unique:pages,slug'.($p ? ','.$p->id : ''), 'seo' => 'nullable|string|max:500'], ['nama' => 'Judul', 'slug' => 'Alamat', 'seo' => 'Deskripsi']);

        return ['title' => $v['nama'], 'slug' => $v['slug'], 'meta_description' => $v['seo'] ?? null];
    }
}
