<?php

namespace App\Services\MyAvenir;

use App\Services\AvenirTerminalFlowService;
use App\Services\Proyeksi\AksiKorporasi;
use App\Services\Proyeksi\Teknikal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Angka seluruh pasar untuk satu hari atau satu rentang, dihitung SQL dan PHP dari tabel harian, cuma dibaca. Emitennya dibaca per kelompok supaya ingatan
 * servernya tidak penuh, dan hasilnya disimpan sehari. Kuncinya memuat ujung datanya, jadi unggahan baru atau koreksi langsung terbaca.
 */
class PasarHarian
{
    /** Emiten yang dibaca sekaligus */
    private const KELOMPOK = 120;

    /** Rentang terpanjang untuk broker summary, dalam sesi. Tabelnya puluhan ribu baris sehari. */
    public const SESI_BROKER = 25;

    private const SEKTOR = [
        'Energi' => 'energy|energi|mining|idxenergy|tambang|batu ?bara|coal|minyak|migas', 'Barang Baku' => 'basic ?mat\S*(?: materials?)?|barang baku|bahan baku|idxbasic|logam|nikel|emas|semen|kimia', 'Perindustrian' => 'industrials?|perindustrian|industri|idxindust',
        'Konsumen Primer' => 'consumer non.?cyclicals?|cons\. non\S*|consumer staples|cons\. staples|barang konsumen primer|konsumen primer|konsumer|consumer|idxnoncyc|makanan|fmcg|rokok|sawit|cpo|poultry|unggas', 'Konsumen Nonprimer' => 'consumer cyclicals?|cons\. cycl\S*|cons\. discretionary|retail|ritel|barang konsumen non.?primer|konsumen non.?primer|idxcycli?c?|otomotif|media|hotel',
        'Kesehatan' => 'health ?care|health|kesehatan|idxhealth|farmasi|rumah sakit', 'Keuangan' => 'financials?|finance|banking|keuangan|idxfinance|bank|perbankan|asuransi|multifinance', 'Properti & Real Estat' => 'propert(?:y|ies|i)(?: & real estate?)?|real estate?|idxproper?t?y?', 'Teknologi' => 'technology|tech|teknologi|idxtechno|digital',
        'Infrastruktur' => 'infrastructures?|telecom|infrastruktur|idxinfra|telekomunikasi|telko|menara|tower|konstruksi|jalan tol', 'Transportasi & Logistik' => 'transportation(?: & logistics?)?|transportasi(?: & logistik)?|logistik|idxtrans|pelayaran|kapal|penerbangan',
    ];

    /** @var array<string, array> yang sudah dibaca di permintaan ini */
    private array $ingat = [];

    public function __construct(private RentangBursa $bursa, private Teknikal $teknikal, private KuartalAsli $laporan) {}

    public static function sektor(?string $x): ?string
    {
        $x = mb_strtolower(trim(preg_replace('/^sektor\s+/iu', '', (string) $x)));
        // "konsumen nonprimer" juga memuat "konsumen primer", jadi yang cocok seluruhnya didahulukan
        foreach ($x === '' ? [] : ['~^(?:%s)$~u', '~(?<!\p{L})(?:%s)(?!\p{L})~u'] as $pola) {
            foreach (self::SEKTOR as $nama => $kata) {
                if (preg_match(sprintf($pola, str_replace('~', '', $kata)), $x)) {
                    return $nama;
                }
            }
        }

        return null;
    }

    public static function daftarSektor(): array
    {
        return array_keys(self::SEKTOR);
    }

    /**
     * Tiap emiten yang ditransaksikan di sesi terakhir rentangnya. ubah: persen dari penutupan sebelum rentangnya, disetarakan untuk split.
     *
     * @return array{emiten: array<string, array>, berhenti: int} berhenti: yang tidak ditransaksikan di sesi itu, biasanya suspensi
     */
    public function tabel(string $dari, string $sampai): array
    {
        $isi = DB::table('stock_prices')->whereBetween('date', [$dari, $sampai])->selectRaw('COUNT(*) as n, SUM(close) as c, SUM(volume) as v')->first();

        return $this->simpan("tabel_{$dari}_{$sampai}_".md5(json_encode($isi)), fn () => $this->susun($dari, $sampai));
    }

