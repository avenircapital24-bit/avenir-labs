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
        $this->lakukan('pool.approve')->assertStatus(409);
        $m = $this->mitra('Mitra');
        $this->lihat($this->artikel(['user_id' => $m->id]), 4, now());
        $this->lakukan('pool.budget', ['bl' => now()->month, 'th' => now()->year, 'total' => 1000000])->assertOk();
        $r = $this->lakukan('pool.approve')->assertOk()->assertJsonPath('pool.ok', true);
        $this->assertEquals(0.25, $r->json('pool.rows.0.persen'));
        $this->lakukan('pool.approve')->assertStatus(409);
        $this->lakukan('pool.budget', ['bl' => now()->month, 'th' => now()->year, 'total' => 9])->assertStatus(409);
        $this->lakukan('pool.approve.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertDatabaseCount('pool_approvals', 0);
    }
}
