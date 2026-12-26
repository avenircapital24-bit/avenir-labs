<?php

namespace App\Services\Cms;

use App\Models\Article;
use App\Models\Research;
use App\Models\Setting;
use App\Services\Idx\IdxFinancialReportService;
use App\Services\Honor\HonorMitra;
use App\Services\Honor\RekapHonor;
use App\Services\MitraIncomeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Data yang dibaca dashboard admin begitu halamannya dibuka. Cuma membaca, tidak pernah menulis ke tabel.
 *
 * Tanggal dikirim sebagai nomor hari: 364 = hari ini, 363 = kemarin. Itu bentuk yang dipakai semua grafiknya.
 * Akun yang bukan admin (tim internal) cuma menerima bagian konten dan pasar.
 */
class DasborData
{
    public const T = 364;

    /** Akses tanpa batas waktu */
    public const SELAMANYA = 99999;

    private int $hariIni;

    public function __construct(private MitraIncomeService $honor)
    {
        $this->hariIni = $this->utc(now()->toDateString());
    }

    public function semua(bool $admin): array
    {
        $tulisan = $this->tulisan();
        $data = [
            'jam' => now()->format('H.i'),
            'contents' => $tulisan['terbit'],
            'queue' => $tulisan['antrean'],
            'calls' => $this->rapor(),
            'sectors' => $this->sektor(),
            'authors' => collect($tulisan['terbit'])->pluck('author')->unique()->sort()->values(),
            'lapkeu' => $this->lapkeuBaru(),
            'pilihTerpisah' => Tulisan::pilihanTerpisah(),
        ] + (HonorMitra::aktif() ? app(RekapHonor::class)->untukReview($this) : []);
        $harian = $this->harian();
        if (! $admin) {
            return $data + ['series' => ['r' => $harian['r'], 'a' => $harian['a']]];
        }

        return $data + $this->orang() + [
            'packages' => $this->paket(),
            'series' => $harian,
            'jamRamai' => $this->jamRamai(),
            'halaman' => $this->halamanRamai(),
            'sources' => $this->sumber(),
            'log' => $this->log(),
            'pool' => $this->pool(now()->year, now()->month),
            'poolLalu' => $this->poolLalu(),
            'budget' => $this->budget(),
            'target' => (int) $this->setelan('cms_target_mrr', 0),
            'promoOk' => $this->setelan('cms_promo_dibiarkan', ''),
        ];
    }

    /* ---------- Tanggal ---------- */

    private function utc(string $tanggal): int
    {
        return gmmktime(0, 0, 0, (int) substr($tanggal, 5, 2), (int) substr($tanggal, 8, 2), (int) substr($tanggal, 0, 4));
    }

    public function hari($waktu): ?int
    {
        if (! $waktu) {
            return null;
        }
        $s = (string) $waktu;

        return self::T + intdiv($this->utc($s) - $this->hariIni, 86400);
    }

    public static function pukul($waktu): string
    {
        $s = (string) $waktu;

        return strlen($s) >= 16 ? str_replace(':', '.', substr($s, 11, 5)) : '';
    }

    private function simpanSebentar(string $kunci, callable $isi)
    {
        return Cache::remember('cms.'.$kunci.'.'.now()->toDateString(), now()->addMinutes(max(1, (int) config('cms.cache_menit'))), $isi);
    }

    /** Langsung dari tabel, supaya angka yang baru disimpan tidak tertahan cache */
    private function setelan(string $kunci, $bawaan)
    {
        return Setting::where('key', $kunci)->value('value') ?? $bawaan;
    }

    private function idAdmin(): array
    {
        return DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', ['admin', 'superadmin'])->pluck('model_id')->unique()->values()->all();
    }

    public function tanpaAdmin($query, string $kolom = 'user_id')
    {
        $admin = $this->idAdmin();

        return $query->when($admin, fn ($q) => $q->where(fn ($s) => $s->whereNull($kolom)->orWhereNotIn($kolom, $admin)));
    }

    /* ---------- Artikel dan riset ---------- */