    private function susun(string $dari, string $sampai): array
    {
        $sesi = $this->bursa->sesi();
        $i = array_search($dari, $sesi, true);
        $mulai = $sesi[max(0, $i - 21)];
        $hari = array_flip(array_slice($sesi, max(0, $i - 21)));
        $papan = DB::table('tickers')->whereNotNull('papan_pencatatan')->pluck('papan_pencatatan', 'symbol');
        $emiten = [];
        $berhenti = 0;
        foreach (DB::table('master_stocks')->whereRaw('LENGTH(code) = 4')->orderBy('code')->get(['code', 'name', 'sector', 'is_sharia'])->chunk(self::KELOMPOK) as $k) {
            $k = $k->keyBy('code');
            $baris = DB::table('stock_prices')->whereIn('kode', $k->keys()->all())->whereBetween('date', [$mulai, $sampai])->where('close', '>', 0)->orderBy('date')
                ->get(['kode', 'date', 'high', 'low', 'close', 'last_price', 'volume', 'value', 'foreign_net', 'listed_shares', 'source']);
            foreach ($baris->groupBy('kode') as $kode => $b) {
                $b = $b->filter(fn ($r) => $r->volume > 0 && isset($hari[substr((string) $r->date, 0, 10)]))->values();
                if ($b->isEmpty() || substr((string) $b->last()->date, 0, 10) !== $sampai) {
                    $berhenti++;

                    continue;
                }
                $e = $k[$kode];
                $emiten[$kode] = ['nama' => $e->name ?: $kode, 'sektor' => self::sektor($e->sector), 'syariah' => (bool) $e->is_sharia, 'khusus' => (bool) preg_match('/pemantauan/i', (string) ($papan[$kode] ?? ''))] + self::ukur($b, $dari);
            }
        }

        return ['emiten' => $emiten, 'berhenti' => $berhenti];
    }

    /** Satu emiten di satu rentang. Yang berhenti ditransaksikan memakai sesi terakhirnya, jadi tanggalnya bisa lebih lama. */
    public function satu(string $kode, string $dari, string $sampai): ?array
    {
        $sesi = $this->bursa->sesi();
        $mulai = $sesi[max(0, (int) array_search($dari, $sesi, true) - 21)];
        $b = DB::table('stock_prices')->where('kode', $kode)->whereBetween('date', [$mulai, $sampai])->where('close', '>', 0)->where('volume', '>', 0)->orderBy('date')
            ->get(['date', 'high', 'low', 'close', 'last_price', 'volume', 'value', 'foreign_net', 'listed_shares', 'source'])->filter(fn ($r) => in_array(substr((string) $r->date, 0, 10), $sesi, true))->values();
        $t = $b->isEmpty() ? null : substr((string) $b->last()->date, 0, 10);

        return $t === null || $t < $dari ? null : ['tanggal' => $t] + self::ukur($b, $dari);
    }

    private static function ukur($b, string $dari): array
    {
        $f = AksiKorporasi::pembagi($b->map(AksiKorporasi::baris(...))->all());
        [$lalu, $kini] = [[], []];
        foreach ($b as $i => $r) {
            $t = substr((string) $r->date, 0, 10);
            if ($f[$i] === null) {
                $lalu = $kini = []; // sebelum lompatan yang belum jelas, harganya tidak bisa dibandingkan
                $putus = true;

                continue;
            }
            $x = ['c' => $r->close / $f[$i], 'h' => max($r->close, (float) $r->high) / $f[$i], 'l' => min($r->close, (float) $r->low ?: $r->close) / $f[$i], 'v' => $r->volume * $f[$i], 'n' => (float) ($r->value ?: $r->close * $r->volume), 'f' => $r->foreign_net === null ? null : $r->foreign_net * $r->close];
            $t < $dari ? $lalu[] = $x : $kini[] = $x;
        }
        $rata = fn (array $a) => $a ? array_sum($a) / count($a) : null;
        [$lalu20, $akhir] = [array_slice($lalu, -20), $b->last()];
        $c = (float) $akhir->close;
        $asing = array_filter(array_column($kini, 'f'), fn ($x) => $x !== null);
        $sebelum = $lalu ? end($lalu)['c'] : null;
        $vol = count($lalu20) >= 10 ? $rata(array_column($lalu20, 'v')) : null;
        $saham = (float) $akhir->listed_shares;

        return ['harga' => $c, 'ubah' => $sebelum && ! (isset($putus) && count($kini) < 1) ? round(($c / $sebelum - 1) * 100, 2) : null, 'nilai' => round($rata(array_column($kini, 'n'))),
            'nilai20' => round($rata(array_column(array_slice([...$lalu, ...$kini], -20), 'n'))), 'volume_x' => $vol ? round($rata(array_column($kini, 'v')) / $vol, 2) : null, 'asing' => $asing ? round(array_sum($asing)) : null,
            'breakout' => count($lalu20) >= 20 ? $c > max(array_column($lalu20, 'h')) : null, 'tertinggi' => max(array_column($kini, 'h')), 'terendah' => min(array_column($kini, 'l')), 'kapitalisasi' => $saham > 0 ? $saham * $c : null];
    }

