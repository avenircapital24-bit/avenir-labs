<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\OrderDeskController;
use App\Models\OrderDeskOrder;
use App\Services\Cms\Modul;
use App\Services\OrderDeskService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Order Desk: catatan portofolio Avenir Picks dan Avenir Investing yang tampil di halaman Watchlist.
 * Order di sini cuma baris di tabel order_desk_orders. Tidak ada yang dikirim ke broker.
 * Pemeriksaan dan penyimpanannya tetap di OrderDeskController, jadi aturannya sama dengan halaman lama.
 */
class OrderDesk extends Modul
{
    public const MENU = 'orderdesk';

    public const AKSI = [
        'order.create' => ['buat', true, true],
        'order.batch' => ['buatBanyak', true, true],
        'order.fill' => ['terisi', true, true],
        'order.cancel' => ['batal', true, true],
        'order.reopen' => ['bukaLagi', true, true],
        'portfolio.start' => ['mulai', true, true],
        'portfolio.rule' => ['aturan', true, true],
        'plan.save' => ['rencana', true, false],
    ];

    private const KONEKTOR = 'mcp:picks';

    public function data(Request $request): array
    {
        if ($request->boolean('mesin')) {
            $this->mesin($request);
        }
        $s = app(OrderDeskService::class);
        $harga = $this->harga($s);
        $konfig = collect(OrderDeskService::VALID_PFS)->mapWithKeys(fn ($pf) => [$pf => $s->formatConfig($s->getOrInitConfig($pf))])->all();
        $indeks = $s->getInvestingIndex();
        if ($indeks) {
            // Rincian harian cuma dipakai halaman publik. Riwayat nilainya baru perlu waktu portofolio mau dimulai.
            $indeks = array_intersect_key($indeks, array_flip(['holdings', 'cash', 'nav', 'navs', 'asof', 'start', 'next', 'rebal']));
            $indeks['holdings'] = array_values(array_filter((array) ($indeks['holdings'] ?? []), fn ($h) => is_array($h) && ! empty($h['symbol'] ?? $h['ticker'] ?? null)));
            $indeks['rebal'] = array_slice((array) ($indeks['rebal'] ?? []), -1);
            if (($konfig['invest']['seed'] ?? null) !== null) {
                $indeks['navs'] = array_slice((array) ($indeks['navs'] ?? []), -1);
            }
        }
        foreach ($konfig as &$c) {
            unset($c['seed']['navs']);
        }
        unset($c);

        return $harga + [
            'konfig' => $konfig,
            'indeks' => $indeks,
            'order' => OrderDeskOrder::orderByDesc('created_iso')->get()->map(fn ($o) => $s->formatOrder($o))->all(),
            'rencana' => DB::table('order_desk_plans')->where('date', $harga['asof'])->pluck('pf')->unique()->values()->all(),
        ];
    }

    /** Kode, nama, dan penutupan terakhir tiap saham. File sumbernya belasan MB, jadi ringkasannya disimpan sampai filenya berganti. */
    private function harga(OrderDeskService $s): array
    {
        $file = storage_path('app/watchlist_uni_full.json');
        $kunci = is_file($file) ? filemtime($file).'.'.filesize($file) : 'kosong';

        return Cache::remember('cms.orderdesk.'.$kunci, now()->addDay(), function () use ($s) {
            $uni = $s->loadUni();
            $hari = array_values((array) ($uni['days'] ?? []));
            $saham = [];
            foreach ((array) ($uni['e'] ?? []) as $kode => $e) {
                $c = (array) ($e['c'] ?? []);
                $tutup = null;
                for ($k = count($hari) - 1; $k >= 0; $k--) {
                    if (is_numeric($c[$k] ?? null) && $c[$k] > 0) {
                        $tutup = (float) $c[$k];
                        break;
                    }
                }
                $saham[] = [(string) $kode, (string) (($e['n'] ?? null) ?: $kode), $tutup];
            }

            return ['asof' => (string) (end($hari) ?: ''), 'hari' => count($hari), 'saham' => $saham];
        });
    }