    private function tulisan(): array
    {
        $baca = $this->bacaan();
        $suka = fn (string $tabel, string $jenis, string $kelas) => DB::table($tabel)->where($jenis.'_type', $kelas)->groupBy($jenis.'_id')->selectRaw("{$jenis}_id as id, count(*) as n")->pluck('n', 'id');
        $kelas = ['a' => Article::class, 'r' => Research::class];
        $mitra = DB::table('partners')->whereNotNull('user_id')->pluck('user_id')->flip(); // user_id mitra jadi kosong kalau akunnya dihapus
        $terbit = $antrean = [];
        $terpisah = Tulisan::pilihanTerpisah();

        foreach (['a', 'r'] as $t) {
            $like = $suka('app_likes', 'likeable', $kelas[$t]);
            $komentar = $suka('app_comments', 'commentable', $kelas[$t]);
            $rows = $t === 'a'
                ? DB::table('articles')->leftJoin('users', 'users.id', '=', 'articles.user_id')->select('articles.id', 'articles.title', 'articles.slug', 'articles.category as cat', 'articles.badge', 'articles.author', 'articles.user_id as au', 'articles.status', 'articles.is_paid as premium', 'articles.published_at as tayang', 'articles.cover_image as cover', 'articles.position_disclosure as posisi', 'articles.rejection_reason as alasan', 'articles.created_at', 'articles.updated_at', 'users.name as akun')->when($terpisah, fn ($q) => $q->addSelect('articles.is_editor_pick'))->get()
                : DB::table('research')->leftJoin('users', 'users.id', '=', 'research.author_id')->select('research.id', 'research.title', 'research.slug', 'research.sector as cat', 'research.ticker', 'research.recommendation as rek', 'research.report_type as tipe', 'research.format_type as format', 'research.author_id as au', 'research.status', 'research.is_premium as premium', 'research.scheduled_at as tayang', 'research.date', 'research.rejection_reason as alasan', 'research.created_at', 'research.updated_at', 'users.name as akun')->selectRaw("case when research.image is null or research.image = '' then 0 else 1 end as cover")->get();
            $naskah = $this->naskah($t, $rows);

            foreach ($rows as $x) {
                $nama = trim((string) ($x->akun ?: ($x->author ?? ''))) ?: 'Tim Avenir';
                $n = $naskah[$x->id] ?? ['kata' => 0, 'sumber' => false];
                $umum = [
                    'id' => $t.$x->id, 't' => $t, 'title' => (string) $x->title, 'cat' => $x->cat ?: 'Belum dikategorikan', 'author' => $nama, 'au' => $x->au, 'mitra' => isset($mitra[$x->au]),
                    'premium' => (bool) $x->premium, 'kata' => $n['kata'], 'url' => $x->slug ? ($t === 'a' ? '/artikel/' : '/katalog/').$x->slug : null,
                ] + ($t === 'a' ? ['badge' => (string) $x->badge, 'pilih' => $terpisah ? (bool) $x->is_editor_pick : $x->badge === Tulisan::PILIHAN] : ['kode' => strtoupper(trim((string) $x->ticker)), 'rek' => strtoupper(trim((string) $x->rek)), 'tipe' => (string) $x->tipe, 'format' => $x->format === 'pdf' ? 'PDF' : 'HTML']);

                if ($x->status === 'published') {
                    $b = $baca['isi'][$t.$x->id] ?? ['hari' => [], 'unik' => 0];
                    $terbit[] = $umum + [
                        'day' => $this->hari($t === 'a' ? ($x->tayang ?: $x->created_at) : $this->tanggalRiset($x)), 'hari' => (object) $b['hari'], 'unik' => $b['unik'],
                        'likes' => (int) ($like[$x->id] ?? 0), 'komentar' => (int) ($komentar[$x->id] ?? 0),
                    ];

                    continue;
                }
                $antrean[] = $umum + [
                    'status' => match (true) {
                        $x->status === JadwalTerbit::STATUS => 'jadwal',
                        in_array($x->status, Tulisan::MENUNGGU) => 'pending',
                        $x->status === 'rejected' => 'ditolak',
                        default => 'draft',
                    },
                    'cover' => (bool) $x->cover, 'sumber' => $n['sumber'], 'posisi' => $t === 'r' || trim(strip_tags((string) $x->posisi)) !== '',
                    'umur' => max(0, self::T - ($this->hari($x->updated_at ?: $x->created_at) ?? self::T)),
                    'tayang' => $x->status === JadwalTerbit::STATUS ? $this->hari($x->tayang) : null, 'jam' => self::pukul($x->tayang), 'alasan' => (string) $x->alasan,
                ];
            }
        }

        return ['terbit' => $terbit, 'antrean' => $antrean];
    }

    /** Kolom date di riset berupa teks bebas, jadi cuma dipakai kalau bisa dibaca */
    private function tanggalRiset(object $x): string
    {
        foreach ([$x->tayang ?? null, $x->date ?? null] as $w) {
            if ($w) {
                try {
                    return Carbon::parse($w)->toDateTimeString();
                } catch (\Throwable) {
                }
            }
        }

        return (string) $x->created_at;
    }

    /** Jumlah kata dan ada tidaknya baris sumber. Dihitung sekali per versi naskah, karena isinya bisa besar. */
    private function naskah(string $t, $rows): array
    {
        $tabel = $t === 'a' ? 'articles' : 'research';
        $simpan = Cache::get('cms.naskah.'.$t, []);
        $hasil = [];
        $kurang = [];
        foreach ($rows as $x) {
            $v = (string) $x->updated_at;
            isset($simpan[$x->id]) && $simpan[$x->id]['v'] === $v ? $hasil[$x->id] = $simpan[$x->id] : $kurang[$x->id] = $v;
        }
        foreach (array_chunk(array_keys($kurang), 25) as $ids) {
            foreach (DB::table($tabel)->whereIn('id', $ids)->select('id', 'content')->get() as $x) {
                $hasil[$x->id] = ['v' => $kurang[$x->id]] + self::ukur((string) $x->content);
            }
        }
        if ($kurang || count($simpan) !== count($hasil)) {
            Cache::put('cms.naskah.'.$t, $hasil, now()->addDays(30));
        }

        return $hasil;
    }

    public static function ukur(string $html): array
    {
        $html = preg_replace(['/<(script|style)\b.*?<\/\1>/is', '/\sdata:[^"\']+/i', '/<[^>]*>/'], ' ', $html) ?? '';
        $teks = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return ['kata' => count(preg_split('/[^\p{L}\p{N}]+/u', $teks, -1, PREG_SPLIT_NO_EMPTY) ?: []), 'sumber' => (bool) preg_match('/\bsumber\b|\bsource\b/iu', $teks)];
    }

