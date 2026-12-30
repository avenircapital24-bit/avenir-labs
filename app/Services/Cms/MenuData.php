<?php

namespace App\Services\Cms;

use App\Models\Setting;
use App\Models\User;
use App\Services\CurrencyExchangeService;
use App\Services\Honor\HonorMitra;
use App\Services\Honor\RekapHonor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Data satu halaman menu dashboard, dibaca waktu halamannya pertama kali dibuka.
 */
class MenuData
{
    /** Menu yang juga boleh dibuka tim internal, sama dengan hak aksesnya di menu lama. Sisanya khusus admin. */
    public const TIM = ['artikel', 'katalog', 'news', 'lapkeu', 'master'];

    public const ADMIN = ['pembayaran', 'mitra', 'tim', 'emiten', 'kurs', 'setting', 'honor'];

    public const PERAWATAN = [
        'maint_home' => 'Beranda', 'maint_katalog' => 'Katalog riset', 'maint_artikel' => 'Artikel', 'maint_news' => 'Berita', 'maint_emiten' => 'Emiten', 'maint_ki_brief' => 'KI Brief', 'maint_disclosure' => 'Keterbukaan informasi',
        'maint_tentang' => 'Tentang', 'maint_mitra' => 'Mitra', 'maint_langganan' => 'Langganan', 'maint_desk_brief' => 'Desk Brief', 'maint_smart_money' => 'Smart Money', 'maint_event_radar' => 'Event Radar', 'maint_sector_rotation' => 'Rotasi sektor',
        'maint_ownership_intel' => 'Ownership', 'maint_terminal' => 'Terminal', 'maint_watchlist' => 'Technical Labs',
    ];

    /** Setelan yang boleh dikirim ke browser. Kunci API sengaja tidak ada di sini. */
    public const SETELAN = ['site_name', 'site_description', 'whatsapp_number', 'playstore_link', 'trial_artikel_limit', 'trial_riset_limit', 'market_top_tickers', 'market_watchlist_tickers', 'market_trending_tickers', 'openrouter_default_model', 'openrouter_fallback_model'];

    public function __construct(private DasborData $data) {}

    public function ambil(string $id, Request $request): array
    {
        return $this->{$id}($request);
    }

    /* Isi tiga halaman ini sudah ikut di DasborData::semua(), jadi cuma tempat menyimpan perubahan di layar */
    private function artikel(): array
    {
        return ['ubah' => (object) [], 'hapus' => []];
    }

    private function katalog(): array
    {
        return $this->artikel();
    }

    private function pembayaran(): array
    {
        return ['ada' => true];
    }

    /** Beritanya puluhan ribu, jadi dikirim sebagian: yang terbaru, yang belum terbit, dan berita utama. Selebihnya lewat pencarian atau tombol muat lagi. */
    private function news(Request $request): array
    {
        $kini = now()->toDateTimeString();
        $dasar = fn () => DB::table('news')->when(! $request->user()->hasRole('admin'), fn ($q) => $q->where('author_id', $request->user()->id));
        $kolom = ['news.id', 'title', 'slug', 'category', 'source', 'source_url', 'excerpt', 'sentiment', 'published_at', 'status', 'is_featured', 'is_paid', 'news.created_at', 'users.name'];
        $baca = fn ($q, int $n) => $q->leftJoin('users', 'users.id', '=', 'news.author_id')->orderByRaw('coalesce(published_at, news.created_at) desc')->limit($n)->get($kolom);

        $cari = trim((string) $request->query('q'));
        if ($cari !== '') {
            $pola = '%'.addcslashes(mb_substr($cari, 0, 100), '%_\\').'%';

            return ['rows' => $baca($dasar()->where(fn ($q) => $q->where('title', 'like', $pola)->orWhere('category', 'like', $pola)->orWhere('source', 'like', $pola)), 200)->map(fn ($x) => $this->berita($x))->all()];
        }
        if ($sebelum = (string) $request->query('sebelum')) {
            $l = $baca($dasar()->whereRaw('coalesce(published_at, news.created_at) <= ?', [substr($sebelum, 0, 19)]), 301)->map(fn ($x) => $this->berita($x));

            return ['batas' => $l->count() === 301 ? $l->last()['waktu'] : null, 'rows' => $l->all()];
        }
        $baru = $baca($dasar(), 300);
        $rows = $baru->concat($baca($dasar()->where('status', '!=', 'published'), 300))->concat($baca($dasar()->where('is_featured', 1), 100))->unique('id');
        $n = $dasar()->selectRaw("count(*) as semua, sum(status = 'published' and (published_at is null or published_at <= ?)) as published, sum(status not in ('published', 'scheduled')) as draft, sum(status = 'scheduled' or (status = 'published' and published_at > ?)) as jadwal, sum(is_featured = 1) as utama, sum(is_paid = 1) as premium", [$kini, $kini])->first();

        return [
            'batas' => $baru->count() === 300 ? $this->berita($baru->last())['waktu'] : null,
            'jumlah' => array_map('intval', (array) $n),
            'kategori' => $dasar()->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->limit(60)->pluck('category')->all(),
            'rows' => $rows->map(fn ($x) => $this->berita($x))->values()->all(),
        ];
    }

