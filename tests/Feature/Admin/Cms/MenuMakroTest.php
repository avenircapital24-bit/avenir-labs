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
        return $o + ['id' => 'bi_rate', 'nilai' => 5.75, 'lalu' => 6, 'periode' => 'Des 2026', 'tanggal' => '2026-12-18', 'sumber' => 'Bank Indonesia', 'catatan' => null];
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
        $isi = fn (array $o = []) => $o + ['id' => 'sbn_1y', 'nilai' => 7.7, 'tanggal' => '2026-12-23', 'sumber' => 'Bloomberg', 'catatan' => null];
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

    public function test_tarik_harian_menghitung_yang_benar_benar_masuk(): void
    {
        config(['services.fred.key' => '', 'services.bps.key' => '']);
        Storage::fake('local');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-22 18:00', 'Asia/Jakarta'));
        Http::swap(new Factory);
        $kurs = '<Table><jual_subkursasing>18442.0000</jual_subkursasing><tgl_subkursasing>2026-12-22T00:00:00+07:00</tgl_subkursasing></Table>';
        Http::fake(['*getSubKursJisdor3*' => Http::sequence()->push('rusak', 500)->push($kurs)->push($kurs), '*' => Http::response([], 500)]);
        $this->lakukan('makro.sync')->assertStatus(409);
        $this->lakukan('makro.sync', [], $this->tim)->assertOk()->assertJson(['masuk' => 1, 'urung' => false])
            ->assertJsonFragment(['nama' => 'JISDOR', 'hasil' => 'berhasil'])->assertJsonFragment(['nama' => 'INDONIA', 'hasil' => 'gagal']);
        // Ditarik ulang di hari yang sama: tidak ada angka baru, tapi tidak dianggap gagal
        $this->lakukan('makro.sync')->assertOk()->assertJson(['masuk' => 0]);
        // Di luar Demo, TradingView mati kecuali dinyalakan
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'tradingview'));
        $this->assertSame(0, MacroSeries::whereIn('series_key', ['sbn_5y', 'sbn_10y'])->count());
        $this->assertDatabaseHas('macro_series', ['series_key' => 'usdidr', 'value' => 18442, 'status' => 'live']);
    }
}
