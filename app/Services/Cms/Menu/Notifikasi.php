<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\NotificationController;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Notifikasi di lonceng situs. Membuat notifikasi selalu langsung mengirim email ke penerimanya, sama seperti halaman lama.
 * Jumlah penerima yang dikonfirmasi admin dihitung ulang di sini sebelum ada yang dikirim.
 */
class Notifikasi extends Modul
{
    public const MENU = 'notifikasi';

    public const TIM = false;

    public const AKSI = [
        'notifikasi.create' => ['buat', false, false, true],
        'notifikasi.update' => ['ubah', false, true],
        'notifikasi.blast' => ['kirimLagi', false, false, true],
        'notifikasi.delete' => ['hapus', false, false],
    ];

    private const SPESIFIK = 'Pilih Email Spesifik (Multi-Select)';

    /** Nilai yang disimpan halaman lama. Dua yang tengah di kode lama sama-sama mengambil semua akun, jadi layarnya harus bilang begitu. */
    private const KELOMPOK = ['Semua User', 'Mitra & Subscriber Aktif', 'User Trial', self::SPESIFIK];

    public const KATEGORI = ['ARTIKEL', 'NEWS', 'Riset Baru', 'Info Sistem', 'Promo / Event', 'Alert'];

    public function __construct(private DasborData $data) {}

    public function data(Request $request): array
    {
        return match (true) {
            $request->has('hitung') => ['n' => $this->penerima((string) $request->query('hitung'), [])],
            $request->has('email') => ['n' => $this->penerima(self::SPESIFIK, preg_split('/\s+/', trim((string) $request->query('email'))))],
            $request->has('penerima') => $this->konfirmasi((string) $request->query('penerima')),
            $request->has('orang') => ['rows' => $this->orang(trim((string) $request->query('orang')))],
            $request->has('publikasi') => $this->publikasi((string) $request->query('publikasi'), trim((string) $request->query('cari'))),
            default => $this->daftar($request),
        };
    }

    private function daftar(Request $request): array
    {
        $q = DB::table('notifications')->orderByDesc('created_at')->orderByDesc('id');
        $cari = trim((string) $request->query('q'));
        $sebelum = (int) $request->query('sebelum');
        if ($cari !== '') {
            $pola = '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%';
            $q->where(fn ($s) => $s->where('title', 'like', $pola)->orWhere('category', 'like', $pola)->orWhere('url', 'like', $pola));
        } elseif ($sebelum) {
            $q->where('id', '<', $sebelum);
        }
        $rows = $q->limit(200)->get();

        return [
            'batas' => $cari === '' && $rows->count() === 200 ? (string) $rows->last()->id : null,
            'rows' => $rows->map(fn ($x) => $this->baris($x))->all(),
        ] + ($cari !== '' || $sebelum ? [] : [
            'semua' => DB::table('notifications')->count(), 'kategori' => self::KATEGORI, 'kelompok' => self::KELOMPOK,
            /* Tanpa kolom ini server tidak menyimpan penerima, jadi kirim ulang selalu ke semua akun */
            'ingat' => $this->ingat(), 'ringkasan' => Schema::hasColumn('notifications', 'excerpt'),
        ]);
    }

    private function ingat(): bool
    {
        return Schema::hasColumn('notifications', 'target_audience');
    }

    private static function emails(object $x): array
    {
        $v = json_decode((string) ($x->target_emails ?? ''), true);

        return is_array($v) ? array_values(array_filter($v, 'is_string')) : [];
    }

    private function baris(object $x): array
    {
        $w = $x->published_at ?: $x->created_at;
        $l = self::emails($x);

        return [
            'id' => (string) $x->id, 'judul' => (string) $x->title, 'kat' => $x->category ?: 'General', 'ringkas' => (string) ($x->excerpt ?? ''), 'url' => (string) $x->url,
            'kelompok' => (string) (($x->target_audience ?? '') ?: 'Semua User'), 'emails' => $l, 'day' => $this->data->hari($w), 'jam' => DasborData::pukul($w), 'buat' => $this->data->hari($x->created_at),
        ];
    }

    /** Alamat akun dan pelanggan buletin yang cocok dengan yang diketik */
    private function orang(string $cari): array
    {
        if (mb_strlen($cari) < 2) {
            return [];
        }
        $pola = '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%';
        $l = DB::table('users')->whereNotNull('email')->where(fn ($s) => $s->where('email', 'like', $pola)->orWhere('name', 'like', $pola))->orderBy('name')->limit(12)->get(['name', 'email'])->map(fn ($u) => [(string) $u->email, (string) $u->name]);
        if (Schema::hasTable('subscribers')) {
            $l = $l->concat(DB::table('subscribers')->where('email', 'like', $pola)->limit(12)->pluck('email')->map(fn ($e) => [(string) $e, 'Pelanggan buletin']));
        }

        return $l->unique(fn ($x) => strtolower($x[0]))->take(12)->values()->all();
    }