    private function berita(object $x): array
    {
        $w = $x->published_at ?: $x->created_at;

        return [
            'id' => (string) $x->id, 'judul' => (string) $x->title, 'kat' => $x->category ?: 'Lainnya', 'penulis' => $x->name ?: 'Otomatis', 'media' => $x->source ?: 'Avenir', 'link' => preg_match('~^https?://~i', (string) $x->source_url) ? $x->source_url : '',
            'url' => $x->slug ? '/news/'.$x->slug : '', 'tipe' => $x->is_paid ? 'Premium' : 'Gratis', 'status' => match ($x->status) {
                'published' => 'published', JadwalTerbit::STATUS => 'jadwal', default => 'draft',
            }, 'utama' => (bool) $x->is_featured, 'day' => $this->data->hari($w), 'jam' => DasborData::pukul($w), 'waktu' => (string) $w, 'sentimen' => (string) $x->sentiment, 'ringkas' => (string) $x->excerpt,
        ];
    }

    private function lapkeu(Request $request): array
    {
        $q = DB::table('idx_financial_reports');
        $cari = trim((string) $request->query('q'));
        if ($cari !== '') {
            $pola = '%'.addcslashes(mb_substr($cari, 0, 60), '%_\\').'%';
            $q->where(fn ($s) => $s->where('ticker', 'like', $pola)->orWhere('emiten_name', 'like', $pola)->orWhere('report_title', 'like', $pola));
        }
        $rows = (clone $q)->orderByDesc('published_at')->limit(500)->get()->concat((clone $q)->where('is_read', false)->orderByDesc('published_at')->limit(1000)->get())->unique('id')->sortByDesc('published_at');
        $cek = $this->data->cekLapkeu();

        return [
            'cekHari' => $this->data->hari($cek), 'cekJam' => DasborData::pukul($cek),
            'jumlah' => ['semua' => DB::table('idx_financial_reports')->count(), 'belum' => DB::table('idx_financial_reports')->where('is_read', false)->count()],
            'rows' => $rows->map(fn ($x) => $this->data->barisLapkeu($x))->values()->all(),
        ];
    }

