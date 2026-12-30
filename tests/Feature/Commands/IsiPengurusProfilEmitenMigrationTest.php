<?php

namespace Tests\Feature\Commands;

use App\Services\EmitenProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IsiPengurusProfilEmitenMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_install_corrects_boards_and_texts_and_the_rollback_restores_the_previous_ones(): void
    {
        $migrasi = require database_path('migrations/2026_12_30_180000_isi_pengurus_dan_teks_profil_emiten.php');
        $migrasi->up();
        $this->assertSame(0, DB::table('emiten_profiles')->count());

        DB::table('master_stocks')->insert(array_map(fn ($k) => ['code' => $k, 'name' => $k, 'sector' => 'Uji'], ['ALII', 'WIKA']));
        $migrasi->up();
        $service = app(EmitenProfileService::class);
        $kata = fn () => count(preg_split('/\s+/', $service->detail('ALII')['summary']));
        $this->assertGreaterThanOrEqual(100, $kata());
        $this->assertSame(['I Ketut Pasek Senjaya Putra', 'Direktur Utama'], array_values(array_slice($service->detail('WIKA')['people']['direksi'][0], 0, 2)));

        $migrasi->down();
        $this->assertLessThan(100, $kata());
    }

    public function test_every_audit_committee_chair_is_not_also_a_director(): void
    {
        foreach (json_decode(file_get_contents(database_path('data/profil-emiten.json')), true)['emiten'] as $kode => $p) {
            $nama = fn (string $badan) => array_column(array_filter($p['orang'], fn ($o) => $o['badan'] === $badan), 'nama');
            $this->assertSame([], array_intersect($nama('direksi'), [...$nama('komisaris'), ...$nama('komite_audit')]), $kode);
        }
    }
}
