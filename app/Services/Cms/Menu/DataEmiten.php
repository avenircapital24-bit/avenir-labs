<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin;
use App\Services\Cms\DasborData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dipakai menu EOD Uploads dan Financial Ratios: ringkasan data tersimpan per emiten, dan rincian satu emiten.
 * Tabel harga dan broker jutaan baris, jadi hitungannya digabung di database dan disimpan sebentar.
 */
trait DataEmiten
{
    /** Kelengkapan laporan dihitung dari 1Q22 sampai 2Q26, sama dengan audit dan file rekap di FinancialRatioUploadController */
    private const KUARTAL = 18;

    private function simpan(string $kunci, callable $isi)
    {
        return Cache::remember("cms.$kunci.".now()->toDateString(), now()->addMinutes(max(1, (int) config('cms.cache_menit'))), $isi);
    }

    /** Dipanggil setelah datanya berubah, supaya menu ini dan angka lain di dashboard dibaca ulang */
    private function lupakan(): void
    {
        foreach (['bacaan', 'harian', 'sektor', 'master', 'unggah', 'broker'] as $k) {
            Cache::forget("cms.$k.".now()->toDateString());
        }
    }

    private function hari($waktu): ?int
    {
        return app(DasborData::class)->hari($waktu);
    }

    /** Umur dalam jam, buat menandai proses yang kelihatannya berhenti */
    private function umur($waktu): ?int
    {
        return $waktu ? max(0, (int) Carbon::parse($waktu)->diffInHours(now())) : null;
    }

    /** Pesan galat dari database memuat alamat server dan seluruh perintah SQL-nya. Yang dikirim ke layar cuma sebabnya. */
    private function galat(?string $s, int $maks = 400): string
    {
        return Str::limit(trim(str_replace(base_path().'/', '', (string) preg_replace('/\s*\((Connection|SQL):.*/s', '', (string) $s))), $maks);
    }

    private function kuartal(object $x): int
    {
        $q = (int) $x->quarter;
        if ($q >= 1 && $q <= 4) {
            return $q;
        }
        $p = strtoupper((string) $x->period);
        if (preg_match('/Q([1-4])/', strtoupper((string) $x->quarter), $m) || preg_match('/Q([1-4])/', $p, $m)) {
            return (int) $m[1];
        }
        foreach (['-03-' => 1, '-06-' => 2, '-09-' => 3, '-12-' => 4] as $k => $n) {
            if (str_contains($p, $k)) {
                return $n;
            }
        }

        return strtolower((string) $x->period_type) === 'annual' ? 4 : 0;
    }