    /**
     * Bahan buat mesin Avenir Picks di browser, sama dengan yang dulu ikut di halaman lama: data harga semua saham dan pembandingnya.
     * Filenya dikirim apa adanya dan dipadatkan, tanpa dibaca jadi array dulu.
     */
    private function mesin(Request $request): never
    {
        $baca = fn (string $f, string $kosong) => is_file($p = storage_path("app/$f")) ? (string) file_get_contents($p) : $kosong;
        $isi = '{"uni":'.$baca('watchlist_uni_full.json', '{"days":[],"e":{}}').',"benchmarks":'.$baca('watchlist_benchmarks.json', '{"ihsg":{"d":[],"c":[]},"lq45":{"d":[],"c":[]}}').'}';
        $kepala = ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store, private', 'Vary' => 'Accept-Encoding'];
        if (str_contains((string) $request->header('Accept-Encoding'), 'gzip') && ($gz = gzencode($isi, 4)) !== false) {
            $isi = $gz;
            $kepala += ['Content-Encoding' => 'gzip', 'Content-Length' => (string) strlen($gz)];
        }
        abort(response($isi, 200, $kepala));
    }

    /* ---------- Order ---------- */

    private const ISI = ['pf', 'side', 's', 'type', 'px', 'lot', 'sl', 'tp', 'date', 'signal', 'src', 'note'];

    public function buat(Request $r): void
    {
        $this->balasan['order'] = $this->simpan($r->only(self::ISI));
    }

    /** Semua usulan sekaligus. Kalau satu ditolak, tidak ada yang tersimpan. */
    public function buatBanyak(Request $r): void
    {
        $v = $this->cek($r, ['order' => 'required|array|min:1|max:60', 'order.*' => 'array'], ['order' => 'Order']);
        foreach ($v['order'] as $o) {
            $this->balasan['order'][] = $this->simpan(array_intersect_key($o, array_flip(self::ISI)));
        }
    }

    private function simpan(array $o): array
    {
        $this->sekaliBaca();
        /* Dua order yang masuk bersamaan antre di sini, supaya kas dan lotnya nggak dipakai dua kali */
        DB::table('order_desk_configs')->where('pf', (string) ($o['pf'] ?? ''))->lockForUpdate()->value('pf');
        try {
            $baru = $this->lama(OrderDeskController::class, 'storeOrder', $o + ['match_immediately' => true]);
        } catch (Tolak $e) {
            throw new Tolak((is_string($o['s'] ?? null) ? mb_substr($o['s'], 0, 16).': ' : '').$e->getMessage());
        }
        unset($baru['pesan']);
        $this->rekam->catatan[] = ['t' => 'order_desk_orders', 'w' => ['id' => $baru['id']], 'lama' => null, 'baru' => ['status' => $baru['status'], 'lot' => $baru['lot']]];
        $this->jaga($baru['pf']);
        $this->sasaran[] = "{$baru['side']} {$baru['s']} {$baru['lot']}";

        return $baru;
    }

    public function terisi(Request $r): void
    {
        $v = $this->cek($r, ['px' => 'required|numeric|gt:0', 'lot' => 'required|integer|min:1', 'tanggal' => 'required|date_format:Y-m-d'], ['px' => 'Harga terisi', 'lot' => 'Lot terisi']);
        $this->status($r, 'fill', ['fillPx' => $v['px'], 'fillLot' => $v['lot'], 'fillDate' => $v['tanggal']]);
    }

    public function batal(Request $r): void
    {
        $this->status($r, 'cancel');
    }

    public function bukaLagi(Request $r): void
    {
        $this->status($r, 'reopen');
    }

    private function status(Request $r, string $aksi, array $isi = []): void
    {
        $v = $this->cek($r, ['id' => 'required|string|max:40']);
        $o = DB::table('order_desk_orders')->where('id', $v['id'])->lockForUpdate()->first() ?: throw new Tolak('Ordernya nggak ketemu. Muat ulang data dulu.');
        if ($o->src === self::KONEKTOR && $aksi !== 'cancel') {
            throw new Tolak('Order ini dari konektor Picks, jadi cuma bisa dibatalkan dari sini.');
        }
        if ($aksi !== 'reopen' && $o->status !== 'antre') {
            throw new Tolak('Order ini sudah nggak antre. Muat ulang data buat lihat statusnya.');
        }
        if ($aksi === 'reopen' && $o->status === 'antre') {
            throw new Tolak('Order ini masih antre.');
        }
        $this->balasan['order'] = $this->rekam->baris('order_desk_orders', ['id' => $o->id], fn () => $this->lama(OrderDeskController::class, 'updateOrder', ['action' => $aksi] + $isi, ['id' => $o->id], [], 'PATCH'));
        unset($this->balasan['order']['pesan']);
        $this->jaga($o->pf);
        $this->sasaran[] = "{$o->side} {$o->s} {$o->lot}";
    }

