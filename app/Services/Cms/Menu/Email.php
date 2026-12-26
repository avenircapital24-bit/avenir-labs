<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\EmailBlastController;
use App\Models\EmailBlast;
use App\Services\Brevo\AudienceResolverService;
use App\Services\Brevo\BrevoEmailService;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

/**
 * Email Marketing. Menyimpan, mengirim, menjadwalkan, dan membatalkan tetap lewat EmailBlastController, jadi aturan penerima dan isi emailnya sama.
 *
 * Mengirim dan menjadwalkan selalu dari email yang sudah tersimpan. Layar mengirim balik jumlah penerima dan sidik isi yang dikonfirmasi admin,
 * lalu keduanya dihitung ulang di sini sebelum ada satu email pun yang keluar.
 */
class Email extends Modul
{
    public const MENU = 'email';

    public const AKSI = [
        'email.save' => ['simpan', true, true],
        'email.draft' => ['tarik', true, false],
        'email.schedule' => ['jadwalkan', true, false],
        'email.send' => ['kirim', true, false, true],
        'email.test' => ['tes', true, false, true],
        'email.cancel' => ['batalkan', true, false],
        'email.delete' => ['hapus', true, false],
        'email.image' => ['gambar', true, false, true],
        'email.file' => ['lampiran', true, false, true],
    ];

    private const PERAN = [
        'user' => ['User biasa', 'Pengguna umum yang terdaftar'], 'subscriber' => ['Subscriber', 'Member paket berbayar'], 'mitra' => ['Mitra analis', 'Mitra yang menulis riset'],
        'tim_internal' => ['Tim internal', 'Staf dan analis Avenir'], 'editor' => ['Editor', 'Tim kurasi artikel dan berita'], 'client' => ['Client', 'Klien enterprise atau institusi'], 'admin' => ['Admin', 'Pengelola situs'],
    ];

    /** Yang ikut menentukan isi, penerima, dan nasib email. Kalau salah satunya berubah, konfirmasi yang lama tidak berlaku lagi. */
    private const SIDIK = ['title', 'mode', 'subject', 'body_content', 'brevo_template_id', 'template_params', 'attachments', 'sender_name', 'sender_email', 'target_type', 'target_criteria', 'status', 'scheduled_at'];

    private const PER_HALAMAN = 50;

    public function __construct(private DasborData $data) {}

    /* ---------- Data ---------- */

    public function data(Request $request): array
    {
        return match (true) {
            $request->has('kuota') => $this->kuota(),
            $request->has('hitung') => $this->hitung((string) $request->query('hitung'), array_filter(explode(',', (string) $request->query('pilih')))),
            $request->has('penerima') => $this->konfirmasi((int) $request->query('penerima')),
            $request->has('satu') => $this->satu((int) $request->query('satu')),
            $request->has('log') => $this->log($request),
            $request->has('publikasi') => $this->publikasi((string) $request->query('publikasi'), trim((string) $request->query('cari'))),
            default => $this->daftar($request),
        };
    }

