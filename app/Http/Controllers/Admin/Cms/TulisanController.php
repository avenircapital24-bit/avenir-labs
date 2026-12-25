<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Research;
use App\Services\Cms\JadwalTerbit;
use App\Services\Cms\Tulisan;
use App\Services\Honor\HonorMitra;
use App\Services\ImageService;
use App\Services\ResearchPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Penerima editor admin (/admin/tulis): buka, simpan, cari artikel, dan cek judul kembar.
 * Hanya kolom yang ada di form yang disimpan, kolom lain di baris lama tidak disentuh.
 * Editor mitra memakai aturan isian, alamat, dan berkas yang sama lewat Mitra\TulisController.
 */
class TulisanController extends Controller
{
    protected const PESAN = [
        'required' => ':attribute belum diisi', 'max' => ['string' => ':attribute terlalu panjang, paling banyak :max huruf', 'file' => ':attribute terlalu besar, paling besar :max KB'], 'uploaded' => ':attribute gagal terkirim, mungkin terlalu besar buat server',
        'url' => ':attribute harus alamat lengkap yang diawali https://', 'image' => ':attribute harus gambar', 'mimes' => ':attribute harus file :values', 'json' => ':attribute bukan JSON yang benar', 'date' => ':attribute belum benar', 'in' => ':attribute nggak dikenal',
    ];

    protected const NAMA = [
        'title' => 'Judul', 'slug' => 'Alamat', 'content' => 'Isi', 'status' => 'Status', 'cover_image' => 'Cover', 'image' => 'Cover', 'pdf' => 'PDF', 'seo_title' => 'Judul Google', 'meta_description' => 'Deskripsi Google', 'seo_keywords' => 'Kata kunci', 'canonical_url' => 'Canonical URL', 'og_title' => 'Judul saat dibagikan', 'og_description' => 'Deskripsi saat dibagikan', 'og_image' => 'Gambar saat dibagikan', 'schema_type' => 'Tipe schema', 'structured_data' => 'JSON-LD',
        'category' => 'Kategori', 'badge' => 'Badge', 'sentiment' => 'Sentimen', 'excerpt' => 'Ringkasan', 'primary_ticker' => 'Emiten utama', 'subtitle' => 'Ringkasan', 'ticker' => 'Kode emiten', 'sector' => 'Sektor', 'recommendation' => 'Rekomendasi', 'target_price' => 'Target harga', 'upside' => 'Upside', 'report_type' => 'Tipe laporan', 'format_type' => 'Format', 'source' => 'Sumber', 'source_url' => 'Link sumber', 'published_at' => 'Waktu tayang',
    ];

    public function show(string $jenis, int $id): JsonResponse
    {
        $row = (Tulisan::JENIS[$jenis]['model'])::query()->find($id);

        abort_if($row && ! Tulisan::boleh($row, request()->user()), 403);

        return response()->json(['baris' => $row ? Tulisan::baris($jenis, $row) : null]);
    }

    public function simpan(Request $request, string $jenis): JsonResponse
    {
        $J = Tulisan::JENIS[$jenis];
        $row = $request->filled('id') ? Tulisan::cari($jenis, $request->input('id')) : new $J['model'];
        abort_if($row->exists && ! Tulisan::boleh($row, $request->user()), 403);

        if ($row->exists && $request->filled('rev') && $request->input('rev') !== Tulisan::rev($row)) {
            return response()->json(['message' => 'Tulisan ini sudah diubah orang lain.'], 409);
        }

        $data = $request->validate($this->aturan($jenis), self::PESAN, self::NAMA);
        foreach (['id', 'rev', $J['cover'], 'pdf', $J['cover'].'_aksi', 'pdf_aksi', 'slug', 'seo_manual', 'primary_ticker', 'is_paid', 'is_premium', 'published_at'] as $k) {
            unset($data[$k]);
        }

        $manual = $this->manual($request);
        $data['seo_manual'] = json_encode($manual);
        // Kolom status tidak boleh kosong, sisanya mengikuti isian form
        $data['slug'] = $this->slug($request, $jenis, $row, $manual);

        [$data, $jadwal] = $this->status($request, $jenis, $row, $data);
        if ($jenis !== 'news' && $row->exists && in_array($data['status'], ['published', JadwalTerbit::STATUS]) && ! app(HonorMitra::class)->bolehTerbit($jenis === 'artikel' ? 'a' : 'r', $row)) {
            throw ValidationException::withMessages(['status' => 'Tulisan mitra harus disetujui nilainya dulu di dashboard sebelum terbit. Simpan sebagai menunggu persetujuan dulu.']);
        }

        // Artikel dan riset baru selalu premium. Tulisan lama yang memang gratis tetap gratis.
        if ($jenis === 'news') {
            $data['is_paid'] = $request->boolean('is_paid');
            $data['is_featured'] = $request->boolean('is_featured');
        } elseif (! $row->exists) {
            $data[$J['berbayar']] = true;
        }

        $this->penulis($request, $jenis, $row, $data);

        $catatan = '';
        $lama = $this->berkas($request, $jenis, $row, $data);
        if ($jenis === 'artikel') {
            $data['primary_ticker'] = $request->input('primary_ticker');
            $data = Tulisan::rapikanBadge($data);
        }

        DB::transaction(function () use ($row, $data, $jenis, $request) {
            $row->forceFill($data)->save();
            if ($jenis === 'artikel') {
                Tulisan::sambungEmiten($row, $request->input('primary_ticker'));
            }
        });
        // Berkas lama baru dihapus setelah barisnya tersimpan. PDF lama sengaja dibiarkan, sama seperti form yang lama.
        array_map([Tulisan::class, 'hapusBerkas'], $lama);

        if ($jenis === 'katalog') {
            Cache::flush(); // daftar katalog publik disimpan di cache, sama seperti waktu riset disetujui
        }

        $row->refresh();
        $tayang = $row->status === 'published';

        return response()->json([
            'baris' => Tulisan::baris($jenis, $row),
            'pesan' => $jadwal ? 'Tersimpan, tayang otomatis '.$jadwal->format('d/m/Y H.i').' WIB.' : match ($row->status) {
                'published' => 'Tersimpan dan sudah tayang di situs.',
                'draft' => 'Draft tersimpan di situs, belum tayang.',
                'rejected' => 'Tersimpan dengan status ditolak.',
                default => 'Tersimpan, menunggu approval.',
            },
            'catatan' => $catatan,
            'lihat' => $tayang ? $J['url'].$row->slug : null,
        ]);
    }