    /** Tulisan yang sudah terbit, buat mengisi notifikasi otomatis */
    private function publikasi(string $kat, string $cari): array
    {
        $jenis = ['ARTIKEL' => ['articles', '/artikel/'], 'NEWS' => ['news', '/news/'], 'Riset Baru' => ['research', '/katalog/']];
        $rows = collect(isset($jenis[$kat]) ? [$kat => $jenis[$kat]] : $jenis)->flatMap(function ($j, $k) use ($cari) {
            [$tabel, $jalan] = $j;
            $riset = $tabel === 'research';
            $q = DB::table($tabel)->where('status', 'published')->orderByDesc('created_at')->limit(20);
            if (! $riset) {
                $q->where(fn ($s) => $s->whereNull('published_at')->orWhere('published_at', '<=', now()));
            }
            if ($cari !== '') {
                $q->where('title', 'like', '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%');
            }

            return $q->get(['id', 'title', 'slug', 'created_at', ...($riset ? ['subtitle'] : ['excerpt', DB::raw('substr(content, 1, 4000) as awal')])])->map(fn ($x) => [
                'id' => $k.$x->id, 'judul' => (string) $x->title, 'kat' => $k, 'url' => 'https://researchavenir.com'.$jalan.($x->slug ?: $x->id), 'waktu' => (string) $x->created_at,
                'ringkas' => (string) ($riset ? ($x->subtitle ?: $x->title) : ($x->excerpt ?: Str::limit(trim(strip_tags((string) $x->awal)), 160))),
            ]);
        });

        return ['rows' => $rows->sortByDesc('waktu')->take(20)->values()->all()];
    }

    /* ---------- Penerima ---------- */

    /** Dihitung oleh controller yang mengirim, jadi angkanya pasti sama */
    private function penerima(string $kelompok, array $emails): int
    {
        return app(NotificationController::class)->penerima($kelompok, $emails)->count();
    }

    /**
     * Penerima notifikasi yang sudah tersimpan. Kalau dulu ditujukan ke alamat tertentu tapi daftarnya kosong atau rusak,
     * controller lama akan mengirimnya ke semua akun, jadi yang seperti itu ditolak.
     */
    private function sasaranLama(object $x): array
    {
        $kelompok = ($x->target_audience ?? '') ?: 'Semua User';
        $emails = self::emails($x);
        $sah = array_filter($emails, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));
        if (! $sah && ($emails || ! in_array($kelompok, self::KELOMPOK) || $kelompok === self::SPESIFIK)) {
            throw new Tolak('Daftar email tujuannya kosong atau rusak. Ubah penerimanya dulu, supaya nggak terkirim ke semua akun.');
        }

