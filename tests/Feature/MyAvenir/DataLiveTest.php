<?php

namespace Tests\Feature\MyAvenir;

use App\Services\MyAvenir\DataAvenir;
use App\Services\MyAvenir\KuartalAsli;
use App\Services\MyAvenir\PemegangSaham;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Admin\Cms\CmsTestCase;

/** Yang khusus di Live: kuartal hasil taksiran diluruskan, pemegang saham dari snapshot, dan perintah cek semua emiten */
class DataLiveTest extends CmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 11:00:00');
        Storage::fake('public');
        DB::table('master_stocks')->insert(array_map(fn ($k) => ['code' => $k, 'name' => "PT $k"], ['SIDO', 'CCSI', 'SCCO', 'SMAR', 'BBCA', 'KSNG']));
    }

    /** Baris kumulatif seperti laporan IDX: [tahun, kuartal atau 'FY', pendapatan, laba bersih] */
    private function laporan(array $baris, array $o = []): array
    {
        Cache::flush();
        DB::table('emiten_financials')->delete();
        foreach ($baris as $b) {
            [$th, $q, $p, $l] = $b;
            DB::table('emiten_financials')->insert(($b[4] ?? []) + $o + ['kode' => 'SIDO', 'year' => $th, 'quarter' => $q === 'FY' ? 'FY' : "Q$q", 'period' => $q === 'FY' ? "$th" : "Q$q", 'period_type' => $q === 'FY' ? 'Annual' : 'Quarterly', 'currency' => 'IDR', 'unit' => 'billion', 'revenue' => $p, 'net_profit' => $l, 'data_source' => 'excel']);
        }

        return collect(app(DataAvenir::class)->fundamental('SIDO')['kuartal'] ?? [])->mapWithKeys(fn ($x) => [$x['periode'] => [$x['pendapatan'], $x['laba_bersih']]])->all();
    }

    public function test_kuartal_kosong_tidak_diisi_bagi_rata(): void
    {
        // Dua kuartal labanya kosong: di Terminal keduanya terisi (900 - 100) / 2
        $x = $this->laporan([[2025, 1, 1000, 100], [2025, 2, 2100, null], [2025, 3, 3300, null], [2025, 4, 4600, 900]]);
        $this->assertEquals(['1Q25' => [1000, 100], '2Q25' => [1100, null], '3Q25' => [1200, null], '4Q25' => [1300, null]], $x);
        // Cuma satu yang kosong: sisanya pasti
        $x = $this->laporan([[2025, 1, 1000, 100, ['data_source' => 'yfinance_tv']], [2025, 2, 1100, null, ['data_source' => 'yfinance_tv']], [2025, 3, 1200, 300, ['data_source' => 'yfinance_tv']], [2025, 4, 1300, 250, ['data_source' => 'yfinance_tv']], [2025, 'FY', 4600, 900]]);
        $this->assertEquals([1100, 250], $x['2Q25']);
    }

    public function test_kuartal_rugi_dan_angka_kumulatif_diluruskan(): void
    {
        // Sembilan bulan lebih kecil dari enam bulannya, jadi 3Q rugi 40
        $x = $this->laporan([[2026, 1, 1000, 100], [2026, 2, 2100, 220], [2026, 3, 3300, 180]]);
        $this->assertEquals([1200, -40], $x['3Q26']);
        // Rugi sejak awal tahun, dan 4Q dihitung dari sembilan bulannya
        $x = $this->laporan([[2025, 1, 1000, -100], [2025, 2, 2100, -150], [2025, 3, 3300, -120], [2025, 4, 4600, 30]]);
        $this->assertEquals([[1000, -100], [1100, -50], [1200, 30], [1300, 150]], array_values($x));
        // 1Q tidak ada: angka enam bulan tidak boleh terbaca sebagai 2Q
        $x = $this->laporan([[2026, 2, 2100, 220], [2026, 3, 3300, 330]]);
        $this->assertEquals(['3Q26' => [1200, 110]], $x);
    }

    /** Dibandingkan dengan jawaban yang dihitung langsung, untuk banyak susunan laporan sekaligus */
    public function test_semua_susunan_laporan_dihitung_benar_atau_dikosongkan(): void
    {
        mt_srand(7);
        for ($i = 0; $i < 150; $i++) {
            $dolar = $i % 5 === 4;
            $asli = array_map(fn () => mt_rand(-300, 900), range(1, 4));
            [$kum, $baris] = [0, []];
            foreach ($asli as $n => $v) {
                $kum += $v;
                $sendiri = ! $dolar && mt_rand(0, 3) === 0;
                if (mt_rand(0, 5) > 0) {
                    $baris[] = [2025, $n + 1, 1000, mt_rand(0, 4) ? ($sendiri ? $v : $kum) * ($dolar ? 1e6 : 1) : null, ['data_source' => $sendiri ? 'yfinance_tv' : 'excel'] + ($dolar ? ['currency' => 'USD', 'unit' => 'full'] : [])];
                }
            }
            if (mt_rand(0, 1)) {
                $baris[] = [2025, 'FY', 4000, $kum * ($dolar ? 1e6 : 1), $dolar ? ['currency' => 'USD', 'unit' => 'full'] : []];
            }
            foreach ($this->laporan($baris) as $periode => [, $laba]) {
                $harus = $asli[(int) $periode[0] - 1];
                if ($laba !== null && $dolar) { // kursnya beda tiap kuartal, jadi yang diperiksa arah dan besarnya
                    $this->assertEqualsWithDelta($harus * 16.5, $laba, abs($harus) * 3 + $kum * 1.5 + 1, "$i $periode ".json_encode($baris));
                } elseif ($laba !== null) {
                    $this->assertEqualsWithDelta($harus, $laba, 0.05, "$i $periode ".json_encode($baris));
                }
            }
        }
    }

    private function snapshot(array $d, string $tanggal): void
    {
        $id = DB::table('ownership_snapshots')->insertGetId(['period_date' => $tanggal, 'file_path' => $f = "ownership_data/ownership_data_$tanggal.json"]);
        Storage::disk('public')->put($f, json_encode($d));
        Cache::flush();
    }

    /** Berkas Mei 2026 yang asli dipakai sebagai snapshot, karena kolom bergesernya cuma ada di sana */
    public function test_nama_pemegang_yang_bergeser_dikembalikan(): void
    {
        $d = json_decode(file_get_contents(public_path('data/ownership-data.json')), true);
        $kode = ['SIDO', 'CCSI', 'SCCO', 'SMAR', 'BBCA'];
        foreach (['edges', 'changes'] as $k) {
            $d[$k] = array_values(array_filter($d[$k], fn ($x) => in_array($x['ticker'], $kode, true)));
        }
        $this->snapshot(['edges' => $d['edges'], 'changes' => $d['changes']], '2026-05-29');
        $p = app(PemegangSaham::class);
        foreach ($kode as $k) {
            $x = $p->untuk($k);
            $this->assertFalse($x['bergeser'], $k);
            $this->assertSame([], array_filter($x['holders'], PemegangSaham::bergeser(...)), $k);
            $this->assertSame(array_sum(array_column(array_filter($d['edges'], fn ($e) => $e['ticker'] === $k), 'shares')), array_sum(array_column($x['holders'], 's')), $k);
        }
        $this->assertSame(['Hotel Candi Baru' => 23278282442, 'Surono Subekti' => 718313200, 'Industri Jamu Dan Farmasi Sido Muncul' => 564800000, 'Employees Provident Fund Board' => 456088200], array_column($p->untuk('SIDO')['holders'], 's', 'n'));
        $k = app(DataAvenir::class)->kepemilikan('SIDO');
        $this->assertSame(['Hotel Candi Baru', '2026-05-29'], [$k['pemegang'][0]['nama'], $k['tanggal']]);

        // Tanpa catatan pemegang yang keluar, namanya tidak bisa dikembalikan dan tidak ditampilkan
        $this->snapshot(['edges' => $d['edges'], 'changes' => []], '2026-06-30');
        $this->assertSame('Nama pemegang sahamnya salah kolom di berkas kepemilikan terakhir, jadi belum ditampilkan.', app(DataAvenir::class)->kepemilikan('SIDO')['kosong']);
        $this->assertNull(app(DataAvenir::class)->kepemilikan('BBCA')['kosong']);

        // Snapshot terbaru yang menang, dan berkas bawaan tidak pernah dibaca
        $this->snapshot(['edges' => [['ticker' => 'SIDO', 'investor' => 'Pemegang Baru', 'pct' => 70.5, 'shares' => 10, 'classification' => 'Corporate', 'local_foreign' => 'L']]], '2026-11-30');
        $this->assertSame(['Pemegang Baru', 'per 30 Nov 2026'], [($k = app(DataAvenir::class)->kepemilikan('SIDO'))['pemegang'][0]['nama'], $k['per']]);
        $this->assertStringContainsString('belum ada di data Avenir', app(DataAvenir::class)->kepemilikan('KSNG')['kosong']);
    }

    public function test_perintah_cek_semua_emiten_cuma_membaca(): void
    {
        foreach (['2026-12-29', '2026-12-30'] as $t) {
            DB::table('stock_prices')->insert(['kode' => 'SIDO', 'date' => $t, 'open' => 500, 'high' => 505, 'low' => 495, 'close' => 500, 'volume' => 9e6, 'value' => 4.5e9, 'listed_shares' => 1e9, 'source' => 'ringkasan_saham']);
        }
        DB::table('emiten_financials')->insert(['kode' => 'SIDO', 'year' => 2026, 'quarter' => 'Q1', 'period' => 'Q1', 'period_type' => 'Quarterly', 'currency' => 'IDR', 'unit' => 'billion', 'revenue' => 900, 'net_profit' => 90, 'data_source' => 'excel']);
        config(['cache.default' => 'database']);
        $isi = fn () => collect(DB::select("select name from sqlite_master where type = 'table'"))->mapWithKeys(fn ($t) => [$t->name => DB::table($t->name)->count()])->all();
        $semula = $isi();
        $this->assertSame(0, Artisan::call('my-avenir:cek-data'));
        $keluar = Artisan::output();
        $this->assertSame($semula, $isi());
        $this->assertMatchesRegularExpression('/6 emiten, dibaca 2026-12-30/', $keluar);
        $this->assertMatchesRegularExpression('/Harga\s*\|\s*1\s*\|\s*5\s*\|\s*0\s*\|\s*2026-12-30 \(1 emiten\)/', $keluar);
        $this->assertMatchesRegularExpression('/Keuangan\s*\|\s*1\s*\|\s*5\s*\|\s*0\s*\|\s*2026 Q1/', $keluar);
        $this->assertStringContainsString('Harga kosong: BBCA CCSI KSNG SCCO SMAR', $keluar);
        $this->assertMatchesRegularExpression('/Makro: \d+ dari 22 indikator/', $keluar);
        $this->assertStringNotContainsString($this->admin->email, $keluar);

        $this->mock(KuartalAsli::class, fn ($m) => $m->shouldReceive('untuk')->andThrow(new \RuntimeException('uji')));
        $this->assertSame(1, Artisan::call('my-avenir:cek-data', ['--alat' => 'fundamental', '--kode' => 'sido']));
        $this->assertStringContainsString('Keuangan gagal: SIDO', Artisan::output());
    }

    /** Hitungan seluruh pasar terlalu berat untuk diulang di tiap emiten, dan data per emiten tidak boleh menumpuk di ingatan */
    public function test_perintah_cek_menghitung_pasar_sekali_saja(): void
    {
        foreach (['SIDO', 'BBCA', 'SMAR'] as $k) {
            foreach (['2026-12-29', '2026-12-30'] as $t) {
                DB::table('stock_prices')->insert(['kode' => $k, 'date' => $t, 'open' => 500, 'high' => 505, 'low' => 495, 'close' => 500, 'volume' => 9e6, 'value' => 4.5e9, 'listed_shares' => 1e9, 'source' => 'ringkasan_saham']);
            }
        }
        $pasar = [];
        DB::listen(function ($q) use (&$pasar) {
            if (str_contains($q->sql, 'stock_prices') && str_contains($q->sql, 'group by') && ! str_contains($q->sql, 'kode')) {
                $pasar[$q->sql] = ($pasar[$q->sql] ?? 0) + 1;
            }
        });
        $this->assertSame(0, Artisan::call('my-avenir:cek-data', ['--alat' => 'harga,teknikal,flow']));
        $this->assertGreaterThanOrEqual(3, count($pasar));
        $this->assertSame([1], array_values(array_unique($pasar)));
        $this->assertSame([], array_filter(array_keys(Cache::store('array')->getStore()->all()), fn ($k) => preg_match('/SIDO|BBCA|SMAR|SCCO/', $k)));
    }
}