    private function daftar(Request $request): array
    {
        $q = fn () => DB::table('email_blasts')->leftJoin('users', 'users.id', '=', 'email_blasts.created_by')->orderByDesc('email_blasts.created_at')->orderByDesc('email_blasts.id');
        $kolom = ['email_blasts.id', 'title', 'subject', 'mode', 'target_type', 'target_criteria', 'attachments', 'total_recipients', 'sent_count', 'failed_count', 'status', 'scheduled_at', 'started_at', 'completed_at', 'email_blasts.created_at', 'users.name as oleh'];
        $cari = trim((string) $request->query('q'));
        if ($cari !== '') {
            $pola = '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%';

            return ['rows' => $q()->where(fn ($s) => $s->where('title', 'like', $pola)->orWhere('subject', 'like', $pola))->limit(200)->get($kolom)->map(fn ($x) => $this->baris($x))->all()];
        }
        $sebelum = (int) $request->query('sebelum');
        $rows = $q()->when($sebelum, fn ($s) => $s->where('email_blasts.id', '<', $sebelum))->limit(200)->get($kolom);
        $batas = $rows->count() === 200 ? (string) $rows->last()->id : null;
        if ($sebelum) {
            return ['batas' => $batas, 'rows' => $rows->map(fn ($x) => $this->baris($x))->all()];
        }
        /* Yang masih nunggu dikirim atau gagal selalu ikut, walaupun dibuatnya sudah lama */
        $perlu = $batas ? $q()->whereIn('status', ['scheduled', 'processing', 'failed'])->limit(200)->get($kolom) : collect();
        $kirim = DB::table('email_blasts')->where('completed_at', '>=', now()->subDays(29)->startOfDay())->selectRaw('count(*) as n, coalesce(sum(sent_count), 0) as ok, coalesce(sum(failed_count), 0) as gagal')->first();

        return [
            'batas' => $batas,
            'rows' => $rows->concat($perlu)->unique('id')->map(fn ($x) => $this->baris($x))->values()->all(),
            'jumlah' => (object) DB::table('email_blasts')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(),
            'bulan' => array_map('intval', (array) $kirim),
            'peran' => $this->peran(),
            'pengirim' => ['nama' => config('services.brevo.sender_name') ?: '', 'email' => config('services.brevo.sender_email') ?: ''],
            'bungkus' => BrevoEmailService::wrapCleanEmailHtml('[[ISI]]', '[[SUBJEK]]', '[[PENGIRIM]]'),
            'alat' => $this->alat(),
        ];
    }

    /** Penyusun blok dan template email dipakai bersama halaman lama, dan baru dimuat waktu editornya dibuka */
    private function alat(): string
    {
        try {
            return Vite::asset('resources/js/admin-cms/email-alat.js');
        } catch (\Throwable) {
            return '';
        }
    }

    /** Cuma peran yang ada di situs. Memilih peran yang belum dibuat membuat seluruh pengirimannya gagal. */
    private function peran(): array
    {
        $ada = DB::table('roles')->pluck('name')->all();

        return array_values(array_map(fn ($k) => [$k, ...self::PERAN[$k]], array_filter(array_keys(self::PERAN), fn ($k) => in_array($k, $ada))));
    }

    private static function urai($json): array
    {
        $v = is_string($json) ? json_decode($json, true) : $json;

        return is_array($v) ? $v : [];
    }

    private static function daftarTeks($v): array
    {
        return array_values(array_filter((array) $v, 'is_string'));
    }

    private function baris(object $x): array
    {
        $k = self::urai($x->target_criteria);
        $w = $x->status === 'scheduled' ? $x->scheduled_at : ($x->completed_at ?: ($x->status === 'draft' ? $x->created_at : ($x->started_at ?: $x->created_at)));

        return [
            'id' => (string) $x->id, 'judul' => (string) $x->title, 'subjek' => (string) $x->subject, 'mode' => (string) $x->mode, 'status' => (string) $x->status,
            'target' => (string) $x->target_type, 'pilih' => self::daftarTeks($x->target_type === 'role' ? ($k['roles'] ?? []) : ($x->target_type === 'subscription_status' ? ($k['statuses'] ?? []) : [])),
            'total' => (int) $x->total_recipients, 'ok' => (int) $x->sent_count, 'gagal' => (int) $x->failed_count, 'lampiran' => count(self::urai($x->attachments)), 'oleh' => $x->oleh ?: 'Admin',
            'day' => $this->data->hari($w), 'jam' => DasborData::pukul($w), 'buat' => (string) $x->created_at,
        ];
    }

