<?php

namespace App\Services\MyAvenir;

use App\Models\User;
use App\Services\AvenirTerminalFlowService;
use App\Services\Proyeksi\AksiKorporasi;
use App\Services\Proyeksi\Teknikal;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Data Avenir sungguhan untuk My Avenir, cuma dibaca dan cuma dari basis data sendiri. Laporan keuangan dari KuartalAsli,
 * pemegang saham dari PemegangSaham, indikator dari Proyeksi\Teknikal, dan broker summary beserta kelompok big money dari AvenirTerminalFlowService. Tiap bagian membawa sumber dan tanggalnya. Yang tidak ada ditulis di `kosong`, tidak ditebak.
 */
class DataAvenir
{
    private const SESI_GRAFIK = 90;

    private const SESI_BROKER = 20;

    private const SUMBER_HARGA = ['excel_eod' => 'Ringkasan saham BEI', 'ringkasan_saham' => 'Ringkasan saham BEI', 'yfinance' => 'Yahoo Finance'];

    private const SUMBER_LAPORAN = ['excel' => 'Unggahan laporan IDX', 'api' => 'Sectors', 'yfinance_tv' => 'Yahoo Finance dan TradingView'];

    /** Tiga pelaku yang net-nya bisa ditanya dan dipantau. Semuanya dari semua pasar, termasuk nego. */
    public const PELAKU = ['n' => 'Big money', 'as' => 'Broker asing', 'ri' => 'Broker ritel'];

    private ?string $sesiAkhir = null;

    public function __construct(private Teknikal $teknikal, private KuartalAsli $laporan, private AvenirTerminalFlowService $flow, private PemegangSaham $pemegang) {}

    /** Diperiksa lagi di tiap permintaan, jadi peran yang dicabut langsung berlaku */
    public static function boleh(User $u): bool
    {
        return $u->hasRole('admin');
    }

    /** Nama emiten, null kalau kodenya tidak ada di daftar emiten Avenir */
    public function nama(string $kode): ?string
    {
        $x = preg_match('/^[A-Z]{4}$/', $kode) ? DB::table('master_stocks')->where('code', $kode)->first(['code', 'name']) : null;

        return $x ? ($x->name ?: $kode) : null;
    }

    /** @return list<string> kode yang memang ada di daftar emiten Avenir */
    public function yangAda(array $kode): array
    {
        return $kode ? DB::table('master_stocks')->whereIn('code', $kode)->pluck('code')->all() : [];
    }

    /** @return list<array{kode: string, nama: string}> */
    public function cari(string $isi): array
    {
        $isi = addcslashes(trim($isi), '%_\\');

        return DB::table('master_stocks')->whereRaw('LENGTH(code) = 4')->where(fn ($q) => $q->where('code', 'like', "$isi%")->orWhere('name', 'like', "%$isi%"))
            ->orderByRaw('CASE WHEN code LIKE ? THEN 0 ELSE 1 END', ["$isi%"])->orderBy('code')->limit(8)->get(['code', 'name'])->map(fn ($x) => ['kode' => $x->code, 'nama' => $x->name ?: $x->code])->all();
    }

    /** Kode yang beda satu huruf dari yang ditulis atau terdengar, misalnya shido dan SIDO */
    public function mirip(string $isi): array
    {
        $isi = strtoupper($isi);
        if (! preg_match('/^[A-Z]{3,5}$/', $isi)) {
            return [];
        }

        return DB::table('master_stocks')->whereRaw('LENGTH(code) = 4')->orderBy('code')->get(['code', 'name'])->filter(fn ($x) => levenshtein($isi, $x->code) === 1)
            ->take(4)->map(fn ($x) => ['kode' => $x->code, 'nama' => $x->name ?: $x->code])->values()->all();
    }

    /** Emiten yang dibuka pertama: misi yang berjalan, lalu watchlist, lalu bawaan */
    public function awal(array $misi, array $pantauan): string
    {
        $calon = [...array_column(array_filter($misi, fn ($m) => $m['status'] === 'berjalan'), 'kode'), ...array_column($pantauan, 'kode')];

        return collect($calon)->first(fn ($k) => $this->nama($k) !== null) ?? config('my_avenir.emiten_awal');
    }

    /** Satu emiten lengkap: harga terakhir dan ketiga bagiannya */
    public function emiten(string $kode): array
    {
        return ['kode' => $kode, 'nama' => $this->nama($kode) ?? $kode, 'contoh' => false, 'harga' => $this->harga($kode), 'saran' => $this->saran($kode),
            'fundamental' => $this->fundamental($kode), 'teknikal' => $this->teknikal($kode), 'kepemilikan' => $this->kepemilikan($kode)];
    }