    /** Tayangan per tulisan per hari selama setahun, plus bacaan tiap akun. Kunjungan admin tidak dihitung. */
    private function bacaan(): array
    {
        return $this->simpanSebentar('bacaan', function () {
            $isi = [];
            $awal = now()->subDays(self::T)->startOfDay();
            foreach (['a' => ['article_view_logs', 'article_id'], 'r' => ['research_view_logs', 'research_id']] as $t => [$tabel, $id]) {
                foreach ($this->tanpaAdmin(DB::table($tabel))->where('created_at', '>=', $awal)->selectRaw("$id as id, date(created_at) as d, count(*) as n")->groupByRaw("$id, date(created_at)")->cursor() as $x) {
                    $isi[$t.$x->id]['hari'][$this->hari($x->d)] = (int) $x->n;
                }
                foreach ($this->tanpaAdmin(DB::table($tabel))->where('created_at', '>=', $awal)->selectRaw("$id as id, count(*) as n, count(distinct coalesce(user_id, ip_address)) as u")->groupBy($id)->cursor() as $x) {
                    $isi[$t.$x->id]['unik'] = $x->n ? round($x->u / $x->n, 3) : 0;
                }
            }

            return ['isi' => $isi];
        });
    }

    /* ---------- Trafik ---------- */

    private function kunjungan()
    {
        $q = DB::table('website_page_views');
        foreach (['api', 'admin', 'mitra'] as $awal) {
            $q->where('url', 'not like', "/$awal%")->where('url', 'not like', "$awal%");
        }

        return $this->tanpaAdmin($q);
    }

    private function harian(): array
    {
        return $this->simpanSebentar('harian', function () {
            $awal = now()->subDays(self::T)->startOfDay();
            $deret = function ($rows, string $k = 'n') {
                $o = array_fill(0, self::T + 1, 0);
                foreach ($rows as $x) {
                    $i = $this->hari($x->d);
                    if ($i !== null && $i >= 0 && $i <= self::T) {
                        $o[$i] += (int) $x->$k;
                    }
                }

                return $o;
            };
            $web = $this->kunjungan()->where('created_at', '>=', $awal)->selectRaw('date(created_at) as d, count(*) as n, count(distinct ip_address) as u')->groupByRaw('date(created_at)')->get();
            $isi = $this->bacaan()['isi'];
            $jenis = function (string $t) use ($isi) {
                $o = array_fill(0, self::T + 1, 0);
                foreach ($isi as $id => $x) {
                    if ($id[0] === $t) {
                        foreach ($x['hari'] ?? [] as $i => $n) {
                            if ($i >= 0 && $i <= self::T) {
                                $o[$i] += $n;
                            }
                        }
                    }
                }

                return $o;
            };

            return [
                'web' => $deret($web), 'unik' => $deret($web, 'u'),
                'daftar' => $deret(DB::table('users')->where('created_at', '>=', $awal)->selectRaw('date(created_at) as d, count(*) as n')->groupByRaw('date(created_at)')->get()),
                'trial' => $deret(DB::table('trial_email_history')->where('first_trial_at', '>=', $awal)->selectRaw('date(first_trial_at) as d, count(*) as n')->groupByRaw('date(first_trial_at)')->get()),
                'r' => $jenis('r'), 'a' => $jenis('a'),
            ];
        });
    }

    /** Tayangan 30 hari terakhir per hari (0 = Minggu) dan jam */
    private function jamRamai(): array
    {
        return $this->simpanSebentar('jam', function () {
            [$hari, $jam] = DB::connection()->getDriverName() === 'sqlite'
                ? ["cast(strftime('%w', created_at) as integer)", "cast(strftime('%H', created_at) as integer)"]
                : ['dayofweek(created_at) - 1', 'hour(created_at)'];
            $o = array_fill(0, 7, array_fill(0, 24, 0));
            foreach ($this->kunjungan()->where('created_at', '>=', now()->subDays(29)->startOfDay())->selectRaw("$hari as h, $jam as j, count(*) as n")->groupByRaw("$hari, $jam")->get() as $x) {
                $o[(int) $x->h][(int) $x->j] = (int) $x->n;
            }

            return $o;
        });
    }

    private function halamanRamai(): array
    {
        return $this->simpanSebentar('halaman', fn () => $this->kunjungan()->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('url, count(*) as n')->groupBy('url')->orderByDesc('n')->limit(8)->get()->map(fn ($x) => [$x->url, (int) $x->n])->all());
    }

    /* ---------- Rapor dan cakupan ---------- */

