<?php

namespace Tests\Feature\Admin\Cms;

use App\Http\Controllers\Admin\MacroController;
use App\Models\MacroCalendar;
use App\Models\MacroSeries;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class MenuMakroTest extends CmsTestCase
{
    private function seri(array $o = []): int
    {
        return DB::table('macro_series')->insertGetId($o + ['series_key' => 'bi_rate', 'label' => 'BI Rate', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => '%', 'period_label' => 'Nov 2026', 'as_of_date' => '2026-11-20', 'value' => 6, 'previous_value' => 6.25, 'source' => 'Bank Indonesia', 'status' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function angka(array $o = []): array
    {
        return $o + ['id' => 'bi_rate', 'nilai' => 5.75, 'lalu' => 6, 'periode' => 'Des 2026', 'tanggal' => '2026-12-18', 'sumber' => 'Bank Indonesia', 'tautan' => 'https://www.bi.go.id/id/statistik/indikator/bi-rate.aspx', 'catatan' => null];
    }

    private function jadwal(array $o = []): array
    {
        return $o + ['wilayah' => 'domestik', 'tanggal' => '2026-12-30', 'jam' => '14:30', 'nama' => 'RDG BI Rate', 'periode' => 'Des 2026', 'dampak' => 'high', 'aktual' => null, 'perkiraan' => '6,00%', 'lalu' => '6,00%', 'sumber' => 'Bank Indonesia'];
    }

    public function test_izin_sama_dengan_halaman_lama(): void
    {
        $this->getJson('/admin/cms/menu/makro')->assertUnauthorized();
        foreach ([$this->admin, $this->tim] as $u) {
            $this->actingAs($u)->getJson('/admin/cms/menu/makro')->assertOk()->assertJsonCount(count(MacroController::manualCatalog()), 'manual');
            $this->actingAs($u)->get('/admin/macro')->assertRedirect(route('admin.dashboard').'#kelola-makro');
            $this->actingAs($u)->get('/admin/macro?lama=1')->assertOk();
        }
        $member = $this->akun('Member', 'subscriber');
        $this->actingAs($member)->getJson('/admin/cms/menu/makro')->assertForbidden();
        $this->lakukan('makro.save', $this->angka(), $member)->assertForbidden();
    }

    /** Angka yang tampil harus baris yang sama dengan halaman lama dan halaman publik */
    public function test_yang_tampil_sama_dengan_halaman_lama_termasuk_baris_aneh(): void
    {
        $this->seri();
        $this->seri(['as_of_date' => '2026-12-18', 'period_label' => 'Des 2026', 'value' => 5.75]);
        $this->seri(['series_key' => 'ikk', 'label' => 'x', 'as_of_date' => null, 'value' => null, 'period_label' => null, 'source' => null, 'status' => 'unavailable', 'created_at' => null, 'updated_at' => null]);
        $this->seri(['series_key' => 'ikk', 'label' => 'x', 'as_of_date' => null, 'value' => 3, 'unit' => 'poin', 'status' => 'manual']);
        foreach (['2026-12-22' => 16200, '2026-12-23' => 16250] as $t => $v) {
            $this->seri(['series_key' => 'usdidr', 'label' => 'USD/IDR', 'frequency' => 'daily', 'as_of_date' => $t, 'value' => $v, 'unit' => 'IDR', 'status' => 'live']);
        }
        $this->seri(['series_key' => 'cds_5y', 'label' => 'CDS', 'frequency' => 'daily', 'as_of_date' => null, 'value' => null, 'status' => 'unavailable', 'is_optional' => true]);
        DB::table('macro_calendar')->insert(['region' => 'global', 'event_date' => '2026-12-31', 'time_wib' => null, 'event_name' => 'NFP', 'impact' => 'aneh', 'source' => '']);

        $lama = $this->actingAs($this->admin)->get('/admin/macro?lama=1')->assertOk()->inertiaProps();
        $baru = $this->getJson('/admin/cms/menu/makro')->assertOk()->json();
        foreach (['manual' => 'manualRows', 'harian' => 'dailyRows'] as $a => $b) {
            $this->assertEqualsCanonicalizing(collect($lama[$b])->map(fn ($x) => [$x['series_key'], $x['label'], (float) $x['value'], (float) $x['previous_value'], (string) $x['source'], $x['unit']])->all(), collect($baru[$a])->map(fn ($x) => [$x['id'], $x['nama'], (float) $x['nilai'], (float) $x['lalu'], $x['sumber'], $x['satuan']])->all(), $a);
        }
        $this->assertSame([16200, 16250], array_column($this->getJson('/admin/cms/menu/makro?riwayat=usdidr')->assertOk()->json('riwayat'), 'nilai'));
        $this->getJson('/admin/cms/menu/makro?riwayat=nggak_ada')->assertOk()->assertJson(['riwayat' => []]);
    }

    public function test_mengisi_angka_menimpa_tanggal_yang_sama_atau_menambah_baris_dan_bisa_dibatalkan(): void
    {
        $id = $this->seri();
        $r = $this->lakukan('makro.save', $this->angka(['periode' => 'Nov 2026', 'tanggal' => '2026-11-20']))->assertOk()->assertJson(['urung' => true])->assertJsonPath('baris.nilai', 5.75);
        $this->assertSame(1, MacroSeries::count());
        $this->assertDatabaseHas('macro_series', ['id' => $id, 'value' => 5.75, 'updated_by' => $this->admin->id, 'status' => 'manual', 'label' => 'BI Rate']);
        $this->lakukan('makro.save.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertDatabaseHas('macro_series', ['id' => $id, 'value' => 6, 'period_label' => 'Nov 2026', 'updated_by' => null]);

        $r = $this->lakukan('makro.save', $this->angka(), $this->tim, 'kunci-makro')->assertOk();
        $this->lakukan('makro.save', $this->angka(), $this->tim, 'kunci-makro')->assertOk()->assertJson(['ref' => $r->json('ref')]);
        $this->assertSame(2, MacroSeries::count());
        $this->lakukan('makro.save.undo', ['ref' => $r->json('ref')], $this->tim)->assertOk();
        $this->assertSame(1, MacroSeries::count());

        // Tanggal yang lebih lama tidak mengganti angka utama
        $this->lakukan('makro.save', $this->angka(['periode' => 'Jan 2026', 'tanggal' => '2026-01-20']))->assertOk()->assertJsonPath('baris.nilai', 6);
        // Nilai kosong berarti belum tersedia
        $this->lakukan('makro.save', $this->angka(['nilai' => null]))->assertOk()->assertJsonPath('baris.status', 'kosong');
        $this->assertDatabaseHas('macro_series', ['period_label' => 'Des 2026', 'value' => null, 'status' => 'unavailable']);
    }

    public function test_bulanan_dan_kuartalan_disimpan_di_periodenya_bukan_di_tanggal_rilis(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-25 12:00', 'Asia/Jakarta'));
        $pdb = fn (array $o = []) => $this->angka($o + ['id' => 'us_gdp_yoy', 'nilai' => 2.3, 'lalu' => 2.4, 'periode' => '3Q26', 'tanggal' => '2026-12-23', 'sumber' => 'US BEA']);
        $r = $this->lakukan('makro.save', $pdb())->assertOk()->assertJsonPath('baris.periode', 'Q3 2026');
        $this->assertDatabaseHas('macro_series', ['series_key' => 'us_gdp_yoy', 'period_label' => 'Q3 2026', 'notes' => 'Rilis 2026-12-23.']);
        $this->assertSame('2026-09-30', MacroSeries::first()->as_of_date->format('Y-m-d'));
        // Revisi periode yang sama menimpa, bukan menambah, dan bisa diurungkan
        $r = $this->lakukan('makro.save', $pdb(['nilai' => 2.5, 'tanggal' => '2026-12-24']))->assertOk();
        $this->assertSame([1, 2.5], [MacroSeries::count(), (float) MacroSeries::first()->value]);
        $this->lakukan('makro.save.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertEquals(2.3, MacroSeries::first()->value);
        // Periode yang belum selesai, rilis sebelum periodenya, dan tulisan yang tidak terbaca ditolak
        foreach ([['periode' => '4Q26'], ['tanggal' => '2026-06-20'], ['periode' => 'terbaru'], ['id' => 'us_cpi_yoy', 'periode' => 'Des 2026'], ['id' => 'bi_rate', 'periode' => 'Nov 2026', 'tanggal' => '2026-12-16']] as $o) {
            $this->lakukan('makro.save', $pdb($o))->assertStatus(409);
        }
        $this->assertSame(1, MacroSeries::count());
        $this->lakukan('makro.save', $pdb(['id' => 'us_cpi_yoy', 'periode' => 'Nov 2026', 'tanggal' => '2026-12-10']))->assertOk();
        $this->assertSame('2026-11-30', MacroSeries::where('series_key', 'us_cpi_yoy')->first()->as_of_date->format('Y-m-d'));
    }

    public function test_isian_angka_diperiksa(): void
    {
        foreach ([['periode' => ''], ['sumber' => ''], ['nilai' => 'abc'], ['tanggal' => 'besok']] as $o) {
            $this->lakukan('makro.save', $this->angka($o))->assertStatus(422);
        }
        $this->lakukan('makro.save', $this->angka(['id' => 'usdidr']))->assertStatus(409);
        $this->assertSame(0, MacroSeries::count());
    }

    public function test_seri_harian_tanpa_sumber_otomatis_diisi_tangan(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-24 10:00', 'Asia/Jakarta'));
        $id = $this->seri(['series_key' => 'sbn_1y', 'label' => 'SBN 1 Tahun', 'frequency' => 'daily', 'as_of_date' => '2026-12-22', 'period_label' => '2026-12-22', 'value' => 7.78, 'status' => 'live']);
        $isi = fn (array $o = []) => $o + ['id' => 'sbn_1y', 'nilai' => 7.7, 'tanggal' => '2026-12-23', 'sumber' => 'Bloomberg', 'tautan' => 'https://contoh.test/sbn', 'catatan' => null];
        foreach ([['nilai' => 77], ['nilai' => null], ['nilai' => 0.7], ['sumber' => ''], ['tanggal' => 'besok']] as $o) {
            $this->lakukan('makro.save', $isi($o))->assertStatus(422);
        }
        // Akhir pekan, tanggal yang belum lewat, dan tahun yang salah ketik ditolak
        foreach (['2026-12-20', '2026-12-28', '1990-01-02'] as $t) {
            $this->lakukan('makro.save', $isi(['tanggal' => $t]))->assertStatus(409);
        }
        $this->assertSame(1, MacroSeries::count());

        $r = $this->lakukan('makro.save', $isi())->assertOk()->assertJsonPath('baris.nilai', 7.7)->assertJsonPath('baris.lalu', 7.78)->assertJsonPath('baris.per', 'daily')->assertJsonPath('baris.batas', [1, 25]);
        $this->assertDatabaseHas('macro_series', ['series_key' => 'sbn_1y', 'value' => 7.7, 'source' => 'Bloomberg', 'status' => 'manual', 'frequency' => 'daily', 'period_label' => '2026-12-23', 'updated_by' => $this->admin->id]);
        $this->lakukan('makro.save.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertSame(1, MacroSeries::count());

        // Tanggal yang sama menimpa, tidak menggandakan
        $this->lakukan('makro.save', $isi(['tanggal' => '2026-12-22', 'nilai' => 7.75]))->assertOk();
        $this->assertSame(1, MacroSeries::count());
        $this->assertDatabaseHas('macro_series', ['id' => $id, 'value' => 7.75]);
        // Seri yang ditarik otomatis tetap tidak bisa diisi dari sini
        $this->lakukan('makro.save', $isi(['id' => 'indonia', 'periode' => 'x']))->assertStatus(409);
        $this->lakukan('makro.save', $isi(['id' => 'sbn_10y', 'nilai' => 8.15]))->assertOk()->assertJsonPath('baris.nilai', 8.15);
    }

    private function satu(string $id, string $per, float $nilai, array $o = []): array
    {
        return $o + ['id' => $id, 'per' => $per, 'nilai' => $nilai, 'sumber' => 'Sumber Uji', 'tautan' => 'https://contoh.test/data'];
    }

    public function test_isi_banyak_seri_diperiksa_dulu_tanpa_menyimpan(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-30 18:00', 'Asia/Jakarta'));
        $this->seri(['series_key' => 'sbn_1y', 'frequency' => 'daily', 'as_of_date' => '2026-12-29', 'period_label' => '2026-12-29', 'value' => 7.66, 'status' => 'live', 'source' => 'Penarik']);
        $member = $this->akun('Member', 'subscriber');
        $alamat = '/admin/cms/menu/makro?'.http_build_query(['periksa' => 'sbn_1y*2026-12-29*7.7*sbn_1y*2026-12-30*9*cpi_yoy*2026-11-30*3.01*emas*2026-12-30*1']);
        $this->actingAs($member)->getJson($alamat)->assertForbidden();
        $r = $this->actingAs($this->tim)->getJson($alamat)->assertOk()->json('periksa');
        $this->assertSame([['otomatis', false], ['baru', true], ['baru', false], ['tolak', false]], array_map(fn ($x) => [$x['st'], $x['loncat']], $r));
        $this->assertSame([7.66, 'Penarik'], [(float) $r[0]['lama'], $r[0]['sumberLama']]);
        $this->assertSame(1, MacroSeries::count());
        $this->assertDatabaseCount('cms_actions', 0);

        $seri = collect($this->getJson('/admin/cms/menu/makro')->assertOk()->json('seri'));
        foreach (['usdidr', 'sbn_30y', 'cds_5y', 'idx_hstech', 'ust_10y', 'us_klaim', 'bi_rate'] as $k) {
            $this->assertCount(1, $seri->where('id', $k), $k);
        }
    }

    public function test_isi_banyak_seri_sekaligus_dan_bisa_diurungkan(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-30 18:00', 'Asia/Jakarta'));
        $harian = fn (string $t, float $v, array $o = []) => $this->seri($o + ['series_key' => 'sbn_1y', 'label' => 'SBN 1 Tahun', 'frequency' => 'daily', 'as_of_date' => $t, 'period_label' => $t, 'value' => $v, 'previous_value' => null, 'status' => 'live', 'source' => 'Penarik']);
        $harian('2026-12-23', 7.70);
        $akhir = $harian('2026-12-30', 7.67, ['previous_value' => 7.70]);
        $semula = DB::table('macro_series')->orderBy('id')->get(['id', 'value', 'previous_value', 'status', 'updated_by', 'source'])->toJson();
        $isi = [$this->satu('sbn_1y', '2026-12-29', 7.66), $this->satu('sbn_1y', '2026-12-28', 7.65), $this->satu('us_klaim', '2026-12-26', 190), $this->satu('cpi_yoy', '2026-11-30', 3.01, ['sumber' => 'BPS', 'catatan' => 'Uji']), $this->satu('sbn_1y', '2026-12-23', 7.70)];

        $this->lakukan('makro.banyak', ['baris' => $isi], $this->akun('Member', 'subscriber'))->assertForbidden();
        $r = $this->lakukan('makro.banyak', ['baris' => $isi], $this->tim)->assertOk()->assertJson(['urung' => true, 'jumlah' => 4]);
        $this->assertSame(6, MacroSeries::count());
        $this->assertDatabaseHas('macro_series', ['series_key' => 'sbn_1y', 'value' => 7.66, 'previous_value' => 7.65, 'source' => 'Sumber Uji', 'status' => 'manual', 'updated_by' => $this->tim->id, 'label' => 'SBN 1 Tahun']);
        $this->assertDatabaseHas('macro_series', ['series_key' => 'cpi_yoy', 'period_label' => 'Nov 2026', 'source' => 'BPS', 'notes' => 'Uji']);
        $this->assertDatabaseHas('macro_series', ['series_key' => 'us_klaim', 'frequency' => 'weekly', 'value' => 190]);
        // Angka otomatis sesudahnya: nilainya tetap, kolom sebelumnya ikut benar
        $this->assertDatabaseHas('macro_series', ['id' => $akhir, 'value' => 7.67, 'previous_value' => 7.66, 'status' => 'live', 'updated_by' => null]);

        $this->lakukan('makro.banyak.undo', ['ref' => $r->json('ref')], $this->tim)->assertOk();
        $this->assertSame($semula, DB::table('macro_series')->orderBy('id')->get(['id', 'value', 'previous_value', 'status', 'updated_by', 'source'])->toJson());
    }

    public function test_isi_banyak_yang_meragukan_harus_dicentang_dan_tidak_tersimpan_separuh(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-30 18:00', 'Asia/Jakarta'));
        $this->seri(['series_key' => 'sbn_1y', 'frequency' => 'daily', 'as_of_date' => '2026-12-29', 'period_label' => '2026-12-29', 'value' => 7.66, 'status' => 'live', 'source' => 'Penarik']);
        $benar = $this->satu('sbn_2y', '2026-12-30', 7.75);
        foreach ([$this->satu('sbn_1y', '2026-12-29', 7.7), $this->satu('sbn_1y', '2026-12-30', 9), $this->satu('sbn_1y', '2026-12-27', 7.7), $this->satu('sbn_1y', '2026-12-30', 77), $this->satu('emas', '2026-12-30', 1)] as $salah) {
            $this->lakukan('makro.banyak', ['baris' => [$benar, $salah]])->assertStatus(409);
        }
        foreach ([[], array_fill(0, 151, $benar), [['sumber' => ''] + $benar], [['tautan' => ''] + $benar], [['nilai' => 'abc'] + $benar]] as $salah) {
            $this->lakukan('makro.banyak', ['baris' => $salah])->assertStatus(422);
        }
        $this->assertSame(1, MacroSeries::count());

        $this->lakukan('makro.banyak', ['baris' => [$this->satu('sbn_1y', '2026-12-29', 7.7, ['yakin' => true]), $this->satu('sbn_1y', '2026-12-30', 9, ['yakin' => true])]])->assertOk();
        $this->assertDatabaseHas('macro_series', ['series_key' => 'sbn_1y', 'value' => 9, 'status' => 'manual']);
        // Sesudah diisi tangan, penarik otomatis tidak menimpanya
        \App\Services\Makro\Simpanan::banyak('sbn_1y', ['2026-12-29' => 7.61, '2026-12-30' => 7.62], 'Penarik');
        $this->assertSame([7.7, 9.0], MacroSeries::where('series_key', 'sbn_1y')->orderBy('as_of_date')->pluck('value')->all());
        // Isian tangan boleh diganti isian tangan
        $this->lakukan('makro.banyak', ['baris' => [$this->satu('sbn_1y', '2026-12-29', 8.9)]])->assertOk();
        $this->assertSame(2, MacroSeries::count());
    }

    public function test_tautan_pengisi_dan_waktunya_tersimpan_dan_riwayatnya_tetap_ada_sesudah_diurungkan(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-30 18:00', 'Asia/Jakarta'));
        foreach (['tidak-lengkap', 'https://contoh.test/x?apikey=abc', 'https://a:b@contoh.test/x'] as $t) {
            $this->lakukan('makro.banyak', ['baris' => [$this->satu('gold', '2026-12-30', 3700, ['tautan' => $t])]])->assertStatus(409);
            $this->lakukan('makro.save', $this->angka(['tautan' => $t]))->assertStatus(409);
        }
        $this->lakukan('makro.save', $this->angka(['tautan' => null]))->assertStatus(422);
        $this->assertSame(0, MacroSeries::count());

        $r = $this->lakukan('makro.banyak', ['baris' => [$this->satu('gold', '2026-12-30', 3700)]], $this->tim)->assertOk();
        $x = collect($this->actingAs($this->tim)->getJson('/admin/cms/menu/makro')->json('harian'))->firstWhere('id', 'gold');
        $this->assertSame(['https://contoh.test/data', $this->tim->name], [$x['tautan'], $x['oleh']]);
        $this->assertNotNull($x['diisi']);
        $this->getJson('/admin/cms/menu/makro?riwayat=gold')->assertOk()->assertJsonPath('riwayat.0.tautan', 'https://contoh.test/data');
        $this->assertDatabaseHas('macro_isian', ['series_key' => 'gold', 'jalur' => 'cms', 'user_id' => $this->tim->id, 'dibatalkan_at' => null]);

        $this->lakukan('makro.banyak.undo', ['ref' => $r->json('ref')], $this->tim)->assertOk();
        $this->assertSame(0, MacroSeries::count());
        $this->assertSame(1, DB::table('macro_isian')->whereNotNull('dibatalkan_at')->count());

        $r = $this->lakukan('makro.save', $this->angka())->assertOk()->assertJsonPath('baris.tautan', $this->angka()['tautan'])->assertJsonPath('baris.oleh', $this->admin->name);
        $this->lakukan('makro.save.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertSame(0, MacroSeries::count());
        // Mengosongkan angka tetap boleh tanpa tautan
        $this->lakukan('makro.save', $this->angka(['nilai' => null, 'tautan' => null]))->assertOk()->assertJsonPath('baris.status', 'kosong');
    }

    public function test_kalender_ditambah_diubah_dan_dihapus(): void
    {
        $this->bolakBalik('makrojadwal.create', $this->jadwal(), 'macro_calendar', ['event_name' => 'RDG BI Rate'], ['impact' => 'high', 'updated_by' => $this->admin->id]);
        $id = $this->lakukan('makrojadwal.create', $this->jadwal())->assertOk()->json('baris.id');
        $this->bolakBalik('makrojadwal.update', $this->jadwal(['id' => $id, 'aktual' => '5,75%']), 'macro_calendar', ['id' => $id], ['actual' => '5,75%']);
        $this->lakukan('makrojadwal.create', $this->jadwal(['nama' => '']))->assertStatus(422);
        $this->lakukan('makrojadwal.update', $this->jadwal(['id' => 999]))->assertStatus(409);
        $this->lakukan('makrojadwal.delete', ['ids' => [$id, 999]])->assertStatus(409);
        $this->assertSame(1, MacroCalendar::count());
        $this->lakukan('makrojadwal.delete', ['ids' => [$id]])->assertOk()->assertJson(['urung' => false]);
        $this->assertSame(0, MacroCalendar::count());
    }

    public function test_tarik_sekarang_jalan_di_belakang_dan_hasilnya_per_sumber(): void
    {
        config(['services.fred.key' => '', 'services.bps.key' => '', 'services.fmp.key' => 'kunci-uji-12345', 'services.data_go_kr.key' => '', 'services.makro.izin' => 'fmp']);
        Storage::fake('local');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-22 18:00', 'Asia/Jakarta'));
        Http::swap(new Factory);
        $kurs = '<Table><jual_subkursasing>18442.0000</jual_subkursasing><tgl_subkursasing>2026-12-22T00:00:00+07:00</tgl_subkursasing></Table>';
        Http::fake(['*getSubKursJisdor3*' => Http::response($kurs), 'financialmodelingprep.com/*' => function ($r) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return $q['symbol'] === '^N225' ? Http::response([['symbol' => '^N225', 'date' => '2026-12-21', 'price' => 60000]]) : Http::response([], $q['symbol'] === '^KS11' ? 402 : 500);
        }, '*' => Http::response([], 500)]);

        $r = $this->lakukan('makro.sync', [], $this->tim)->assertOk()->assertJson(['urung' => false]);
        $this->assertIsInt($r->json('mulai'));
        $h = $this->getJson('/admin/cms/menu/makro?tarik=1')->assertOk()->assertJsonPath('jalan', false)->assertJsonFragment(['nama' => 'JISDOR', 'hasil' => 'berhasil'])->assertJsonFragment(['nama' => 'INDONIA', 'hasil' => 'gagal']);
        $fmp = collect($h->json('tarik'))->firstWhere('nama', 'Financial Modeling Prep');
        $this->assertSame([['idx_ks11'], 1], [$fmp['rinci']['luar'], $fmp['rinci']['masuk']]);
        $this->assertContains('idx_dax', $fmp['rinci']['gagal']);
        $this->assertStringNotContainsString('kunci-uji', $h->getContent());
        $this->assertDatabaseHas('macro_series', ['series_key' => 'usdidr', 'value' => 18442, 'status' => 'live']);
        // Di luar Demo, TradingView mati kecuali dinyalakan
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'tradingview'));

        // Ditekan lagi, juga oleh orang lain: ditolak sampai jedanya lewat
        $this->lakukan('makro.sync')->assertStatus(409);
        $this->travel(6)->minutes();
        $this->lakukan('makro.sync')->assertOk();
    }

    public function test_pilihan_sumber_cuma_buat_admin_dan_menggantikan_env(): void
    {
        config(['services.makro.izin' => 'fmp,djppr']);
        $izin = fn () => \App\Services\Makro\Kesegaran::izin();
        $this->assertSame(['fmp', 'djppr'], $izin());
        $this->actingAs($this->tim)->getJson('/admin/cms/menu/makro')->assertOk()->assertJsonPath('sumber', null);
        $this->lakukan('makro.sumber', ['nyala' => ['phei']], $this->tim)->assertForbidden();
        $this->lakukan('makro.sumber', ['nyala' => ['ngawur']])->assertStatus(422);
        $this->lakukan('makro.sumber', [])->assertStatus(422);
        $this->assertSame(['fmp', 'djppr'], $izin());

        $r = $this->lakukan('makro.sumber', ['nyala' => ['csi', 'phei']])->assertOk()->assertJson(['urung' => true]);
        $this->assertSame(['phei', 'csi'], $izin());
        $this->assertSame(['phei', 'csi'], collect($r->json('sumber'))->where('nyala', true)->pluck('id')->values()->all());
        // Semua dimatikan tetap berarti mati, bukan kembali ke .env
        $this->lakukan('makro.sumber', ['nyala' => []])->assertOk();
        $this->assertSame([], $izin());
    }
}
