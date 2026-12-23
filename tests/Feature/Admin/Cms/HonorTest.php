<?php

namespace Tests\Feature\Admin\Cms;

use App\Services\MitraIncomeService;
use Illuminate\Support\Facades\DB;

class HonorTest extends CmsTestCase
{
    private function lihat(int $artikel, int $n, $kapan): void
    {
        for ($i = 0; $i < $n; $i++) {
            DB::table('article_view_logs')->insert(['article_id' => $artikel, 'ip_address' => "10.0.0.$i", 'created_at' => $kapan]);
        }
    }

    public function test_mitra_yang_dicabut_dihitung_sampai_tanggal_dicabut(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        [$a, $b] = [$this->mitra('Mitra A'), $this->mitra('Mitra B')];
        [$ta, $tb] = [$this->artikel(['user_id' => $a->id]), $this->artikel(['user_id' => $b->id])];
        $this->lihat($ta, 5, '2026-12-05 08:00:00');
        $this->lihat($tb, 3, '2026-12-05 08:00:00');
        $this->lakukan('pool.budget', ['bl' => 12, 'th' => 2026, 'total' => 1000000])->assertOk();
        $this->lakukan('mitra.revoke', ['id' => DB::table('partners')->where('user_id', $b->id)->value('id')])->assertOk();
        $this->travelTo('2026-12-20 10:00:00');
        $this->lihat($tb, 50, '2026-12-15 08:00:00');

        $s = app(MitraIncomeService::class);
        $this->assertSame([5, 3], array_column($s->getMonthlyRanking(12, 2026), 'total_views'));
        $this->assertEquals(200000, $s->calculateMonthlyIncome($b->id, 12, 2026));
        $this->assertSame([$a->id], array_column($s->getMonthlyRanking(1, 2027), 'user_id'));
    }

    public function test_honor_dikunci_setelah_disetujui_dan_bisa_dibatalkan(): void
    {
        $this->lakukan('pool.approve', ['th' => now()->year, 'bl' => now()->month])->assertStatus(409);
        $m = $this->mitra('Mitra');
        $this->lihat($this->artikel(['user_id' => $m->id]), 4, now());
        $this->lakukan('pool.budget', ['bl' => now()->month, 'th' => now()->year, 'total' => 1000000])->assertOk();
        $r = $this->lakukan('pool.approve', ['th' => now()->year, 'bl' => now()->month])->assertOk()->assertJsonPath('pool.ok', true);
        $this->assertEquals(0.25, $r->json('pool.rows.0.persen'));
        $this->lakukan('pool.approve', ['th' => now()->year, 'bl' => now()->month])->assertStatus(409);
        $this->lakukan('pool.budget', ['bl' => now()->month, 'th' => now()->year, 'total' => 9])->assertStatus(409);
        $this->lakukan('pool.approve.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertDatabaseCount('pool_approvals', 0);
    }

    public function test_honor_bulan_lalu_tetap_bisa_disetujui_dengan_tayangan_sebulan_penuh(): void
    {
        config(['cms.honor_mulai' => '2026-12']);
        $this->travelTo('2026-12-31 23:50:00');
        $m = $this->mitra('Mitra');
        $a = $this->artikel(['user_id' => $m->id, 'created_at' => '2026-12-03 08:00:00']);
        $this->lihat($a, 4, '2026-12-05 08:00:00');
        $this->lihat($a, 3, '2026-12-31 23:40:00');
        $this->lihat($a, 9, '2026-11-20 08:00:00');
        $this->lakukan('pool.budget', ['bl' => 12, 'th' => 2026, 'total' => 1000000])->assertOk();
        $lihat = fn () => $this->actingAs($this->admin)->getJson('/admin/cms/data')->assertOk();
        $lihat()->assertJsonPath('pool.id', '2026-12')->assertJsonPath('poolLalu', []);

        $this->travelTo('2027-01-01 08:00:00');
        $this->lihat($a, 2, now());
        $r = $lihat()->assertJsonPath('pool.id', '2027-1')->assertJsonPath('pool.rows.0.v', 2)->assertJsonCount(1, 'poolLalu')->assertJsonPath('poolLalu.0.id', '2026-12')->assertJsonPath('poolLalu.0.ok', false)->assertJsonPath('poolLalu.0.rows.0.v', 7)->assertJsonPath('poolLalu.0.rows.0.q', 1);
        $this->assertEquals(1000000, $r->json('poolLalu.0.total'));
        // Dicabut sesudah bulannya selesai tidak mengubah honor bulan itu
        $this->lakukan('mitra.revoke', ['id' => DB::table('partners')->where('user_id', $m->id)->value('id')])->assertOk();
        $lihat()->assertJsonPath('poolLalu.0.rows.0.v', 7)->assertJsonPath('poolLalu.0.rows.0.sampai', null);

        $this->lakukan('pool.approve', ['th' => 2026, 'bl' => 12])->assertOk()->assertJsonPath('pool.id', '2026-12')->assertJsonPath('pool.rows.0.v', 7);
        $this->assertDatabaseHas('pool_approvals', ['period_year' => 2026, 'period_month' => 12, 'total' => 1000000]);
        $lihat()->assertJsonPath('poolLalu.0.ok', true)->assertJsonPath('pool.ok', false);
        $this->lakukan('pool.approve', ['th' => 2026, 'bl' => 12])->assertStatus(409);
        foreach ([[2026, 11], [2027, 2], [2025, 12]] as [$th, $bl]) {
            $this->lakukan('pool.approve', ['th' => $th, 'bl' => $bl])->assertStatus(409);
        }
        $this->lakukan('pool.approve', ['th' => 2026, 'bl' => 12], $this->tim)->assertForbidden();
    }
}