    /** Semua emiten induk dengan jumlah harga, laporan, dan kuartal yang sudah ada */
    private function emiten(): array
    {
        return $this->simpan('unggah', function () {
            $lap = [];
            $tahunIni = (int) now()->year;
            foreach (DB::table('emiten_financials')->select('kode', 'year', 'quarter', 'period', 'period_type', 'updated_at')->orderBy('id')->cursor() as $x) {
                $k = strtoupper(trim((string) $x->kode));
                $l = $lap[$k] ?? ['fy' => 0, 'q' => 0, 'ubah' => null, 'akhir' => 0, 'per' => '', 'ada' => str_repeat('0', self::KUARTAL), 'dua' => '00000000'];
                $tahunan = strtolower((string) $x->period_type) === 'annual';
                $l[$tahunan ? 'fy' : 'q']++;
                $l['ubah'] = max($l['ubah'], $x->updated_at);
                $th = (int) $x->year;
                $q = $this->kuartal($x);
                if ($q) {
                    $n = ($th - 2022) * 4 + $q - 1;
                    if ($n >= 0 && $n < self::KUARTAL) {
                        $l['ada'][$n] = '1';
                    }
                    $m = ($th - $tahunIni + 1) * 4 + $q - 1;
                    if ($m >= 0 && $m < 8) {
                        $l['dua'][$m] = '1';
                    }
                    if ($th * 10 + $q >= $l['akhir']) {
                        $l['akhir'] = $th * 10 + $q;
                        $l['per'] = ($tahunan ? 'FY' : $q.'Q').substr((string) $th, -2);
                    }
                }
                $lap[$k] = $l;
            }
            $harga = DB::table('stock_prices')->selectRaw('kode, count(*) as n, max(date) as akhir')->groupBy('kode')->get()->keyBy(fn ($x) => strtoupper($x->kode));
            $ksei = [];
            foreach (['ownership_entities', 'ownership_manual_inputs'] as $t) {
                foreach (DB::table($t)->whereNotNull('ticker')->selectRaw('ticker, count(*) as n')->groupBy('ticker')->pluck('n', 'ticker') as $k => $n) {
                    $ksei[strtoupper($k)] = ($ksei[strtoupper($k)] ?? 0) + $n;
                }
            }

            $induk = DB::table('master_stocks')->orderBy('code')->get(['code', 'name', 'sector', 'sub_industry', 'eps', 'book_value']);
            /* Sync yang belum mengambil semua kode yang belum punya laporan, termasuk waran dan indeks yang cuma ada di tabel harga */
            $belum = $induk->pluck('code')->map(fn ($c) => strtoupper(trim((string) $c)))->concat($harga->keys())->filter()->unique()->reject(fn ($c) => isset($lap[$c]))->count();

            return [
                'harga' => $harga->max('akhir'), 'laporan' => array_sum(array_map(fn ($l) => $l['fy'] + $l['q'], $lap)), 'punya' => count($lap), 'belum' => $belum,
                'rows' => $induk->map(function ($s) use ($lap, $harga, $ksei) {
                    $k = strtoupper(trim((string) $s->code));
                    $l = $lap[$k] ?? null;
                    $h = $harga[$k] ?? null;

                    return [
                        'id' => $s->code, 'kode' => $s->code, 'nama' => $s->name ?: $s->code, 'sektor' => (string) $s->sector, 'sub' => (string) $s->sub_industry,
                        'eps' => $s->eps === null ? null : (float) $s->eps, 'bvps' => $s->book_value === null ? null : (float) $s->book_value,
                        'eod' => (int) ($h->n ?? 0), 'eodAkhir' => $this->hari($h->akhir ?? null), 'ksei' => (int) ($ksei[$k] ?? 0),
                        'fy' => $l['fy'] ?? 0, 'q' => $l['q'] ?? 0, 'per' => $l['per'] ?? '', 'sync' => $this->hari($l['ubah'] ?? null),
                        'ada' => $l['ada'] ?? str_repeat('0', self::KUARTAL), 'dua' => $l['dua'] ?? '00000000',
                    ];
                })->all(),
            ];
        });
    }

    private function kredit(): int
    {
        return (int) DB::table('api_sync_logs')->where('provider', 'sectors_app')->sum('credits_used');
    }

    /** Batas unggah server ini. Lebih dari itu PHP membuang filenya tanpa pesan, jadi diperiksa dulu di layar. */
    private function maks(int $kb, int $paling): array
    {
        $byte = fn (string $k) => ($v = trim((string) ini_get($k))) === '' ? 0 : (int) $v * match (strtolower(substr($v, -1))) {
            'g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10, default => 1,
        };

        return ['n' => min($paling ?: PHP_INT_MAX, (int) ini_get('max_file_uploads') ?: 20), 'satu' => min($kb * 1024, $byte('upload_max_filesize') ?: PHP_INT_MAX), 'server' => $byte('upload_max_filesize') ?: PHP_INT_MAX, 'semua' => $byte('post_max_size')];
    }

    private function kunciSectors(): bool
    {
        return filled(config('services.sectors.key')) || filled(env('SECTOR_API_KEY_2')) || filled(env('SECTOR_API_KEY_3'));
    }

    /** Kuartal yang laporannya sudah ada dan yang belum, dari audit yang sama dengan menu Financial Ratios */
    private function kuartalAda(string $kode): array
    {
        $ada = collect($this->emiten()['rows'])->first(fn ($x) => strtoupper(trim((string) $x['kode'])) === $kode)['ada'] ?? '';

        return array_map(fn ($i) => ['per' => ($i % 4 + 1).'Q'.(22 + intdiv($i, 4)), 'ada' => ($ada[$i] ?? '0') === '1'], range(0, self::KUARTAL - 1));
    }

    /** Baris laporan yang ditampilkan di rincian satu emiten, urut seperti laporan keuangannya */
    private const POS = ['revenue', 'gross_profit', 'operating_profit', 'ebitda', 'depreciation', 'profit_before_tax', 'net_profit', 'net_profit_parent', 'eps', 'total_assets', 'cash_and_equivalents', 'inventory', 'total_liabilities', 'interest_bearing_debt', 'total_equity', 'bvps', 'operating_cash_flow', 'investing_cash_flow', 'financing_cash_flow', 'capex', 'free_cash_flow', 'shares_outstanding'];