    private function satu(int $id): array
    {
        $x = DB::table('email_blasts')->leftJoin('users', 'users.id', '=', 'email_blasts.created_by')->where('email_blasts.id', $id)->first(['email_blasts.*', 'users.name as oleh']);
        if (! $x) {
            return ['ada' => false];
        }
        $k = self::urai($x->target_criteria);
        $manual = in_array($x->target_type, ['manual_list', 'custom_csv']);
        $s = self::urai($x->template_params)['susunan'] ?? null;

        return ['ada' => true, 'sidik' => $this->sidik($x), 'larang' => $this->larang($x)] + $this->baris($x) + [
            'isi' => (string) $x->body_content, 'template' => $x->brevo_template_id ? (int) $x->brevo_template_id : null,
            /* Susunan bloknya cuma dipakai kalau isinya belum diubah lewat jalan lain */
            'susunan' => is_array($s) && ($s['sidik'] ?? '') === md5((string) $x->body_content) ? (string) $s['isi'] : null,
            'nama' => (string) $x->sender_name, 'alamat' => (string) $x->sender_email,
            'lampir' => array_values(array_map(fn ($a) => ['name' => (string) ($a['name'] ?? 'Lampiran'), 'path' => (string) ($a['path'] ?? ''), 'url' => preg_match('~^(https?://|/)~i', (string) ($a['url'] ?? '')) ? $a['url'] : '', 'size' => (int) ($a['size'] ?? 0)], array_filter(self::urai($x->attachments), 'is_array'))),
            'emails' => $manual ? $this->alamatManual($k) : [],
            'jadwal' => $x->scheduled_at ? substr((string) $x->scheduled_at, 0, 16) : '',
            'antre' => max(0, (int) $x->total_recipients - (int) $x->sent_count - (int) $x->failed_count),
            'mulai' => $this->data->hari($x->started_at), 'mulaiJam' => DasborData::pukul($x->started_at),
        ];
    }

    /** Dibaca dengan cara yang sama seperti AudienceResolverService */
    private function alamatManual(array $k): array
    {
        $mentah = array_merge((array) ($k['selected_emails'] ?? []), is_array($k['raw_emails'] ?? null) ? $k['raw_emails'] : preg_split('/[\r\n,;]+/', (string) ($k['raw_emails'] ?? '')));

        return array_values(array_unique(array_filter(array_map(fn ($e) => is_scalar($e) ? trim((string) $e) : '', $mentah))));
    }

    private function log(Request $request): array
    {
        $q = DB::table('email_blast_recipients')->where('email_blast_id', (int) $request->query('log'));
        if (in_array($request->query('st'), ['sent', 'pending', 'failed'])) {
            $q->where('status', $request->query('st'));
        }
        if (($cari = trim((string) $request->query('cari'))) !== '') {
            $pola = '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%';
            $q->where(fn ($s) => $s->where('email', 'like', $pola)->orWhere('name', 'like', $pola));
        }
        $hal = max(1, min(10000, (int) $request->query('hal', 1)));

        return [
            'total' => (clone $q)->count(), 'hal' => $hal, 'per' => self::PER_HALAMAN,
            'rows' => $q->orderByDesc('id')->offset(($hal - 1) * self::PER_HALAMAN)->limit(self::PER_HALAMAN)->get()->map(fn ($x) => [
                'email' => (string) $x->email, 'nama' => (string) $x->name, 'st' => (string) $x->status, 'nomor' => (string) $x->brevo_message_id, 'galat' => (string) $x->error_message, 'day' => $this->data->hari($x->sent_at), 'jam' => DasborData::pukul($x->sent_at),
            ])->all(),
        ];
    }

