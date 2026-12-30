<?php

namespace Tests\Feature;

use App\Models\MacroSeries;
use App\Services\Makro\Internasional;
use App\Services\Makro\Simpanan;
use App\Services\Makro\SumberCsi;
use App\Services\Makro\SumberPhei;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Bentuk halaman dan jawabannya mengikuti yang dibuka 30 Desember 2026. Angkanya karangan, kecuali CSI 300 tanggal 3 Desember. */
class MakroIzinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-12-30 18:00', 'Asia/Jakarta'));
        config(['services.makro.izin' => 'phei,csi', 'services.fmp.key' => '', 'services.data_go_kr.key' => '', 'services.fred.key' => '', 'services.bps.key' => '']);
    }

    private function jawab(array $palsu): void
    {
        Http::swap(new Factory);
        Http::fake($palsu + ['*' => Http::response('rusak', 500)]);
    }

    private function halaman(string $per = '30-Desember-2026', float $geser = 0, int $sampai = 40): string
    {
        $baris = fn (array $t) => '<table><tr><th>Tenor Year</th><th>Today</th><th>Yesterday</th></tr>'.implode('', array_map(fn ($x) => '<tr><td>'.str_replace('.', ',', $x === 0 ? '0.1' : "{$x}.0").'</td><td>'.number_format(7 + $x / 100 + $geser, 4, ',', '').'</td><td>'.number_format(6.9 + $x / 100 + $geser, 4, ',', '').'</td></tr>', $t)).'</table>';

        return '<html><script>var a = "1,0 9,9999 9,9999";</script><h6>Indonesia Government Securities Yield Curve</h6><span>per&nbsp;'.$per.'</span>'.$baris(range(0, 15)).$baris(range(16, $sampai)).'<h6>Corporate</h6><table><tr><td>1,0</td><td>9,1111</td><td>9,2222</td></tr></table></html>';
    }

    private function csi(array $tutup): array
    {
        return ['code' => '200', 'msg' => 'Success', 'data' => array_map(fn ($d, $v) => ['tradeDate' => (string) $d, 'indexCode' => '000300', 'close' => $v], array_keys($tutup), $tutup), 'success' => true];
    }

    /** @return array<string, float> */
    private function isi(string $kunci): array
    {
        return MacroSeries::where('series_key', $kunci)->orderBy('as_of_date')->get()->mapWithKeys(fn ($x) => [$x->as_of_date->format('Y-m-d') => (float) $x->value])->all();
    }

    private function ihsg(string $d): void
    {
        DB::table('market_snapshots')->insert(['symbol_or_metric' => 'IHSG', 'date' => $d, 'value' => 5120.6, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_tanpa_izin_tidak_ada_permintaan(): void
    {
        foreach (['', 'fmp,djppr', 'phe', 'csi300'] as $izin) {
            config(['services.makro.izin' => $izin]);
            $this->jawab([]);
            $this->assertStringStartsWith('dilewati', SumberPhei::tarik());
            $this->assertStringStartsWith('dilewati', SumberCsi::tarik());
            Http::assertNothingSent();
        }
    }

    public function test_phei_mengisi_empat_tenor_dan_hari_sebelumnya(): void
    {
        $this->ihsg('2026-12-29');
        $this->jawab(['www.phei.co.id/*' => Http::response($this->halaman())]);
        $this->assertSame(8, SumberPhei::tarik());
        $this->assertSame(['2026-12-29' => 6.91, '2026-12-30' => 7.01], $this->isi('sbn_1y'));
        $this->assertSame(['2026-12-29' => 7.2, '2026-12-30' => 7.3], $this->isi('sbn_30y'));
        $this->assertSame([], $this->isi('sbn_10y'), 'tenor DJPPR tidak disentuh');
        $this->assertSame('PHEI (IGSYC)', MacroSeries::where('series_key', 'sbn_2y')->value('source'));
        $this->assertSame(0, SumberPhei::tarik());
    }

    public function test_phei_tanpa_hari_bursa_sebelumnya_hanya_mengisi_hari_ini(): void
    {
        $this->jawab(['www.phei.co.id/*' => Http::response($this->halaman())]);
        SumberPhei::tarik();
        $this->assertSame(['2026-12-30'], array_keys($this->isi('sbn_1y')));
    }

    public function test_phei_yang_rusak_atau_melompat_ditolak_utuh(): void
    {
        MacroSeries::create(['series_key' => 'sbn_3y', 'label' => 'SBN 3 Tahun', 'region' => 'domestik', 'frequency' => 'daily', 'unit' => '%', 'period_label' => '2026-12-23', 'as_of_date' => '2026-12-23', 'value' => 7.99, 'source' => 'uji', 'status' => 'live', 'is_optional' => false]);
        foreach ([$this->halaman('31-Desember-2026'), $this->halaman('27-Desember-2026'), $this->halaman(sampai: 20), $this->halaman(geser: 3), '<html>Akses ditolak</html>'] as $html) {
            $this->jawab(['www.phei.co.id/*' => Http::response($html)]);
            $this->artisan('macro:sync-daily')->assertSuccessful();
            $this->assertSame(0, MacroSeries::where('source', 'like', 'PHEI%')->count());
        }
    }

    public function test_csi_mengisi_hari_bolong_dan_sumbernya_disebut(): void
    {
        Simpanan::sisipkanIndeks();
        $this->jawab(['www.csindex.com.cn/*' => Http::response($this->csi(['20261203' => 4059.93, '20261228' => 3890.5, '20261229' => 3910.25, '20261230' => 3950.5]))]);
        $this->assertSame(3, SumberCsi::tarik());
        $this->assertSame(['2026-12-03' => 4059.93, '2026-12-28' => 3890.5, '2026-12-29' => 3910.25, '2026-12-30' => 3950.5], $this->isi('idx_csi'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'startDate=20261121') && str_contains($r->url(), 'endDate=20261230'));
        Cache::flush();
        $x = Internasional::isi();
        $r = collect($x['indeks'])->keyBy(0)['csi'];
        $this->assertSame([3950.5, 1.03, '30 Des', false], [$r[3], $r[4], $r[5], $r[13]]);
        $this->assertSame('CSI 300: China Securities Index.', $x['atribusi']);
    }

    public function test_csi_yang_tidak_cocok_atau_belum_tutup_tidak_masuk(): void
    {
        Simpanan::sisipkanIndeks();
        $this->jawab(['www.csindex.com.cn/*' => Http::response($this->csi(['20261203' => 5000, '20261229' => 5010]))]);
        $this->artisan('macro:sync-daily')->assertSuccessful();
        $this->assertSame(['2026-12-03' => 4059.93], $this->isi('idx_csi'));

        $this->travelTo(Carbon::parse('2026-12-30 14:30', 'Asia/Jakarta'));
        $this->jawab(['www.csindex.com.cn/*' => Http::response($this->csi(['20261229' => 3910.25, '20261230' => 3950.5]))]);
        SumberCsi::tarik();
        $this->assertSame('2026-12-29', array_key_last($this->isi('idx_csi')));
    }
}