    /**
     * Data induk emiten dan laporan keuangannya. Kelengkapan dihitung dari 1Q22 sampai kuartal terakhir yang laporannya sudah lewat tenggat.
     */
    private function master(): array
    {
        $akhir = now()->subDays(60);
        $jml = max(1, ($akhir->year - 2022) * 4 + $akhir->quarter - ($akhir->copy()->endOfQuarter()->isSameDay($akhir) ? 0 : 1));

        return Cache::remember('cms.master.'.now()->toDateString(), now()->addMinutes(max(1, (int) config('cms.cache_menit'))), function () use ($jml) {
            $ada = $akhir = [];
            foreach (DB::table('emiten_financials')->select('kode', 'year', 'quarter', 'period', 'period_type', 'currency', 'unit', 'revenue', 'net_profit', 'net_profit_parent', 'total_equity', 'eps', 'bvps')->orderBy('id')->cursor() as $x) {
                $k = strtoupper(trim($x->kode));
                $q = (int) preg_replace('/\D/', '', (string) $x->quarter);
                if ($q < 1 || $q > 4) {
                    $q = strtolower((string) $x->period_type) === 'annual' ? 4 : (preg_match('/Q([1-4])|([1-4])Q/i', (string) $x->period, $m) ? (int) ($m[1] ?: $m[2]) : 0);
                }
                if (! $q) {
                    continue;
                }
                $n = ((int) $x->year - 2022) * 4 + $q - 1;
                if ($n >= 0 && $n < $jml) {
                    $ada[$k][$n] = true;
                }
                if (! isset($akhir[$k]) || $n >= $akhir[$k][0]) {
                    $akhir[$k] = [$n, (strtolower((string) $x->period_type) === 'annual' ? 'FY' : $q.'Q').substr((string) $x->year, -2), $x];
                }
            }
            $sesi = DB::table('stock_prices')->selectRaw('kode, count(*) as n')->groupBy('kode')->pluck('n', 'kode');

            return [
                'eod' => $this->data->hari(DB::table('stock_prices')->max('date')), 'jml' => $jml, 'awal' => '1Q22', 'akhir' => (($jml - 1) % 4 + 1).'Q'.(22 + intdiv($jml - 1, 4)),
                'rows' => DB::table('master_stocks')->orderBy('code')->get()->map(function ($s) use ($ada, $akhir, $sesi) {
                    $f = $akhir[$s->code] ?? null;
                    $kali = $f ? (match (true) {
                        (bool) preg_match('/bill|miliar/i', (string) $f[2]->unit) => 1e9, (bool) preg_match('/mill|juta/i', (string) $f[2]->unit) => 1e6, (bool) preg_match('/thou|ribu/i', (string) $f[2]->unit) => 1e3, default => 1,
                    }) : 1;
                    $a = fn ($v, $k = 1) => $v === null ? null : (float) $v * $k;

                    return [
                        'id' => $s->code, 'kode' => $s->code, 'nama' => $s->name ?: $s->code, 'sektor' => (string) $s->sector, 'sub' => (string) $s->sub_industry, 'isi' => count($ada[$s->code] ?? []), 'per' => $f[1] ?? '', 'uang' => $f ? (string) $f[2]->currency : '',
                        'rev' => $f ? $a($f[2]->revenue, $kali) : null, 'laba' => $f ? $a($f[2]->net_profit_parent ?? $f[2]->net_profit, $kali) : null, 'ekuitas' => $f ? $a($f[2]->total_equity, $kali) : null, 'eps' => $f ? $a($f[2]->eps) : null, 'bvps' => $f ? $a($f[2]->bvps) : null,
                        'sesi' => (int) ($sesi[$s->code] ?? 0), 'syariah' => (bool) $s->is_sharia, 'logo' => (string) $s->logo_url, 'subkode' => (string) $s->sub_industry_code, 'lk' => (string) $s->fs_date, 'tutup' => (string) $s->fiscal_year_end,
                    ];
                })->all(),
            ];
        });
    }

    private function emiten(): array
    {
        $dok = DB::table('disclosures')->selectRaw('ticker_id, count(*) as n')->groupBy('ticker_id')->pluck('n', 'ticker_id');

        return ['rows' => DB::table('tickers')->orderBy('symbol')->get(['id', 'symbol', 'company_name', 'sector', 'recommendation', 'business_summary', 'risk_summary', 'updated_at', 'created_at'])->map(fn ($x) => [
            'id' => (string) $x->id, 'kode' => strtoupper(strtok($x->symbol, '.')), 'simbol' => $x->symbol, 'nama' => $x->company_name, 'sektor' => (string) $x->sector, 'rek' => strtoupper((string) $x->recommendation), 'dok' => (int) ($dok[$x->id] ?? 0),
            'profil' => (string) $x->business_summary, 'risiko' => (string) $x->risk_summary, 'day' => $this->data->hari($x->updated_at ?: $x->created_at),
        ])->all()];
    }

