<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\TickerController;
use App\Models\Disclosure;
use App\Models\Ticker;
use App\Services\Ai\FiturAi;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use App\Services\OpenRouterService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Semua kolom profil emiten di Emiten Hub, tulisan yang dikaitkan, dan pengisian dari PDF lewat AI. Daftar emitennya tetap di MenuData::emiten(). */
class ProfilEmiten extends Modul
{
    use DataEmiten;

    public const MENU = 'emitenisi';

    public const TIM = false;

    public const AKSI = [
        'emiten.lengkap' => ['lengkap', false, true],
        'emiten.kait' => ['kait', false, false],
        'emiten.ai' => ['ai', false, false, true],
    ];

    /** kolom di layar => [kolom di tabel, panjang paling banyak] */
    private const TEKS = [
        'nama' => ['company_name', 255], 'sektor' => ['sector', 255], 'sub' => ['sub_sektor', 255], 'industri' => ['industri', 255], 'papan' => ['papan_pencatatan', 50], 'website' => ['website', 255], 'logo' => ['logo_url', 255],
        'rek' => ['recommendation', 50], 'deskripsi' => ['description', 20000], 'profil' => ['business_summary', 20000], 'ringkas' => ['ticker_brief', 20000], 'risiko' => ['risk_summary', 20000], 'sudut' => ['investment_angle', 20000],
    ];

    /** Isi company_profile yang punya kolom sendiri di form */
    private const PROFIL = ['marketCap', 'outstandingShares', 'address', 'phone', 'email', 'business'];

    /** kolom di layar => [kolom di tabel, isian per baris]. Tanpa isian berarti daftar kalimat. */
    private const DAFTAR = [
        'sorotan' => ['financial_highlights', ['title', 'value', 'change', 'type', 'icon']], 'rasio' => ['financial_ratios', ['name', 'value', 'period', 'change']],
        'risikoUtama' => ['main_risks', null], 'risikoKunci' => ['key_risks', null], 'segmen' => ['business_segments', null], 'unggul' => ['competitive_advantage', null],
    ];

    /** Angka contoh yang dikembalikan controller lama kalau AI-nya gagal menjawab */
    private const TELEPON_CONTOH = '021-1234567';

    public function data(Request $request): array
    {
        if ($request->has('cari')) {
            return ['rows' => $this->cari((string) $request->query('cari'), trim((string) $request->query('q')))];
        }
        $maks = $this->maks(20480, 7);
        if (! $request->filled('id')) {
            return ['maks' => $maks];
        }
        $x = DB::table('tickers')->where('id', (int) $request->query('id'))->first() ?? abort(404);
        $rusak = [];
        $isi = function (string $kolom) use ($x, &$rusak): array {
            $v = json_decode((string) $x->{$kolom}, true);
            if (! is_array($v) && filled($x->{$kolom}) && $x->{$kolom} !== 'null') {
                $rusak[] = $kolom;
            }

            return is_array($v) ? $v : [];
        };
        $profil = $isi('company_profile');
        $o = ['id' => (string) $x->id, 'kode' => (string) $x->symbol, 'status' => (string) $x->status, 'harga' => $x->current_price === null ? null : (float) $x->current_price, 'target' => $x->target_price === null ? null : (float) $x->target_price, 'listing' => $x->tanggal_listing ? substr((string) $x->tanggal_listing, 0, 10) : ''];
        foreach (self::TEKS as $k => [$kolom]) {
            $o[$k] = (string) $x->{$kolom};
        }
        foreach (self::PROFIL as $k) {
            $o[$k] = is_scalar($profil[$k] ?? null) ? (string) $profil[$k] : '';
        }
        $o['tags'] = implode(', ', array_filter(Arr::wrap($profil['tags'] ?? []), 'is_scalar'));
        foreach (self::DAFTAR as $k => [$kolom]) {
            $o[$k] = array_values($isi($kolom));
        }

        return $o + [
            'day' => $this->hari($x->updated_at ?: $x->created_at), 'jam' => DasborData::pukul($x->updated_at ?: $x->created_at), 'rusak' => $rusak, 'maks' => $maks,
            'artikel' => DB::table('article_ticker')->join('articles', 'articles.id', '=', 'article_ticker.article_id')->where('ticker_id', $x->id)->orderByDesc('articles.id')->get(['articles.id', 'articles.title'])->unique('id')->map(fn ($a) => ['id' => (int) $a->id, 'judul' => (string) $a->title])->values()->all(),
            'dok' => DB::table('disclosures')->where('ticker_id', $x->id)->orderByDesc('id')->get(['id', 'title', 'category', 'date'])->map(fn ($d) => ['id' => (int) $d->id, 'judul' => (string) $d->title, 'jenis' => (string) $d->category, 'day' => $this->hari($d->date)])->all(),
        ];
    }

