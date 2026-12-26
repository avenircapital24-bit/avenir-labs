<?php

namespace Tests\Feature\Admin\Cms;

use Illuminate\Support\Facades\DB;

class MenuMcpTest extends CmsTestCase
{
    private function harga(string $kode, string $tgl, float $tutup, float $lalu, array $o = []): void
    {
        DB::table('stock_prices')->insert($o + ['kode' => $kode, 'date' => $tgl, 'close' => $tutup, 'last_price' => $lalu, 'listed_shares' => 1000, 'weight_for_index' => 500, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function emiten(string $kode, ?string $sub = 'Bank', ?float $eps = null): void
    {
        DB::table('master_stocks')->insert(['code' => $kode, 'name' => "PT $kode", 'sector' => 'Keuangan', 'sub_industry' => $sub, 'created_at' => now(), 'updated_at' => now()]);
        if ($eps !== null) {
            DB::table('emiten_financials')->insert(['kode' => $kode, 'year' => 2026, 'period' => '9M', 'period_type' => 'cumulative', 'eps' => $eps, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_izin(): void
    {
        $this->getJson('/admin/cms/menu/mcp')->assertUnauthorized();
        $this->actingAs($this->akun('Member', 'subscriber'))->getJson('/admin/cms/menu/mcp')->assertForbidden();
        $this->actingAs($this->tim)->getJson('/admin/cms/menu/mcp')->assertOk()->assertJsonPath('data.baris', 0)->assertJsonPath('data.dari', null)->assertJsonPath('emiten', []);
    }

    /** Alamat konektor, isi setelan database, dan letak file tidak boleh sampai ke browser */
    public function test_alamat_dan_kunci_tidak_dikirim(): void
    {
        config(['services.picks_mcp.token' => 'token-uji-saja', 'services.picks_mcp.client_secret' => 'rahasia-uji-saja']);
        $isi = $this->actingAs($this->admin)->getJson('/admin/cms/menu/mcp')->assertOk()->assertJsonPath('web', true)->getContent();
        foreach (['token-uji-saja', 'rahasia-uji-saja', '/api/mcp', url('/'), base_path(), 'DB_', (string) config('database.connections.mysql.username').'@'] as $x) {
            $this->assertStringNotContainsString($x, $isi);
        }
    }

    public function test_daftar_alat_sama_dengan_yang_dijawab_konektornya(): void
    {
        config(['services.mcp.secret' => 'test-mcp-secret']);
        $alat = collect($this->actingAs($this->admin)->getJson('/admin/cms/menu/mcp')->json('alat'));
        $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json'])->assertUnauthorized();
        $web = collect($this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json', 'Authorization' => 'Bearer test-mcp-secret'])->json('result.tools'))->pluck('name');
        $this->assertNotEmpty($web);
        $this->assertEqualsCanonicalizing($web->all(), $alat->where('web', true)->pluck('id')->all());
        $this->assertTrue($alat->firstWhere('id', 'update_terminal_sector_data')['desktop']);
    }

    public function test_sebaran_per_sama_dengan_halaman_lama(): void
    {
        foreach (['AAAA' => 100, 'BBBB' => 50, 'CCCC' => -5, 'DDDD' => null] as $k => $eps) {
            $this->emiten($k, 'Bank', $eps);
            $this->harga($k, '2026-12-01', 1000, 990);
        }
        $lama = $this->actingAs($this->tim)->postJson('/admin/mcp-connector/pe-distribution', ['ticker' => 'AAAA', 'level' => 'sub', 'date' => '2026-12-01'])->assertOk()->json();
        $baru = $this->getJson('/admin/cms/menu/mcp?pe=aaaa&tingkat=sub&tanggal=2026-12-01')->assertOk()->json();
        unset($baru['pesan']);
        $this->assertSame($lama, $baru);
        $this->assertEquals(10, $baru['pe_fokus']);
        $this->assertSame(2, $baru['jumlah_merugi']);

        $this->getJson('/admin/cms/menu/mcp?pe=ZZZZ&tingkat=sub')->assertStatus(422)->assertJsonStructure(['pesan']);
        $this->getJson('/admin/cms/menu/mcp?pe=AAAA&tingkat=aneh')->assertStatus(422);
        $this->getJson('/admin/cms/menu/mcp?pe[]=AAAA&tingkat=sub')->assertStatus(422);
    }

    public function test_indeks_sektor_sama_dengan_halaman_lama(): void
    {
        $this->emiten('AAAA');
        $this->emiten('BBBB');
        foreach (['2026-12-01' => [100, 100], '2026-12-02' => [110, 100], '2026-12-03' => [99, 110]] as $t => [$tutup, $lalu]) {
            $this->harga('AAAA', $t, $tutup, $lalu);
            $this->harga('BBBB', $t, 200, 200, ['weight_for_index' => null]);
        }
        $isi = ['start_date' => '2026-12-01', 'end_date' => '2026-12-03', 'sector_code' => 'G'];
        $lama = $this->actingAs($this->tim)->postJson('/admin/mcp-connector/calculate', $isi)->assertOk()->json();
        $baru = $this->getJson('/admin/cms/menu/mcp?indeks=G&mulai=2026-12-01&selesai=2026-12-03')->assertOk()->json();
        unset($baru['pesan']);
        $this->assertSame($lama, $baru);
        $this->assertSame(3, $baru['total_hari']);

        $this->getJson('/admin/cms/menu/mcp?indeks=A&mulai=2026-12-01&selesai=2026-12-03')->assertStatus(422)->assertJsonStructure(['pesan']); // sektor tanpa harga
        $this->getJson('/admin/cms/menu/mcp?indeks=Z&mulai=2026-12-01&selesai=2026-12-03')->assertStatus(422);
        $this->getJson('/admin/cms/menu/mcp?indeks=*&mulai=2026-12-03&selesai=2026-12-01')->assertStatus(422);
    }
}
