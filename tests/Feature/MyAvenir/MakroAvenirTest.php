<?php

namespace Tests\Feature\MyAvenir;

use App\Models\MacroSeries;
use App\Models\MyAvenir\Misi;
use App\Models\User;
use App\Services\Makro\Domestik;
use App\Services\Makro\Internasional;
use App\Services\MyAvenir\DataMakro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Feature\Admin\Cms\CmsTestCase;

/** Angka Dashboard Makro di My Avenir: sama dengan halamannya, cuma dibaca, dan cuma untuk admin. */
class MakroAvenirTest extends CmsTestCase
{
    private const API = '/api/my-avenir';

    private string $semula;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 21:30:00');
        config(['my_avenir.aktif' => true]);
        Queue::fake();
        Storage::fake('public');
        DB::table('master_stocks')->insert(['code' => 'SIDO', 'name' => 'Industri Jamu Uji', 'sector' => 'Healthcare']);
        $this->seri('usdidr', '2026-12-28', 18512, 'Sumber Kurs Uji');
        $this->seri('cpi_yoy', '2026-11-30', 3.11, 'BPS, rilis uji', 'monthly', 'Nov 2026');
        $this->semula = $this->isiSitus();
    }

    protected function tearDown(): void
    {
        $this->assertSame($this->semula, $this->isiSitus(), 'My Avenir cuma boleh membaca data makro');
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function isiSitus(): string
    {
        return md5(json_encode(array_map(fn ($t) => DB::table($t)->get(), Schema::hasTable('macro_series') ? ['macro_series', 'macro_calendar', 'market_snapshots'] : [])));
    }

    private function seri(string $k, string $t, ?float $v, string $sumber, string $f = 'daily', ?string $label = null, string $status = 'live'): void
    {
        MacroSeries::create(['series_key' => $k, 'label' => $k, 'region' => 'domestik', 'frequency' => $f, 'unit' => '%', 'period_label' => $label, 'as_of_date' => $t, 'value' => $v, 'source' => $sumber, 'status' => $status, 'is_optional' => false]);
    }

    private function kirim(User $u, string $ke, array $isi = [], string $cara = 'post'): TestResponse
    {
        return $this->actingAs($u)->{$cara.'Json'}(self::API.$ke, $isi);
    }

    /** @return array<string, array> id => baris */
    private function makro(): array
    {
        $x = $this->kirim($this->admin, '/makro', cara: 'get')->assertOk()->json();

        return array_column([...$x['indonesia'], ...$x['global']], null, 'id');
    }

    private function tanya(string $isi, ?string $layar = 'SIDO', ?User $u = null): array
    {
        return last($this->kirim($u ?? $this->admin, '/pesan', ['isi' => $isi, 'kode' => $layar])->assertOk()->json('pesan'));
    }

    public function test_cuma_admin_yang_membaca_makro_dari_sini(): void
    {
        $this->getJson(self::API.'/makro')->assertUnauthorized();
        $this->kirim($this->tim, '/makro', cara: 'get')->assertNotFound();
        $this->kirim($this->admin, '/makro', cara: 'get')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString('BI Rate', $this->tanya('BI Rate berapa?', null, $this->tim)['isi']);

        config(['my_avenir.data_asli' => false]);
        $this->kirim($this->admin, '/makro', cara: 'get')->assertNotFound();
        config(['my_avenir.data_asli' => true, 'my_avenir.aktif' => false]);
        $this->kirim($this->admin, '/makro', cara: 'get')->assertNotFound();
    }

    public function test_angkanya_sama_dengan_halaman_makro_dan_membawa_tanggal_serta_sumber(): void
    {
        $d = Domestik::isi()['S'];
        $g = Internasional::isi()['seri'];
        $x = $this->makro();
        foreach (['bi' => $d['bi'], 'infl' => $d['infl'], 'gdp' => $d['gdp'], 'idr' => $d['idr'], 'sbn' => $d['sbn'], 'flow' => $d['flow'], 'effr' => $g['EFFR'], 'u10' => $g['10Y'], 'usgdp' => $g['GDP'], 'wti' => $g['WTI']] as $id => $deret) {
            $this->assertEquals(last($deret)[1], $x[$id]['nilai'], $id);
            $this->assertEquals(last($deret), last($x[$id]['titik']), $id);
        }
        foreach ($x as $id => $b) {
            $this->assertNull($b['kosong'], $id);
            $this->assertNotEmpty($b['sumber'], $id);
            $this->assertNotEmpty($b['per'], $id);
            $this->assertNotEmpty($b['teks'], $id);
        }

        // Angka dari tabel memakai sumber yang tercatat di barisnya
        $this->assertSame(['18.512', '28 Des 2026', 'Sumber Kurs Uji'], [$x['idr']['teks'], $x['idr']['tanggal'], $x['idr']['sumber']]);
        $this->assertSame(['3,11%', 'Nov 2026', 'BPS, rilis uji'], [$x['infl']['teks'], $x['infl']['tanggal'], $x['infl']['sumber']]);
        // Angka dari berkas riset memakai penerbitnya
        $this->assertSame(['3Q26', 'BPS'], [$x['gdp']['tanggal'], $x['gdp']['sumber']]);
        $this->assertSame(['3Q26', 'Bank Indonesia'], [$x['ca']['tanggal'], $x['ca']['sumber']]);
        $this->assertStringStartsWith('BEI, pasar reguler, dijumlah sejak ', $x['flow']['sumber']);
        $this->assertStringStartsWith('-Rp', $x['flow']['teks']);
        // Pembanding BI Rate itu tingkat sebelumnya, bukan titik sebelumnya di grafik
        $this->assertSame(['6,00%', ['teks' => '5,75%', 'per' => 'sampai 17 Nov 2026']], [$x['bi']['teks'], $x['bi']['lalu']]);
        $this->assertSame('Nov 2026', $x['effr']['tanggal']);
    }

    public function test_sumber_di_tabel_tidak_dipakai_kalau_angkanya_bukan_yang_ditampilkan(): void
    {
        $this->seri('gdp_yoy', '2026-06-30', 9.9, 'Baris lama', 'quarterly', 'Q2 2026');
        $this->seri('cds_5y', '2026-12-24', null, 'Belum terbit', status: 'unavailable');
        $this->semula = $this->isiSitus();
        Cache::flush();
        $x = $this->makro();
        $this->assertSame('BPS', $x['gdp']['sumber']);
        $this->assertNotSame('Belum terbit', $x['cds']['sumber']);
    }

    public function test_yang_gagal_dibaca_ditulis_gagal_bukan_nol(): void
    {
        Cache::flush();
        Schema::rename('macro_series', 'macro_series_hilang');
        try {
            foreach ($this->makro() as $id => $b) {
                $this->assertTrue($b['gagal'], $id);
                $this->assertNull($b['nilai'], $id);
            }
            $this->assertStringContainsString('gagal dibaca', $this->tanya('BI Rate berapa?')['isi']);
        } finally {
            Schema::rename('macro_series_hilang', 'macro_series');
        }
    }

    #[DataProvider('soal')]
    public function test_agent_menjawab_angka_makro(string $isi, string $jawab, ?string $panel): void
    {
        $x = $this->tanya($isi);
        $this->assertStringContainsString($jawab, $x['isi']);
        $this->assertSame($panel, $x['lampiran']['panel'] ?? null);
    }

    public static function soal(): array
    {
        return [
            ['BI Rate berapa?', 'BI Rate 6,00% per 28 Des 2026, sebelumnya 5,75%', 'makro:bi'],
            ['suku bunga sekarang', 'BI Rate 6,00%', 'makro:bi'],
            ['suku bunga the fed berapa', 'Fed funds 3,88%', 'makro:effr'],
            ['inflasi terakhir?', 'Inflasi YoY 3,11% per Nov 2026', 'makro:infl'],
            ['inflasi amerika gimana', 'CPI AS YoY', 'makro:cpi'],
            ['kurs dolar hari ini', 'USD/IDR 18.512 per 28 Des 2026', 'makro:idr'],
            ['IHSG berapa?', 'IHSG 5.435', 'makro:ihsg'],
            ['harga minyak', 'Minyak WTI', 'makro:wti'],
            ['treasury 2 tahun', 'UST 2 tahun', 'makro:u2'],
            ['inflasi inti berapa', 'belum kubaca dari sini', null],
            ['SBN 5 tahun', 'belum kubaca dari sini', null],
            ['pengaruh kurs ke sido?', 'Pengaruhnya ke SIDO tidak kuhitung', 'makro:idr'],
            ['cek pmi', 'PMI manufaktur', 'makro:pmi'],
            ['harga klbb dalam rupiah', 'tidak menemukan emiten KLBB', null],
            ['apa hubungan inflasi dan SIDO?', 'Pengaruhnya ke SIDO tidak kuhitung', 'makro:infl'],
            ['berapa harga SIDO dalam rupiah', 'Harga hariannya belum ada', null],
            ['arus asing SIDO', 'SIDO. Data brokernya belum ada', null],
            ['sebaiknya beli SBN?', 'tidak memberi ajakan', null],
            ['inflasi indonesia', 'Inflasi YoY 3,11%', 'makro:infl'],
            ['suku bunga acuan indonesia berapa', 'BI Rate 6,00%', 'makro:bi'],
            ['pertumbuhan ekonomi indonesia', 'PDB YoY', 'makro:gdp'],
            ['cds indonesia', 'CDS 5 tahun', 'makro:cds'],
            ['makro indonesia', 'Ini angka makro terakhir', null],
            ['pengangguran indonesia', 'belum kubaca dari sini', null],
            ['inflasi inti as', 'CPI inti AS YoY', 'makro:ccpi'],
            ['inflasi inti indonesia', 'belum kubaca dari sini', null],
            ['sbn 2y berapa', 'belum kubaca dari sini', null],
            ['kurs euro', 'belum kubaca dari sini', null],
            ['harga minyak brent', 'belum kubaca dari sini', null],
        ];
    }

    #[DataProviderExternal(DataAvenirTest::class, 'cacheServer')]
    public function test_dibuka_dua_kali_tetap_sama(string $jenis): void
    {
        config(['cache.default' => $jenis, 'cache.stores.file.path' => $folder = sys_get_temp_dir().'/cache-uji-'.uniqid()]);
        foreach (['/api/my-avenir/makro', '/dashboard-makro/data/domestik', '/dashboard-makro/data/global'] as $url) {
            $sekali = $this->actingAs($this->admin)->getJson($url)->assertOk()->getContent();
            $this->assertSame($sekali, $this->getJson($url)->assertOk()->getContent(), $url);
            $this->assertStringNotContainsString('Incomplete', $sekali);
        }
        File::deleteDirectory($folder);
    }

    public function test_pertanyaan_umum_dijawab_kartu(): void
    {
        $x = $this->tanya('Bagaimana makro sekarang?', null);
        $this->assertSame('kartu', $x['lampiran']['jenis']);
        $this->assertNull($x['lampiran']['kode']);
        $this->assertCount(count(DataMakro::RINGKAS), $x['lampiran']['baris']);
        $this->assertSame(['Inflasi YoY', '3,11%', 'BPS, rilis uji, per Nov 2026', 'makro:infl'], $x['lampiran']['baris'][1]);
        $this->assertSame(['makro:infl', 'makro:gdp'], array_column($this->tanya('inflasi dan pdb')['lampiran']['baris'], 3));
    }

    #[DataProvider('kalimatBatas')]
    public function test_batas_makro_terbaca(string $isi, array $pemicu): void
    {
        $this->assertSame($pemicu, $this->tanya($isi)['lampiran']['pemicu'] ?? []);
    }

    public static function kalimatBatas(): array
    {
        return [
            ['Pantau SIDO, kabari kalau rupiah di atas 18.500', ['USD/IDR di atas 18.500']],
            ['Pantau SIDO, kabari kalau BI Rate lebih dari 6,25% atau harga di bawah 450', ['BI Rate di atas 6,25%', 'Harga penutupan di bawah 450']],
            ['kabari kalau inflasi yoy sudah di bawah 2.5 persen', ['Inflasi YoY di bawah 2,5%']],
            ['kabari kalau SBN 10 tahun di atas 8', ['SBN 10 tahun di atas 8%']],
            ['kabari kalau harga minyak di atas 100', ['Minyak WTI di atas US$100']],
            ['Pantau SIDO, kabari kalau harga di bawah 500 rupiah atau di atas 600', ['Harga penutupan di bawah 500', 'Harga penutupan di atas 600']],
            ['pantau sido, kabari kalau minyak wti di atas 100', ['Minyak WTI di atas US$100']],
            ['kabari kalau inflasi naik', []],
            ['kabari kalau inflasi indonesia di atas 4', ['Inflasi YoY di atas 4%']],
            ['kabari kalau treasury 2 tahun di atas 4', ['UST 2 tahun di atas 4%']],
            ['kabari kalau inflasi inti as di atas 3', ['CPI inti AS YoY di atas 3%']],
            ['kabari kalau rupiah di atas 18500 atau di bawah 17000', ['USD/IDR di atas 18.500', 'USD/IDR di bawah 17.000']],
            ['kabari kalau rupiah di atas 18.500 atau harga di bawah 500', ['USD/IDR di atas 18.500', 'Harga penutupan di bawah 500']],
            ['kabari kalau rupiah di atas 18,500', ['USD/IDR di atas 18.500']],
            ['kabari kalau kurs dolar diatas 18,500', ['USD/IDR di atas 18.500']],
            ['kabari kalau IHSG di bawah 5,000', ['IHSG di bawah 5.000']],
            ['kabari kalau BI Rate di atas 6,125', ['BI Rate di atas 6,13%']],
            ['kabari kalau BI Rate di atas 6.125', ['BI Rate di atas 6,13%']],
            ['kabari kalau harga di atas 1,200', ['Harga penutupan di atas 1.200']],
            ['kabari kalau margin kotor turun atau harga di bawah 450', ['Margin kotor turun dibanding kuartal yang sama tahun lalu', 'Harga penutupan di bawah 450']],
        ];
    }

    /** Batas yang tidak terbaca ditanyakan balik, tidak menjadi batas harga saham */
    #[DataProvider('batasTidakTerbaca')]
    public function test_batas_yang_tidak_terbaca_ditanyakan(string $isi, string $harus): void
    {
        $x = $this->tanya($isi);
        $this->assertStringContainsString($harus, $x['isi']);
        $this->assertNull($x['lampiran']['misi_id'] ?? null);
        $this->assertSame(0, Misi::count());
    }

    public static function batasTidakTerbaca(): array
    {
        $makro = fn ($t) => [$t, 'Batas angka makronya belum bisa kubaca'];

        return [
            $makro('Pantau SIDO, kabari kalau SBN 5 tahun di atas 7'),
            $makro('kabari kalau SBN 2Y di atas 7'),
            $makro('kabari kalau harga minyak brent di atas 100'),
            $makro('kabari kalau kurs euro di atas 20.000'),
            $makro('kabari kalau harga di atas 600 atau minyak di atas 100'),
            $makro('kabari kalau harga di bawah 500 atau inflasi naik'),
            $makro('kabari kalau indeks dolar di atas 105'),
            $makro('kabari kalau rupiah melemah'),
            $makro('kabari kalau rupiah di atas 1.8.5'),
            ['kabari kalau RSI di bawah 30', 'Batas angka untuk rsi belum bisa kupantau'],
            ['kabari kalau margin kotor di bawah 50', 'Batas angka untuk margin belum bisa kupantau'],
        ];
    }

    public function test_misi_dengan_batas_makro_dicek_sekali_per_tanggal_data(): void
    {
        $id = $this->tanya('Pantau SIDO, kabari kalau rupiah di atas 18.500 atau BI Rate di atas 7')['lampiran']['misi_id'];
        $this->kirim($this->admin, "/misi/$id", ['status' => 'berjalan'])->assertOk();
        $x = $this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json();
        $alert = collect($x['kejadian'])->where('alert', true)->values();
        $this->assertCount(1, $alert);
        $this->assertSame('USD/IDR 18.512. Batasmu: USD/IDR di atas 18.500', $alert[0]['judul']);
        $this->assertSame(['pemicu', 'makro:idr', 'Sumber Kurs Uji', 'per 28 Des 2026'], array_values(array_intersect_key(array_replace(array_flip(['jenis', 'panel', 'sumber', 'per']), last($x['pesan'])['lampiran']), array_flip(['jenis', 'panel', 'sumber', 'per']))));

        $x = $this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json();
        $this->assertCount(1, collect($x['kejadian'])->where('alert', true));

        // Dua batas makro dengan angka dan tanggal yang sama tetap dua kejadian yang berbeda
        $m = Misi::find($id);
        $m->update(['pemicu' => [['jenis' => 'makro_atas', 'nilai' => 1, 'seri' => 'bi'], ['jenis' => 'makro_atas', 'nilai' => 1, 'seri' => 'idr']]]);
        $x = $this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json();
        $this->assertCount(3, collect($x['kejadian'])->where('alert', true));
    }

    public function test_akun_yang_tidak_lagi_admin_tidak_bisa_mengecek_batas_makro(): void
    {
        $id = $this->tanya('Pantau DEMO, kabari kalau BI Rate di atas 5')['lampiran']['misi_id'];
        $this->kirim($this->admin, "/misi/$id", ['status' => 'berjalan'])->assertOk();
        $this->admin->syncRoles(['tim_internal']);
        $this->kirim($this->admin->fresh(), "/misi/$id/periksa")->assertNotFound();
        $this->assertSame([], $this->kirim($this->admin->fresh(), '/keadaan', cara: 'get')->assertOk()->json('misi'));
    }
}