    private function mitra(): array
    {
        return ['rows' => DB::table('partners')->leftJoin('users', 'users.id', '=', 'partners.user_id')->leftJoin('user_profiles as p', 'p.user_id', '=', 'users.id')->orderByDesc('partners.id')
            ->get(['partners.*', 'users.name', 'users.email', 'p.phone_number', 'p.position'])->map(fn ($x) => [
                'id' => (string) $x->id, 'kunci' => (string) $x->user_id, 'nama' => $x->name ?: 'Akun terhapus', 'email' => (string) $x->email, 'yatim' => $x->name === null, 'hp' => (string) $x->phone_number, 'jabatan' => (string) $x->position, 'sertifikasi' => (string) $x->certification,
                'spesialis' => implode(', ', array_filter((array) (json_decode((string) $x->specializations, true) ?: []), 'is_string')), 'link' => preg_match('~^https?://~i', (string) $x->portfolio_link) ? $x->portfolio_link : '', 'pdf' => $x->portfolio_pdf ? '/storage/'.ltrim(preg_replace('~^/?storage/~', '', $x->portfolio_pdf), '/') : '',
                'bank' => (string) $x->bank_name, 'norek' => (string) $x->bank_account_number, 'atasnama' => (string) $x->bank_account_name, 'status' => $x->is_verified ? 'aktif' : ($x->revoked_at ? 'cabut' : 'lamar'), 'dicabut' => $this->data->hari($x->revoked_at), 'day' => $this->data->hari($x->created_at),
            ])->all()];
    }

    /** Saldo dan batch dicocokkan dulu dengan keadaan tulisannya, supaya tidak bergantung pada jadwal malam */
    private function honor(): array
    {
        abort_unless(HonorMitra::aktif(), 404);
        app(HonorMitra::class)->selaraskan();

        return app(RekapHonor::class)->halaman($this->data);
    }

    private function tim(): array
    {
        $rows = [];
        foreach (User::role(['admin', 'editor', 'tim_internal'])->with('roles')->orderBy('name')->get() as $u) {
            $peran = collect(['admin', 'editor', 'tim_internal'])->first(fn ($r) => $u->hasRole($r));
            $rows[] = ['id' => $u->id, 'nama' => $u->name, 'email' => $u->email, 'peran' => $peran, 'jabatan' => (string) DB::table('user_profiles')->where('user_id', $u->id)->value('position'), 'day' => $this->data->hari($u->created_at), 'saya' => $u->id === auth()->id()];
        }

        return ['rows' => $rows];
    }

    private function kurs(Request $request): array
    {
        /* Kurs hari ini dari penyedia, diminta terpisah supaya halamannya nggak ikut menunggu */
        if ($request->has('kini')) {
            $x = Cache::get('cms.kurs.kini') ?: app(CurrencyExchangeService::class)->getLatestLiveRate();
            if ($x) {
                Cache::put('cms.kurs.kini', $x, now()->addMinutes(30));
            }

            return ['kini' => $x ? ['n' => (float) $x['rate'], 'day' => $this->data->hari($x['date']), 'sumber' => (string) $x['source']] : null];
        }
        $rows = DB::table('exchange_rates')->where('currency', 'USD')->where('target_currency', 'IDR')->orderByDesc('year')->orderByDesc('quarter')->get();

        return [
            'ubah' => $this->data->hari($rows->max('updated_at')),
            'rows' => $rows->map(fn ($x) => ['id' => (string) $x->id, 'th' => (int) $x->year, 'k' => (int) $x->quarter, 'tutup' => (float) ($x->rate_closing ?: $x->rate), 'rata' => (float) ($x->rate_avg ?: $x->rate_closing ?: $x->rate), 'sumber' => (string) $x->source, 'day' => $this->data->hari($x->period_date), 'ubah' => $this->data->hari($x->updated_at), 'jam' => DasborData::pukul($x->updated_at)])->all(),
        ];
    }

    private function setting(): array
    {
        $s = Setting::query()->pluck('value', 'key');
        $rek = Setting::query()->where('key', 'bank_account_info')->first();

        return [
            'nilai' => collect(self::SETELAN)->mapWithKeys(fn ($k) => [$k => (string) ($s[$k] ?? '')])->all(),
            'kunci' => filled($s['openrouter_api_key'] ?? null), 'logo' => filled($s['site_logo'] ?? null) ? '/storage/'.$s['site_logo'] : null,
            'rekening' => (string) ($rek?->value ?? ''), 'rekeningUbah' => $this->data->hari($rek?->updated_at),
            'rawat' => collect(self::PERAWATAN)->map(fn ($nama, $id) => ['id' => $id, 'nama' => $nama, 'tutup' => in_array((string) ($s[$id] ?? '0'), ['1', 'true'], true)])->values()->all(),
        ];
    }
}
