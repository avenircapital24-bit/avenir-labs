<?php

namespace Tests\Feature\Admin\Cms;

use App\Services\MitraIncomeService;
use Illuminate\Support\Facades\DB;

/** Pembagian budget menurut tayangan, cara lama yang dipakai kalau honor menurut pedoman dimatikan */
class HonorTest extends CmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cms.honor_pedoman' => false]);
    }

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

    public function test_tayangan_selama_dicabut_tetap_tidak_dihitung_sesudah_mitra_aktif_lagi(): void
    {
        [$a, $b] = [$this->mitra('Mitra A'), $this->mitra('Mitra B')];
        [$ta, $rb, $tb] = [$this->artikel(['user_id' => $a->id]), $this->riset(['author_id' => $a->id]), $this->artikel(['user_id' => $b->id])];
        $id = DB::table('partners')->where('user_id', $a->id)->value('id');
        $this->lihat($ta, 2, '2026-12-05 08:00:00');
        $this->lihat($ta, 9, '2026-12-15 08:00:00');
        DB::table('research_view_logs')->insert(['research_id' => $rb, 'ip_address' => '10.0.0.1', 'created_at' => '2026-12-16 08:00:00']);
        $this->lihat($ta, 1, '2026-12-28 08:00:00');
        $this->lihat($tb, 5, '2026-12-15 08:00:00');
        $jumlah = fn (int $bl, int $th) => collect(app(MitraIncomeService::class)->getMonthlyRanking($bl, $th))->pluck('total_views', 'user_id')->all();

        $this->travelTo('2026-12-10 10:00:00');
        $this->lakukan('mitra.revoke', ['id' => $id])->assertOk();
        // Aktif lagi sesudah bulannya selesai: tetap dihitung sampai tanggal dicabut
        $this->travelTo('2027-01-02 09:00:00');
        $this->assertEquals([$a->id => 2, $b->id => 5], $jumlah(12, 2026));
        $this->lakukan('mitra.approve', ['id' => $id])->assertOk();
        $this->assertEquals([$a->id => 2, $b->id => 5], $jumlah(12, 2026));
        $this->assertSame('2026-12-10 10:00:00', collect(app(MitraIncomeService::class)->getMonthlyRanking(12, 2026))->firstWhere('user_id', $a->id)['revoked_at']);
        // Januari dihitung lagi sejak aktif
        $this->lihat($ta, 4, '2027-01-01 08:00:00');
        $this->lihat($ta, 3, '2027-01-02 12:00:00');
        $this->assertSame(3, $jumlah(1, 2027)[$a->id]);

        // Aktif lagi di bulan yang sama: cuma masa dicabutnya yang hilang
        DB::table('partner_access_gaps')->update(['restored_at' => '2026-12-20 09:00:00']);
        $this->assertEquals([$a->id => 3, $b->id => 5], $jumlah(12, 2026));
    }

    public function test_mitra_yang_sebulan_penuh_dicabut_tidak_dapat_honor_bulan_itu_sesudah_aktif_lagi(): void
    {
        config(['cms.honor_mulai' => '2026-12']);
        [$a, $b] = [$this->mitra('Mitra A'), $this->mitra('Mitra B')];
        $id = DB::table('partners')->where('user_id', $a->id)->value('id');
        $this->lihat($this->artikel(['user_id' => $a->id]), 9, '2026-12-15 08:00:00');
        $this->lihat($this->artikel(['user_id' => $b->id]), 5, '2026-12-15 08:00:00');
        $this->travelTo('2026-11-20 10:00:00');
        $this->lakukan('mitra.revoke', ['id' => $id])->assertOk();
        $this->travelTo('2027-01-02 09:00:00');
        $this->lakukan('pool.budget', ['bl' => 12, 'th' => 2026, 'total' => 1000000])->assertOk();
        $this->lakukan('mitra.approve', ['id' => $id])->assertOk();

        $baris = collect($this->lakukan('pool.approve', ['th' => 2026, 'bl' => 12])->assertOk()->json('pool.rows'))->keyBy('kunci');
        $this->assertSame([5, 1], [$baris[$b->id]['v'], $baris[$b->id]['rank']]);
        $this->assertEquals(0.25, $baris[$b->id]['persen']);
        $this->assertSame([0, null], [$baris[$a->id]['v'], $baris[$a->id]['rank']]);
        $this->assertEquals(0, $baris[$a->id]['persen']);
    }

    public function test_mitra_baru_tidak_punya_masa_dicabut(): void
    {
        $m = $this->mitra('Pelamar', false);
        $this->lakukan('mitra.approve', ['id' => DB::table('partners')->where('user_id', $m->id)->value('id')])->assertOk();
        $this->assertDatabaseCount('partner_access_gaps', 0);
    }
}
