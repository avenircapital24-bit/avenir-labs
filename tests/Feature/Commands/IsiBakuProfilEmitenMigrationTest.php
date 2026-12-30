<?php

namespace Tests\Feature\Commands;

use App\Services\EmitenProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IsiBakuProfilEmitenMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_install_fills_the_standard_facts_and_the_rollback_restores_the_previous_ones(): void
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
    }

    public function test_capital_reported_in_dollars_is_shown_in_rupiah_at_the_rate_set_in_the_cms(): void
    {
        DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => 2026, 'quarter' => 3],
            ['period_date' => '2026-09-30', 'rate' => 17000, 'rate_closing' => 17000, 'rate_avg' => 16000]);
        $service = app(EmitenProfileService::class);
        $this->assertSame('Rp606.659.000.000', $service->detail('BYAN')['facts']['modal_disetor']['nilai']);

        DB::table('exchange_rates')->where(['year' => 2026, 'quarter' => 3])->update(['rate_closing' => 18000]);
        $this->assertSame('Rp642.345.000.000', $service->detail('BYAN')['facts']['modal_disetor']['nilai']);
        $this->assertSame('Rp962.344.000.000', $service->detail('AALI')['facts']['modal_disetor']['nilai']);

        $psab = $service->detail('PSAB')['summary'];
        $this->assertStringContainsString('Total asetnya Rp11,2T per September 2026', $psab);
        $asli = collect(json_decode(file_get_contents(database_path('data/profil-emiten.json')), true)['emiten']['SMMT']['entitas'])->firstWhere('nama', 'PT Triaryani');
        $smmt = collect($service->detail('SMMT')['entities']['anak_usaha'])->firstWhere('name', 'PT Triaryani');
        $this->assertEqualsWithDelta($asli['total_aset'] * 18000, $smmt['assets'], 1);

        foreach (array_keys(json_decode(file_get_contents(database_path('data/profil-emiten.json')), true)['emiten']) as $kode) {
            $detail = $service->detail($kode);
            $this->assertDoesNotMatchRegularExpression('/US\$|USD|[{}]/', $detail['summary'].$detail['assets_unit'].implode(' ', array_column($detail['facts'], 'nilai')), $kode);
        }
    }

    public function test_subsidiary_assets_reported_in_dollars_are_shown_in_rupiah_at_the_closing_rate(): void
    {
        DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => 2025, 'quarter' => 4],
            ['period_date' => '2025-12-31', 'rate' => 16000, 'rate_closing' => 16000, 'rate_avg' => 15000]);
        $service = app(EmitenProfileService::class);
        $data = json_decode(file_get_contents(database_path('data/profil-emiten.json')), true)['emiten'];
        $kode = array_key_first(array_filter($data, fn ($p) => ($p['satuan_aset'] ?? '') === 'ribu US$, per 31 Des 2025'));
        $asal = array_column(array_filter($data[$kode]['entitas'], fn ($e) => $e['jenis'] === 'anak_usaha' && $e['total_aset'] !== null), 'total_aset', 'nama');
        $tampil = $service->detail($kode);
        $this->assertSame('ribu Rp, per 31 Des 2025', $tampil['assets_unit']);
        $nama = array_key_first($asal);
        $this->assertEqualsWithDelta($asal[$nama] * 16000, array_column($tampil['entities']['anak_usaha'], 'assets', 'name')[$nama], 1);
        foreach (array_keys($data) as $k) {
            $this->assertDoesNotMatchRegularExpression('/US\$|USD/', (string) $service->detail($k)['assets_unit'], $k);
        }
    }
}