    /** Tulisan yang sudah terbit, buat mengisi email otomatis */
    private function publikasi(string $jenis, string $cari): array
    {
        $riset = $jenis === 'research';
        $tabel = ['research' => 'research', 'news' => 'news', 'article' => 'articles'][$jenis] ?? 'articles';
        $dasar = rtrim((string) config('app.url'), '/').['research' => '/katalog/', 'news' => '/news/', 'articles' => '/artikel/'][$tabel];
        $q = DB::table($tabel)->where('status', 'published')->orderByDesc('created_at')->limit(50);
        if (! $riset) {
            $q->where(fn ($s) => $s->whereNull('published_at')->orWhere('published_at', '<=', now()));
        }
        if ($cari !== '') {
            $q->where('title', 'like', '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%');
        }

        return ['rows' => $q->get(['id', 'title', 'slug', 'created_at', ...($riset ? ['subtitle'] : ['excerpt', DB::raw('substr(content, 1, 4000) as awal')])])->map(fn ($x) => [
            'id' => (string) $x->id, 'title' => (string) $x->title, 'url' => $dasar.($x->slug ?: $x->id), 'date' => $x->created_at ? Carbon::parse($x->created_at)->format('d M Y') : null,
            'excerpt' => (string) ($riset ? ($x->subtitle ?: $x->title) : ($x->excerpt ?: Str::limit(trim(strip_tags((string) $x->awal)), 160))),
            'category' => ['research' => 'Riset Baru', 'news' => 'NEWS', 'articles' => 'ARTIKEL'][$tabel], 'typeBadge' => ['research' => 'RISET', 'news' => 'NEWS', 'articles' => 'ARTIKEL'][$tabel],
        ])->all()];
    }

    /** Akun Brevo juga berisi nama dan alamat perusahaan, jadi yang dikirim ke layar cuma sisa kuotanya */
    private function kuota(): array
    {
        if (! config('services.brevo.api_key')) {
            return ['st' => 'kosong', 'sisa' => null];
        }
        try {
            return ['st' => 'ok', 'sisa' => app(BrevoEmailService::class)->getEmailQuotaStatus()['credits']];
        } catch (\Throwable $e) {
            Log::warning('Kuota Brevo belum terbaca dari dashboard', ['error' => $e->getMessage()]);

            return ['st' => 'putus', 'sisa' => null];
        }
    }

    /* ---------- Penerima ---------- */

    /** Aturannya milik AudienceResolverService, sama dengan yang dipakai waktu mengirim */
    private function jumlah(string $tipe, array $kriteria): int
    {
        try {
            $l = app(AudienceResolverService::class)->resolve($tipe, $kriteria);
        } catch (RoleDoesNotExist) {
            throw new Tolak('Ada peran penerima yang nggak dikenal situs. Ubah penerimanya dulu.');
        }
        $unik = [];
        foreach ($l as $x) {
            $e = strtolower(trim($x['email']));
            if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                $unik[$e] = true;
            }
        }

