<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\MacroController;
use App\Models\MacroCalendar;
use App\Models\MacroSeries;
use App\Services\Makro\CatatanTarik;
use App\Services\Makro\Domestik;
use App\Services\Makro\Internasional;
use App\Services\Makro\Simpanan;
use App\Services\Makro\SumberFred;
use App\Services\Makro\SumberResmi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MakroTerhubungTest extends TestCase
{
    use RefreshDatabase;

    private function dasar(): array
    {
        return json_decode(file_get_contents(resource_path('data-makro/domestik.json')), true);
    }

    /** Angka acuan PRD per 2 Desember 2026. Kursnya JISDOR, jadi turunan kurs boleh berbeda tipis. */
    public function test_hitungan_ulang_cocok_dengan_angka_acuan_prd(): void
    {
        $X = $this->dasar();
        $kurs = array_filter(Simpanan::jisdor(), fn ($d) => $d <= '2026-12-02', ARRAY_FILTER_USE_KEY);
        $Y = (new Domestik)->rakit($X, [], $kurs, ['ihsg' => [], 'asing' => []]);

        foreach (['ihsg', 'ihsg_1m', 'ihsg_ytd', 'ihsg_1y', 'ihsg_z', 'ihsg_pct', 'ihsg_vol20', 'ihsg_vol60', 'ihsg_vol1y', 'dd', 'peak', 'peak_d', 'corr_flow', 'flow_ytd', 'real_bi', 'sbn', 'ust', 'spread', 'real_sbn', 'm2', 'cadev'] as $k) {
            $this->assertEquals($X['Q'][$k], $Y['Q'][$k], "Q.{$k}");
        }
        foreach (['bi' => 6, 'base' => 5, 'r1' => 4.5, 'r2' => 5.5] as $k => $v) {
            $this->assertEquals($v, $Y['Q']['taylor'][$k], "Taylor {$k}");
        }
        foreach (['last', 'avg3', 'thr', 'pct', 'n_ep', 'lastk', 'w'] as $k) {
            $this->assertEquals($X['E']['emp'][$k], $Y['E']['emp'][$k], "Tekanan valas {$k}");
        }
        foreach (['hike' => 4, 'cut' => 14, 'hold' => 82] as $k => $v) {
            $this->assertEquals($v, $Y['E']['bi_prob'][$k], "Peluang RDG {$k}");
        }
        $this->assertEquals($X['E']['scen'], $Y['E']['scen']);
        $this->assertEquals($X['E']['quad'], $Y['E']['quad']);
        $this->assertEqualsWithDelta(0.51, $Y['E']['stress']['last'], 0.05);
        $this->assertEqualsWithDelta(18390, $Y['Q']['idr'], 40);
    }

    public function test_rilis_resmi_hanya_menambah_dan_tidak_menimpa_isian_admin(): void
    {
        MacroSeries::create(['series_key' => 'cpi_yoy', 'label' => 'Inflasi', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => '%', 'period_label' => 'Nov 2026', 'as_of_date' => '2026-12-01', 'value' => 9.99, 'source' => 'Isian tim', 'status' => 'manual', 'is_optional' => false]);

        $this->assertGreaterThan(30, Simpanan::sisipkanRilis());
        $jumlah = MacroSeries::count();
        $this->assertSame(0, Simpanan::sisipkanRilis());
        $this->assertSame($jumlah, MacroSeries::count());
        $this->assertSame([9.99], MacroSeries::where('series_key', 'cpi_yoy')->where('period_label', 'Nov 2026')->pluck('value')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(0, MacroSeries::whereNull('value')->orWhereNull('source')->orWhereNull('as_of_date')->count());

        $this->assertFalse(Simpanan::simpan('cpi_yoy', '2026-12-01', 3.01, 'BPS', 'Nov 2026'));
    }

    public function test_data_baru_masuk_ke_hitungan_dan_rdg_berikutnya(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 20:00', 'Asia/Jakarta'));
        Simpanan::sisipkanRilis();
        $Y = Domestik::isi();

        $this->assertEquals(6.25, $Y['Q']['taylor']['bi']);
        $this->assertEquals(3.24, $Y['Q']['real_bi']);
        $this->assertEquals(147.9, $Y['Q']['cadev']);
        $this->assertSame('2026-12-23', $Y['Q']['idr_d']);
        $this->assertSame(['2027-01-19', '2027-01-20'], $Y['E']['bi_prob']['rdg']);
        $this->assertSame(100, (int) round($Y['E']['bi_prob']['hike'] + $Y['E']['bi_prob']['hold'] + $Y['E']['bi_prob']['cut']));
    }

    private function sumber(array $palsu): void
    {
        Http::swap(new Factory);
        Http::fake($palsu + ['*' => Http::response('rusak', 500)]);
    }

    public function test_sumber_resmi_masuk_dan_yang_gagal_tidak_menambah_angka(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 18:00', 'Asia/Jakarta'));
        config(['services.bps.key' => '']);
        $this->sumber([
            '*getSubKursJisdor3*' => Http::response('<Table><jual_subkursasing>18442.0000</jual_subkursasing><tgl_subkursasing>2026-12-23T00:00:00+07:00</tgl_subkursasing></Table>'),
            '*bi-rate.aspx' => Http::response('<table><tr><td>16 Desember 2026</td><td>6,25%</td></tr><tr><td>18 November 2026</td><td>6.00 %</td></tr></table>'),
            '*effr/search.json*' => Http::response(['refRates' => [['effectiveDate' => '2026-12-23', 'type' => 'EFFR', 'percentRate' => 4.14]]]),
            'home.treasury.gov/*' => Http::response('<entry><d:NEW_DATE m:type="Edm.DateTime">2026-12-24T00:00:00</d:NEW_DATE><d:BC_2YEAR m:type="Edm.Double">4.85</d:BC_2YEAR><d:BC_10YEAR m:type="Edm.Double">5.04</d:BC_10YEAR><d:BC_30YEARDISPLAY>0</d:BC_30YEARDISPLAY></entry>'),
            'api.bls.gov/*' => Http::response(['status' => 'REQUEST_SUCCEEDED', 'Results' => ['series' => [
                ['seriesID' => 'CUUR0000SA0', 'data' => [['year' => '2026', 'period' => 'M11', 'value' => '336.12'], ['year' => '2026', 'period' => 'M10', 'value' => '-'], ['year' => '2025', 'period' => 'M11', 'value' => '324.19']]],
                ['seriesID' => 'LNS14000000', 'data' => [['year' => '2026', 'period' => 'M11', 'value' => '4.0']]],
            ]]]),
        ]);
        $h = SumberResmi::tarik();

        $this->assertSame(['JISDOR' => 1, 'BI-Rate' => 2, 'US Treasury' => 3, 'New York Fed' => 1, 'BLS' => 2], array_diff_key($h, ['INDONIA' => 1, 'BPS' => 1]));
        $this->assertStringStartsWith('gagal', $h['INDONIA']);
        $this->assertStringStartsWith('dilewati', $h['BPS']);
        $this->assertSame(0, MacroSeries::whereIn('series_key', ['indonia', 'ust_30y', 'cpi_yoy'])->count());
        $this->assertDatabaseHas('macro_series', ['series_key' => 'us_cpi_yoy', 'period_label' => 'Nov 2026', 'value' => 3.68]);
        $this->assertDatabaseHas('macro_series', ['series_key' => 't10y2y', 'value' => 0.19]);
        $this->assertDatabaseHas('macro_series', ['series_key' => 'bi_rate', 'value' => 6.25, 'previous_value' => 6]);

        // Menarik ulang tidak menggandakan baris, dan angka yang tidak wajar ditolak.
        $n = MacroSeries::count();
        SumberResmi::tarik();
        $this->assertSame($n, MacroSeries::count());
        $this->sumber(['*bi-rate.aspx' => Http::response('<td>17 Desember 2026</td><td>62,50%</td>')]);
        $this->assertStringContainsString('di luar batas wajar', SumberResmi::tarik()['BI-Rate']);
        $this->assertSame($n, MacroSeries::count());
    }

    public function test_bps_dipakai_hanya_bila_cocok_dengan_riwayat_dan_kuncinya_tidak_bocor(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 18:00', 'Asia/Jakarta'));
        config(['services.bps.key' => 'rahasia-uji']);
        $r = Domestik::riwayat(['cpi_yoy' => 'infl'])['cpi_yoy'];
        $isi = function (float $geser) use ($r) {
            return function ($req) use ($r, $geser) {
                preg_match('#/var/(\d+)/th/(\d+)#', $req->url(), $m);
                if ($m[1] !== '2263') {
                    return Http::response(['datacontent' => []]);
                }
                $d = [];
                foreach (range(1, 12) as $b) {
                    $k = sprintf('%04d-%02d', $m[2] + 1900, $b);
                    if (isset($r[$k])) {
                        $d['9999'.$m[1].'0'.$m[2].$b] = $r[$k] + $geser;
                    } elseif ($k === '2026-11') {
                        $d['9999'.$m[1].'0'.$m[2].$b] = 3.01;
                    }
                }

                return Http::response(['vervar' => [['val' => 9999, 'label' => '<b>INDONESIA</b>']], 'turvar' => [['val' => 0]], 'datacontent' => $d]);
            };
        };
        $this->sumber(['webapi.bps.go.id/*' => $isi(1.0)]);
        $this->assertStringStartsWith('gagal', SumberResmi::tarik()['BPS']);
        $this->assertSame(0, MacroSeries::where('series_key', 'cpi_yoy')->count());

        $this->sumber(['webapi.bps.go.id/*' => $isi(0.0)]);
        $h = SumberResmi::tarik();
        $this->assertGreaterThan(0, MacroSeries::where('series_key', 'cpi_yoy')->count(), (string) $h['BPS']);

        $this->sumber([]);
        $this->assertStringNotContainsString('rahasia-uji', SumberResmi::tarik()['BPS']);
    }

    public function test_ihsg_dan_arus_asing_memakai_data_bursa_yang_sudah_dicocokkan(): void
    {
        $bursa = Simpanan::bursa();
        $this->assertSame([], array_filter(array_keys($bursa['ihsg']), fn ($d) => gmdate('N', strtotime("{$d} UTC")) > 5));

        $kosong = ['ihsg' => [], 'asing' => []];
        $kurs = array_filter(Simpanan::jisdor(), fn ($d) => $d <= '2026-12-02', ARRAY_FILTER_USE_KEY);
        $Y = (new Domestik)->rakit(Domestik::denganBursa($this->dasar(), $bursa), [], $kurs, $kosong);
        $arus = $Y['S']['flow'];
        $this->assertEqualsWithDelta(-135.5, end($arus)[1], 0.1);
        $this->assertEqualsWithDelta(-128.3, $Y['Q']['flow_ytd'], 0.1);
        $this->assertEqualsWithDelta(29.1, $Y['Q']['ihsg_vol1y'], 0.1);
        array_walk_recursive($Y, fn ($v, $k) => is_float($v) && $this->assertTrue(is_finite($v), (string) $k));

        // Triliun diubah ke miliar, akhir pekan dibuang, dan yang satuannya tidak bisa dipastikan tidak dipakai.
        $this->assertEquals(
            ['2026-12-03' => -1420, '2026-12-04' => -512, '2026-12-08' => -200, '2026-12-09' => 77],
            Domestik::arusAsing(['2026-12-03' => -1.42, '2026-12-04' => -512, '2026-12-05' => -3, '2026-12-07' => 5.0, '2026-12-08' => 900], ['2026-12-03' => -1390.0, '2026-12-04' => -480.0, '2026-12-08' => -200.0, '2026-12-09' => 77.0]),
        );
    }

    public function test_riwayat_disisipkan_sekali_dan_kurva_memakai_tanggal_tiap_tenor(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 20:00', 'Asia/Jakarta'));
        Simpanan::sisipkanRilis();
        $this->assertGreaterThan(100, Simpanan::sisipkanRiwayat());
        $jumlah = MacroSeries::count();
        $this->assertSame(0, Simpanan::sisipkanRiwayat());
        $this->assertSame($jumlah, MacroSeries::count());

        $c = Domestik::isi()['E']['curve'];
        $this->assertSame([1, 2, 3, 5, 10, 15, 20, 30], $c['ten']);
        $this->assertEquals([7.7, 7.762, 7.99, 8.066, 8.15, 8.12, 8.08, 7.91], $c['now']);
        $this->assertSame(['2026-12-23', '2026-12-23', '2026-12-23', '2026-12-23', '2026-12-23', '2026-12-18', '2026-12-18', '2026-12-21'], $c['tgl']);

        $this->assertEquals(['tgl' => '2026-12-23', 'nilai' => 0.388], $c['selisih']);

        // 10Y yang lebih baru tidak dipasangkan dengan 2Y hari sebelumnya, dan selisih yang sudah lama dikosongkan.
        Simpanan::simpan('sbn_10y', '2026-12-24', 8.3, 'Uji');
        $c = Domestik::isi()['E']['curve'];
        $this->assertEquals([8.3, 7.762], [$c['now'][4], $c['now'][1]]);
        $this->assertEquals(['tgl' => '2026-12-23', 'nilai' => 0.388], $c['selisih']);

        // Tenor yang angkanya sudah lama dikosongkan, tidak diisi dari tenor sebelahnya.
        Simpanan::simpan('sbn_10y', '2027-01-08', 8.2, 'Uji');
        $c = Domestik::isi()['E']['curve'];
        $this->assertNull($c['selisih']);
        $this->assertSame([10], array_values(array_intersect_key($c['ten'], array_filter($c['now'], fn ($v) => $v !== null))));
    }

    public function test_hasil_penarikan_tiap_sumber_dicatat(): void
    {
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-24 18:00', 'Asia/Jakarta'));
        CatatanTarik::simpan(['JISDOR' => 1, 'BPS' => 'dilewati, kunci belum diisi']);
        $this->travelTo(Carbon::parse('2026-12-25 18:00', 'Asia/Jakarta'));
        CatatanTarik::simpan(['JISDOR' => 'gagal: HTTP 500']);
        // Pemasangan versi baru mengosongkan cache, catatannya harus tetap ada
        Cache::flush();

        $h = array_column(CatatanTarik::semua(), null, 'nama');
        $this->assertSame('gagal', $h['JISDOR']['hasil']);
        $this->assertSame(Carbon::parse('2026-12-24 18:00', 'Asia/Jakarta')->timestamp, $h['JISDOR']['sukses']);
        $this->assertSame('dilewati', $h['BPS']['hasil']);
        $this->assertNull($h['BPS']['sukses']);
    }

    public function test_makro_global_memakai_angka_terbaru_dengan_tanggalnya_sendiri(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 22:00', 'Asia/Jakarta'));
        // Tabel kosong: riwayat di berkas tetap tampil dan tidak ada yang rusak.
        $this->assertSame('2026-12-02', Internasional::isi()['D']['asof']);

        MacroSeries::create(['series_key' => 'vix', 'label' => 'VIX', 'region' => 'global', 'frequency' => 'daily', 'unit' => 'pts', 'as_of_date' => '2026-12-24', 'value' => null, 'source' => 'x', 'status' => 'unavailable']);
        $this->assertGreaterThan(200, Simpanan::sisipkanInternasional());
        $this->assertSame(0, Simpanan::sisipkanInternasional());
        $this->assertSame(1, MacroSeries::where('series_key', 'vix')->whereNotNull('value')->count());
        $Y = Internasional::isi();
        $akhir = fn (string $k) => [Domestik::iso(end($Y['seri'][$k])[0]), end($Y['seri'][$k])[1]];
        $this->assertEquals(['2026-12-24', 5.04], $akhir('10Y'));
        $this->assertEquals(['2026-12-22', 86.64], $akhir('WTI'));
        $this->assertEquals(['2026-11-01', 6.2], $akhir('RET'));
        $this->assertEquals(['2026-10-01', 7.74], $akhir('JOL'));
        $this->assertEquals(['2026-12-19', 184.5], $akhir('ICSA4'));
        $this->assertSame('2026-12-24', $Y['D']['asof']);
        $this->assertSame(['2 Des', '24 Des'], [$Y['indeks'][7][5], $Y['indeks'][0][5]]);
        $this->assertSame('Lowongan kerja JOLTS', $Y['rilis'][0][0][0]);
        array_walk_recursive($Y, fn ($v, $k) => is_float($v) && $this->assertTrue(is_finite($v), (string) $k));

        $this->travelTo(Carbon::parse('2027-01-09 08:00', 'Asia/Jakarta'));
        $this->assertSame('CPI', Internasional::isi()['rilis'][0][0][0]);
    }

    public function test_pengangguran_inflasi_inti_dan_jadwal_rilis_disisipkan_sekali(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 23:30', 'Asia/Jakarta'));
        // Tanggal yang sudah diisi orang tidak ditimpa dan tidak digandakan.
        MacroCalendar::create(['region' => 'domestik', 'event_date' => '2027-02-05', 'event_name' => 'Pertumbuhan PDB', 'period_label' => 'Q4 2026', 'source' => 'BPS']);
        Simpanan::sisipkanRilis();
        $this->assertGreaterThan(200, Simpanan::sisipkanPelengkap());
        $this->assertSame(0, Simpanan::sisipkanPelengkap());

        $nilai = fn (string $k) => MacroSeries::where('series_key', $k)->orderBy('as_of_date')->get()->map(fn ($r) => [$r->as_of_date->toDateString(), (float) $r->value, $r->source])->all();
        $this->assertEquals([['2026-10-31', 2.56, 'BPS'], ['2026-11-30', 2.41, 'BPS']], $nilai('core_cpi_yoy'));
        $this->assertEquals([['2026-02-28', 4.68, 'BPS'], ['2026-05-31', 4.65, 'BPS'], ['2026-08-31', 4.75, 'BPS']], $nilai('unemployment_rate'));
        $this->assertSame(['Inflasi 2027-01-04', 'Neraca perdagangan 2027-01-04', 'Pertumbuhan PDB 2027-02-05'], MacroCalendar::where('region', 'domestik')->orderBy('event_date')->orderBy('event_name')->get()->map(fn ($r) => $r->event_name.' '.$r->event_date->toDateString())->all());
        $this->assertSame(2, MacroCalendar::where('source', Simpanan::SUMBER_JADWAL)->count());
        // Baris dari pemasangan sebelumnya ikut ditandai, yang sudah diubah orang tidak.
        MacroCalendar::where('source', Simpanan::SUMBER_JADWAL)->update(['source' => 'BPS, tanggalnya menurut kalender Trading Economics']);
        MacroCalendar::where('event_name', 'Inflasi')->update(['updated_by' => '11111111-1111-4111-8111-111111111111']);
        $this->assertSame(1, Simpanan::tandaiPerkiraan());
        $kunci = array_column(MacroController::manualCatalog(), 'series_key');
        $this->assertContains('core_cpi_yoy', $kunci);
        $this->assertContains('unemployment_rate', $kunci);
    }

    public function test_papan_skor_wti_dihitung_dari_harganya_sendiri(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 22:00', 'Asia/Jakarta'));
        Simpanan::sisipkanInternasional();
        $w = Internasional::isi()['D']['wti'];
        // Penutupan 15 Des 77,73, 20 Nov 87,59, 22 Sep 96,41, dan 31 Des 2025 57,26 dari EIA.
        $this->assertEquals(['2026-12-22', 86.64, 11.5, -1.1, -10.1, 51.3], [$w['date'], $w['last'], $w['d1w'], $w['d1m'], $w['d3m'], $w['ytd']]);
        $this->assertEquals([56.01, 114.58], [$w['lo'], $w['hi']]);

        // Acuan sepekan yang tidak ada harganya dikosongkan, tidak diganti harga yang jauh lebih lama.
        MacroSeries::where('series_key', 'wti')->whereBetween('as_of_date', ['2026-12-03', '2026-12-15'])->delete();
        $this->assertNull(Internasional::isi()['D']['wti']['d1w']);
    }

    public function test_periode_dibaca_dari_tulisannya(): void
    {
        foreach (['Nov 2026', 'november 2026', 'Nop 26', 'Nov-26', '2026-11', '11/2026'] as $l) {
            $this->assertSame('2026-11-30', Simpanan::akhirPeriode('monthly', $l), $l);
        }
        foreach (['3Q26', '3Q 2026', 'Q3 2026', "Q3'26", 'Kuartal III 2026', 'Triwulan 3-2026', 'Sep 2026'] as $l) {
            $this->assertSame('2026-09-30', Simpanan::akhirPeriode('quarterly', $l), $l);
        }
        foreach (['', null, 'terbaru', '5Q26', '13/2026', '2026', '3Q26 revisi'] as $l) {
            $this->assertNull(Simpanan::akhirPeriode('quarterly', $l), (string) $l);
        }
        $this->assertNull(Simpanan::akhirPeriode('monthly', '3Q26'));
        $this->assertNull(Simpanan::akhirPeriode('daily', 'Nov 2026'));
    }

    public function test_seri_bertanggal_sendiri_boleh_di_mana_saja_dalam_periodenya(): void
    {
        $this->assertSame(['Q4 2026', '2026-10-31', null], Simpanan::rapikan('us_sloos', 'quarterly', '4Q26', '2026-10-31'));
        $this->assertSame(['Des 2026', '2026-12-16', null], Simpanan::rapikan('bi_rate', 'monthly', 'Des 2026', '2026-12-16'));
        foreach ([['us_sloos', 'quarterly', '4Q26', '2026-09-30'], ['bi_rate', 'monthly', 'Des 2026', '2026-11-18']] as $x) {
            try {
                Simpanan::rapikan(...$x);
                $this->fail($x[0]);
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('di luar', $e->getMessage());
            }
        }
    }

    public function test_baris_lama_di_tanggal_rilis_jatuh_di_periodenya(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 22:00', 'Asia/Jakarta'));
        $b = fn (array $o) => MacroSeries::create($o + ['label' => 'x', 'region' => 'global', 'frequency' => 'monthly', 'unit' => '%', 'source' => 'Uji', 'status' => 'manual']);
        $b(['series_key' => 'us_gdp_yoy', 'frequency' => 'quarterly', 'period_label' => 'Q3 2026', 'as_of_date' => '2026-12-23', 'value' => 2.31]);
        $b(['series_key' => 'us_cpi_yoy', 'period_label' => 'Nov 2026', 'as_of_date' => '2026-12-10', 'value' => 3.71]);
        $b(['series_key' => 'us_cpi_yoy', 'period_label' => 'Nov 2026', 'as_of_date' => '2026-11-30', 'value' => 3.68, 'status' => 'live']);
        $b(['series_key' => 'bi_rate', 'region' => 'domestik', 'period_label' => 'Des 2026', 'as_of_date' => '2026-12-16', 'value' => 6.25]);
        $b(['series_key' => 'us_sloos', 'frequency' => 'quarterly', 'period_label' => 'Q4 2026', 'as_of_date' => '2026-10-31', 'value' => 1.7, 'status' => 'live']);
        $uji = function () {
            $X = Internasional::isi();
            $S = $X['seri'];
            // SLOOS memakai bulan surveinya, jadi tetap Oktober dan tidak bergeser ke Desember
            $this->assertSame('2026-10', $X['silang']['last']['SLOOS']);
            $this->assertEquals(['2026-10-31', 1.7], [Domestik::iso(end($X['silang']['s']['SLOOS'])[0]), end($X['silang']['s']['SLOOS'])[1]]);
            $this->assertEquals(['2026-07-01', 2.31], [Domestik::iso(end($S['GDP'])[0]), end($S['GDP'])[1]]);
            $this->assertEquals(['2026-11-01', 3.71], [Domestik::iso(end($S['CPI'])[0]), end($S['CPI'])[1]]);
        };
        $uji();
        // Yang periodenya masih kosong dipindah sekali, yang sudah terisi dan BI Rate dibiarkan
        $this->assertSame([1, 0], [Simpanan::rapikanTanggal(), Simpanan::rapikanTanggal()]);
        $this->assertSame('2026-09-30', MacroSeries::where('series_key', 'us_gdp_yoy')->first()->as_of_date->format('Y-m-d'));
        $this->assertStringContainsString('2026-12-23', MacroSeries::where('series_key', 'us_gdp_yoy')->first()->notes);
        $this->assertSame('2026-12-16', MacroSeries::where('series_key', 'bi_rate')->first()->as_of_date->format('Y-m-d'));
        $this->assertSame('2026-10-31', MacroSeries::where('series_key', 'us_sloos')->first()->as_of_date->format('Y-m-d'));
        $this->assertSame(5, MacroSeries::count());
        $uji();
    }

    public function test_indeks_saham_diteruskan_dari_isian_tangan(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 20:00', 'Asia/Jakarta'));
        $this->assertSame([15, 0], [Simpanan::sisipkanIndeks(), Simpanan::sisipkanIndeks()]);
        $awal = Internasional::isi();
        $this->assertEquals([7430.93, 0.71, '24 Des'], array_slice($awal['indeks'][0], 3, 3));
        Simpanan::simpan('idx_spx', '2026-12-28', 7505.24, 'Uji');
        Simpanan::simpan('idx_csi', '2026-12-28', 4100, 'Uji');
        $Y = Internasional::isi();
        $this->assertEquals([7505.24, 1.0, '28 Des'], array_slice($Y['indeks'][0], 3, 3));
        $this->assertEquals([4100, null, '28 Des'], array_slice($Y['indeks'][9], 3, 3));
        $this->assertEqualsWithDelta(9.64, $Y['D']['eq'][0]['ytd'], 0.02);
        $this->assertSame('2026-12-28', $Y['D']['eq'][0]['per']);
    }

    /** Emas, valas, ETF, dan tembaga yang diisi tangan masuk ke Quant Lab hari itu juga, dan ke tabel Aset begitu bulannya selesai. */
    public function test_harga_pasar_yang_diisi_tangan_masuk_ke_quant_lab_dan_tabel_aset(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 20:00', 'Asia/Jakarta'));
        $awal = Internasional::isi();
        $this->assertSame(9, Simpanan::sisipkanPasar());
        $this->assertSame(0, Simpanan::sisipkanPasar());
        $aset = fn (array $Y, string $k) => collect($Y['aset']['rows'])->firstWhere('k', $k);
        $this->assertEquals($awal['aset']['rows'], Internasional::isi()['aset']['rows']);
        $this->assertEquals($awal['silang']['s']['GOLD'], Internasional::isi()['silang']['s']['GOLD']);

        foreach (['gold' => 3801, 'silver' => 45, 'copper' => 15204, 'kre' => 72.891] as $k => $v) {
            Simpanan::simpan($k, '2026-12-31', $v, 'Penerbit Uji');
        }
        $Y = Internasional::isi();
        $this->assertSame([3801.0, '2026-12-31', 'Penerbit Uji'], [end($Y['silang']['s']['GOLD'])[1], $Y['silang']['tgl']['GOLD'], $Y['silang']['sumber']['GOLD']]);
        $this->assertSame(4.0, end($Y['silang']['s']['CUAU'])[1]);
        $this->assertSame('2026-11', $aset($Y, 'GOLD')['m']);
        $this->assertSame(15204.0, end(Domestik::isi()['silang']['s']['CU'])[1]);

        $this->travelTo(Carbon::parse('2027-01-02 08:00', 'Asia/Jakarta'));
        $Y = Internasional::isi();
        $e = $aset($Y, 'GOLD');
        $this->assertSame(['2026-12', 3801.0, 5.0], [$e['m'], $e['v'], $e['m1']]);
        $this->assertNotNull($e['vol']);
        $this->assertCount(13, $Y['aset']['reb']['GOLD']);
        $this->assertEquals(100, $Y['aset']['reb']['GOLD'][0][1]);
        // Riwayat perak cuma 13 bulan, jadi volatilitasnya dikosongkan, tidak memakai angka bulan lalu
        $this->assertSame(['2026-12', null], [$aset($Y, 'SILVER')['m'], $aset($Y, 'SILVER')['vol']]);
        // Tembaga berhenti di Oktober, jadi perubahan satu bulannya tidak bisa dihitung
        $this->assertNull($aset($Y, 'CU')['m1']);
        $this->assertSame('2026-11', $aset($Y, 'BTC')['m']);
        array_walk_recursive($Y, fn ($v, $k) => is_float($v) && $this->assertTrue(is_finite($v), (string) $k));
    }

    public function test_quant_lab_tidak_memasangkan_harga_yang_tanggalnya_berjauhan(): void
    {
        $t = fn (array $m) => array_map(fn ($b, $v) => [Domestik::hari(gmdate('Y-m-t', strtotime($b.'-01 UTC'))), $v], array_keys($m), $m);
        $bulan = array_map(fn ($i) => gmdate('Y-m', strtotime("2025-12-01 +{$i} month UTC")), range(0, 12));
        $a = array_combine($bulan, [...range(1, 12), 100]);
        $L = ['s' => ['A' => $t($a), 'B' => $t(array_combine($bulan, [...range(1, 12), -100]))], 'tgl' => ['A' => '2026-12-02', 'B' => '2026-12-24'], 'ch' => [['a' => 'A', 'b' => 'B', 'lag' => 0, 'd' => null]]];
        $M = $L;
        Domestik::korelasiPasangan($L);
        $this->assertEquals(1.0, $L['ch'][0]['c']);
        $M['tgl']['A'] = '2026-12-23';
        Domestik::korelasiPasangan($M);
        $this->assertLessThan(0, $M['ch'][0]['c']);
    }

    public function test_fred_hanya_dipakai_bila_cocok_dan_kuncinya_tidak_bocor(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 18:00', 'Asia/Jakarta'));
        config(['services.fred.key' => '']);
        $this->assertStringStartsWith('dilewati', SumberFred::tarik(false));

        config(['services.fred.key' => 'rahasia-uji']);
        $klaim = json_decode(file_get_contents(resource_path('data-makro/global.json')), true)['seri']['ICSA'];
        $jawab = fn (float $kali) => function ($r) use ($klaim, $kali) {
            if (! str_contains($r->url(), 'series_id=ICSA')) {
                return Http::response('rusak', 500);
            }
            $o = array_map(fn ($p) => ['date' => Domestik::iso($p[0]), 'value' => (string) ($p[1] * 1000 * $kali)], array_slice($klaim, -10));

            return Http::response(['observations' => [['date' => '2026-12-19', 'value' => '181000'], ['date' => '2026-12-12', 'value' => '.'], ...$o]]);
        };
        $this->sumber(['api.stlouisfed.org/*' => $jawab(2.0)]);
        $this->assertStringContainsString('us_klaim', SumberFred::tarik(false));
        $this->assertSame(0, MacroSeries::count());

        $this->sumber(['api.stlouisfed.org/*' => $jawab(1.0)]);
        $h = SumberFred::tarik(false);
        $this->assertStringNotContainsString('us_klaim', $h);
        $this->assertStringNotContainsString('rahasia-uji', $h);
        $this->assertSame(11, MacroSeries::where('series_key', 'us_klaim')->count());
        $this->assertDatabaseHas('macro_series', ['series_key' => 'us_klaim', 'value' => 181, 'source' => 'Departemen Tenaga Kerja AS lewat FRED (ICSA)']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'VIXCLS'));
    }

    public function test_tradingview_hanya_di_demo_dan_tidak_pernah_menimpa_hari_lain(): void
    {
        Storage::fake('local');
        config(['services.fred.key' => '', 'services.bps.key' => '', 'services.tradingview.makro' => null, 'app.url' => 'https://researchavenir.com']);
        $tarik = function (string $waktu, ?array $jisdor, float $sbn) {
            $this->travelTo(Carbon::parse($waktu, 'Asia/Jakarta'));
            $isi = implode('', array_map(fn ($d) => "<jual_subkursasing>18442.0000</jual_subkursasing><tgl_subkursasing>{$d}T00:00:00+07:00</tgl_subkursasing>", $jisdor ?? []));
            $this->sumber(['*getSubKursJisdor3*' => $jisdor ? Http::response($isi) : Http::response('rusak', 500), 'scanner.tradingview.com/*' => Http::response(['data' => [['s' => 'TVC:ID10Y', 'd' => ['ID10Y', $sbn, 0]], ['s' => 'TVC:ID05Y', 'd' => ['ID05Y', 99, 0]]]])]);
            $this->artisan('macro:sync-daily')->assertSuccessful();

            return MacroSeries::where('series_key', 'sbn_10y')->orderBy('as_of_date')->get()->mapWithKeys(fn ($x) => [$x->as_of_date->format('Y-m-d') => (float) $x->value])->all();
        };
        $this->assertSame([], $tarik('2026-12-28 18:00', ['2026-12-28'], 8.31));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'tradingview'));

        config(['app.url' => 'https://demo.researchavenir.com']);
        $this->assertSame([], $tarik('2026-12-28 12:00', ['2026-12-28'], 8.2), 'pasar belum tutup');
        $satu = ['2026-12-28' => 8.31];
        $this->assertSame($satu, $tarik('2026-12-28 18:00', ['2026-12-28'], 8.31));
        $this->assertSame(0, MacroSeries::where('series_key', 'sbn_5y')->count(), 'di luar batas wajar');
        $this->assertSame($satu, $tarik('2026-12-29 07:30', ['2026-12-28'], 8.4), 'pagi tidak menimpa');
        $this->assertSame($satu, $tarik('2026-12-29 18:00', ['2026-12-28'], 8.51), 'JISDOR telat');
        $dua = $satu + ['2026-12-29' => 8.51];
        $this->assertSame($dua, $tarik('2026-12-30 07:30', ['2026-12-28', '2026-12-29'], 8.51), 'susulan');
        $this->assertSame($dua, $tarik('2027-01-01 18:00', null, 8.6), 'libur dan JISDOR mati');
        $this->assertSame($dua, $tarik('2027-01-01 20:00', ['2026-12-29'], 8.6), 'libur');
        MacroSeries::create(['series_key' => 'sbn_10y', 'label' => 'x', 'region' => 'domestik', 'frequency' => 'daily', 'unit' => '%', 'as_of_date' => '2027-01-04', 'value' => 8.7, 'source' => 'Hasil lelang', 'status' => 'manual']);
        $this->assertSame($dua + ['2027-01-04' => 8.7], $tarik('2027-01-04 18:00', ['2027-01-04'], 8.9), 'isian tangan menang');
    }
}
