<?php

namespace Tests\Feature;

use App\Services\AvenirTerminalFlowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FlowTerminalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('broker_summaries', function ($t) {
            $t->string('kode');
            $t->string('date');
            $t->string('broker_code');
            $t->string('market')->nullable();
            foreach (['buy_value', 'sell_value', 'buy_lot', 'sell_lot', 'buy_freq', 'sell_freq'] as $k) {
                $t->double($k)->default(0);
            }
        });
        Schema::create('stock_prices', function ($t) {
            $t->string('kode');
            $t->string('date');
            foreach (['close', 'volume', 'value', 'foreign_buy', 'foreign_sell', 'foreign_net'] as $k) {
                $t->double($k)->nullable();
            }
        });
    }

    private function broker(string $tanggal, string $kode, array $a, string $pasar = 'RG', string $emiten = 'UJIX'): void
    {
        DB::table('broker_summaries')->insert(array_combine(['kode', 'date', 'broker_code', 'market', 'buy_value', 'sell_value', 'buy_lot', 'sell_lot', 'buy_freq', 'sell_freq'], [$emiten, $tanggal, $kode, $pasar, ...$a]));
    }

    private function harga(string $tanggal, float $tutup, float $volume, ?float $beli = null, ?float $jual = null): void
    {
        DB::table('stock_prices')->insert(['kode' => 'UJIX', 'date' => $tanggal, 'close' => $tutup, 'volume' => $volume, 'value' => $tutup * $volume, 'foreign_buy' => $beli, 'foreign_sell' => $jual]);
    }

    public function test_tekanan_menimbang_nilai_per_transaksi(): void
    {
        $this->assertSame(0.0, AvenirTerminalFlowService::tekanan(['AK' => [0.0, 0.0, 0.0, 0.0, 0, 0]]));
        $this->assertEqualsWithDelta(0.998002, AvenirTerminalFlowService::tekanan(['AK' => [1000.0, 0.0, 10.0, 0.0, 1, 0], 'YP' => [0.0, 1000.0, 0.0, 10.0, 0, 1000]]), 1e-6);
    }

    public function test_hanya_pasar_reguler_dan_satu_baris_per_broker(): void
    {
        $this->broker('2026-12-22', 'AK', [1000, 200, 10, 2, 2, 1]);
        $this->broker('2026-12-22', 'YP', [200, 1000, 2, 10, 1, 2]);
        $this->broker('2026-12-22', 'AK', [9e9, 0, 9e4, 0, 1, 0], 'NG');
        $this->broker('2026-12-22', 'AK', [1000, 200, 10, 2, 2, 1], 'RG', 'UJIX.JK');
        $r = app(AvenirTerminalFlowService::class)->getFlowData('ujix.jk');

        $this->assertSame('success', $r['status']);
        $this->assertSame(['AK', 'YP'], $r['broker']['kode']);
        $this->assertSame([['2026-12-22', [0, 1000, 200, 10, 2, 2, 1, 1, 200, 1000, 2, 10, 1, 2]]], $r['broker']['hari']);
        $this->assertSame([['2026-12-22', 0.0]], $r['tekanan']);
        $this->assertSame(['UBS Sekuritas Indonesia', 'foreign', 'institutional'], ((array) $r['registri'])['AK']);
    }

    public function test_harga_membuang_hari_libur_salinan_dan_suspensi(): void
    {
        $this->harga('2026-07-23', 100, 500, 50, 20);
        $this->harga('2026-07-24', 110, 600, 60, 30);   // Jumat
        $this->harga('2026-07-25', 110, 600, 60, 30);   // Sabtu, salinan Jumat
        $this->harga('2026-07-27', 120, 700);
        $this->harga('2026-07-28', 120, 700);           // salinan hari sebelumnya
        $this->harga('2026-07-29', 120, 0);             // tidak ada transaksi
        $r = app(AvenirTerminalFlowService::class)->getFlowData('UJIX');

        $this->assertSame('empty', $r['status']);
        $this->assertSame(['2026-07-23', '2026-07-24', '2026-07-27'], $r['harga']['d']);
        $this->assertSame([50.0, 60.0, null], $r['harga']['fb']);
        $this->assertSame('2026-07-29', $r['harga']['akhir']);
    }

    public function test_data_baru_terbaca_tanpa_menunggu_cache(): void
    {
        $layanan = app(AvenirTerminalFlowService::class);
        $this->assertSame('empty', $layanan->getFlowData('UJIX')['status']);
        $this->broker('2026-12-22', 'AK', [1000, 200, 10, 2, 2, 1]);
        $this->assertSame('success', $layanan->getFlowData('UJIX')['status']);

        DB::table('broker_summaries')->update(['buy_value' => 5000]);
        $this->assertSame(1000, $layanan->getFlowData('UJIX')['broker']['hari'][0][1][1]);
        $layanan->segarkan('UJIX.JK');
        $this->assertSame(5000, $layanan->getFlowData('UJIX')['broker']['hari'][0][1][1]);
    }

    public function test_koreksi_harga_lama_langsung_terlihat(): void
    {
        $this->harga('2026-07-23', 100, 500, 50, 20);
        $this->harga('2026-07-24', 110, 600, 60, 30);
        $layanan = app(AvenirTerminalFlowService::class);
        $this->assertSame([100.0, 110.0], $layanan->getFlowData('UJIX')['harga']['c']);
        DB::table('stock_prices')->where('date', '2026-07-23')->update(['close' => 101]);
        $this->assertSame([101.0, 110.0], $layanan->getFlowData('UJIX')['harga']['c']);
    }

    public function test_api_menolak_kode_aneh_dan_tidak_tersimpan_di_peramban(): void
    {
        $this->withoutMiddleware();
        $this->broker('2026-12-22', 'AK', [1000, 200, 10, 2, 2, 1]);
        $this->getJson('/api/terminal/flow-sme/UJIX')->assertOk()->assertJsonPath('symbol', 'UJIX')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/terminal/flow-sme/'.rawurlencode("A'B-1"))->assertNotFound();
    }
}