    /** Artikel dan keterbukaan informasi buat dikaitkan. Tabelnya bisa ribuan baris, jadi dicari per judul, bukan dikirim semua. */
    private function cari(string $apa, string $q): array
    {
        $pola = '%'.addcslashes(mb_substr($q, 0, 100), '%_\\').'%';
        if ($apa === 'artikel') {
            return DB::table('articles')->when($q !== '', fn ($s) => $s->where('title', 'like', $pola))->orderByDesc('id')->limit(20)->get(['id', 'title', 'status'])->map(fn ($a) => ['id' => (int) $a->id, 'judul' => (string) $a->title, 'ket' => $a->status === 'published' ? 'Terbit' : 'Belum terbit'])->all();
        }
        abort_unless($apa === 'dok', 404);

        return DB::table('disclosures')->leftJoin('tickers', 'tickers.id', '=', 'disclosures.ticker_id')->when($q !== '', fn ($s) => $s->where(fn ($w) => $w->where('title', 'like', $pola)->orWhere('tickers.symbol', 'like', $pola)))->orderByDesc('disclosures.id')->limit(20)->get(['disclosures.id', 'title', 'tickers.symbol'])->map(fn ($d) => ['id' => (int) $d->id, 'judul' => (string) $d->title, 'ket' => $d->symbol ? 'Sekarang milik '.$d->symbol : ''])->all();
    }