        return [$kelompok, $emails, $this->penerima($kelompok, $emails)];
    }

    private function konfirmasi(string $id): array
    {
        $x = DB::table('notifications')->where('id', (int) $id)->first();
        if (! $x) {
            return ['n' => 0, 'pesan' => 'Notifikasinya sudah nggak ada.'];
        }
        try {
            return ['n' => $this->sasaranLama($x)[2], 'sidik' => $this->sidik($x), 'jam' => now()->format('H.i')];
        } catch (Tolak $e) {
            return ['n' => 0, 'pesan' => $e->getMessage()];
        }
    }

    private function sidik(object $x): string
    {
        return md5(json_encode([(string) $x->title, (string) $x->category, (string) $x->url, (string) ($x->excerpt ?? ''), (string) ($x->target_audience ?? ''), (string) ($x->target_emails ?? '')], JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** Selisih kecil (2%) wajar karena ada yang baru mendaftar. Lebih dari itu admin harus melihat angka barunya dulu. */
    private function cocokkan(int $n, int $janji): void
    {
        if (! $n) {
            throw new Tolak('Nggak ada penerimanya.');
        }
        if (abs($n - $janji) > intdiv($janji, 50)) {
            throw new Tolak('Jumlah penerimanya sekarang '.number_format($n, 0, ',', '.').', tadi '.number_format($janji, 0, ',', '.').'. Belum ada yang dikirim. Buka lagi konfirmasinya.');
        }
    }

    /* ---------- Tindakan ---------- */

    private function isian(Request $r): array
    {
        $v = $this->cek($r, [
            'judul' => 'required|string|max:255', 'kat' => 'required|string|max:255', 'ringkas' => 'nullable|string|max:5000', 'url' => 'nullable|string|max:255',
            'kelompok' => 'required|in:'.implode(',', self::KELOMPOK), 'emails' => 'nullable|array|max:5000', 'emails.*' => 'string|max:320',
        ], ['judul' => 'Judul', 'kat' => 'Tipe', 'ringkas' => 'Ringkasan', 'url' => 'Link', 'kelompok' => 'Penerima', 'emails' => 'Daftar email']);
        $emails = $v['kelompok'] === self::SPESIFIK ? array_values(array_unique($v['emails'] ?? [])) : [];
        if ($v['kelompok'] === self::SPESIFIK && ! $this->penerima(self::SPESIFIK, $emails)) {
            throw new Tolak('Isi minimal satu alamat email yang benar.');
        }

        return ['title' => $v['judul'], 'category' => $v['kat'], 'excerpt' => $v['ringkas'] ?? null, 'url' => $v['url'] ?? null, 'target_audience' => $v['kelompok'], 'target_emails' => $emails];
    }

    public function buat(Request $r): void
    {
        $v = $this->cek($r, ['jumlah' => 'required|integer|min:1', 'tgl' => 'required|date_format:Y-m-d', 'pukul' => 'required|date_format:H:i'], ['tgl' => 'Tanggal', 'pukul' => 'Jam']);
        $isi = $this->isian($r);
        $this->satuSatu('buat', function () use ($isi, $v) {
            $n = $this->penerima($isi['target_audience'], $isi['target_emails']);
            $this->cocokkan($n, (int) $v['jumlah']);
            $terakhir = (int) DB::table('notifications')->max('id');
            $this->kirimkan('store', $isi + ['published_at' => $v['tgl'].' '.$v['pukul'].':00'], [], fn () => DB::table('notifications')->where('id', '>', $terakhir)->where('title', $isi['title'])->exists());
            $x = DB::table('notifications')->where('id', '>', $terakhir)->orderByDesc('id')->first();
            if ($x) {
                $this->sasaran[] = 'notifikasi '.$x->id;
                $this->balasan['baris'] = $this->baris($x);
            }
            $this->balasan['jumlah'] = $n;
        });
    }

    public function kirimLagi(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|numeric', 'jumlah' => 'required|integer|min:1', 'sidik' => 'required|string|size:32']);
        $this->satuSatu($v['id'], function () use ($v) {
            $x = $this->ambil($v['id']);
            if (! hash_equals($this->sidik($x), $v['sidik'])) {
                throw new Tolak('Notifikasi ini baru saja diubah di tempat lain. Muat ulang data, lalu cek lagi isinya.');
            }
            [, , $n] = $this->sasaranLama($x);
            $this->cocokkan($n, (int) $v['jumlah']);
            $this->kirimkan('blast', [], ['id' => $x->id], fn () => true);
            $this->balasan['jumlah'] = $n;
            $this->balasan['baris'] = $this->baris(DB::table('notifications')->where('id', $x->id)->first());
        });
    }

    /**
     * Emailnya dimasukkan ke antrean satu per satu oleh controller lama. Kalau berhenti di tengah, sebagian sudah telanjur masuk,
     * jadi jawabannya tetap "selesai" dengan keterangan, supaya tombol coba lagi tidak mengirim dua kali.
     */
    private function kirimkan(string $metode, array $isi, array $param, callable $sudahMulai): void
    {
        try {
            $this->lama(NotificationController::class, $metode, $isi, $param);
        } catch (Tolak $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Kirim email notifikasi dari dashboard berhenti', ['error' => $e->getMessage()]);
            if (! $sudahMulai()) {
                throw new Tolak('Notifikasinya gagal disimpan. Belum ada yang dikirim.');
            }
            $this->balasan['pesan'] = 'Pengiriman emailnya berhenti di tengah, jadi sebagian orang mungkin sudah menerima. Cek dulu dengan programmer sebelum mengirim lagi.';
        }
    }

    private function satuSatu(string $kunci, callable $jalan): void
    {
        $gembok = Cache::lock('cms.kirim.notifikasi.'.$kunci, 900);
        if (! $gembok->get()) {
            throw new Tolak('Notifikasi lain masih dikirim. Tunggu sebentar, lalu muat ulang data.');
        }
        try {
            $jalan();
        } finally {
            $gembok->release();
        }
    }

    private function ambil($id): object
    {
        return DB::table('notifications')->where('id', (int) $id)->first() ?: throw new Tolak('Notifikasinya nggak ketemu. Mungkin sudah dihapus.');
    }

    public function ubah(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|numeric']);
        $x = $this->ambil($v['id']);
        $isi = $this->isian($r);
        $this->sasaran[] = 'notifikasi '.$x->id;
        $this->rekam->baris('notifications', ['id' => $x->id], fn () => $this->lama(NotificationController::class, 'update', $isi, ['id' => $x->id], [], 'PUT'));
        $this->balasan['baris'] = $this->baris(DB::table('notifications')->where('id', $x->id)->first());
    }

    public function hapus(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|min:1|max:200', 'ids.*' => 'numeric']);
        foreach ($v['ids'] as $id) {
            $this->lama(NotificationController::class, 'destroy', [], ['id' => (int) $id], [], 'DELETE');
            $this->sasaran[] = 'notifikasi '.(int) $id;
        }
    }
}
