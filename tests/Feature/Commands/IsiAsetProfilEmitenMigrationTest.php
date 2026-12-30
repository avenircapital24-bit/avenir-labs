<?php

namespace Tests\Feature\Commands;

use App\Services\EmitenProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IsiAsetProfilEmitenMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_install_fills_missing_assets_and_entity_lists_and_the_rollback_restores_the_previous_ones(): void
    {
        $migrasi = require database_path('migrations/2026_12_30_210000_isi_total_aset_profil_emiten.php');
        $migrasi->up();
        $this->assertSame(0, DB::table('emiten_profiles')->count());

        DB::table('master_stocks')->insert(array_map(fn ($k) => ['code' => $k, 'name' => $k, 'sector' => 'Uji'], ['SINI', 'INDF']));
        $migrasi->up();
        $service = app(EmitenProfileService::class);
        $kosong = fn () => count(array_filter($service->detail('SINI')['entities']['anak_usaha'], fn ($e) => $e['assets'] === null));
        $this->assertSame(2, $kosong()); // dua entitas ini dicetak tanpa angka di laporannya
        $this->assertGreaterThan(90, count($service->detail('INDF')['entities']['anak_usaha']));

        $migrasi->down();
        $this->assertGreaterThan(5, $kosong());
        $this->assertCount(4, $service->detail('INDF')['entities']['anak_usaha']);
    }

    /** Satu daftar bisa memuat aset dari dua laporan; tiap baris memakai kurs kuartal laporannya sendiri. */
    public function test_a_row_taken_from_a_newer_report_uses_the_rate_of_that_reports_quarter(): void
    {
        foreach ([[2025, 4, '2025-12-31', 16000], [2026, 2, '2026-06-30', 18000]] as [$tahun, $q, $tanggal, $kurs]) {
            DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => $tahun, 'quarter' => $q],
                ['period_date' => $tanggal, 'rate' => $kurs, 'rate_closing' => $kurs, 'rate_avg' => $kurs]);
        }
        $aset = array_column(app(EmitenProfileService::class)->detail('PTRO')['entities']['anak_usaha'], 'assets', 'name');
        $this->assertEqualsWithDelta(8975 * 18000, $aset['HBS Plant Hire Ltd.'], 1);
        $this->assertEqualsWithDelta(51549 * 18000, $aset['HBS (PNG) Limited'], 1);
        $this->assertEqualsWithDelta(50 * 18000, $aset['HBS (PNG) Pty. Limited'], 1);
        $this->assertEqualsWithDelta(4 * 16000, $aset['HBS Solomon Island Limited'], 1);

        // Emiten rupiah dengan satu anak usaha yang laporannya dalam dolar.
        $aset = array_column(app(EmitenProfileService::class)->detail('COIN')['entities']['anak_usaha'], 'assets', 'name');
        $this->assertEqualsWithDelta(67658750 * 16000, $aset['Delta One Limited'], 1);
    }
}
