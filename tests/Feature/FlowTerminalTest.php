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
            foreach (['open', 'high', 'low', 'close', 'volume', 'value', 'foreign_buy', 'foreign_sell', 'foreign_net'] as $k) {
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
        DB::table('stock_prices')->insert(['kode' => 'UJIX', 'date' => $tanggal, 'open' => $tutup, 'high' => $tutup, 'low' => $tutup, 'close' => $tutup, 'volume' => $volume, 'value' => $tutup * $volume, 'foreign_buy' => $beli, 'foreign_sell' => $jual]);
    }

    /** Big money: broker institusi dengan tiket jauh di atas pasar; ritel tidak pernah jadi anggota. */
    public function test_kelompok_big_money_memilih_tiket_besar(): void
    {
        $hari = [];
        foreach (range(1, 28) as $i) {
            $hari[sprintf('2026-11-%02d', $i)] = ['AK' => [9e9, 1e9, 90000.0, 10000.0, 90, 10], 'XL' => [1e9, 9e9, 10000.0, 90000.0, 1000, 9000]];
        }
        $g = AvenirTerminalFlowService::kelompok($hari);
        $kini = end($g);

        $this->assertCount(28, $g);
        $this->assertSame(['AK+'], $kini['kd']);
        $this->assertSame([1, 1, 8000000000, 80000], [$kini['nb'], $kini['np'], $kini['n'], $kini['na']]);
        $this->assertSame(8000000000, $kini['as']);
        $this->assertGreaterThan(0, $kini['w']);
        // sesi baru tidak mengubah sesi lama
        $this->assertSame(array_slice($g, 0, 20), AvenirTerminalFlowService::kelompok(array_slice($hari, 0, 20, true)));
    }

    public function test_pasar_nego_terpisah_dan_satu_baris_per_broker(): void
    {
        $this->broker('2026-12-22', 'AK', [1000, 200, 10, 2, 2, 1]);
        $this->broker('2026-12-22', 'YP', [200, 1000, 2, 10, 1, 2]);
        $this->broker('2026-12-22', 'AK', [9e9, 0, 9e4, 0, 1, 0], 'NG');
        $this->broker('2026-12-22', 'YP', [500, 0, 5, 0, 1, 0], 'TN');
        $this->broker('2026-12-22', 'AK', [1000, 200, 10, 2, 2, 1], 'RG', 'UJIX.JK');
        $r = app(AvenirTerminalFlowService::class)->getFlowData('ujix.jk');

        $this->assertSame('success', $r['status']);
        $this->assertSame(['AK', 'YP'], $r['broker']['kode']);
        $this->assertSame([['2026-12-22', [0, 1000, 200, 10, 2, 2, 1, 1, 200, 1000, 2, 10, 1, 2]]], $r['broker']['hari']);
        $this->assertSame([['2026-12-22', [0, 9000000000, 0, 90000, 0, 1, 0]]], $r['nego']);
        $this->assertSame([['2026-12-22', [1, 500, 0, 5, 0, 1, 0]]], $r['lain']);
        $this->assertSame(['2026-12-22'], array_column($r['grup'], 'd'));
        $this->assertSame(['UBS Sekuritas Indonesia', 'foreign', 'institutional'], ((array) $r['registri'])['AK']);
    }

    /** Hari yang isinya hanya pasar nego atau tunai tetap satu sesi, seperti di Live. */
    public function test_hari_khusus_nego_tetap_satu_sesi(): void
    {
        $this->broker('2026-12-21', 'AK', [1000, 200, 10, 2, 2, 1]);
        $this->broker('2026-12-22', 'YP', [9e9, 0, 9e4, 0, 1, 0], 'NG');
        $this->broker('2026-12-23', 'AK', [1000, 200, 10, 2, 2, 1]);
        $this->harga('2026-12-21', 100, 500);
        $this->harga('2026-12-22', 100, 0);
        $this->harga('2026-12-23', 100, 700);
        $r = app(AvenirTerminalFlowService::class)->getFlowData('UJIX');

        $this->assertSame(['2026-12-21', '2026-12-22', '2026-12-23'], array_column($r['broker']['hari'], 0));
        $this->assertSame(['2026-12-22', []], $r['broker']['hari'][1]);
        $this->assertSame([['2026-12-22', [1, 9000000000, 0, 90000, 0, 1, 0]]], $r['nego']);
        $this->assertSame(['2026-12-21', '2026-12-22', '2026-12-23'], array_column($r['grup'], 'd'));
        $this->assertSame(['2026-12-21', '2026-12-22', '2026-12-23'], $r['harga']['d']);
    }

    /** Satu broker di dua pasar pada hari yang sama: satu label, arahnya dari jumlah keduanya. */
    public function test_label_big_money_menjumlahkan_pasar(): void
    {
        $g = AvenirTerminalFlowService::kelompok(['2026-12-22' => [
            'AK' => [9e9, 0.0, 9e4, 0.0, 1, 0], 'AK NG' => [0.0, 30e9, 0.0, 3e5, 0, 1], 'XL' => [30e9, 9e9, 3e5, 9e4, 30000, 9000],
        ]]);
        $this->assertSame(['AK*-'], $g[0]['kd']);
        $this->assertSame(-21000000000, $g[0]['n']);
    }

    public function test_riwayat_broker_sejak_2023_dan_hari_tanpa_volume_tetap_ikut(): void
    {
        $this->broker('2022-12-30', 'AK', [1000, 200, 10, 2, 2, 1]);
        $this->broker('2023-01-02', 'AK', [1000, 200, 10, 2, 2, 1]);
        $this->broker('2023-01-03', 'AK', [3000, 200, 30, 2, 2, 1]);
        $this->harga('2023-01-02', 1, 1000);
        $this->harga('2023-01-03', 1, 0);
        $r = app(AvenirTerminalFlowService::class)->getFlowData('UJIX');

        $this->assertSame(['2023-01-02', '2023-01-03'], array_column($r['broker']['hari'], 0));
        $this->assertSame(['2023-01-02', '2023-01-03'], $r['harga']['d']);
        $this->assertSame([1000.0, 3000.0], $r['harga']['vol']);
        $this->assertSame([1000.0, 3000.0], $r['harga']['val']);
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
        $this->assertSame([100.0, 110.0, 120.0], $r['harga']['h']);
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