    /** Aturan isiannya sama dengan form lama. Yang ditulis langsung tabelnya, karena form lama melepas semua dokumen kalau daftarnya nggak ikut dikirim. */
    public function lengkap(Request $r): void
    {
        $t = $r->filled('id') ? $this->emitenIni($r) : null;
        $aturan = ['kode' => 'required|string|max:10', 'status' => 'nullable|string|max:50', 'harga' => 'nullable|numeric|min:0|max:9999999999999', 'target' => 'nullable|numeric|min:0|max:9999999999999', 'listing' => 'nullable|date_format:Y-m-d', 'tags' => 'nullable|string|max:500', 'lain' => 'nullable|array'];
        foreach (self::TEKS as $k => [, $maks]) {
            $aturan[$k] = 'nullable|string|max:'.$maks;
        }
        foreach (self::PROFIL as $k) {
            $aturan[$k] = 'nullable|string|max:'.($k === 'business' ? 5000 : 500);
        }
        foreach (array_keys(self::DAFTAR) as $k) {
            $aturan[$k] = 'nullable|array|max:60';
        }
        $v = $this->cek($r, ['nama' => 'required|string|max:255'] + $aturan, ['kode' => 'Kode', 'nama' => 'Nama perusahaan', 'sektor' => 'Sektor', 'sub' => 'Sub-sektor', 'industri' => 'Industri', 'papan' => 'Papan pencatatan', 'website' => 'Website', 'logo' => 'Link logo', 'rek' => 'Rekomendasi', 'deskripsi' => 'Deskripsi', 'profil' => 'Ringkasan bisnis', 'ringkas' => 'Ringkasan singkat', 'risiko' => 'Ringkasan risiko', 'sudut' => 'Sudut investasi', 'harga' => 'Harga', 'target' => 'Target harga', 'marketCap' => 'Kapitalisasi pasar', 'outstandingShares' => 'Saham beredar', 'address' => 'Alamat', 'phone' => 'Telepon', 'email' => 'Email', 'business' => 'Bisnis singkat', 'tags' => 'Tag', 'sorotan' => 'Sorotan keuangan', 'rasio' => 'Rasio', 'risikoUtama' => 'Risiko utama', 'risikoKunci' => 'Risiko kunci', 'segmen' => 'Segmen bisnis', 'unggul' => 'Keunggulan']);
        foreach (['website' => 'Website', 'logo' => 'Link logo'] as $k => $n) {
            if (preg_match('~^\s*(javascript|data|vbscript):~i', (string) ($v[$k] ?? ''))) {
                throw new Tolak("$n harus berupa alamat situs.");
            }
        }

        $kode = strtoupper(trim($v['kode']));
        if ($t && $kode === strtoupper($t->symbol)) {
            $kode = $t->symbol;
        } else {
            if (! preg_match('/^[A-Z]{4,5}(\.JK)?$/', $kode)) {
                throw new Tolak('Kode emiten 4 atau 5 huruf.');
            }
            $inti = Str::before($kode, '.');
            if (Ticker::query()->whereIn('symbol', [$inti, $inti.'.JK'])->when($t, fn ($q) => $q->where('id', '!=', $t->id))->exists()) {
                throw new Tolak("$inti sudah punya profil.");
            }
        }

        $data = ['symbol' => $kode, 'status' => ($v['status'] ?? '') ?: ($t?->status ?: 'Draft'), 'current_price' => $v['harga'] ?? null, 'target_price' => $v['target'] ?? null, 'tanggal_listing' => ($v['listing'] ?? '') ?: null];
        foreach (self::TEKS as $k => [$kolom]) {
            $data[$kolom] = trim((string) ($v[$k] ?? '')) ?: null;
        }
        /* Isi company_profile yang nggak punya kolom di form (industry, board, listingDate, website) tetap dibawa */
        $lain = array_filter(Arr::only((array) ($v['lain'] ?? []), ['industry', 'board', 'listingDate', 'website']), 'is_scalar');
        $profil = array_merge(is_array($t?->company_profile) ? $t->company_profile : [], array_map(fn ($x) => Str::limit((string) $x, 500, ''), $lain));
        foreach (self::PROFIL as $k) {
            $profil[$k] = trim((string) ($v[$k] ?? ''));
        }
        $profil['tags'] = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($v['tags'] ?? ''))))));
        $data['company_profile'] = $profil;
        foreach (self::DAFTAR as $k => [$kolom, $kunci]) {
            $data[$kolom] = $this->butir((array) ($v[$k] ?? []), $kunci);
        }

        if ($t) {
            $this->rekam->baris('tickers', ['id' => $t->id], fn () => $t->update($data));
        } else {
            $t = Ticker::create($data);
            $this->rekam->catatan[] = ['t' => 'tickers', 'w' => ['id' => $t->id], 'lama' => null, 'baru' => []];
        }
        $this->balasan['id'] = (string) $t->id;
        $this->sasaran[] = $kode;
        $this->segarkan = true;
    }

    /** Baris yang kosong semua dibuang. Isian lain di dalam baris yang nggak dikenal form ini nggak ikut disimpan. */
    private function butir(array $l, ?array $kunci): array
    {
        $teks = fn ($x) => is_scalar($x) ? mb_substr(trim((string) $x), 0, 2000) : '';
        if ($kunci === null) {
            return array_values(array_filter(array_map(fn ($x) => is_array($x) ? $x : $teks($x), $l), fn ($x) => $x !== '' && $x !== []));
        }
        $o = [];
        foreach ($l as $x) {
            if (! is_array($x)) {
                continue;
            }
            $b = array_map($teks, Arr::only($x, $kunci));
            if (implode('', Arr::except($b, ['type', 'icon'])) !== '') {
                $o[] = $b;
            }
        }

        return $o;
    }

    /**
     * Artikel boleh dilepas. Keterbukaan informasi nggak bisa: di database tiap dokumen wajib punya emiten,
     * jadi yang salah tempat dipindah lewat emiten tujuannya.
     */
    public function kait(Request $r): void
    {
        $t = $this->emitenIni($r);
        $v = $this->cek($r, ['artikel' => 'present|array|max:500', 'artikel.*' => 'integer', 'dok' => 'present|array|max:500', 'dok.*' => 'integer']);
        $artikel = array_values(array_unique(array_map('intval', $v['artikel'])));
        $dok = array_values(array_unique(array_map('intval', $v['dok'])));
        if (DB::table('articles')->whereIn('id', $artikel)->count() !== count($artikel) || Disclosure::whereIn('id', $dok)->count() !== count($dok)) {
            throw new Tolak('Ada tulisan atau dokumen yang sudah dihapus. Buka lagi panelnya, lalu pilih ulang.');
        }
        if (Disclosure::where('ticker_id', $t->id)->whereNotIn('id', $dok)->exists()) {
            throw new Tolak('Keterbukaan informasi nggak bisa dilepas, cuma bisa dipindah dari emiten tujuannya.');
        }
        $t->articles()->sync($artikel);
        Disclosure::whereIn('id', $dok)->where('ticker_id', '!=', $t->id)->update(['ticker_id' => $t->id]);
        $this->sasaran[] = $t->symbol;
        $this->segarkan = true;
    }

    /** Membaca PDF lewat AI. Hasilnya cuma dikembalikan ke form, belum ada yang disimpan. */
    public function ai(Request $r): void
    {
        $v = $this->cek($r, ['kode' => 'required|string|max:10', 'nama' => 'nullable|string|max:255', 'harga' => 'nullable|numeric', 'pdf_files' => 'nullable', 'pdf_base64' => 'nullable|array|max:7', 'pdf_base64.*' => 'nullable|string'], ['kode' => 'Kode']);
        $files = array_values(array_filter(Arr::wrap($r->file('pdf_files'))));
        if (count($files) + count($v['pdf_base64'] ?? []) > 7) {
            throw new Tolak('Paling banyak 7 file PDF sekaligus.');
        }
        foreach ($files as $f) {
            if ($f->getMimeType() !== 'application/pdf' || $f->getSize() > 20480 * 1024) {
                throw new Tolak($f->getClientOriginalName().' harus PDF, paling besar 20 MB.');
            }
        }
        if (! app(OpenRouterService::class)->isConfigured()) {
            throw new Tolak('Kunci AI-nya belum diisi. Isi dulu di Web Settings, bagian Model AI.');
        }
        if (! FiturAi::nyala('profil_emiten')) {
            throw new Tolak('AI buat profil emiten sedang dimatikan di Web Settings, bagian Model AI.');
        }
        $h = $this->lama(TickerController::class, 'generateWithAI', array_filter(['symbol' => strtoupper($v['kode']), 'company_name' => $v['nama'] ?? null, 'current_price' => $v['harga'] ?? null, 'pdf_base64' => array_values($v['pdf_base64'] ?? [])]), [], $files ? ['pdf_files' => $files] : []);
        /* Kalau AI gagal, controller lama mengembalikan profil contoh yang kelihatan asli. Itu ditolak, supaya angka karangan nggak ikut tersimpan. */
        if (($h['company_profile']['phone'] ?? '') === self::TELEPON_CONTOH) {
            throw new Tolak('AI-nya belum bisa menjawab. Isian di form nggak berubah. Cek kunci dan kuotanya di Web Settings, atau coba lagi nanti.');
        }
        unset($h['pesan']);
        $this->balasan['hasil'] = $h;
        $this->sasaran[] = strtoupper($v['kode']);
    }

    private function emitenIni(Request $r): Ticker
    {
        return Ticker::query()->lockForUpdate()->find((int) $this->cek($r, ['id' => 'required|integer'])['id']) ?: throw new Tolak('Profilnya sudah nggak ada. Muat ulang data dulu.');
    }
}