    /**
     * RSI, MACD, dan rata-rata bergerak dari penghitung yang sama dengan panel Teknikal, cuma untuk emiten yang diminta.
     *
     * @return array<string, array{rsi: float, macd: float, ma20: float, ma50: float, ma200: ?float}> yang tidak bisa dihitung tidak ada di sini
     */
    public function teknikal(array $kode, string $tanggal): array
    {
        $isi = DB::table('stock_prices')->where('date', $tanggal)->selectRaw('COUNT(*) as n, SUM(close) as c, SUM(volume) as v')->first();

        return $this->tambah("teknikal_{$tanggal}_".md5(json_encode($isi)), $kode, function (string $k) use ($tanggal) {
            $h = $this->teknikal->untuk($k, $tanggal);
            $u = $h['ukuran'] ?? [];

            return $h['ok'] ? ['rsi' => $u['rsi14']['v'], 'macd' => $u['macd']['v'], 'ma20' => $u['ma20']['v'], 'ma50' => $u['ma50']['v'], 'ma200' => $u['ma200']['v'] ?? null] : null;
        });
    }

    /**
     * Laba dua belas bulan, ekuitas, dan pertumbuhan kuartal terakhir, dalam miliar rupiah. Laporan yang satuannya belum pasti tidak dipakai untuk rasio.
     *
     * @return array<string, array{periode: string, laba: ?float, ekuitas: ?float, laba_yoy: ?float, pendapatan_yoy: ?float}>
     */
    public function laporan(array $kode): array
    {
        $isi = DB::table('emiten_financials')->selectRaw('COUNT(*) as n, MAX(updated_at) as u, MAX(id) as i')->first();

        return $this->tambah('laporan_'.now()->toDateString().'_'.md5(json_encode($isi)), $kode, function (string $k) {
            $q = array_values(array_filter($this->laporan->untuk($k), fn ($r) => $r->revenue !== null || $r->net_profit !== null));
            if (! $q || in_array(false, array_column(array_slice($q, 0, 5), 'satuan_pasti'), true)) {
                return null;
            }
            $ke = fn (object $r) => $r->year * 4 + (int) $r->quarter[1];
            $peta = array_combine(array_map($ke, $q), $q);
            $n = $ke($q[0]);
            if ($n < now()->year * 4 + now()->quarter - 4) {
                return null; // laporannya sudah lewat setahun
            }
            $laba = fn (?object $r) => $r?->net_profit_parent ?? $r?->net_profit;
            $empat = array_map(fn ($i) => $laba($peta[$n - $i] ?? null), range(0, 3));
            $yoy = fn (?float $a, ?float $b) => $a === null || $b === null || $b <= 0 ? null : round(($a / $b - 1) * 100, 1);
            $lalu = $peta[$n - 4] ?? null;

            return ['periode' => $q[0]->quarter[1].'Q'.substr((string) $q[0]->year, 2), 'laba' => in_array(null, $empat, true) ? null : round(array_sum($empat), 2), 'ekuitas' => $q[0]->ekuitas,
                'laba_yoy' => $yoy($laba($q[0]), $laba($lalu)), 'pendapatan_yoy' => $yoy($q[0]->revenue, $lalu?->revenue)];
        });
    }

    /** PER, PBV, dan ROE dari kapitalisasi pasar, laba dua belas bulan, dan ekuitas terakhir. null kalau labanya minus atau datanya kurang. */
    public static function rasio(?float $kapitalisasi, ?array $l): array
    {
        $bagi = fn (?float $a, ?float $b, int $d) => $a === null || $b === null || $b <= 0 ? null : round($a / $b, $d);
        $k = $kapitalisasi === null ? null : $kapitalisasi / 1e9;

        return ['per' => $bagi($k, $l['laba'] ?? null, 1), 'pbv' => $bagi($k, $l['ekuitas'] ?? null, 2), 'roe' => ($r = $bagi($l['laba'] ?? null, $l['ekuitas'] ?? null, 4)) === null ? null : round($r * 100, 1),
            'laba_yoy' => $l['laba_yoy'] ?? null, 'pendapatan_yoy' => $l['pendapatan_yoy'] ?? null, 'periode' => $l['periode'] ?? null];
    }