    public function cari(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        $hasil = collect([[Article::class, '/artikel/', 'published_at'], [Research::class, '/katalog/', 'created_at']])
            ->flatMap(fn ($x) => $x[0]::query()->where('status', 'published')
                ->when($q !== '', fn ($w) => $w->where('title', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->latest($x[2])->limit(8)->get(['id', 'title', 'slug'])
                ->map(fn ($r) => ['t' => $r->title, 'u' => $x[1].$r->slug]))
            ->take(8)->values();

        return response()->json(['hasil' => $hasil]);
    }

    /** Tulisan terbit lain yang judul atau alamatnya sama. Berita juga dibandingkan dengan judul artikel dan riset. */
    public function judul(Request $request): JsonResponse
    {
        $d = $request->validate(['jenis' => ['required', Rule::in(array_keys(Tulisan::JENIS))], 'title' => 'required|string|max:255', 'slug' => 'nullable|string|max:900', 'id' => 'nullable|integer']);
        $slug = array_filter(explode(',', (string) ($d['slug'] ?? '')));

        foreach (array_unique($d['jenis'] === 'news' ? ['news', 'artikel', 'katalog'] : [$d['jenis']]) as $jenis) {
            $sendiri = $jenis === $d['jenis'];
            $row = (Tulisan::JENIS[$jenis]['model'])::query()->where('status', 'published')
                ->when($sendiri && ! empty($d['id']), fn ($q) => $q->where('id', '!=', $d['id']))
                ->where(fn ($q) => $q->where('title', trim($d['title']))->when($sendiri && $slug, fn ($w) => $w->orWhereIn('slug', $slug)))
                ->first(['id', 'title', 'slug']);
            if ($row) {
                return response()->json(['kembar' => ['t' => $row->title, 'u' => Tulisan::JENIS[$jenis]['url'].$row->slug]]);
            }
        }

        return response()->json(['kembar' => null]);
    }

    public function emiten(): JsonResponse
    {
        return response()->json(['emiten' => DB::table('master_stocks')->orderBy('code')->get(['code', 'name', 'sector'])->map(fn ($r) => [$r->code, $r->name, $r->sector])]);
    }

    protected function aturan(string $jenis): array
    {
        $cover = Tulisan::JENIS[$jenis]['cover'];
        $umum = [
            'id' => 'nullable|integer',
            'title' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'status' => ['required', Rule::in($jenis === 'news' ? ['published', 'draft'] : ['published', 'pending_approval', 'draft', 'rejected'])],
            $cover => 'nullable|image|max:5120',
            'seo_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'seo_keywords' => 'nullable|string|max:255',
            'canonical_url' => 'nullable|string|max:500',
            'og_title' => 'nullable|string|max:255',
            'og_description' => 'nullable|string',
            'og_image' => 'nullable|string|max:500',
            'schema_type' => 'nullable|string|max:50',
            'structured_data' => 'nullable|json',
            'seo_manual' => 'nullable|json',
        ];

        return $umum + match ($jenis) {
            'artikel' => [
                'category' => 'nullable|string|max:255',
                'badge' => 'nullable|string|max:255',
                'sentiment' => 'nullable|in:positive,neutral,negative',
                'excerpt' => 'nullable|string',
                'primary_ticker' => 'nullable|string|max:60',
            ],
            'katalog' => [
                'subtitle' => 'nullable|string',
                'ticker' => 'nullable|string|max:60',
                'sector' => 'nullable|string|max:255',
                'recommendation' => 'nullable|string|max:50',
                'target_price' => 'nullable|string|max:255',
                'upside' => 'nullable|string|max:50',
                'report_type' => 'nullable|string|max:255',
                'format_type' => 'required|in:pdf,html',
                'pdf' => 'nullable|file|mimes:pdf',
            ],
            'news' => [
                'category' => 'nullable|string|max:255',
                'sentiment' => 'nullable|in:positive,neutral,negative',
                'excerpt' => 'nullable|string',
                'source' => 'nullable|string|max:255',
                'source_url' => 'nullable|url|max:255',
                'published_at' => 'nullable|date',
            ],
        };
    }

    /** Cover dan PDF yang dikirim. Jawabannya cover lama yang dihapus sesudah barisnya tersimpan. */
    protected function berkas(Request $request, string $jenis, $row, array &$data): array
    {
        $J = Tulisan::JENIS[$jenis];
        $lama = [];
        if ($request->hasFile($J['cover'])) {
            $lama[] = $row->{$J['cover']};
            $data[$J['cover']] = '/storage/'.ImageService::uploadAsWebp($request->file($J['cover']), $J['folder'], 80, 1600);
        } elseif ($row->exists && $request->input($J['cover'].'_aksi') === 'hapus') {
            $lama[] = $row->{$J['cover']};
            $data[$J['cover']] = null;
        }
        if ($jenis === 'katalog') {
            if ($request->hasFile('pdf')) {
                $data['pdf_path'] = ResearchPdf::store($request->file('pdf'), true);
            } elseif ($row->exists && $request->input('pdf_aksi') === 'hapus') {
                $data['pdf_path'] = null;
            }
        }

        return array_filter($lama);
    }

    /** Kolom SEO yang ditulis tangan. Yang tidak ada di sini dibuat ulang otomatis waktu tulisannya dibuka lagi. */
    protected function manual(Request $request): array
    {
        $m = json_decode((string) $request->input('seo_manual'), true);

        return array_values(array_intersect([...Tulisan::SEO, 'slug'], is_array($m) ? $m : []));
    }

    /** Alamat yang sudah pernah tayang tidak ikut berubah waktu judulnya diganti, kecuali memang diketik sendiri. */
    protected function slug(Request $request, string $jenis, $row, array $manual): string
    {
        $isi = $request->input('slug') ?: $request->input('title');
        if ($row->exists && $row->slug) {
            if ($row->slug === $isi || ($this->alamatTetap($jenis, $row) && ! in_array('slug', $manual))) {
                return $row->slug;
            }
        }

        return Tulisan::slugUnik($jenis, $isi, $row->id);
    }

    protected function alamatTetap(string $jenis, $row): bool
    {
        return $row->first_published_at || ! in_array($row->status, ['draft', JadwalTerbit::STATUS, ...Tulisan::MENUNGGU])
            || ($jenis !== 'katalog' && $row->published_at?->isPast());
    }

    /** @return array{0: array, 1: ?Carbon} data dan waktu tayang kalau dijadwalkan */
    private function status(Request $request, string $jenis, $row, array $data): array
    {
        $tayang = $data['status'] === 'published';

        if ($jenis === 'news') {
            $waktu = $request->filled('published_at') ? Carbon::parse($request->input('published_at'))->setTimezone(config('app.timezone')) : null;
            $data['published_at'] = $waktu ?? ($tayang ? ($row->published_at ?? now()) : null);
            if ($tayang && $data['published_at']->isFuture()) {
                $data['status'] = JadwalTerbit::STATUS;

                return [$data, $data['published_at']];
            }

            return [$data, null];
        }

        $kolom = $jenis === 'katalog' ? 'scheduled_at' : 'published_at';
        if ($tayang && $row->status === JadwalTerbit::STATUS && $row->$kolom && Carbon::parse($row->$kolom)->isFuture()) {
            $data['status'] = JadwalTerbit::STATUS; // jadwal yang diatur dari dashboard tetap berlaku

            return [$data, Carbon::parse($row->$kolom)];
        }
        if ($jenis === 'katalog') {
            $data['scheduled_at'] = null;
        } elseif ($tayang && (! $row->published_at || $row->published_at->isFuture())) {
            $data['published_at'] = now();
        }
        if ($tayang) {
            $data['rejection_reason'] = null;
        }

        return [$data, null];
    }

    /** Penulis asli tidak pernah ditimpa oleh admin yang mengedit. */
    private function penulis(Request $request, string $jenis, $row, array &$data): void
    {
        $user = $request->user();
        $kolom = Tulisan::JENIS[$jenis]['penulis'];

        if (! $row->$kolom) {
            $data[$kolom] = $user->id;
        }
        if ($jenis === 'artikel' && ! $row->getRawOriginal('author')) {
            $data['author'] = $user->name ?? 'Tim Avenir Research';
        }
        if ($jenis === 'katalog' && ! $row->author_role) {
            $data['author_role'] = Tulisan::jabatanPenulis($data[$kolom] ?? $row->$kolom, $user->hasRole('mitra'));
        }
    }
}
