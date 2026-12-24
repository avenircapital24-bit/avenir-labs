<?php

namespace App\Services\Cms;

use App\Models\Article;
use App\Models\News;
use App\Models\Research;
use App\Models\Ticker;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Perbedaan nama kolom artikel, riset, dan berita dikumpulkan di sini, supaya editor dan dashboard memakai aturan yang sama.
 */
class Tulisan
{
    public const JENIS = [
        'artikel' => ['model' => Article::class, 'penulis' => 'user_id', 'cover' => 'cover_image', 'folder' => 'articles-covers', 'berbayar' => 'is_paid', 'url' => '/artikel/'],
        'katalog' => ['model' => Research::class, 'penulis' => 'author_id', 'cover' => 'image', 'folder' => 'covers', 'berbayar' => 'is_premium', 'url' => '/katalog/'],
        'news' => ['model' => News::class, 'penulis' => 'author_id', 'cover' => 'cover_image', 'folder' => 'news-covers', 'berbayar' => 'is_paid', 'url' => '/news/'],
    ];

    public const MENUNGGU = ['pending', 'pending_approval', 'menunggu_approval'];

    public const SEO = ['seo_title', 'meta_description', 'seo_keywords', 'canonical_url', 'og_title', 'og_description', 'og_image', 'schema_type', 'structured_data'];

    public static function cari(string $jenis, $id): Model
    {
        return (self::JENIS[$jenis]['model'])::query()->findOrFail($id);
    }

    /** Berita cuma boleh dibuka dan diubah admin atau penulisnya sendiri. Artikel dan riset dikerjakan bersama oleh redaksi. */
    public static function boleh(Model $row, User $user): bool
    {
        return ! $row instanceof News || $user->hasRole('admin') || $row->author_id === $user->id;
    }

    public const PILIHAN = 'Pilihan Editor';

    /** Pilihan Editor punya kolom sendiri kalau migrasinya sudah dijalankan. Sebelum itu tandanya masih menumpang di badge. */
    public static function pilihanTerpisah(): bool
    {
        return Schema::hasColumn('articles', 'is_editor_pick');
    }

    /** Badge "Pilihan Editor" yang masih diketik atau terbawa dari draft lama dijadikan tanda pilihan, bukan label. */
    public static function rapikanBadge(array $data): array
    {
        if (strcasecmp(trim((string) ($data['badge'] ?? '')), self::PILIHAN) === 0 && self::pilihanTerpisah()) {
            $data['badge'] = null;
            $data['is_editor_pick'] = true;
        }

        return $data;
    }

    /** Alamat unik. Alamat tulisan lain tidak pernah diambil, yang kembar diberi angka di belakang. */
    public static function slugUnik(string $jenis, string $slug, $kecuali = null): string
    {
        $model = self::JENIS[$jenis]['model'];
        $dasar = Str::limit(Str::slug($slug) ?: $jenis.'-'.Str::lower(Str::random(6)), 240, '');
        $hasil = $dasar;
        for ($n = 2; $model::query()->where('slug', $hasil)->when($kecuali, fn ($q) => $q->where('id', '!=', $kecuali))->exists(); $n++) {
            $hasil = $dasar.'-'.$n;
        }

        return $hasil;
    }

    /** Waktu tayang yang dipakai editor dan dashboard, selalu WIB (zona waktu aplikasi). */
    public static function waktu(Model $row): ?Carbon
    {
        if ($row instanceof Research) {
            if (! in_array($row->status, ['published', JadwalTerbit::STATUS])) {
                return null; // draft riset belum punya tanggal tayang
            }
            $w = $row->scheduled_at ?: ($row->date ?: null);
            try {
                return $w ? Carbon::parse($w) : $row->created_at;
            } catch (\Throwable) {
                return $row->created_at;
            }
        }

        return $row->published_at ?: ($row->status === 'published' ? $row->created_at : null);
    }

    /** Baris untuk editor. Tulisan terjadwal dikirim sebagai "published" dengan scheduled_at, karena itu pilihan yang dikenal formnya. */
    public static function baris(string $jenis, Model $row): array
    {
        $a = $row->attributesToArray();
        unset($a['position_disclosure'], $a['created_at'], $a['updated_at'], $a['author'], $a['revenue'], $a['patmi'], $a['sales'], $a['price'], $a['date'], $a['first_published_at'], $a['has_pdf'], $a['is_editor_pick']);
        if ($jenis === 'katalog') {
            $a['pdf_path'] = self::tautanPdf($row);
        }
        $jadwal = $row->status === JadwalTerbit::STATUS;
        $waktu = self::waktu($row);

        return array_merge($a, [
            'status' => $jadwal ? 'published' : (in_array($row->status, self::MENUNGGU) ? 'pending_approval' : $row->status),
            'scheduled_at' => $jadwal && $waktu ? $waktu->format('Y-m-d H:i:s') : null,
            'published_at' => $waktu?->format('Y-m-d H:i:s'),
            'rev' => self::rev($row),
        ]);
    }

    /** PDF riset cuma dibuka lewat jalur unduh yang memeriksa hak akses. Tanda di belakangnya berubah kalau berkasnya diganti. */
    public static function tautanPdf(Model $row): ?string
    {
        return $row->pdf_path ? route('katalog.download', $row->id, false).'#'.substr(sha1($row->pdf_path), 0, 8) : null;
    }

    /** Tanda versi, supaya simpan dari dua orang tidak saling menimpa. */
    public static function rev(Model $row): string
    {
        return substr(sha1(json_encode($row->getAttributes())), 0, 16);
    }

    /** Emiten Utama artikel juga disambungkan ke tabel tickers, supaya artikelnya bisa dicari dari halaman emiten. */
    public static function sambungEmiten(Model $row, ?string $kode): void
    {
        $kode = collect(preg_split('/[\s,;]+/', strtoupper((string) $kode)))->filter()->unique();
        $ids = $kode->isEmpty() ? [] : Ticker::query()->whereIn('symbol', $kode->flatMap(fn ($k) => [$k, $k.'.JK']))->pluck('id')->all();
        $row->tickers()->sync($ids);
    }

    public static function hapusBerkas(?string $alamat): void
    {
        if (! $alamat || ! str_starts_with($alamat, '/storage/')) {
            return;
        }
        $path = Str::after($alamat, '/storage/');
        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public static function jabatanPenulis(string $userId, bool $mitra): string
    {
        return DB::table('user_profiles')->where('user_id', $userId)->value('position') ?: ($mitra ? 'Research Partner' : 'Senior Equity Analyst');
    }
}