    private static function angka($s): ?float
    {
        $s = preg_replace('/[^0-9.,]/', '', (string) $s);
        if ($s === '' || $s === null) {
            return null;
        }
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $s)) {
            $s = preg_replace('/[.,]/', '', $s); // pemisah ribuan
        } elseif (str_contains($s, ',')) {
            $s = str_replace(',', '.', str_replace('.', '', $s));
        }
        $n = (float) $s;

        return $n > 0 ? $n : null;
    }

    private static function kode(?string $s): array
    {
        preg_match_all('/\b[A-Z]{4,5}\b/', strtoupper((string) $s), $m);

        return array_values(array_unique($m[0]));
    }

    private function rapor(): array
    {
        $rows = DB::table('research')->leftJoin('users', 'users.id', '=', 'research.author_id')->where('status', 'published')->whereNotNull('ticker')->whereNotNull('recommendation')
            ->select('research.id', 'ticker', 'recommendation', 'price', 'target_price', 'date', 'scheduled_at as tayang', 'research.created_at', 'users.name')->get();
        $kode = $rows->flatMap(fn ($x) => array_slice(self::kode($x->ticker), 0, 1))->unique()->values();
        $akhir = $this->hargaAkhir($kode->all());
        $o = [];
        foreach ($rows as $x) {
            $k = self::kode($x->ticker)[0] ?? null;
            $rek = strtoupper(trim($x->recommendation));
            $target = self::angka($x->target_price);
            if (! $k || ! $target || ! in_array($rek, ['BUY', 'HOLD', 'SELL']) || ! isset($akhir[$k])) {
                continue;
            }
            $tgl = $this->tanggalRiset($x);
            $awal = self::angka($x->price) ?? $this->hargaTanggal($k, substr($tgl, 0, 10));
            if (! $awal) {
                continue;
            }
            $o[] = ['id' => 'k'.$x->id, 'riset' => 'r'.$x->id, 'kode' => $k, 'rek' => $rek, 'awal' => $awal, 'target' => $target, 'kini' => $akhir[$k][0], 'per' => $this->hari($akhir[$k][1]), 'day' => $this->hari($tgl), 'author' => $x->name ?: 'Tim Avenir'];
        }

        return $o;
    }

    private function hargaAkhir(array $kode): array
    {
        if (! $kode) {
            return [];
        }
        $tgl = DB::table('stock_prices')->whereIn('kode', $kode)->selectRaw('kode, max(date) as d')->groupBy('kode');

        return DB::table('stock_prices as p')->joinSub($tgl, 'x', fn ($j) => $j->on('p.kode', '=', 'x.kode')->on('p.date', '=', 'x.d'))
            ->select('p.kode', 'p.date', 'p.close', 'p.last_price')->get()->filter(fn ($p) => (float) ($p->close ?: $p->last_price) > 0)
            ->mapWithKeys(fn ($p) => [$p->kode => [(float) ($p->close ?: $p->last_price), (string) $p->date]])->all();
    }

    private function hargaTanggal(string $kode, string $tgl): ?float
    {
        return Cache::remember("cms.harga.$kode.$tgl", now()->addDay(), function () use ($kode, $tgl) {
            $h = DB::table('stock_prices')->where('kode', $kode)->where('date', '<=', $tgl)->orderByDesc('date')->value('close');

            return $h ? (float) $h : 0.0;
        }) ?: null;
    }

    /** Berapa emiten per sektor yang sudah punya riset atau artikel, dan yang paling ramai ditransaksikan tapi belum dibahas */
    private function sektor(): array
    {
        return $this->simpanSebentar('sektor', function () {
            $bahas = [];
            $catat = function ($kode, $tgl) use (&$bahas) {
                $bahas[$kode] = max($bahas[$kode] ?? '', substr((string) $tgl, 0, 10));
            };
            foreach (DB::table('research')->where('status', 'published')->whereNotNull('ticker')->select('ticker', 'date', 'scheduled_at as tayang', 'created_at')->get() as $x) {
                foreach (self::kode($x->ticker) as $k) {
                    $catat($k, $this->tanggalRiset($x));
                }
            }
            foreach (DB::table('article_ticker')->join('tickers', 'tickers.id', '=', 'article_ticker.ticker_id')->join('articles', 'articles.id', '=', 'article_ticker.article_id')->where('articles.status', 'published')->select('tickers.symbol', 'articles.published_at', 'articles.created_at')->get() as $x) {
                $catat(Str::before(strtoupper($x->symbol), '.'), $x->published_at ?: $x->created_at);
            }
            $akhir = DB::table('stock_prices')->max('date');
            $nilai = $akhir ? DB::table('stock_prices')->where('date', $akhir)->pluck('value', 'kode') : collect();
            $lama = now()->subDays(90)->toDateString();
            $n = 0;

            return DB::table('master_stocks')->whereNotNull('sector')->where('sector', '!=', '')->select('code', 'sector')->get()->groupBy('sector')->sortKeys()
                ->map(function ($l, $nama) use ($bahas, $nilai, $lama, &$n) {
                    $sudah = $l->filter(fn ($x) => isset($bahas[$x->code]));

                    return [
                        'id' => 's'.$n++, 'name' => $nama, 'total' => $l->count(), 'isi' => $sudah->count(), 'basi' => $sudah->filter(fn ($x) => $bahas[$x->code] < $lama)->count(),
                        'cari' => $l->reject(fn ($x) => isset($bahas[$x->code]))->map(fn ($x) => ['kode' => $x->code, 'n' => (float) ($nilai[$x->code] ?? 0)])->where('n', '>', 0)->sortByDesc('n')->take(4)->values()->all(),
                    ];
                })->values()->all();
        });
    }

    /* ---------- Akun, langganan, dan pembayaran ---------- */

    private function paket(): array
    {
        return DB::table('subscription_packages')->where('id', '!=', 'trial')->get()->map(fn ($p) => [
            'id' => $p->id, 'name' => $p->name, 'price' => (int) $p->price, 'days' => (int) $p->duration_days, 'months' => self::bulan((int) $p->duration_days),
            'off' => (int) $p->discount_percent, 'promo' => $p->discount_percent > 0 ? $this->hari($p->discount_end_at) : null, 'tampil' => (bool) $p->is_active,
            'kel' => match (true) {
                str_contains(strtolower($p->name), 'platinum') => 'Platinum',
                str_contains(strtolower($p->name), 'pro') => 'Pro',
                default => 'Lainnya',
            },
        ])->sortBy([['tampil', 'desc'], ['price', 'asc']])->values()->all();
    }

    private static function bulan(int $hari): int
    {
        return max(1, (int) round($hari / 30.4));
    }

    private function orang(): array
    {
        $kini = now()->toDateTimeString();
        $bayar = DB::table('payment_submissions')->where('nominal', '>', 0)->where('paket', '!=', 'trial')->orderByRaw('coalesce(verified_at, submitted_at, created_at)')->get()->groupBy('status');
        $lunas = ($bayar['verified'] ?? collect())->groupBy('user_id');
        $peran = $this->peran();
        $khusus = array_filter($peran, fn ($l) => array_intersect($l, ['admin', 'superadmin', 'editor', 'tim_internal', 'mitra']));
        $akun = $this->kueriAkun();
        $pernahTrial = DB::table('trial_email_history')->whereNotNull('first_trial_at')->pluck('first_trial_at', 'email_lower')->all();

        /* Yang pernah bayar, dibaca per kelompok supaya aman untuk ribuan akun */
        $data = collect();
        foreach ($lunas->keys()->chunk(500) as $ids) {
            $data = $data->concat((clone $akun)->whereIn('users.id', $ids->values())->get());
        }
        $data = $data->unique('id')->keyBy('id');
        $baca = $this->bacaanAnggota($lunas->map(fn ($l) => (string) ($l->first()->verified_at ?: $l->first()->created_at))->all());
        $ingat = DB::table('cms_reminders')->orderBy('id')->get(['user_id', 'untuk_masa', 'created_at'])->groupBy('user_id');

        $anggota = [];
        foreach ($lunas as $uid => $l) {
            $u = $data[$uid] ?? null;
            $pays = [];
            $ujung = -1;
            foreach ($l as $x) {
                $d = $this->hari($x->verified_at ?: $x->created_at);
                $ujung = max($ujung, $d) + max(1, (int) $x->durasi_hari);
                $pays[] = ['day' => $d, 'pkg' => $x->paket, 'price' => (int) $x->nominal, 'bln' => self::bulan((int) $x->durasi_hari), 'until' => $ujung, 'hari' => (int) $x->durasi_hari, 'kirim' => $this->hari($x->submitted_at ?: $x->created_at), 'jam' => self::pukul($x->submitted_at ?: $x->created_at)];
            }
            $punya = $u && $u->is_subscriber && $u->paket !== 'trial';
            $sampai = ! $u ? min($ujung, self::T) : ($punya && ! $u->habis ? self::SELAMANYA : ($u->habis ? $this->sampai($u->habis, $kini) : min($ujung, self::T)));
            if ($u && ! $punya) {
                $sampai = min($sampai, self::T);
            }
            /* Masa aktif di profil yang menentukan. Pembayaran terakhir ikut dipotong kalau aksesnya sudah dihentikan lebih awal. */
            $k = count($pays) - 1;
            if ($sampai < $pays[$k]['until'] || $sampai - $pays[$k]['until'] <= 7) {
                $pays[$k]['until'] = max($pays[$k]['day'] + 1, min($sampai, $pays[$k]['until'] + 7));
            }
            $r = $baca[$uid] ?? null;
            $pengingat = ($ingat[$uid] ?? collect())->last();
            $anggota[] = [
                'id' => $uid, 'name' => $u->name ?? ($l->last()->user_nama ?: 'Akun terhapus'), 'email' => $u->email ?? (string) $l->last()->user_email, 'hp' => (string) ($u->phone_number ?? ''), 'aktif' => (bool) ($u->email_verified_at ?? false),
                'pays' => $pays, 'start' => $pays[0]['day'], 'until' => $sampai, 'reads' => $r['n'] ?? 0, 'seen' => isset($r['akhir']) ? self::T - $r['akhir'] : null, 'via' => $r['via'] ?? null,
                'reminded' => $pengingat && $u && $u->habis && (string) $pengingat->untuk_masa === (string) $u->habis ? $this->hari($pengingat->created_at) : null,
            ] + ($u ? ['gabung' => $this->hari($u->created_at)] + $this->ciriAkun($u, $peran, $pernahTrial) : []);
        }

        $lain = (clone $akun)->whereNotIn('users.id', DB::table('payment_submissions')->where('status', 'verified')->where('nominal', '>', 0)->where('paket', '!=', 'trial')->whereNotNull('user_id')->select('user_id'))
            ->orderByDesc('users.created_at')->limit(self::AKUN_MAKS)->get();
        $penuh = $lain->count() === self::AKUN_MAKS;
        $lain = $lain->reject(fn ($u) => isset($khusus[$u->id]))->map(fn ($u) => $this->barisAkun($u, $kini, $peran, $pernahTrial))->values()->all();

        $kirim = fn ($x) => ['id' => $x->id, 'm' => $x->user_id, 'nama' => $x->user_nama ?: null, 'email' => $x->user_email, 'pkg' => $x->paket, 'harga' => (int) $x->nominal, 'hari' => (int) $x->durasi_hari, 'kirim' => $this->hari($x->submitted_at ?: $x->created_at), 'pukul' => self::pukul($x->submitted_at ?: $x->created_at), 'bukti' => $this->bukti($x)];

        return [
            'members' => $anggota, 'akunLain' => $lain, 'akunPenuh' => $penuh, 'peranAda' => DB::table('roles')->orderBy('name')->pluck('name')->unique()->values()->all(),
            'pendings' => ($bayar['pending'] ?? collect())->map(fn ($x) => $kirim($x) + ['jam' => max(0, (int) Carbon::parse($x->submitted_at ?: $x->created_at)->diffInHours(now(), true)), 'day' => $this->hari($x->submitted_at ?: $x->created_at)])->values()->all(),
            'ditolak' => ($bayar['rejected'] ?? collect())->map(fn ($x) => $kirim($x) + ['day' => $this->hari($x->verified_at ?: $x->updated_at), 'alasan' => (string) $x->admin_notes])->reverse()->values()->all(),
            'bukti' => (object) ($bayar['verified'] ?? collect())->mapWithKeys(fn ($x) => [$x->user_id.'|'.$this->hari($x->verified_at ?: $x->created_at) => $this->bukti($x)])->filter()->all(),
        ];
    }

    /** Akun yang belum pernah bayar dikirim sebanyak ini, yang terbaru dulu. Selebihnya dicari lewat Menu\Akun. */
    private const AKUN_MAKS = 10000;

    private function kueriAkun()
    {
        return DB::table('users')->leftJoin('user_profiles as p', 'p.user_id', '=', 'users.id')
            ->select('users.id', 'users.name', 'users.email', 'users.email_verified_at', 'users.created_at', 'p.phone_number', 'p.position', 'p.is_subscriber', 'p.subscription_package_id as paket', 'p.subscription_ends_at as habis');
    }

    /** id akun => nama perannya. Peran user nggak ikut, karena itu bawaan semua akun. */
    private function peran(?array $ids = null): array
    {
        $o = [];
        foreach (DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->where('roles.name', '!=', 'user')->when($ids !== null, fn ($q) => $q->whereIn('model_id', $ids))->orderBy('roles.name')->get(['model_id', 'roles.name']) as $x) {
            $o[$x->model_id][] = $x->name;
        }

        return $o;
    }

    /** Cuma yang ada isinya yang dikirim, supaya daftar ribuan akun tetap ringan */
    private function ciriAkun(object $u, array $peran, array $trial): array
    {
        return array_filter(['peran' => $peran[$u->id] ?? null, 'jabatan' => (string) $u->position, 'trial' => $this->hari($trial[strtolower((string) $u->email)] ?? null)], fn ($v) => $v !== null && $v !== '');
    }

    /** Satu akun yang belum pernah bayar: gratis, trial, bekas (trial atau aksesnya habis), atau akses (diberi tanpa pembayaran) */
    private function barisAkun(object $u, string $kini, array $peran, array $trial): array
    {
        $jalan = $u->is_subscriber && (! $u->habis || $u->habis >= $kini);
        $st = $jalan ? ($u->paket === 'trial' ? 'trial' : 'akses') : ($u->habis || isset($trial[strtolower((string) $u->email)]) ? 'bekas' : 'gratis');

        return ['id' => $u->id, 'nama' => $u->name, 'email' => $u->email, 'hp' => (string) $u->phone_number, 'aktif' => (bool) $u->email_verified_at, 'st' => $st, 'pkg' => $u->paket, 'gabung' => $this->hari($u->created_at), 'sampai' => $jalan && ! $u->habis ? self::SELAMANYA : ($u->habis ? $this->sampai($u->habis, $kini) : null)] + $this->ciriAkun($u, $peran, $trial);
    }

    /** Akun yang dicari di server, bentuknya sama dengan akunLain. Urutannya mengikuti $ids. */
    public function akunDicari(array $ids): array
    {
        $rows = $this->kueriAkun()->whereIn('users.id', $ids)->get()->unique('id')->keyBy('id');
        $trial = DB::table('trial_email_history')->whereNotNull('first_trial_at')->whereIn('email_lower', $rows->map(fn ($u) => strtolower((string) $u->email))->values())->pluck('first_trial_at', 'email_lower')->all();
        $peran = $this->peran($ids);
        $kini = now()->toDateTimeString();

        return collect($ids)->unique()->filter(fn ($id) => isset($rows[$id]))->map(fn ($id) => $this->barisAkun($rows[$id], $kini, $peran, $trial))->values()->all();
    }

    /** Akses yang habis hari ini tapi jamnya belum lewat masih dihitung aktif, sama dengan pemeriksaan di situs */
    private function sampai(string $habis, string $kini): int
    {
        $i = $this->hari($habis);

        return $i === self::T && $habis >= $kini ? self::T + 1 : min($i, self::SELAMANYA);
    }

    private function bukti(object $x): ?string
    {
        return preg_match('~^(https?://|/[^/])~i', (string) $x->bukti_url) ? $x->bukti_url : ($x->bukti_path ? '/storage/'.ltrim($x->bukti_path, '/') : null);
    }

    /** Bacaan 30 hari, kunjungan terakhir, dan tulisan yang dibuka sebelum pembayaran pertama. $awal = [id akun => waktu bayar pertama] */
    private function bacaanAnggota(array $awal): array
    {
        return $this->simpanSebentar('anggota.'.count($awal), function () use ($awal) {
            $o = [];
            $batas = self::T - 29;
            foreach (['a' => ['article_view_logs', 'article_id'], 'r' => ['research_view_logs', 'research_id']] as $t => [$tabel, $id]) {
                foreach (array_chunk(array_keys($awal), 500) as $ids) {
                    foreach (DB::table($tabel)->whereIn('user_id', $ids)->select('user_id', "$id as id", 'created_at')->orderBy('created_at')->cursor() as $x) {
                        $h = $this->hari($x->created_at);
                        $r = $o[$x->user_id] ?? ['n' => 0, 'akhir' => -9999, 'via' => null, 'kapan' => ''];
                        $r['n'] += $h >= $batas ? 1 : 0;
                        $r['akhir'] = max($r['akhir'], $h);
                        if ($x->created_at <= $awal[$x->user_id] && $x->created_at >= $r['kapan']) {
                            $r['via'] = $t.$x->id;
                            $r['kapan'] = (string) $x->created_at;
                        }
                        $o[$x->user_id] = $r;
                    }
                }
            }

            return $o;
        });
    }

    /* ---------- Honor mitra ---------- */

    /** Bulan lalu yang belum disetujui tetap terbuka selama ini, supaya honornya tidak hilang waktu bulan berganti */
    private const BULAN_TERBUKA = 3;

    public function honorTerbuka(int $th, int $bl): bool
    {
        $selisih = (now()->year - $th) * 12 + now()->month - $bl;

        return $selisih === 0 || ($selisih > 0 && $selisih <= self::BULAN_TERBUKA && sprintf('%04d-%02d', $th, $bl) >= config('cms.honor_mulai'));
    }

    /** Bulan yang sudah lewat: semua yang belum disetujui dan ada tayangannya, plus bulan lalu yang sudah disetujui supaya daftarnya masih bisa dilihat */
    private function poolLalu(): array
    {
        $hasil = [];
        for ($i = 1; $i <= self::BULAN_TERBUKA; $i++) {
            $w = now()->startOfMonth()->subMonths($i);
            if (! $this->honorTerbuka($w->year, $w->month)) {
                break;
            }
            $p = $this->pool($w->year, $w->month);
            if ($p['ok'] ? $i === 1 : collect($p['rows'])->contains(fn ($x) => $x['v'] > 0)) {
                $hasil[] = $p;
            }
        }

        return $hasil;
    }

    /** Pembagian satu bulan dengan aturan yang sudah dipakai situs: persentase per peringkat dari budget bulan itu */
    public function pool(int $th, int $bl): array
    {
        $awal = Carbon::create($th, $bl, 1)->startOfDay();
        $akhir = $awal->copy()->endOfMonth();
        $id = ['id' => "$th-$bl", 'th' => $th, 'bl' => $bl];
        $setuju = DB::table('pool_approvals')->where('period_year', $th)->where('period_month', $bl)->first();
        if ($setuju) {
            return $id + ['ok' => true, 'set' => true, 'total' => (float) $setuju->total, 'rows' => json_decode($setuju->rows, true)];
        }
        $q = collect(['articles' => 'user_id', 'research' => 'author_id'])->flatMap(fn ($kol, $tabel) => DB::table($tabel)->where('status', 'published')->whereBetween('created_at', [$awal, $akhir])->whereNotNull($kol)->selectRaw("$kol as id, count(*) as n")->groupBy($kol)->get())->groupBy('id')->map->sum('n');

        return $id + [
            'ok' => false, 'set' => DB::table('pool_config')->where('period_year', $th)->where('period_month', $bl)->exists(), 'total' => $this->honor->getMonthlyPool($bl, $th),
            'rows' => collect($this->honor->getMonthlyRanking($bl, $th))->map(fn ($x) => [
                'kunci' => $x['user_id'], 'name' => $x['name'], 'v' => (int) $x['total_views'], 'q' => (int) ($q[$x['user_id']] ?? 0), 'rank' => $x['rank'], 'persen' => $x['tier_percentage'] / 100, 'sampai' => isset($x['revoked_at']) && $x['revoked_at'] <= $akhir->toDateTimeString() ? $this->hari($x['revoked_at']) : null,
            ])->values()->all(),
        ];
    }

    private function budget(): array
    {
        return DB::table('pool_config')->orderByDesc('period_year')->orderByDesc('period_month')->get()
            ->map(fn ($x) => ['id' => $x->period_year.'-'.$x->period_month, 'th' => (int) $x->period_year, 'bl' => (int) $x->period_month, 'total' => (float) $x->pool_budget_idr, 'catatan' => (string) $x->notes, 'ubah' => $this->hari($x->updated_at) ?? self::T])->all();
    }

    /* ---------- Sistem ---------- */

    public function barisLapkeu(object $x): array
    {
        $per = ['TW1' => '1Q', 'TW2' => '2Q', 'TW3' => '3Q', 'AUDIT' => 'FY', 'TAHUNAN' => 'FY'][strtoupper((string) $x->period)] ?? (string) $x->period;

        return ['id' => (string) $x->id, 'kode' => $x->ticker, 'nama' => $x->emiten_name, 'per' => $per, 'th' => (int) $x->year, 'judul' => $x->report_title ?: 'Laporan keuangan', 'day' => $this->hari($x->published_at ?: $x->created_at), 'jam' => self::pukul($x->published_at ?: $x->created_at), 'baca' => (bool) $x->is_read, 'xlsx' => self::tautan($x->xlsx_file_url), 'pdf' => self::tautan($x->pdf_file_url), 'bei' => self::tautan($x->idx_source_url)];
    }

    private static function tautan($url): ?string
    {
        return preg_match('~^https?://~i', (string) $url) ? $url : null;
    }

    private function lapkeuBaru(): array
    {
        return [
            'n' => DB::table('idx_financial_reports')->where('is_read', false)->count(),
            'rows' => DB::table('idx_financial_reports')->where('is_read', false)->orderByDesc('published_at')->limit(5)->get()->map(fn ($x) => $this->barisLapkeu($x))->all(),
        ];
    }

    /** Kapan tiap sumber terakhir masuk, dari catatan sinkron dan datanya sendiri */
    private function sumber(): array
    {
        $lama = fn (?int $i, string $jam = '') => $i === null ? 'belum pernah' : match (true) {
            $i >= self::T => 'hari ini', $i === self::T - 1 => 'kemarin', default => (self::T - $i).' hari lalu',
        }.($jam ? ' '.$jam : '');
        $o = [];
        $tambah = function (string $id, string $nama, $akhir, array $runs, string $jadwal, string $ket = '', bool $sync = false, ?string $lama_ = null) use (&$o, $lama) {
            $o[] = ['id' => $id, 'name' => $nama, 'last' => $lama($this->hari($akhir), self::pukul($akhir)), 'runs' => array_values($runs), 'jadwal' => $jadwal, 'ket' => $ket, 'sync' => $sync, 'buka' => $lama_];
        };
        /* Hari bursa yang terlewat sejak data terakhir. Lebih dari satu berarti ada yang nggak masuk. */
        $telat = function ($akhir) {
            $i = $this->hari($akhir);
            if ($i === null) {
                return true;
            }
            for ($n = 0, $k = $i + 1; $k < self::T; $k++) {
                $n += in_array((int) gmdate('w', $this->hariIni + ($k - self::T) * 86400), [0, 6]) ? 0 : 1;
            }

            return $n > 1;
        };

        $eod = DB::table('stock_prices')->max('date');
        $file = DB::table('eod_uploads')->orderByDesc('id')->limit(14)->get(['status', 'error_message', 'created_at'])->reverse()->values();
        $r = $file->map(fn ($x) => $x->status === 'failed' ? 2 : ($x->status === 'completed' ? 0 : 1))->all();
        $tambah('harga', 'Harga penutupan (EOD)', $eod, $r ?: [$telat($eod) ? 2 : 0], 'Tiap hari bursa', $telat($eod) ? 'Ada hari bursa yang datanya belum masuk.' : (string) ($file->last()?->status === 'failed' ? $file->last()->error_message : ''), false, '#kelola-eod');

        foreach (['invezgo' => ['Broker summary', 'broker_summaries', '#kelola-eod-broker'], 'sectors_app' => ['Laporan dari Sectors', null, '#kelola-rasio-lengkap']] as $p => [$nama, $tabel, $ke]) {
            $log = DB::table('api_sync_logs')->where('provider', $p)->orderByDesc('id')->limit(14)->get(['status', 'error_message', 'created_at'])->reverse()->values();
            $akhir = $tabel ? DB::table($tabel)->max('date') : DB::table('api_sync_logs')->where('provider', $p)->where('status', 'success')->max('created_at');
            $r = $log->map(fn ($x) => match (true) {
                in_array($x->status, ['success', 'completed']) => 0, $x->status === 'no_data' => 1, default => 2,
            })->all();
            if ($tabel && $akhir && $telat($akhir)) {
                $r[] = 2;
            }
            if ($r || $akhir) {
                $tambah($p, $nama, $akhir, array_slice($r ?: [0], -14), $tabel ? 'Tiap hari bursa' : 'Saat dipakai', end($r) === 2 ? Str::limit((string) ($log->last()?->status !== 'success' ? $log->last()?->error_message : ''), 200) ?: 'Data terakhirnya sudah lewat beberapa hari bursa.' : '', false, $ke);
            }
        }

        $cekW = $this->cekLapkeu();
        $tambah('lapkeu', 'Lapkeu IDX', $cekW, [$this->hari($cekW) !== null && $this->hari($cekW) >= self::T - 3 ? 0 : 2], 'Tiap hari kerja 19.00', '', true);

        $kurs = DB::table('exchange_rates')->where('currency', 'USD')->max('updated_at');
        $tambah('kurs', 'Kurs USD', $kurs, [$this->hari($kurs) !== null && $this->hari($kurs) >= self::T - 100 ? 0 : 2], 'Tiap kuartal', '', true);

        return $o;
    }

    public function cekLapkeu(): ?string
    {
        $w = Cache::get(IdxFinancialReportService::CACHE_KEY_LAST_CHECKED) ?: DB::table('idx_financial_reports')->max('created_at');

        return $w ? Carbon::parse($w)->toDateTimeString() : null;
    }

    /** Kata pertama nama tindakan => kelompoknya di halaman log */
    public const JENIS_LOG = ['payment' => 'Pembayaran', 'promo' => 'Paket', 'package' => 'Paket', 'pool' => 'Honor', 'honor' => 'Honor', 'dana' => 'Honor', 'nilai' => 'Honor', 'article' => 'Konten', 'artikel' => 'Konten', 'katalog' => 'Konten', 'research' => 'Konten', 'news' => 'News', 'mitra' => 'Mitra', 'team' => 'Tim', 'tim' => 'Tim', 'setting' => 'Sistem', 'page' => 'Sistem', 'target' => 'Sistem', 'member' => 'Member', 'account' => 'Member', 'emiten' => 'Emiten', 'master' => 'Emiten', 'rate' => 'Data', 'lapkeu' => 'Data', 'source' => 'Data', 'login' => 'Masuk', 'logout' => 'Masuk', 'aktivasi' => 'Member', 'eod' => 'Data', 'broker' => 'Data', 'rasio' => 'Data', 'sectors' => 'Data', 'makro' => 'Data', 'makrojadwal' => 'Data', 'brief' => 'Data', 'deskbrief' => 'Data', 'ownership' => 'Data', 'ubo' => 'Data', 'snap' => 'Data', 'rekap' => 'Data', 'order' => 'Portofolio', 'portfolio' => 'Portofolio', 'plan' => 'Portofolio', 'email' => 'Email', 'notifikasi' => 'Email'];

    public const LOG_LAIN = 'Lainnya';

    public static function jenisLog(string $aksi): string
    {
        return self::JENIS_LOG[strtolower(preg_split('/[\s._-]/', Str::after($aksi, 'cms.'))[0])] ?? self::LOG_LAIN;
    }

    private function log(): array
    {
        $q = DB::table('activity_logs')->leftJoin('users', 'users.id', '=', 'activity_logs.user_id')->orderByDesc('activity_logs.id')->select('activity_logs.id', 'users.name', 'action', 'description', 'activity_logs.created_at');

        /* Catatan masuk jumlahnya jauh lebih banyak, jadi dibatasi supaya nggak menutupi yang lain */
        return (clone $q)->where('action', 'not like', 'Login%')->limit(300)->get()->concat($q->where('action', 'like', 'Login%')->limit(50)->get())->sortByDesc('id')->values()->map(function ($x) {
            $i = $this->hari($x->created_at);

            return ['id' => $x->id, 'hari' => $i, 'jam' => self::pukul($x->created_at), 'siapa' => $x->name ?: 'Sistem', 'apa' => $x->description ?: $x->action, 'jenis' => self::jenisLog($x->action)];
        })->all();
    }
}
