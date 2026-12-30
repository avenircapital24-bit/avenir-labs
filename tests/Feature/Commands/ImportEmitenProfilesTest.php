<?php

namespace Tests\Feature\Commands;

use App\Services\EmitenProfileService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImportEmitenProfilesTest extends TestCase
{
    private const FILE = 'database/data/profil-emiten.json';

    protected function setUp(): void
    {
        parent::setUp();
        // Tabel dibuat sendiri: tiga migrasi lama di master hanya jalan di MySQL.
        Schema::create('master_stocks', function (Blueprint $table) {
            $table->string('code')->primary();
            $table->string('name');
            $table->string('sector');
        });
        (require base_path('database/migrations/2026_12_24_180000_create_emiten_profile_tables.php'))->up();
        foreach (array_keys($this->issuers()) as $code) {
            DB::table('master_stocks')->insert(['code' => $code, 'name' => $code, 'sector' => 'Uji']);
        }
    }

    private function issuers(): array
    {
        return json_decode(file_get_contents(base_path(self::FILE)), true)['emiten'];
    }

    private function runWith(array $issuers, bool $save = true)
    {
        $path = tempnam(sys_get_temp_dir(), 'profil');
        file_put_contents($path, json_encode(['versi' => 1, 'emiten' => $issuers]));

        return $this->artisan('emiten:impor-profil', ['berkas' => $path, '--simpan' => $save]);
    }

    public function test_check_mode_writes_nothing(): void
    {
        $this->artisan('emiten:impor-profil', ['berkas' => base_path(self::FILE)])->assertSuccessful();
        $this->assertDatabaseCount('emiten_profiles', 0);
        $this->assertDatabaseCount('emiten_profile_people', 0);
    }

    public function test_every_issuer_in_the_file_imports_and_reimport_does_not_duplicate(): void
    {
        foreach ([1, 2] as $_) {
            $this->artisan('emiten:impor-profil', ['berkas' => base_path(self::FILE), '--simpan' => true])->assertSuccessful();
        }
        $issuers = $this->issuers();
        $this->assertDatabaseCount('emiten_profiles', count($issuers));
        $this->assertDatabaseCount('emiten_profile_people', array_sum(array_map(fn ($p) => count($p['orang']), $issuers)));
        $this->assertDatabaseCount('emiten_profile_entities', array_sum(array_map(fn ($p) => count($p['entitas']), $issuers)));
    }

    public function test_aadi_detail_matches_the_report(): void
    {
        app(EmitenProfileService::class)->save('AADI', $this->issuers()['AADI']);
        $detail = app(EmitenProfileService::class)->detail('AADI');

        $this->assertCount(53, $detail['entities']['anak_usaha']);
        $this->assertSame(['Julius Aslan', 'Lie Luckman', 'Priyadi', 'Susanti'], array_column($detail['people']['direksi'], 'name'));
        $this->assertTrue($detail['people']['komisaris'][0]['independent']);
        $this->assertSame(88.47, $detail['entities']['anak_usaha'][0]['pct']);
        $this->assertSame([], $detail['entities']['asosiasi']);
        $kestrel = collect($detail['entities']['ventura_bersama'])->firstWhere('status', 'dilepas');
        $this->assertNull($kestrel['pct']);
        $this->assertSame('2026-09-30', $detail['as_of']);
    }

    public function test_before_the_import_the_file_gives_the_same_detail(): void
    {
        $service = app(EmitenProfileService::class);
        $dariBerkas = collect($this->issuers())->map(fn ($p, $code) => $service->detail($code))->all();
        $this->assertNotContains(null, $dariBerkas);
        $this->runWith($this->issuers());
        foreach ($dariBerkas as $code => $detail) {
            $this->assertEquals($service->detail($code), $detail, $code);
        }
    }

    public function test_an_issuer_without_a_profile_returns_null(): void
    {
        $this->assertNull(app(EmitenProfileService::class)->detail('ZZZZ'));
    }

    public function test_bad_rows_are_refused_and_other_issuers_still_go_in(): void
    {
        $good = $this->issuers()['AADI'];
        $bad = $good;
        $bad['entitas'][0]['persen'] = 188.47;
        $bad['orang'][0]['hlm'] = '';
        $bad['orang'][] = $bad['orang'][1];
        $bad['sumber'][0]['url'] = 'http://contoh.test/a.pdf';
        DB::table('master_stocks')->insert(['code' => 'UJIA', 'name' => 'UJIA', 'sector' => 'Uji']);

        $this->runWith(['UJIA' => $bad, 'AADI' => $good, 'TIDK' => $good])
            ->expectsOutputToContain('UJIA dilewati')
            ->expectsOutputToContain('TIDK dilewati: tidak ada di master_stocks')
            ->assertFailed();
        $this->assertSame(['AADI'], DB::table('emiten_profiles')->pluck('code')->all());

        $problems = implode(' ', app(EmitenProfileService::class)->problems('UJIA', $bad));
        foreach (['di luar 0 sampai 100', 'halaman kosong', 'dua kali', 'url https'] as $text) {
            $this->assertStringContainsString($text, $problems);
        }
    }

    public function test_an_empty_fact_must_be_marked_missing(): void
    {
        $p = $this->issuers()['AADI'];
        $p['fakta']['email']['nilai'] = '';
        $this->assertStringContainsString('fakta email: nilainya kosong', implode(' ', app(EmitenProfileService::class)->problems('AADI', $p)));
    }

    public function test_the_data_date_comes_from_a_report_not_from_a_website_visit(): void
    {
        $p = $this->issuers()['AADI'];
        $p['sumber'][] = ['id' => 'SITUS', 'judul' => 'Situs perusahaan', 'tahun' => 2026, 'per' => '2026-12-24', 'url' => 'https://contoh.test/'];
        app(EmitenProfileService::class)->save('AADI', $p);
        $this->assertSame('2026-09-30', app(EmitenProfileService::class)->detail('AADI')['as_of']);
    }

    public function test_text_longer_than_its_column_is_refused(): void
    {
        $p = $this->issuers()['AADI'];
        $p['entitas'][0]['catatan'] = str_repeat('a', 256);
        $this->assertStringContainsString('catatan lebih dari 255 huruf', implode(' ', app(EmitenProfileService::class)->problems('AADI', $p)));
    }

    public function test_every_gap_says_why_and_the_reason_survives_the_import(): void
    {
        foreach ($this->issuers() as $code => $p) {
            $this->assertEqualsCanonicalizing($p['kosong'], array_keys($p['sebab'] ?? []), $code);
        }

        $p = $this->issuers()['AADI'];
        $p['kosong'] = ['email', 'asosiasi', 'entitas'];
        $p['sebab'] = ['email' => 'belum_diisi', 'asosiasi' => 'tidak_diungkap', 'entitas' => 'tidak_ada'];
        $service = app(EmitenProfileService::class);
        $service->save('AADI', $p);
        $detail = $service->detail('AADI');
        $this->assertSame($p['kosong'], $detail['missing']);
        $this->assertSame($p['sebab'], $detail['missing_reasons']);

        $p['sebab'] = ['email' => 'entah', 'telepon' => 'belum_diisi'];
        $problems = implode(' ', $service->problems('AADI', $p));
        $this->assertStringContainsString('sebab email: tidak dikenal', $problems);
        $this->assertStringContainsString('sebab telepon: bagian ini tidak ditandai kosong', $problems);
    }
}
