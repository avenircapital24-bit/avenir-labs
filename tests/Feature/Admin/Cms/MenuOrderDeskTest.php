<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\OrderDeskOrder;
use App\Services\OrderDeskService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class MenuOrderDeskTest extends CmsTestCase
{
    private string $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        // File harga ditulis di folder sementara, supaya file asli di storage tidak tersentuh
        $this->gudang = sys_get_temp_dir().'/order-desk-'.getmypid().'-'.uniqid();
        File::makeDirectory($this->gudang.'/app', 0755, true);
        File::makeDirectory($this->gudang.'/framework/views', 0755, true);
        $this->app->useStoragePath($this->gudang);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->gudang);
        parent::tearDown();
    }

    private function harga(?array $isi = null): void
    {
        File::put($this->gudang.'/app/watchlist_uni_full.json', json_encode($isi ?? ['days' => ['2026-12-22', '2026-12-23', '2026-12-24'], 'e' => [
            'BBRI' => ['n' => 'Bank Rakyat', 'c' => [3900, 4000, 4000]], 'TLKM' => ['n' => 'Telkom', 'c' => [3000, 3100, null]], 'KOSO' => ['c' => null], 'ANEH' => null,
        ]]));
    }

    private function mulai(string $pf = 'picks', array $o = []): void
    {
        $this->lakukan('portfolio.start', $o + ['pf' => $pf, 'from' => 'kosong', 'date' => '2026-12-22', 'cash' => 100000000, 'hold' => [], 'navs' => [], 'start' => '2026-12-22'])->assertOk();
    }

    private function order(array $o = []): array
    {
        return $o + ['pf' => 'picks', 'side' => 'B', 's' => 'BBRI', 'type' => 'limit', 'px' => 4000, 'lot' => 10, 'sl' => 3600, 'tp' => null, 'date' => '2026-12-23', 'signal' => '2026-12-23', 'src' => 'manual', 'note' => null];
    }

    public function test_izin_sama_dengan_halaman_lama(): void
    {
        $this->harga();
        $this->getJson('/admin/cms/menu/orderdesk')->assertUnauthorized();
        foreach ([$this->admin, $this->tim] as $u) {
            $this->actingAs($u)->getJson('/admin/cms/menu/orderdesk')->assertOk();
            $this->actingAs($u)->get('/admin/order-desk')->assertRedirect(route('admin.dashboard').'#kelola-orderdesk');
            $this->actingAs($u)->get('/admin/order-desk?lama=1')->assertOk();
        }
        $member = $this->akun('Member', 'subscriber');
        $this->actingAs($member)->getJson('/admin/cms/menu/orderdesk')->assertForbidden();
        $this->lakukan('order.create', $this->order(), $member)->assertForbidden();
        $this->lakukan('order.create', $this->order(), $this->tim)->assertOk();
    }

    public function test_datanya_tahan_file_yang_belum_ada_rusak_atau_bolong(): void
    {
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/orderdesk')->assertOk()->assertJson(['asof' => '', 'hari' => 0, 'saham' => [], 'order' => []])->assertJsonPath('konfig.invest.cap', 10)->assertJsonPath('konfig.picks.seed', null);
        File::put($this->gudang.'/app/watchlist_uni_full.json', '{rusak');
        $this->getJson('/admin/cms/menu/orderdesk')->assertOk()->assertJson(['hari' => 0]);
        $this->harga();
        DB::table('order_desk_configs')->where('pf', 'picks')->update(['seed' => 'bukan json']);
        $r = $this->getJson('/admin/cms/menu/orderdesk')->assertOk()->assertJson(['asof' => '2026-12-24', 'hari' => 3]);
        $this->assertEquals([['BBRI', 'Bank Rakyat', 4000], ['TLKM', 'Telkom', 3100], ['KOSO', 'KOSO', null], ['ANEH', 'ANEH', null]], $r->json('saham'));
        $this->assertNotEmpty($r->json('indeks.holdings'));
        $this->assertArrayNotHasKey('snap', $r->json('indeks'));
    }

    public function test_bahan_mesin_dikirim_apa_adanya(): void
    {
        $this->harga();
        $r = $this->actingAs($this->admin)->getJson('/admin/cms/menu/orderdesk?mesin=1')->assertOk();
        $this->assertSame('2026-12-24', json_decode($r->getContent(), true)['uni']['days'][2]);
        $r = $this->getJson('/admin/cms/menu/orderdesk?mesin=1', ['Accept-Encoding' => 'gzip'])->assertOk()->assertHeader('Content-Encoding', 'gzip');
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertSame('Telkom', json_decode(gzdecode($r->getContent()), true)['uni']['e']['TLKM']['n']);
    }

    public function test_order_tersimpan_sama_persis_dengan_lewat_halaman_lama(): void
    {
        $this->harga();
        $this->mulai();
        $this->lakukan('order.create', $this->order())->assertOk()->assertJson(['urung' => true]);
        $baru = (array) DB::table('order_desk_orders')->first();
        DB::table('order_desk_orders')->delete();
        $this->actingAs($this->admin)->postJson('/api/orders', $this->order() + ['match_immediately' => true])->assertCreated();
        $lama = (array) DB::table('order_desk_orders')->first();
        foreach (['id', 'created_iso', 'created_at', 'updated_at'] as $k) {
            unset($baru[$k], $lama[$k]);
        }
        $this->assertEquals($lama, $baru);
        $this->assertSame('isi', $baru['status']);
        $p = app(OrderDeskService::class)->computePortfolio('picks');
        $this->assertEqualsWithDelta(100000000 - 4000000 * 1.0015, $p['cash'], .01);
    }

    public function test_order_ditolak_dengan_aturan_yang_sama(): void
    {
        $this->harga();
        $this->mulai();
        foreach ([['s' => 'ZZZZ'], ['lot' => 1000], ['side' => 'S'], ['src' => 'mcp:picks'], ['px' => 0], ['pf' => 'lain'], ['lot' => 1.5]] as $o) {
            $r = $this->lakukan('order.create', $this->order($o));
            $this->assertContains($r->getStatusCode(), [409, 422], json_encode($o));
            $this->assertNotEmpty($r->json('pesan'));
        }
        $this->assertSame(0, OrderDeskOrder::count());
    }

    public function test_kunci_yang_sama_tidak_mencatat_order_dua_kali(): void
    {
        $this->harga();
        $a = $this->lakukan('order.create', $this->order(), null, 'kunci-order-1')->assertOk();
        $this->lakukan('order.create', $this->order(), null, 'kunci-order-1')->assertOk()->assertJson(['ref' => $a->json('ref')]);
        $this->assertSame(1, OrderDeskOrder::count());
    }

    public function test_banyak_order_sekaligus_atau_tidak_sama_sekali(): void
    {
        $this->harga();
        $this->mulai();
        $this->lakukan('order.batch', ['order' => [$this->order(), $this->order(['s' => 'TLKM', 'px' => 3100, 'lot' => 9999])]])->assertStatus(409)->assertSee('TLKM');
        $this->assertSame(0, OrderDeskOrder::count());
        $r = $this->lakukan('order.batch', ['order' => [$this->order(), $this->order(['side' => 'S', 'lot' => 4])]])->assertOk();
        $this->assertCount(2, $r->json('order'));
        $this->lakukan('order.batch.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertSame(0, OrderDeskOrder::count());
        $this->lakukan('order.batch', ['order' => []])->assertStatus(422);
    }

    public function test_status_order_bolak_balik(): void
    {
        $this->harga();
        $id = $this->lakukan('order.create', $this->order())->json('order.id');
        $w = ['order_desk_orders', ['id' => $id]];
        $this->bolakBalik('order.reopen', ['id' => $id], ...[...$w, ['status' => 'antre', 'fill_px' => null, 'fill_lot' => null, 'fill_date' => null]]);
        $this->lakukan('order.cancel', ['id' => $id])->assertStatus(409);
        $this->lakukan('order.reopen', ['id' => $id])->assertOk()->assertJsonPath('order.status', 'antre');
        $this->lakukan('order.reopen', ['id' => $id])->assertStatus(409);
        $this->bolakBalik('order.cancel', ['id' => $id], ...[...$w, ['status' => 'batal']]);
        $this->lakukan('order.fill', ['id' => $id, 'px' => 4010, 'lot' => 11, 'tanggal' => '2026-12-24'])->assertStatus(409);
        $this->bolakBalik('order.fill', ['id' => $id, 'px' => 4010, 'lot' => 7, 'tanggal' => '2026-12-24'], ...[...$w, ['status' => 'isi', 'fill_px' => 4010, 'fill_lot' => 7]]);
        $this->lakukan('order.fill', ['id' => 'nggak-ada', 'px' => 1, 'lot' => 1, 'tanggal' => '2026-12-24'])->assertStatus(409);
    }

    public function test_order_dari_konektor_cuma_bisa_dibatalkan(): void
    {
        $this->harga();
        OrderDeskOrder::create($this->order() + ['id' => 'bp_1', 'status' => 'antre', 'created_iso' => '2026-12-23T08:00:00+07:00']);
        OrderDeskOrder::where('id', 'bp_1')->update(['src' => 'mcp:picks']);
        $this->lakukan('order.fill', ['id' => 'bp_1', 'px' => 4000, 'lot' => 10, 'tanggal' => '2026-12-24'])->assertStatus(409);
        $this->lakukan('order.cancel', ['id' => 'bp_1'])->assertOk();
        $this->lakukan('order.reopen', ['id' => 'bp_1'])->assertStatus(409);
    }

    public function test_yang_boleh_dibatalkan_cuma_tindakan_terakhir_di_portofolio_itu(): void
    {
        $this->harga();
        $this->mulai();
        $beli = $this->lakukan('order.create', $this->order())->json('ref');
        $jual = $this->lakukan('order.create', $this->order(['side' => 'S']))->json('ref');
        $this->lakukan('order.create', $this->order(['pf' => 'invest']))->assertOk(); // portofolio lain tidak menghalangi
        $this->lakukan('order.create.undo', ['ref' => $beli])->assertStatus(409);
        $this->lakukan('order.create.undo', ['ref' => $jual])->assertOk();
        $this->lakukan('order.create.undo', ['ref' => $beli])->assertOk();
        $this->assertSame(1, OrderDeskOrder::count());
    }

    public function test_mulai_portofolio_dan_aturan(): void
    {
        $this->harga();
        $hold = [['s' => 'BBRI', 'q' => 5000, 'cost' => 20000000.5, 'sl' => 3600, 'tp' => null, 'first' => '2026-12-01']];
        $isi = ['pf' => 'picks', 'from' => 'model', 'date' => '2026-12-24', 'cash' => 80000000, 'hold' => $hold, 'navs' => [['2026-12-24', 100000000]], 'start' => '2026-12-01'];
        $r = $this->lakukan('portfolio.start', $isi)->assertOk()->assertJson(['urung' => true])->assertJsonMissingPath('konfig.seed.navs');
        $baru = app(OrderDeskService::class)->getOrInitConfig('picks')->seed;
        $this->lakukan('portfolio.start', $isi)->assertStatus(409);
        $this->lakukan('portfolio.start.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertNull(app(OrderDeskService::class)->getOrInitConfig('picks')->seed);
        $this->actingAs($this->admin)->postJson('/api/portfolio/picks/seed', array_diff_key($isi, ['pf' => 1]))->assertOk();
        $this->assertSame(app(OrderDeskService::class)->getOrInitConfig('picks')->seed, $baru);

        $this->bolakBalik('portfolio.rule', ['pf' => 'picks', 'modal' => 200000000, 'buyFee' => .2, 'sellFee' => .3, 'cap' => 15], 'order_desk_configs', ['pf' => 'picks'], ['modal' => 200000000, 'buy_fee' => .2, 'cap' => 15]);
        $this->lakukan('portfolio.rule', ['pf' => 'picks', 'modal' => 0, 'buyFee' => .2, 'sellFee' => .3, 'cap' => 15])->assertStatus(422);
        $this->lakukan('portfolio.rule', ['pf' => 'x', 'modal' => 1, 'buyFee' => .2, 'sellFee' => .3, 'cap' => 15])->assertStatus(422);
    }

    public function test_rencana_harian_disimpan_sekali(): void
    {
        $this->harga();
        $isi = ['pf' => 'picks', 'date' => '2026-12-24', 'items' => [['s' => 'BBRI', 'a' => 'Buy', 'side' => 'B', 'lot' => 1, 'px' => 4000, 'type' => 'limit', 'note' => '']]];
        $this->lakukan('plan.save', $isi)->assertStatus(409); // belum dimulai
        $this->mulai();
        $this->lakukan('plan.save', $isi)->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('plan.save', ['items' => [['s' => 'TLKM']]] + $isi)->assertOk();
        $this->assertSame(1, DB::table('order_desk_plans')->count());
        $this->assertStringContainsString('BBRI', DB::table('order_desk_plans')->value('items'));
        $this->getJson('/admin/cms/menu/orderdesk')->assertJson(['rencana' => ['picks']]);
    }

    public function test_kiriman_ulang_mendapat_jawaban_yang_sama(): void
    {
        $this->harga();
        $this->mulai();
        $kirim = fn () => $this->actingAs($this->admin)->postJson('/admin/cms/tindakan/order.create', $this->order() + ['kunci' => 'kunci-ulangan-1'])->json();
        $satu = $kirim();
        $this->assertNotEmpty($satu['order']);
        $this->assertSame($satu, $kirim());
        $this->assertSame(1, OrderDeskOrder::count());
    }
}
