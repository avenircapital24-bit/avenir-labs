<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PembandingReturnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('stock_prices', function ($t) {
            $t->string('kode');
            $t->string('date');
            $t->double('close')->nullable();
            $t->double('volume')->nullable();
        });
        Schema::create('market_snapshots', function ($t) {
            $t->string('date');
            $t->string('symbol_or_metric');
            $t->double('value')->nullable();
        });
    }

    public function test_harga_beberapa_emiten_dan_ihsg_dari_tabel_sendiri(): void
    {
        foreach ([['ANTM', '2026-12-28', 1500, 10], ['ANTM', '2026-12-29', 1500, 0], ['ANTM', '2026-12-23', 1400, 5], ['MDKA', '2026-12-29', 900, 7], ['MDKA', '2026-12-28', 0, 7], ['BBCA', '2026-12-29', 5975, 7]] as [$k, $t, $c, $v]) {
            DB::table('stock_prices')->insert(['kode' => $k, 'date' => $t, 'close' => $c, 'volume' => $v]);
        }
        foreach ([['2026-12-29', 'IHSG', 5120.6], ['2026-12-28', 'IHSG', 5173.86], ['2026-12-29', 'LQ45', 500], ['2026-12-27', 'IHSG', 0]] as [$t, $k, $v]) {
            DB::table('market_snapshots')->insert(['date' => $t, 'symbol_or_metric' => $k, 'value' => $v]);
        }

        $j = $this->withoutMiddleware()->getJson("/api/terminal/pembanding-return?kode=antm,MDKA,ANTM,TIDAKADA,x'--")->assertOk();
        $this->assertStringContainsString('no-store', $j->headers->get('Cache-Control'));
        $this->assertEquals([
            'harga' => [
                'ANTM' => ['t' => ['2026-12-23', '2026-12-28', '2026-12-29'], 'c' => [1400, 1500, 1500], 'diam' => [2]],
                'MDKA' => ['t' => ['2026-12-29'], 'c' => [900], 'diam' => []],
            ],
            'ihsg' => ['t' => ['2026-12-28', '2026-12-29'], 'c' => [5173.86, 5120.6]],
        ], $j->json());

        // tanpa kode tetap ada IHSG, dan `harga` tetap objek
        $this->assertStringContainsString('"harga":{}', $this->withoutMiddleware()->getJson('/api/terminal/pembanding-return')->assertOk()->getContent());
    }

    public function test_hanya_untuk_pelanggan_terminal(): void
    {
        $this->assertEqualsCanonicalizing(['web', 'auth', 'verified', 'premium:terminal'], Route::getRoutes()->getByName('terminal.pembanding-return')->gatherMiddleware());
    }
}
