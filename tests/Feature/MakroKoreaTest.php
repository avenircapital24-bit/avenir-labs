<?php

namespace Tests\Feature;

use App\Models\MacroSeries;
use App\Services\Makro\Internasional;
use App\Services\Makro\Simpanan;
use App\Services\Makro\SumberIndeks;
use App\Services\Makro\SumberKorea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Bentuk jawabannya menurut dokumentasi portal dan contoh pemakaian yang terbit, bukan rekaman asli. Hanya angka 24 Desember yang sungguhan. */
class MakroKoreaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-12-30 18:00', 'Asia/Jakarta'));
        config(['services.data_go_kr.key' => 'ra%2Bhasia%3D%3D', 'services.fmp.key' => '', 'services.makro.izin' => '']);
    }

    private function jawab(mixed $isi, int $kode = 200): void
    {
        Http::swap(new Factory);
        Http::fake(['apis.data.go.kr/*' => Http::response($isi, $kode), '*' => Http::response('rusak', 500)]);
    }

    private function isiPortal(array $harga, string $kode = '00'): array
    {
        $b = [];
        foreach ($harga as $d => $v) {
            $b[] = ['basDt' => (string) $d, 'idxNm' => '코스피', 'idxCsf' => 'KOSPI시리즈', 'clpr' => (string) $v];
            $b[] = ['basDt' => (string) $d, 'idxNm' => '코스피 200', 'idxCsf' => 'KOSPI시리즈', 'clpr' => '700.1'];
        }

        return ['response' => ['header' => ['resultCode' => $kode, 'resultMsg' => 'x'], 'body' => ['numOfRows' => 400, 'pageNo' => 1, 'totalCount' => count($b), 'items' => ['item' => $b]]]];
    }

    /** @return array<string, float> */
    private function kospi(): array
    {
        return MacroSeries::where('series_key', 'idx_ks11')->orderBy('as_of_date')->get()->mapWithKeys(fn ($x) => [$x->as_of_date->format('Y-m-d') => (float) $x->value])->all();
    }

    public function test_tanpa_kunci_tidak_ada_permintaan(): void
    {
        foreach (['', '  ', null] as $k) {
            config(['services.data_go_kr.key' => $k]);
            $this->jawab([]);
            $this->assertStringStartsWith('dilewati', SumberKorea::tarik());
            Http::assertNothingSent();
        }
    }

    public function test_kospi_terisi_dan_sumbernya_disebut(): void
    {
        Simpanan::sisipkanIndeks();
        $this->assertSame('', Internasional::isi()['atribusi']);
        $this->jawab($this->isiPortal(['20261224' => '5246.43', '20261228' => 5240.1, '20261229' => '5238.44']));
        $this->assertSame(2, SumberKorea::tarik());
        $this->assertSame(['2026-12-24' => 5246.43, '2026-12-28' => 5240.1, '2026-12-29' => 5238.44], $this->kospi());
        Http::assertSent(fn ($r) => $r['serviceKey'] === 'ra+hasia==' && $r['beginBasDt'] === '20261212');

        Cache::flush();
        $x = Internasional::isi();
        $r = collect($x['indeks'])->keyBy(0)['ks11'];
        $this->assertSame([5238.44, '29 Des', false], [$r[3], $r[5], $r[13]]);
        $this->assertStringContainsString('Financial Services Commission Korea', $x['atribusi']);
    }

    public function test_jawaban_rusak_atau_angka_yang_tidak_cocok_tidak_masuk(): void
    {
        Simpanan::sisipkanIndeks();
        $lama = $this->kospi();
        foreach (['<OpenAPI_ServiceResponse/>', $this->isiPortal([]), $this->isiPortal(['20261229' => '5238.44'], '30')] as $isi) {
            $this->jawab($isi);
            $h = SumberKorea::tarik();
            $this->assertStringStartsWith('gagal: ', $h);
            $this->assertStringNotContainsString('hasia', $h);
        }
        $this->jawab($this->isiPortal(['20261224' => '4100', '20261229' => '4120']));
        $this->artisan('macro:sync-daily')->assertSuccessful();
        $this->assertSame($lama, $this->kospi());
    }

    public function test_tidak_menarik_bila_fmp_sudah_mengisi(): void
    {
        Simpanan::banyak('idx_ks11', ['2026-12-29' => 5238.44], SumberIndeks::NAMA.' (^KS11)');
        $this->jawab([]);
        $this->assertStringStartsWith('dilewati', SumberKorea::tarik());
        Http::assertNothingSent();
    }

    public function test_simbol_di_luar_paket_fmp_bukan_kegagalan(): void
    {
        config(['services.fmp.key' => 'k', 'services.makro.izin' => 'fmp']);
        Http::swap(new Factory);
        Http::fake(fn ($r) => str_contains($r->url(), 'GSPC') ? Http::response([['symbol' => '^GSPC', 'date' => '2026-12-29', 'price' => 7393.4]]) : Http::response(['Error Message' => 'paket'], 402));
        $this->assertSame(1, SumberIndeks::tarik());

        Http::swap(new Factory);
        Http::fake(['*' => Http::response([], 402)]);
        $this->assertStringStartsWith('gagal', SumberIndeks::tarik());
    }
}