    /* ---------- Portofolio ---------- */

    public function mulai(Request $r): void
    {
        $pf = $this->portofolio($r);
        $this->rekam->baris('order_desk_configs', ['pf' => $pf], fn () => $this->lama(OrderDeskController::class, 'seed', $r->only(['from', 'date', 'cash', 'hold', 'navs', 'start']), ['pf' => $pf]));
        $this->selesai($pf);
    }

    public function aturan(Request $r): void
    {
        $pf = $this->portofolio($r);
        $this->rekam->baris('order_desk_configs', ['pf' => $pf], fn () => $this->lama(OrderDeskController::class, 'updateConfig', $r->only(['modal', 'buyFee', 'sellFee', 'cap']), ['pf' => $pf], [], 'PUT'));
        $this->selesai($pf);
    }

    /** Usulan hari itu disimpan sekali sebagai riwayat trading plan di situs. Kalau sudah ada, isinya tidak diganti. */
    public function rencana(Request $r): void
    {
        $pf = $this->portofolio($r);
        $this->lama(OrderDeskController::class, 'savePlan', $r->only(['date', 'items']), ['pf' => $pf]);
        $this->sasaran[] = $pf;
    }

    private function portofolio(Request $r): string
    {
        $pf = $this->cek($r, ['pf' => 'required|in:picks,invest'], ['pf' => 'Portofolio'])['pf'];
        $this->sekaliBaca();
        app(OrderDeskService::class)->getOrInitConfig($pf);

        return $pf;
    }

    private function selesai(string $pf): void
    {
        $this->jaga($pf);
        $this->sasaran[] = $pf;
        $s = app(OrderDeskService::class);
        $this->balasan['konfig'] = $s->formatConfig($s->getOrInitConfig($pf));
        unset($this->balasan['konfig']['seed']['navs']);
    }

    /**
     * Kas dan posisi dihitung dari urutan semua order, jadi yang boleh dibatalkan cuma tindakan terakhir di portofolio itu.
     * Tandanya waktu ubah aturan portofolionya: tiap tindakan memajukannya, dan pembatalan ditolak kalau sudah maju lagi.
     */
    private function jaga(string $pf): void
    {
        foreach ($this->rekam->catatan as $c) {
            if ($c['t'] === 'order_desk_configs' && $c['w']['pf'] === $pf && isset($c['baru']['updated_at'])) {
                return;
            }
        }
        $kini = DB::table('order_desk_configs')->where('pf', $pf)->lockForUpdate()->value('updated_at');
        $baru = max(now()->toDateTimeString(), $kini ? now()->parse($kini)->addSecond()->toDateTimeString() : '');
        DB::table('order_desk_configs')->where('pf', $pf)->update(['updated_at' => $baru]);
        // Ditaruh paling depan, jadi dikembalikan paling akhir
        array_unshift($this->rekam->catatan, ['t' => 'order_desk_configs', 'w' => ['pf' => $pf], 'lama' => ['updated_at' => $kini], 'baru' => ['updated_at' => $baru]]);
    }

    /** Tiap order memeriksa kas dari data harga yang sama. Dalam satu permintaan filenya cukup dibaca sekali. */
    private function sekaliBaca(): void
    {
        if (app()->bound('cms.orderdesk.baca')) {
            return;
        }
        app()->instance('cms.orderdesk.baca', true);
        app()->instance(OrderDeskService::class, new class extends OrderDeskService
        {
            private ?array $uni = null;

            public function loadUni(): array
            {
                return $this->uni ??= parent::loadUni();
            }
        });
    }
}
