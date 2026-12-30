<?php

namespace Tests\Feature;

use App\Models\MacroSeries;
use App\Services\Makro\Internasional;
use App\Services\Makro\Kesegaran;
use App\Services\Makro\Simpanan;
use App\Services\Makro\SumberDjppr;
use App\Services\Makro\SumberFred;
use App\Services\Makro\SumberIndeks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Contoh jawaban di tests/fixtures/makro: bentuknya sama dengan jawaban sumbernya, angka FMP-nya karangan kecuali 24 Desember. */
class MakroOtomatisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Cache::flush();
        $this->travelTo(Carbon::parse('2026-12-30 18:00', 'Asia/Jakarta'));
        config(['services.fred.key' => '', 'services.bps.key' => '', 'services.fmp.key' => 'rahasia-uji', 'services.makro.izin' => 'fmp,djppr', 'app.url' => 'https://researchavenir.com']);
    }

    private function sumber(array $palsu): void
    {
        Http::swap(new Factory);
        Http::fake($palsu + ['*' => Http::response('rusak', 500)]);
    }

    private function contoh(string $nama): string
    {
        return file_get_contents(base_path('tests/fixtures/makro/'.$nama));
    }

    private function fmp(): \Closure
    {
        $isi = json_decode($this->contoh('fmp.json'), true);

        return function ($r) use ($isi) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return isset($isi[$q['symbol']]) ? Http::response($isi[$q['symbol']]) : Http::response(['Error Message' => 'rusak'], 402);
        };
    }

    /** @return array<string, float> */
    private function isi(string $kunci): array
    {
        return MacroSeries::where('series_key', $kunci)->orderBy('as_of_date')->get()->mapWithKeys(fn ($x) => [$x->as_of_date->format('Y-m-d') => (float) $x->value])->all();
    }

    private function pdf(string $teks): string
    {
        $f = new \FPDF('L');
        $f->AddPage();
        $f->SetFont('Arial', '', 7);
        foreach (explode("\n", trim($teks)) as $b) {
            $f->Cell(0, 5, $b, 0, 1);
        }

        return $f->Output('S');
    }

    public function test_tanpa_izin_tidak_ada_yang_ditarik_dan_angka_lama_tetap(): void
    {
        Simpanan::sisipkanIndeks();
        $lama = MacroSeries::count();
        foreach ([['fmp.key' => 'rahasia-uji', 'makro.izin' => ''], ['fmp.key' => '', 'makro.izin' => 'fmp']] as $atur) {
            foreach ($atur as $k => $v) {
                config(["services.{$k}" => $v]);
            }
            $this->sumber([]);
            $this->assertStringStartsWith('dilewati', SumberIndeks::tarik());
            $this->assertStringStartsWith('dilewati', SumberDjppr::tarik());
            Http::assertNothingSent();
        }
        $this->assertSame($lama, MacroSeries::count());
    }

    public function test_indeks_mengisi_hari_bolong_dan_hari_yang_belum_tutup_tidak_masuk(): void
    {
        Simpanan::sisipkanIndeks();
        $this->sumber(['financialmodelingprep.com/*' => $this->fmp()]);
        $h = SumberIndeks::tarik();

        $this->assertStringStartsWith('gagal: ', $h);
        $this->assertStringNotContainsString('idx_spx', $h);
        $this->assertStringNotContainsString('rahasia-uji', $h);
        $this->assertSame(['2026-12-22' => 7318.0, '2026-12-23' => 7378.4, '2026-12-24' => 7430.93, '2026-12-28' => 7420.25, '2026-12-29' => 7390.5], $this->isi('idx_spx'));
        // London baru tutup 23.30 WIB, jadi angka 30 Desember belum dipakai pada pukul 18.00.
        $this->assertSame('2026-12-29', array_key_last($this->isi('idx_ftse')));
        $this->assertEqualsWithDelta(7420.25, MacroSeries::where('series_key', 'idx_spx')->whereDate('as_of_date', '2026-12-29')->value('previous_value'), 0.001);
        $this->assertSame(['2026-12-24' => 60615.39], $this->isi('idx_n225'), 'yang gagal tidak menimpa angka lama');

        $r = collect(Internasional::isi()['indeks'])->keyBy(0);
        $this->assertSame([7390.5, -0.4, '29 Des', false], [$r['spx'][3], $r['spx'][4], $r['spx'][5], $r['spx'][13]]);
        $this->assertSame(['24 Des', true], [$r['n225'][5], $r['n225'][13]]);
    }

    public function test_simbol_yang_keliru_dan_isian_orang(): void
    {
        MacroSeries::create(['series_key' => 'idx_spx', 'label' => 'S&P 500', 'region' => 'global', 'frequency' => 'daily', 'unit' => 'pts', 'period_label' => '2026-12-29', 'as_of_date' => '2026-12-29', 'value' => 7000, 'source' => 'Isian tim', 'status' => 'manual', 'is_optional' => false]);
        $this->sumber(['financialmodelingprep.com/*' => $this->fmp()]);
        SumberIndeks::tarik();
        $this->assertSame(7000.0, $this->isi('idx_spx')['2026-12-29'], 'isian tim tidak ditimpa');

        $this->sumber(['financialmodelingprep.com/*' => Http::response([['symbol' => '^GDAXI', 'date' => '2026-12-23', 'price' => 20000, 'volume' => 0]])]);
        $this->assertStringContainsString('idx_dax', SumberIndeks::tarik());
        $this->assertSame([], $this->isi('idx_dax'));
    }

    public function test_djppr_dari_halaman_sampai_tabel(): void
    {
        MacroSeries::create(['series_key' => 'sbn_10y', 'label' => 'SBN 10 Tahun', 'region' => 'domestik', 'frequency' => 'daily', 'unit' => '%', 'period_label' => '2026-12-23', 'as_of_date' => '2026-12-23', 'value' => 8.15, 'source' => 'ADB AsianBondsOnline', 'status' => 'live', 'is_optional' => false]);
        $palsu = ['*page?url=daftarkuotasi*' => Http::response($this->contoh('djppr-halaman.json')), '*/media/694A892B-*' => Http::response($this->pdf($this->contoh('djppr-sun-2026.txt')))];
        $this->sumber($palsu);
        $this->assertGreaterThan(60, SumberDjppr::tarik());
        $this->assertSame([8.02, 8.09, 8.08, 8.05], array_map(fn ($k) => $this->isi($k)['2026-12-23'], ['sbn_5y', 'sbn_10y', 'sbn_15y', 'sbn_20y']));
        $this->assertSame('DJPPR Kementerian Keuangan', MacroSeries::where('series_key', 'sbn_10y')->whereDate('as_of_date', '2026-12-23')->value('source'));

        $this->sumber($palsu);
        $this->assertSame(0, SumberDjppr::tarik());
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/media/'));
    }

    public function test_djppr_yang_tidak_cocok_dengan_riwayat_ditolak_utuh(): void
    {
        $geser = str_replace(['5 Y 10 Y 15 Y 20 Y'], ['10 Y 5 Y 20 Y 15 Y'], $this->contoh('djppr-sun-2026.txt'));
        $this->sumber(['*page?url=daftarkuotasi*' => Http::response($this->contoh('djppr-halaman.json')), '*/media/*' => Http::response($this->pdf($geser))]);
        $this->artisan('macro:sync-daily')->assertSuccessful();
        $this->assertSame(0, MacroSeries::where('source', 'like', 'DJPPR%')->count());
    }

    public function test_seri_swasta_di_fred_hanya_dengan_izin_pemiliknya(): void
    {
        config(['services.fred.key' => 'kunci', 'services.makro.izin' => 'spdji']);
        $this->sumber(['api.stlouisfed.org/*' => Http::response(['observations' => [['date' => '2026-12-28', 'value' => '7418.97'], ['date' => '2026-12-25', 'value' => '.'], ['date' => '2026-12-24', 'value' => '7430.93']]])]);
        SumberFred::tarik(false);
        $this->assertSame(['2026-12-24', '2026-12-28'], array_keys($this->isi('idx_spx')));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'VIXCLS') || str_contains($r->url(), 'NIKKEI225'));
    }

    public function test_penanda_angka_lama(): void
    {
        $this->assertTrue(Kesegaran::basi('2026-12-24', 'mlq.ai', '2026-12-30'));
        $this->assertFalse(Kesegaran::basi('2026-12-24', 'mlq.ai', '2026-12-29'));
        $this->assertFalse(Kesegaran::basi('2026-12-22', 'EIA lewat FRED (DCOILWTICO)', '2026-12-31'), 'EIA terbit sepekan sekali');
        $this->assertFalse(Kesegaran::basi('2026-12-21', 'EIA', '2027-01-01'), 'terbitnya mundur sehari karena libur');
        $this->assertTrue(Kesegaran::basi('2026-12-22', 'EIA', '2027-01-06'));
        $this->assertFalse(Kesegaran::basi('2026-12-23', 'DJPPR Kementerian Keuangan', '2027-01-01'));
        $imlek = ['2027-02-04', SumberIndeks::NAMA.' (^HSI)', '2027-02-11'];
        $this->assertTrue(Kesegaran::basi(...$imlek));
        $this->assertFalse(Kesegaran::basi(...[...$imlek, [SumberIndeks::NAMA]]), 'sumbernya sehat, jadi bursanya libur');
        $this->assertTrue(Kesegaran::basi('2027-01-20', SumberIndeks::NAMA, '2027-02-11', [SumberIndeks::NAMA]));
    }
}