    /**
     * Broker summary pasar reguler. net: beli bersih tiga broker pembeli terbesar dikurangi jual bersih tiga broker penjual terbesar.
     *
     * @return array{per: ?string, rentang: array{string, string}, emiten: array<string, array{net: float, beli: array, jual: array}>, broker: array<string, array{beli: float, jual: float}>}
     */
    public function broker(string $dari, string $sampai): array
    {
        $ada = DB::table('broker_summaries')->where('date', '<=', $sampai)->max('date');
        if (! $ada) {
            return ['per' => null, 'rentang' => [$dari, $sampai], 'emiten' => [], 'broker' => []];
        }
        $ada = substr((string) $ada, 0, 10);
        [$dari, $sampai] = $ada < $dari ? [$ada, $ada] : [$dari, min($sampai, $ada)];
        $sesi = array_values(array_filter($this->bursa->sesi(), fn ($t) => $t >= $dari && $t <= $sampai));
        $dari = array_slice($sesi, -self::SESI_BROKER)[0] ?? $dari;
        $n = DB::table('broker_summaries')->where('date', $sampai)->count();

        return $this->simpan("broker_{$dari}_{$sampai}_$n", function () use ($dari, $sampai) {
            $emiten = $broker = $per = [];
            $tutup = function (?string $kode) use (&$emiten, &$per) {
                if ($kode !== null && $per) {
                    arsort($per);
                    [$beli, $jual] = [array_slice(array_filter($per, fn ($x) => $x > 0), 0, 5, true), array_slice(array_filter($per, fn ($x) => $x < 0), -5, null, true)];
                    $emiten[$kode] = ['net' => round(array_sum(array_slice($beli, 0, 3)) + array_sum(array_slice($jual, -3))), 'beli' => array_map(round(...), $beli), 'jual' => array_map(round(...), array_reverse($jual, true))];
                }
                $per = [];
            };
            $lalu = null;
            foreach ($this->barisBroker($dari, $sampai)->orderBy('kode')->cursor() as $r) {
                $kode = preg_replace('/\.JK$/', '', strtoupper((string) $r->kode));
                if ($kode !== $lalu) {
                    $tutup($lalu);
                    $lalu = $kode;
                }
                $b = strtoupper((string) $r->broker_code);
                $per[$b] = ($per[$b] ?? 0) + $r->beli - $r->jual;
                $broker[$b] = ['beli' => ($broker[$b]['beli'] ?? 0) + $r->beli, 'jual' => ($broker[$b]['jual'] ?? 0) + $r->jual];
            }
            $tutup($lalu);

            return ['per' => $dari === $sampai ? DataAvenir::tanggal($sampai) : DataAvenir::tanggal($dari).' sampai '.DataAvenir::tanggal($sampai), 'rentang' => [$dari, $sampai], 'emiten' => $emiten, 'broker' => $broker];
        });
    }

    /** @return array<string, float> beli bersih satu broker per emiten, dari yang terbesar */
    public function satuBroker(string $broker, string $dari, string $sampai): array
    {
        return $this->simpan("satu_broker_{$broker}_{$dari}_{$sampai}", function () use ($broker, $dari, $sampai) {
            $o = [];
            foreach ($this->barisBroker($dari, $sampai)->where('broker_code', $broker)->get() as $r) {
                $kode = preg_replace('/\.JK$/', '', strtoupper((string) $r->kode));
                $o[$kode] = round(($o[$kode] ?? 0) + $r->beli - $r->jual);
            }
            arsort($o);

            return $o;
        });
    }

    private function barisBroker(string $dari, string $sampai)
    {
        return DB::table('broker_summaries')->whereBetween('date', [$dari, $sampai])->where('market', 'RG')->groupBy('kode', 'broker_code')->selectRaw('kode, broker_code, SUM(buy_value) as beli, SUM(sell_value) as jual');
    }

    public static function namaBroker(string $kode): string
    {
        return $kode.(isset(AvenirTerminalFlowService::BROKER_REG[$kode]) ? ' ('.AvenirTerminalFlowService::BROKER_REG[$kode]['name'].')' : '');
    }

    private function simpan(string $kunci, callable $isi): array
    {
        return $this->ingat[$kunci] ??= Cache::remember('my_avenir_pasar_v1_'.$kunci, Carbon::now()->addDay(), $isi);
    }

    /** Hitungan per emiten yang mahal dikerjakan sekali sehari, dan cuma untuk emiten yang memang ditanyakan */
    private function tambah(string $kunci, array $kode, callable $hitung): array
    {
        $kunci = 'my_avenir_pasar_v1_'.$kunci;
        $ada = $this->ingat[$kunci] ??= Cache::get($kunci, []);
        if ($kurang = array_diff($kode, array_keys($ada))) {
            foreach ($kurang as $k) {
                $ada[$k] = rescue(fn () => $hitung($k), null, false);
            }
            Cache::put($kunci, $this->ingat[$kunci] = $ada, Carbon::now()->addDay());
        }

        return array_filter(array_intersect_key($ada, array_flip($kode)));
    }
}
