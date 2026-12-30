<?php

namespace Tests\Feature\Commands;

use App\Services\EmitenProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IsiBakuProfilEmitenMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_install_fills_the_standard_facts_only_and_the_rollback_restores_the_previous_ones(): void
    {
        $migrasi = require database_path('migrations/2026_12_30_170000_isi_baku_profil_emiten.php');
        $migrasi->up();
        $this->assertSame(0, DB::table('emiten_profiles')->count());

        DB::table('master_stocks')->insert(['code' => 'BYAN', 'name' => 'Bayan Resources', 'sector' => 'Uji']);
        $migrasi->up();
        $service = app(EmitenProfileService::class);
        $sesudah = $service->detail('BYAN');
        $this->assertCount(12, $sesudah['facts']);

        $migrasi->down();
        $sebelum = $service->detail('BYAN');
        $this->assertCount(1, $sebelum['facts']);
        foreach (['summary', 'people', 'entities'] as $bagian) {
            $this->assertSame($sebelum[$bagian], $sesudah[$bagian]);
        }
    }

    public function test_capital_reported_in_dollars_is_shown_in_rupiah_at_the_rate_set_in_the_cms(): void
    {
        DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => 2026, 'quarter' => 3],
            ['period_date' => '2026-09-30', 'rate' => 17000, 'rate_closing' => 17000, 'rate_avg' => 16000]);
        $service = app(EmitenProfileService::class);
        $this->assertSame('Rp606.659.000.000 (dirupiahkan dengan kurs penutupan 3Q26)', $service->detail('BYAN')['facts']['modal_disetor']['nilai']);

        DB::table('exchange_rates')->where(['year' => 2026, 'quarter' => 3])->update(['rate_closing' => 18000]);
        $this->assertSame('Rp642.345.000.000 (dirupiahkan dengan kurs penutupan 3Q26)', $service->detail('BYAN')['facts']['modal_disetor']['nilai']);
        $this->assertSame('Rp962.344.000.000', $service->detail('AALI')['facts']['modal_disetor']['nilai']);

        foreach (array_keys(json_decode(file_get_contents(database_path('data/profil-emiten.json')), true)['emiten']) as $kode) {
            $this->assertStringNotContainsString('US$', json_encode($service->detail($kode)['facts']), $kode);
        }
    }
}