    /** Harga penutupan terakhir yang ada transaksinya */
    public function harga(string $kode): array
    {
        return $this->baca($kode, function () use ($kode) {
            $b = $this->baris($kode, 2);
            if ($b->isEmpty()) {
                return ['kosong' => 'Harga hariannya belum ada di data Avenir.'];
            }
            $x = $b->last();

            return ['harga' => (float) $x->close, 'ubah' => $this->ubah($b), 'tanggal' => $t = substr((string) $x->date, 0, 10), 'sumber' => self::sumberHarga($x->source), 'per' => 'penutupan '.self::tanggal($t), 'catatan' => $this->tertinggal($t)];
        });
    }

    public function fundamental(string $kode): array
    {
        return $this->baca($kode, function () use ($kode) {
            $q = collect($this->laporan->untuk($kode))->map(function ($r) {
                $n = self::kuartal($r->quarter);
                $v = fn (string $k) => $r->$k;
                $porsi = fn (?float $x) => $x !== null && $v('revenue') > 0 ? round($x / $v('revenue') * 100, 1) : null;

                return ['tahun' => (int) $r->year, 'q' => $n, 'periode' => $n.'Q'.substr((string) $r->year, -2), 'pendapatan' => $v('revenue'), 'laba_kotor' => $v('gross_profit'), 'laba_usaha' => $v('operating_profit'), 'laba_bersih' => $v('net_profit'),
                    'margin_kotor' => $porsi($v('gross_profit')), 'margin_bersih' => $porsi($v('net_profit')), 'asal' => $r->data_source, 'pasti' => $r->satuan_pasti];
            })->filter(fn ($x) => $x['q'])->unique('periode')->values();
            $isi = fn (array $x) => $x['pendapatan'] !== null || $x['laba_bersih'] !== null;
            $ragu = $q->take(8)->reject(fn ($x) => $x['pasti'] || $isi($x))->pluck('periode')->reverse()->values();
            $q = $q->filter($isi)->take(8)->reverse()->values();
            if ($q->isEmpty()) {
                return ['kosong' => $ragu->isEmpty() ? 'Laporan keuangan kuartalannya belum ada di data Avenir.' : 'Laporan keuangannya ada, tapi satuannya belum pasti, jadi angkanya belum ditampilkan.'];
            }
            $akhir = $q->last();

            return ['satuan' => 'Rp B', 'kuartal' => $q->map(fn ($x) => array_diff_key($x, ['asal' => 1, 'pasti' => 1]))->all(),
                'catatan' => $ragu->isEmpty() ? null : ($ragu->count() > 3 ? $ragu->count().' kuartal' : $ragu->join(', ', ' dan ')).' dikosongkan karena satuannya belum pasti.',
                'sumber' => $q->pluck('asal')->unique()->map(fn ($x) => self::SUMBER_LAPORAN[$x] ?? 'Sumber tidak tercatat')->unique()->implode(', '),
                'per' => "laporan sampai {$akhir['periode']}, ".self::tanggal(Carbon::create($akhir['tahun'], $akhir['q'] * 3)->endOfMonth()->toDateString())];
        });
    }

    public function teknikal(string $kode): array
    {
        return $this->baca($kode, function () use ($kode) {
            // Kunci memuat ujung datanya, jadi harga baru atau koreksi langsung terbaca
            $ujung = DB::table('stock_prices')->where('kode', $kode)->selectRaw('COUNT(*) as n, MAX(date) as akhir, SUM(close) as c, SUM(volume) as v')->first();

            return Cache::remember('my_avenir_teknikal_v1_'.$kode.'_'.md5(json_encode($ujung)), 86400, fn () => $this->susunTeknikal($kode));
        }, fn ($d) => isset($d['tanggal']) ? $d + ['catatan' => $this->tertinggal($d['tanggal'])] : $d);
    }

    public function kepemilikan(string $kode): array
    {
        return $this->baca($kode, function () use ($kode) {
            $o = $this->pemegang->untuk($kode);
            if (! $o['holders']) {
                return ['kosong' => $o['bergeser'] ? 'Nama pemegang sahamnya salah kolom di berkas kepemilikan terakhir, jadi belum ditampilkan.' : 'Daftar pemegang sahamnya belum ada di data Avenir.'];
            }

            return ['pemegang' => array_map(fn ($h) => ['nama' => (string) $h['n'], 'persen' => round((float) $h['p'], 2), 'asing' => (bool) $h['f']], array_slice($o['holders'], 0, 8)), 'jumlah' => count($o['holders']), 'sisa' => (float) $o['public'],
                'tanggal' => substr((string) $o['asof'], 0, 10), 'sumber' => 'Data kepemilikan KSEI dan IDX', 'per' => 'per '.self::tanggal((string) $o['asof']),
                'catatan' => Carbon::parse($o['asof'])->lt(now()->subDays(60)) ? 'Belum ada daftar yang lebih baru di data Avenir, jadi porsinya bisa sudah berubah.' : null];
        });
    }

