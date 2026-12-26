<?php

namespace Tests\Feature\Admin\Cms;

use Illuminate\Support\Facades\File;

class MenuRekapTest extends CmsTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/rekap-'.uniqid();
        File::copyDirectory(storage_path('framework'), $this->dir.'/framework');
        File::ensureDirectoryExists($this->dir.'/app');
        File::ensureDirectoryExists($this->dir.'/logs');
        $this->app->useStoragePath($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function isi($x): void
    {
        file_put_contents($this->dir.'/app/watchlist_consensus_trades.json', is_string($x) ? $x : json_encode($x));
    }

    public function test_hanya_admin_dan_tim_internal(): void
    {
        $this->getJson('/admin/cms/menu/rekap')->assertUnauthorized();
        $this->actingAs($this->akun('Pembaca', 'subscriber'))->getJson('/admin/cms/menu/rekap')->assertForbidden();
        foreach ([$this->admin, $this->tim] as $u) {
            $this->actingAs($u)->getJson('/admin/cms/menu/rekap')->assertOk()->assertJson(['ada' => false, 'rows' => [], 'jumlah' => 0]);
        }
    }

    public function test_file_yang_rusak_atau_barisnya_kurang_tetap_terbuka(): void
    {
        $this->actingAs($this->tim);
        foreach (['{rusak', '[]', '{"trades":"x"}', '{"trades":[null,"x",{"name":"tanpa kode"}],"updated_at":5}'] as $x) {
            $this->isi($x);
            $this->getJson('/admin/cms/menu/rekap')->assertOk()->assertJson(['rows' => []]);
        }
        $this->isi(['updated_at' => '2026-12-01T10:06:53.677Z', 'trades' => [['symbol' => 'AAAA'], ['symbol' => 'BBBB', 'signal_date' => '2026-11-30', 'score' => 5, 'warn_count' => 1, 'entry_price' => 100.456, 'return_pct' => -1.5, 'status' => 'Stop Loss']]]);
        $r = $this->getJson('/admin/cms/menu/rekap')->assertOk();
        $this->assertSame(['AAAA', null, 0, ''], [$r->json('rows.0.kode'), $r->json('rows.0.day'), $r->json('rows.0.skor'), $r->json('rows.0.status')]);
        $this->assertSame(['BBBB-2026-11-30', 100.46, -1.5], [$r->json('rows.1.id'), $r->json('rows.1.masuk'), $r->json('rows.1.hasil')]);
    }

    public function test_menghitung_ulang_cuma_kalau_filenya_belum_ada(): void
    {
        $this->isi(['trades' => []]);
        $this->lakukan('rekap.buat', [], $this->tim)->assertStatus(409);
        $this->lakukan('rekap.buat', [], $this->akun('Pembaca', 'subscriber'))->assertForbidden();
    }

    public function test_alamat_lama_membuka_yang_baru_dan_ekspornya_tetap(): void
    {
        $this->isi(['trades' => []]);
        $this->actingAs($this->tim)->get('/admin/watchlist-recap')->assertRedirect(route('admin.dashboard').'#kelola-rekap');
        $this->get('/admin/watchlist-recap?lama=1')->assertOk();
        $this->get('/admin/watchlist-recap/export?preset=all&status=all&search=&date_from=&date_to=')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }
}