    /** Rincian satu emiten. Angka laporannya memakai perhitungan di menu Financial Ratios, jadi dua menu menampilkan angka yang sama. */
    private function satuEmiten(string $kode): array
    {
        $kode = strtoupper(trim($kode));
        abort_unless(DB::table('master_stocks')->where('code', $kode)->exists(), 404);
        $e = $this->lama(Admin\EodUploadController::class, 'sectorsEmitenDetail', [], ['code' => $kode], [], 'GET');
        $f = $this->lama(Admin\FinancialRatioUploadController::class, 'sectorsEmitenDetail', [], ['code' => $kode], [], 'GET');
        $angka = fn ($v) => $v === null || $v === '' ? null : (float) $v;
        $laporan = fn (array $l) => array_map(fn ($x) => ['per' => ($x['period'] === 'FY' ? 'FY' : substr((string) $x['period'], -1).'Q').substr((string) $x['year'], -2)] + array_map($angka, array_intersect_key($x, array_flip(self::POS))), $l);

        return [
            'kode' => $kode, 'nama' => (string) ($e['stock']['name'] ?? $kode), 'sektor' => (string) ($e['stock']['sector'] ?? ''), 'sub' => (string) ($e['stock']['sub_industry'] ?? ''),
            'kurang' => array_values(array_filter([$e['audit_summary']['is_eod_complete'] ? '' : 'harga harian', $e['audit_summary']['is_financial_complete'] ? '' : 'laporan keuangan', $e['audit_summary']['is_ownership_complete'] ? '' : 'kepemilikan KSEI'])),
            'harga' => ['n' => (int) $e['eod_summary']['total_rows'], 'dari' => $this->hari($e['eod_summary']['earliest_date']), 'sampai' => $this->hari($e['eod_summary']['latest_date']),
                'rows' => array_map(fn ($x) => ['day' => $this->hari($x['date']), 'sumber' => (string) ($x['source'] ?? '')] + array_map($angka, array_intersect_key($x, array_flip(['open', 'high', 'low', 'close', 'volume', 'foreign_buy', 'foreign_sell', 'foreign_net']))), $e['eod_summary']['recent_prices'])],
            'ksei' => ['n' => (int) $e['ownership_summary']['total_rows'], 'day' => $this->hari($e['ownership_summary']['latest_date'])],
            'kuartal' => $this->kuartalAda($kode),
            'broker' => (array) DB::table('broker_summaries')->where('kode', $kode)->selectRaw('count(*) as n, count(distinct date) as hari')->first(),
            'tahunan' => $laporan($f['annual_financials']), 'kuartalan' => $laporan($f['quarterly_financials']),
            'log' => array_map(fn ($x) => ['asal' => (string) $x['provider'], 'alamat' => (string) $x['endpoint'], 'status' => (string) $x['status'], 'token' => (int) $x['credits_used'], 'pesan' => $this->galat($x['error_message'] ?? '', 200), 'day' => $this->hari($w = $x['started_at'] ?: $x['created_at']), 'jam' => DasborData::pukul($w)], $f['logs']),
        ];
    }

    /** Pencarian dan halaman berikutnya buat riwayat unggahan. Baris terakhir yang dikirim jadi batas halaman berikutnya. */
    private function riwayat($q, string $kolom, ?string $cari, ?string $sebelum, array $dicari, callable $baris): ?array
    {
        if (filled($cari)) {
            $pola = '%'.addcslashes(mb_substr(trim($cari), 0, 100), '%_\\').'%';

            return ['rows' => $q->where(function ($s) use ($dicari, $pola) {
                foreach ($dicari as $k) {
                    $s->orWhere($k, 'like', $pola);
                }
            })->orderByDesc($kolom)->limit(200)->get()->map($baris)->all()];
        }
        if (filled($sebelum)) {
            $l = $q->where($kolom, '<=', substr($sebelum, 0, 19))->orderByDesc($kolom)->limit(301)->get();

            return ['batas' => $l->count() === 301 ? (string) $l->last()->waktu : null, 'rows' => $l->map($baris)->all()];
        }

        return null;
    }
}