    /**
     * Broker summary dan kelompok big money, kiriman yang sama dengan menu Flow Terminal. Yang dikirim ke layar cuma 20 sesi broker terakhir;
     * riwayat big money dan harganya utuh, karena Smart Money dihitung dari awal.
     */
    public function flow(string $kode): array
    {
        return $this->baca($kode, function () use ($kode) {
            $d = $this->flow->getFlowData($kode);
            // Cache situs menolak objek, jadi bacaan kedua registrinya rusak dan perlu dirapikan
            $d['registri'] = (object) array_diff_key((array) $d['registri'], ['__PHP_Incomplete_Class_Name' => 1]);
            if ($d['status'] !== 'success') {
                return ['kosong' => 'Data brokernya belum ada di data Avenir.'];
            }
            $d['broker']['hari'] = array_slice($d['broker']['hari'], -self::SESI_BROKER);
            $awal = $d['broker']['hari'][0][0];
            foreach (['nego', 'lain'] as $p) {
                $d[$p] = array_values(array_filter($d[$p], fn ($s) => $s[0] >= $awal));
            }
            $t = last($d['broker']['hari'])[0];
            $g = collect($d['grup'])->firstWhere('d', $t);
            $net = self::netSesi($d, $t);

            return ['tanggal' => $t, 'sumber' => 'Broker summary Avenir', 'per' => 'per '.self::tanggal($t), 'isi' => $d,
                'sesi' => ['n' => $g['nb'] ? (float) $g['n'] : null, 'broker' => (int) $g['nb']] + $net];
        });
    }

    /**
     * Net broker asing dan ritel satu sesi dari semua pasar, sama dengan "Net broker asing" dan "Net per Golongan" di menu Flow
     * (netAsing dan golongan di hitung.mjs). as dan ri milik grup tidak dipakai, karena isinya pasar reguler saja.
     *
     * @return array{as: ?float, ri: ?float} null kalau kelompok itu tidak bertransaksi
     */
    private static function netSesi(array $d, string $t): array
    {
        $net = ['as' => null, 'ri' => null];
        $reg = (array) $d['registri'];
        foreach ([$d['broker']['hari'], $d['nego'], $d['lain']] as $pasar) {
            foreach (array_chunk(collect($pasar)->firstWhere(0, $t)[1] ?? [], 7) as [$i, $beli, $jual]) {
                [, $asal, $golongan] = $reg[$d['broker']['kode'][$i]] ?? [null, null, null];
                foreach (['as' => $asal === 'foreign', 'ri' => $golongan === 'retail'] as $k => $masuk) {
                    if ($masuk && $beli + $jual > 0) {
                        $net[$k] = ($net[$k] ?? 0.0) + $beli - $jual;
                    }
                }
            }
        }

        return $net;
    }

    /** Watchlist akun ini, dari menu Watchlist yang sudah ada. Diubahnya tetap di sana. */
    public function pantauan(User $u): array
    {
        return DB::table('watchlists')->join('tickers', 'tickers.id', '=', 'watchlists.ticker_id')->where('watchlists.user_id', $u->getKey())->orderByDesc('watchlists.id')->limit(50)
            ->get(['tickers.symbol', 'tickers.company_name'])->map(fn ($x) => ['kode' => $k = preg_replace('/\.JK$/', '', strtoupper(trim($x->symbol))), 'nama' => $x->company_name, 'harga' => $this->harga($k)])->all();
    }

    public function saran(string $kode): array
    {
        $h = $this->harga($kode)['harga'] ?? null;

        return ["Ringkas $kode", "Pantau $kode, kabari kalau margin kotor turun".($h ? ' atau harga di bawah '.DataContoh::angka($h, 0) : ''), "Bagaimana teknikal $kode?", "Siapa pemegang saham $kode?", "Bagaimana flow $kode?", "Ada riset $kode?", 'Bagaimana makro sekarang?'];
    }

    public static function tanggal(string $t): string
    {
        return Carbon::parse($t)->locale('id')->translatedFormat('j M Y');
    }

    /** Q3 atau 2026-09-30 jadi 3, sama seperti yang dibaca Terminal */
    public static function kuartal(?string $x): ?int
    {
        return match (1) {
            preg_match('/Q([1-4])/i', (string) $x, $m) => (int) $m[1],
            preg_match('/-(03|06|09|12)-/', (string) $x, $m) => (int) $m[1] / 3,
            default => null,
        };
    }