        return count($unik);
    }

    private function hitung(string $tipe, array $pilih): array
    {
        try {
            return ['n' => $this->jumlah($tipe, $tipe === 'role' ? ['roles' => $pilih] : ['statuses' => $pilih])];
        } catch (Tolak $e) {
            return ['n' => 0, 'pesan' => $e->getMessage()];
        }
    }

    /** Yang ditulis di panel konfirmasi: dihitung saat panelnya dibuka */
    private function konfirmasi(int $id): array
    {
        $x = EmailBlast::find($id);
        if (! $x) {
            return ['n' => 0, 'pesan' => 'Emailnya sudah nggak ada.'];
        }
        try {
            return ['n' => $this->jumlah((string) $x->target_type, $x->target_criteria ?? []), 'sidik' => $this->sidik($x), 'larang' => $this->larang($x), 'jam' => now()->format('H.i'), 'kuota' => $this->kuota()];
        } catch (Tolak $e) {
            return ['n' => 0, 'pesan' => $e->getMessage()];
        }
    }

    private function sidik(object $x): string
    {
        $a = $x instanceof EmailBlast ? $x->getAttributes() : (array) $x;

        return md5(json_encode(array_map(fn ($k) => (string) ($a[$k] ?? ''), self::SIDIK), JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** Alasan email ini tidak boleh dikirim atau diubah lagi. Kosong berarti boleh. */
    private function larang(object $x): string
    {
        if ($x->status === 'processing') {
            return 'Email ini sedang dikirim.';
        }
        if ($x->status === 'completed') {
            return 'Email ini sudah selesai dikirim.';
        }
        if (DB::table('email_blast_recipients')->where('email_blast_id', $x->id)->whereIn('status', ['sent', 'failed'])->exists()) {
            return 'Sebagian penerima sudah menerima email ini, jadi nggak bisa dikirim lagi.';
        }
        /* Yang dibatalkan di tengah pengiriman mungkin sudah sampai ke sebagian orang, walaupun belum tercatat */
        if ($x->status === 'cancelled' && $x->started_at) {
            return 'Email ini dibatalkan waktu sedang dikirim, jadi mungkin sudah sampai ke sebagian orang.';
        }

        return '';
    }

    /* ---------- Tindakan ---------- */

    private function ambil(Request $r, bool $periksa = true): EmailBlast
    {
        $v = $this->cek($r, ['id' => 'required|integer', 'sidik' => $periksa ? 'required|string|size:32' : 'nullable']);
        $x = EmailBlast::query()->lockForUpdate()->find((int) $v['id']) ?: throw new Tolak('Emailnya nggak ketemu. Mungkin sudah dihapus.');
        if ($periksa) {
            if ($larang = $this->larang($x)) {
                throw new Tolak($larang);
            }
            if (! hash_equals($this->sidik($x), $v['sidik'])) {
                throw new Tolak('Email ini baru saja diubah di tempat lain. Muat ulang data, lalu cek lagi isinya.');
            }
        }
        $this->sasaran[] = 'email '.$x->id;

        return $x;
    }

    public function simpan(Request $r): void
    {
        $x = $r->filled('id') ? $this->ambil($r) : null;
        if ($x?->status === 'scheduled') {
            throw new Tolak('Email ini sudah dijadwalkan. Muat ulang data, lalu buka lagi editornya.');
        }
        $this->tulis($r, $x);
    }

    /** Email terjadwal yang diubah jadi draft dulu, supaya isi yang baru dikonfirmasi lagi sebelum sampai ke orang */
    public function tarik(Request $r): void
    {
        $x = $this->ambil($r);
        if ($x->status !== 'scheduled') {
            throw new Tolak('Email ini sudah nggak terjadwal. Muat ulang data dulu.');
        }
        $this->tulis($r, $x);
    }

    private function tulis(Request $r, ?EmailBlast $x): void
    {
        $brevo = $x?->mode === 'brevo_template';
        $wajib = $x ? 'sometimes|' : '';
        $v = $this->cek($r, [
            'judul' => $wajib.'required|string|max:255', 'subjek' => $brevo ? 'nullable|string|max:255' : $wajib.'required|string|max:255', 'isi' => $brevo ? 'prohibited' : $wajib.'required|string|max:5000000',
            'template' => $brevo ? 'sometimes|required|integer|min:1' : 'prohibited', 'susunan' => 'nullable|json|max:2000000', 'nama' => 'nullable|string|max:255', 'alamat' => 'nullable|email|max:255',
            'target' => $wajib.'required|in:all_users,subscription_status,role,manual_list,custom_csv', 'pilih' => 'nullable|array|max:20', 'pilih.*' => 'string|max:60', 'emails' => 'nullable|array|max:20000', 'emails.*' => 'string|max:320',
            'lampir' => 'nullable|array|max:20', 'lampir.*.name' => 'required|string|max:255', 'lampir.*.path' => 'nullable|string|max:255', 'lampir.*.url' => 'nullable|string|max:2000', 'lampir.*.size' => 'nullable|integer',
        ], ['judul' => 'Nama email', 'subjek' => 'Subjek', 'isi' => 'Isi email', 'target' => 'Penerima', 'nama' => 'Nama pengirim', 'template' => 'Nomor template', 'emails' => 'Daftar email']);

        /* Yang tidak ikut dikirim berarti tidak diubah, jadi nilai lamanya dipakai persis */
        $ada = fn (string $k) => $r->has($k);
        $params = $x?->template_params;
        if ($ada('isi')) {
            $params = array_diff_key($params ?? [], ['susunan' => 1]) + (empty($v['susunan']) ? [] : ['susunan' => ['isi' => $v['susunan'], 'sidik' => md5($v['isi'])]]) ?: null;
        }
        $data = [
            'title' => $ada('judul') ? $v['judul'] : $x->title, 'mode' => $x?->mode ?? 'custom_content', 'subject' => $ada('subjek') ? ($v['subjek'] ?? null) : $x?->subject, 'body_content' => $ada('isi') ? $v['isi'] : $x?->body_content,
            'brevo_template_id' => $ada('template') ? (int) $v['template'] : $x?->brevo_template_id, 'template_params' => $params,
            'attachments' => $ada('lampir') ? $this->rapikanLampiran($v['lampir'] ?? [], $x) : $x?->attachments,
            'sender_name' => $ada('nama') ? ($v['nama'] ?? null) : $x?->sender_name, 'sender_email' => $ada('alamat') ? ($v['alamat'] ?? null) : $x?->sender_email,
            'target_type' => $ada('target') ? $v['target'] : $x->target_type, 'target_criteria' => $ada('target') ? $this->kriteria($v, $x) : $x->target_criteria,
            'scheduled_at' => $x?->scheduled_at?->format('Y-m-d H:i:s'), 'action' => 'save_draft',
        ];

        if ($x) {
            $this->rekam->baris('email_blasts', ['id' => $x->id], fn () => $this->lama(EmailBlastController::class, 'update', $data, ['emailBlast' => $x], [], 'PUT'));
        } else {
            $this->lama(EmailBlastController::class, 'store', $data);
            $x = EmailBlast::query()->where('created_by', $r->user()->id)->orderByDesc('id')->first();
            $this->rekam->catatan[] = ['t' => 'email_blasts', 'w' => ['id' => $x->id], 'lama' => null, 'baru' => []];
            $this->sasaran[] = 'email '.$x->id;
        }
        /* Setelah dijadwalkan atau dikirim, perubahan ini tidak bisa dibatalkan lagi */
        if ($this->rekam->catatan) {
            $this->rekam->catatan[0]['baru'] += ['status' => 'draft'];
        }
        $this->balasan = ['id' => (string) $x->id];
    }

    private function kriteria(array $v, ?EmailBlast $x): array
    {
        $lama = $x?->target_criteria ?? [];

        return match ($v['target']) {
            'role' => ['roles' => self::daftarTeks($v['pilih'] ?? [])] + $lama,
            'subscription_status' => ['statuses' => self::daftarTeks($v['pilih'] ?? [])] + $lama,
            'manual_list', 'custom_csv' => ['selected_emails' => $l = self::daftarTeks($v['emails'] ?? []), 'raw_emails' => implode(', ', $l)] + $lama,
            default => $lama,
        };
    }

    /** Cuma file yang diunggah lewat sini, atau lampiran yang memang sudah ada di email itu */
    private function rapikanLampiran(array $l, ?EmailBlast $x): array
    {
        $lama = collect($x?->attachments ?? [])->filter(fn ($a) => is_array($a));

        return array_map(function ($a) use ($lama) {
            $path = (string) ($a['path'] ?? '');
            if ($asli = $lama->first(fn ($o) => (string) ($o['path'] ?? '') === $path && (string) ($o['name'] ?? '') === $a['name'] && ($path !== '' || (string) ($o['url'] ?? '') === (string) ($a['url'] ?? '')))) {
                return $asli;
            }
            if (! preg_match('~^email-attachments/att_[\w.-]+$~', $path) || ! Storage::disk('public')->exists($path)) {
                throw new Tolak('Lampiran '.Str::limit($a['name'], 60).' nggak ketemu di server. Unggah lagi.');
            }

            return ['name' => $a['name'], 'path' => $path, 'url' => asset('storage/'.$path), 'size' => Storage::disk('public')->size($path), 'mime' => Storage::disk('public')->mimeType($path) ?: null];
        }, array_values($l));
    }

    /** Dihitung ulang tepat sebelum mengirim. Selisih kecil (2%) wajar karena ada yang baru mendaftar, lebih dari itu admin harus melihat angka barunya dulu. */
    private function cocokkan(EmailBlast $x, int $janji): int
    {
        if ($x->mode !== 'brevo_template' && (trim((string) $x->subject) === '' || trim((string) $x->body_content) === '')) {
            throw new Tolak('Subjek dan isi emailnya harus diisi dulu.');
        }
        $n = $this->jumlah((string) $x->target_type, $x->target_criteria ?? []);
        if (! $n) {
            throw new Tolak('Nggak ada penerimanya. Ubah penerimanya dulu.');
        }
        if (abs($n - $janji) > intdiv($janji, 50)) {
            throw new Tolak('Jumlah penerimanya sekarang '.number_format($n, 0, ',', '.').', tadi '.number_format($janji, 0, ',', '.').'. Belum ada yang dikirim. Buka lagi konfirmasinya.');
        }

        return $n;
    }

    public function jadwalkan(Request $r): void
    {
        $v = $this->cek($r, ['jumlah' => 'required|integer|min:1', 'waktu' => 'required|date_format:Y-m-d H:i'], ['waktu' => 'Waktu kirim']);
        $x = $this->ambil($r);
        $n = $this->cocokkan($x, (int) $v['jumlah']);
        $waktu = Carbon::createFromFormat('Y-m-d H:i', $v['waktu'])->startOfMinute();
        if ($waktu->lte(now()->addMinute())) {
            throw new Tolak('Waktunya sudah lewat atau terlalu dekat. Pilih paling cepat 2 menit lagi.');
        }
        $this->lama(EmailBlastController::class, 'update', [
            'title' => $x->title, 'mode' => $x->mode, 'subject' => $x->subject, 'body_content' => $x->body_content, 'brevo_template_id' => $x->brevo_template_id, 'template_params' => $x->template_params, 'attachments' => $x->attachments,
            'sender_name' => $x->sender_name, 'sender_email' => $x->sender_email, 'target_type' => $x->target_type, 'target_criteria' => $x->target_criteria, 'scheduled_at' => $waktu->format('Y-m-d H:i:s'), 'action' => 'schedule',
        ], ['emailBlast' => $x], [], 'PUT');
        $this->balasan = ['jumlah' => $n];
    }

    public function kirim(Request $r): void
    {
        $v = $this->cek($r, ['jumlah' => 'required|integer|min:1', 'id' => 'required|integer']);
        $this->satuSatu('email.'.$v['id'], function () use ($r, $v) {
            $x = $this->ambil($r);
            if ($x->status === 'scheduled' && $x->scheduled_at?->between(now()->subMinutes(5), now()->addMinute())) {
                throw new Tolak('Jadwal email ini jatuh sekarang, jadi sedang dikirim otomatis. Tunggu beberapa menit, lalu muat ulang data.');
            }
            $this->cocokkan($x, (int) $v['jumlah']);
            try {
                $this->lama(EmailBlastController::class, 'dispatchBlast', [], ['emailBlast' => $x]);
            } catch (Tolak $e) {
                throw new Tolak('Belum ada yang dikirim. '.$this->alasan($e->getMessage()));
            } catch (\Throwable $e) {
                /* Pengirimannya sudah sempat mulai. Jawabannya tetap "selesai", supaya tombol coba lagi tidak mengirim dua kali. */
                Log::error('Kirim email dari dashboard berhenti', ['id' => $x->id, 'error' => $e->getMessage()]);
                $this->balasan['pesan'] = 'Pengirimannya berhenti di tengah. '.$this->alasan($e->getMessage());
            }
            $x->refresh();
            $this->balasan += ['status' => $x->status, 'total' => $x->total_recipients, 'ok' => $x->sent_count, 'gagal' => $x->failed_count];
        });
    }

    /** Dua admin yang menekan kirim bersamaan: yang kedua ditolak, bukan ikut mengirim */
    private function satuSatu(string $kunci, callable $jalan): void
    {
        $gembok = Cache::lock('cms.kirim.'.$kunci, 900);
        if (! $gembok->get()) {
            throw new Tolak('Email ini sedang dikirim. Tunggu sebentar, lalu muat ulang data.');
        }
        try {
            $jalan();
        } finally {
            $gembok->release();
        }
    }

    private function alasan(string $s): string
    {
        return str_contains($s, 'API key is not configured') ? 'Kunci Brevo belum diisi di server.' : Str::limit($s, 200);
    }

    public function tes(Request $r): void
    {
        $v = $this->cek($r, ['ke' => 'required|email|max:255'], ['ke' => 'Alamat email']);
        $x = $this->ambil($r, false);
        if ($x->mode === 'brevo_template') {
            throw new Tolak('Email dari template Brevo dites lewat Brevo.');
        }
        try {
            $this->lama(EmailBlastController::class, 'sendTest', ['test_email' => $v['ke']], ['emailBlast' => $x]);
        } catch (Tolak $e) {
            throw new Tolak($this->alasan($e->getMessage()));
        }
    }

    public function batalkan(Request $r): void
    {
        $x = $this->ambil($r, false);
        if (! in_array($x->status, ['scheduled', 'processing'])) {
            throw new Tolak('Email ini sudah nggak bisa dibatalkan. Muat ulang data buat lihat statusnya.');
        }
        $this->lama(EmailBlastController::class, 'cancel', [], ['emailBlast' => $x]);
    }

    public function hapus(Request $r): void
    {
        $v = $this->cek($r, ['ids' => 'required|array|min:1|max:100', 'ids.*' => 'integer']);
        foreach (EmailBlast::query()->whereIn('id', $v['ids'])->lockForUpdate()->get() as $x) {
            if ($x->status === 'processing') {
                throw new Tolak('Email yang sedang dikirim nggak bisa dihapus.');
            }
            $this->lama(EmailBlastController::class, 'destroy', [], ['emailBlast' => $x], [], 'DELETE');
            $this->sasaran[] = 'email '.$x->id;
        }
    }

    public function gambar(Request $r): void
    {
        $this->cek($r, ['file' => 'required|file|mimes:jpeg,jpg,png,webp,gif|max:5120'], ['file' => 'Gambar']);
        $j = $this->lama(EmailBlastController::class, 'uploadImage', [], [], ['image' => $r->file('file')]);
        /* Alamatnya harus alamat situs yang sedang dibuka, karena dipanggil langsung dari aplikasi email penerima */
        $this->balasan = ['url' => rtrim($r->getSchemeAndHttpHost(), '/').'/storage/'.ltrim($j['path'], '/')];
    }

    public function lampiran(Request $r): void
    {
        $this->cek($r, ['file' => 'required|file|mimes:pdf,xlsx,xls,csv,doc,docx,ppt,pptx,zip,png,jpg,jpeg|max:15360'], ['file' => 'File']);
        $j = $this->lama(EmailBlastController::class, 'uploadAttachment', [], [], ['file' => $r->file('file')]);
        $this->balasan = ['file' => ['name' => $j['name'], 'path' => $j['path'], 'url' => $j['url'], 'size' => (int) $j['size']]];
    }
}