    private function susunTeknikal(string $kode): array
    {
        // 19 sesi tambahan untuk rata-rata 20 sesi di awal grafik
        $rows = $this->baris($kode, self::SESI_GRAFIK + 19);
        if ($rows->isEmpty()) {
            return ['kosong' => 'Harga hariannya belum ada di data Avenir.'];
        }
        // Harga sebelum split disetarakan. Sebelum lompatan yang belum jelas, grafiknya dipotong.
        $f = AksiKorporasi::pembagi($rows->map(AksiKorporasi::baris(...))->all());
        $rows = $rows->filter(fn ($r, $i) => $f[$i] !== null);
        $c = $rows->map(fn ($r, $i) => (float) $r->close / $f[$i])->values()->all();
        $rows = $rows->values();
        $t = substr((string) $rows->last()->date, 0, 10);
        $h = $this->teknikal->untuk($kode, $t);
        $seri = array_map(fn ($i) => ['t' => self::tanggal((string) $rows[$i]->date), 'c' => round($c[$i], 2), 'ma20' => $i < 19 ? null : round(array_sum(array_slice($c, $i - 19, 20)) / 20, 1)], array_keys($c));
        $ukuran = $h['ok'] ? array_intersect_key($h['ukuran'], array_flip(['ma20', 'ma50', 'rsi14', 'macd', 'atr14', 'volume'])) : [];
        // Teknikal membulatkan rata-rata ke fraksi harga. Di sini disamakan dengan garis di grafik Terminal.
        foreach (['ma20' => 20, 'ma50' => 50] as $k => $n) {
            if (isset($ukuran[$k]) && count($c) >= $n) {
                $ukuran[$k]['v'] = round(array_sum(array_slice($c, -$n)) / $n);
            }
        }

        return ['tanggal' => $t, 'harga' => (float) $rows->last()->close, 'ubah' => $this->ubah($rows->slice(-2)->values()), 'seri' => array_slice($seri, -self::SESI_GRAFIK),
            'ukuran' => $ukuran, 'level' => $h['ok'] ? $h['level'] : null, 'tanpa_indikator' => $h['ok'] ? null : $h['sebab'],
            'sumber' => self::sumberHarga($rows->last()->source), 'per' => 'penutupan '.self::tanggal($t)];
    }

    /** @return Collection<int, object> sesi yang ada transaksinya, dari yang paling lama */
    private function baris(string $kode, int $n): Collection
    {
        return DB::table('stock_prices')->where('kode', $kode)->where('close', '>', 0)->where('volume', '>', 0)->orderByDesc('date')->limit($n)
            ->get(['date', 'close', 'last_price', 'listed_shares', 'source'])->reverse()->values();
    }

    /** Persen dari sesi sebelumnya. null kalau belum ada pembandingnya atau lompatannya perlu dicek. */
    private function ubah(Collection $b): ?float
    {
        $f = count($b) === 2 ? AksiKorporasi::pembagi($b->map(AksiKorporasi::baris(...))->all())[0] : null;

        return $f === null ? null : round(((float) $b[1]->close / ((float) $b[0]->close / $f) - 1) * 100, 2);
    }

    /** Emiten yang tidak ditransaksikan di sesi terakhir, misalnya karena disuspensi */
    private function tertinggal(string $t): ?string
    {
        // Tanggal paling akhir yang ditransaksikan cukup banyak emiten. Proyeksi\Sesi memeriksa 45 hari sekaligus, terlalu berat untuk satu halaman.
        $akhir = $this->sesiAkhir ??= substr((string) DB::table('stock_prices')->where('date', '>=', now()->subDays(30)->toDateString())->where('date', '<=', now()->toDateString())->where('volume', '>', 0)
            ->groupBy('date')->havingRaw('COUNT(*) >= ?', [config('proyeksi.min_emiten_aktif')])->max('date'), 0, 10);

        return $akhir > $t ? 'Tidak ada transaksi sesudahnya di data. Sesi terakhir yang tercatat '.self::tanggal($akhir).'.' : null;
    }

    private static function sumberHarga(?string $x): string
    {
        return self::SUMBER_HARGA[$x] ?? ($x ? "Harga harian Avenir ($x)" : 'Harga harian Avenir, sumber tidak tercatat');
    }

    /** Satu bagian yang gagal dibaca tidak ikut menjatuhkan bagian lain, dan tidak pernah terbaca sebagai "tidak ada data" */
    private function baca(string $kode, Closure $isi, ?Closure $sesudah = null): array
    {
        try {
            $x = $isi();
            $x = $sesudah ? $sesudah($x) : $x;
        } catch (Throwable $e) {
            report($e);
            $x = ['kosong' => 'Bagian ini gagal dibaca. Coba lagi sebentar lagi.', 'gagal' => true];
        }

        return $x + ['kode' => $kode, 'contoh' => false, 'sumber' => null, 'per' => null, 'kosong' => null];
    }
}
