<?php

namespace Tests\Feature\MyAvenir;

use App\Services\MyAvenir\AgenAvenir;
use App\Services\MyAvenir\AlatBaca;
use App\Services\MyAvenir\PasarHarian;
use App\Services\MyAvenir\PenjagaJawaban;
use App\Services\MyAvenir\RentangBursa;
use App\Services\MyAvenir\Screening;
use App\Services\Pasar\PemegangBawaan;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Admin\Cms\CmsTestCase;

/** Screening dan alat seluruh pasar. Pasarnya karangan: 12 emiten, 90 sesi sampai Selasa 29 Desember 2026, AI-nya tiruan. */
class ScreeningTest extends CmsTestCase
{
    /** kode => [sektor, harga awal, kenaikan per sesi dalam persen, volume, net asing dalam persen volume, ekuitas Rp B, laba kuartal Rp B] */
    private const EMITEN = [
        'BBCA' => ['Financials', 9000, 0.1, 80e6, 5, 25000, 1400], 'BBRI' => ['Financials', 4000, -0.2, 150e6, -10, 30000, 1500], 'BMRI' => ['Financials', 5000, 0.05, 90e6, 3, 28000, 1300],
        'ADRO' => ['Energy', 2000, 0.3, 60e6, 8, 9000, 500], 'PTBA' => ['Energy', 2500, -0.1, 30e6, -4, 7000, 300], 'TLKM' => ['Infrastructures', 3000, 0.02, 70e6, 2, 15000, 700],
        'SIDO' => ['Healthcare', 500, 0.15, 20e6, 1, 1000, 80], 'UNVR' => ['Consumer Non-Cyclicals', 2000, -0.4, 25e6, -6, 1000, 200], 'GOTO' => ['Technology', 60, 0.1, 900e6, 4, 9000, -100],
        'SEPI' => ['Technology', 100, 0, 1e4, 0, 100, 1], 'STOP' => ['Energy', 300, 0, 20e6, 0, 800, 30], 'BSDE' => ['Properties & Real Estate', 1000, 0.05, 15e6, 1, 6000, 200],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 12:21:00');
        config(['my_avenir.aktif' => true, 'services.openrouter.api_key' => 'kunci-tiruan-untuk-tes', 'proyeksi.min_emiten_aktif' => 5]);
        $this->mock(PemegangBawaan::class, fn ($m) => $m->shouldReceive('untuk')->andReturnNull());
        $sesi = [];
        for ($t = Carbon::parse('2026-08-20'); $t <= Carbon::parse('2026-12-29'); $t = $t->addDay()) {
            if (! $t->isWeekend() && ! in_array($t->toDateString(), ['2026-12-24', '2026-12-25'], true)) {
                $sesi[] = $t->toDateString();
            }
        }
        $baris = $broker = [];
        foreach (self::EMITEN as $k => [$sektor, $harga, $naik, $vol, $asing, $ekuitas, $laba]) {
            DB::table('master_stocks')->insert(['code' => $k, 'name' => "PT $k Uji Tbk", 'sector' => $sektor, 'is_sharia' => in_array($k, ['ADRO', 'TLKM', 'SIDO', 'UNVR'], true)]);
            $saham = $k === 'SEPI' ? 1e9 : round($ekuitas * 1.8e9 / $harga);
            foreach ($sesi as $i => $t) {
                if ($k === 'STOP' && $t > '2026-12-10') {
                    continue; // suspensi
                }
                $c = round($harga * (1 + $naik / 100) ** $i * (1 + (($i * 7) % 5 - 2) / 400), 2);
                $c = $k === 'ADRO' && $t >= '2026-12-28' ? round($c * 1.06, 2) : $c; // melonjak Senin 28 Desember
                $c = $k === 'UNVR' && $t === '2026-12-29' ? round($c * 0.94, 2) : $c; // jatuh Selasa 29 Desember
                $v = $vol * (1 + ($i % 7) / 50) * ($k === 'ADRO' && $t >= '2026-12-28' ? 3 : 1);
                $baris[] = ['kode' => $k, 'date' => $t, 'open' => $c, 'high' => $c * 1.004, 'low' => $c * 0.996, 'close' => $c, 'volume' => $v, 'value' => $v * $c, 'foreign_net' => $v * $asing / 100, 'listed_shares' => $saham, 'source' => 'ringkasan_saham'];
                if ($t >= '2026-12-15') {
                    foreach (['YP' => 3, 'BK' => 2, 'CC' => -1, 'PD' => -4] as $b => $n) {
                        $broker[] = ['kode' => $k, 'date' => $t, 'market' => 'RG', 'broker_code' => $b, 'buy_value' => 5e9 + max(0, $n * ($k === 'ADRO' ? 9 : 1)) * 1e9, 'sell_value' => 5e9 + max(0, -$n) * 1e9];
                    }
                }
            }
            foreach ([2025, 2026] as $y) {
                foreach (range(1, $y === 2026 ? 3 : 4) as $q) {
                    $l = $laba * ($y === 2026 ? 1.25 : 1) * $q * 1e9;
                    DB::table('emiten_financials')->insert(['kode' => $k, 'year' => $y, 'quarter' => "Q$q", 'period' => "$y Q$q", 'period_type' => 'Quarterly', 'currency' => 'IDR', 'unit' => 'full', 'revenue' => abs($l) * 4, 'gross_profit' => abs($l) * 2, 'net_profit' => $l, 'net_profit_parent' => $l,
                        'total_assets' => $ekuitas * 2e9, 'total_liabilities' => $ekuitas * 1e9, 'total_equity' => $ekuitas * 1e9, 'eps' => $l / $saham, 'data_source' => 'excel']);
                }
            }
        }
        foreach (array_chunk($baris, 60) as $x) {
            DB::table('stock_prices')->insert($x);
        }
        foreach (array_chunk($broker, 60) as $x) {
            DB::table('broker_summaries')->insert($x);
        }
        foreach (['2026-12-23' => 7000, '2026-12-28' => 7070, '2026-12-29' => 7100] as $t => $v) {
            DB::table('market_snapshots')->insert(['date' => $t, 'symbol_or_metric' => 'IHSG', 'value' => $v]);
        }
        DB::table('news')->insert(['title' => 'BBRI membuka cabang uji', 'slug' => 'bbri-cabang-uji', 'source' => 'Media Uji', 'published_at' => '2026-12-29', 'status' => 'published']);
        DB::table('news')->insert(['title' => 'BBRI masih draf', 'slug' => 'bbri-draf', 'source' => 'Media Uji', 'published_at' => '2026-12-29', 'status' => 'draft']);
        DB::table('macro_calendar')->insert(['event_date' => '2027-01-04', 'time_wib' => '11.00', 'event_name' => 'Inflasi', 'period_label' => 'Des 2026', 'source' => 'BPS']);
        DB::table('watchlists')->insert(['user_id' => $this->admin->id, 'ticker_id' => DB::table('tickers')->insertGetId(['symbol' => 'SIDO', 'company_name' => 'PT SIDO Uji Tbk'])]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function alat(string $nama, array $x = []): array
    {
        $r = [];

        return app(AlatBaca::class)->jalankan($this->admin, $nama, $x, $r, new PenjagaJawaban);
    }

    private static function kode(array $h): array
    {
        return array_column($h['emiten'], 'kode');
    }

    public static function waktu(): array
    {
        // Sekarang Rabu 30 Desember 2026, data terakhir Selasa. 24 dan 25 Desember libur.
        return [
            ['', '2026-12-29', '2026-12-29', false], ['Senin kemarin', '2026-12-28', '2026-12-28', false], ['hari Senin', '2026-12-28', '2026-12-28', false], ['Rabu kemarin', '2026-12-23', '2026-12-23', false], ['kemarin', '2026-12-29', '2026-12-29', false],
            ['hari ini', '2026-12-29', '2026-12-29', true], ['minggu lalu', '2026-12-21', '2026-12-23', false], ['minggu ini', '2026-12-28', '2026-12-29', false], ['Jumat minggu lalu', '2026-12-23', '2026-12-23', true], ['25 Desember', '2026-12-23', '2026-12-23', true],
            ['Sabtu kemarin', '2026-12-23', '2026-12-23', true], ['3 hari terakhir', '2026-12-23', '2026-12-29', false], ['seminggu terakhir', '2026-12-28', '2026-12-29', false], ['bulan lalu', '2026-11-02', '2026-11-30', false], ['2026-12-21', '2026-12-21', '2026-12-21', false], ['2026-12-32', '2026-12-29', '2026-12-29', true],
            ['November', '2026-11-02', '2026-11-30', false], ['entah kapan', '2026-12-29', '2026-12-29', true], ['sejak awal tahun', '2026-08-20', '2026-12-29', true],
            // Rentang (EE257)
            ['1 Desember sampai 15 Desember', '2026-12-01', '2026-12-15', false], ['dari 1 sampai 15 Desember', '2026-12-01', '2026-12-15', false], ['1-15 Desember', '2026-12-01', '2026-12-15', false], ['1-12 Des 2026', '2026-12-01', '2026-12-11', false],
            ['antara 21 dan 23 Desember', '2026-12-21', '2026-12-23', false], ['Senin sampai Rabu minggu lalu', '2026-12-21', '2026-12-23', false], ['Senin sampai Rabu', '2026-12-28', '2026-12-29', false], ['Jumat sampai Senin', '2026-12-28', '2026-12-28', false], ['Oktober sampai November', '2026-10-01', '2026-11-30', false],
            ['1 Desember hingga hari ini', '2026-12-01', '2026-12-29', false], ['sejak 1 Desember', '2026-12-01', '2026-12-29', false], ['sejak Senin', '2026-12-28', '2026-12-29', false], ['28 November s/d 2 Desember', '2026-11-30', '2026-12-02', false], ['1/12 sampai 15/12', '2026-12-01', '2026-12-15', false],
            ['tanggal 7 sampai tanggal 9 Desember', '2026-12-07', '2026-12-09', false], ['7 Desember sampai 9', '2026-12-07', '2026-12-09', false], ['28 Desember sampai 5 Januari', '2026-12-28', '2026-12-29', true], ['September 2026 sampai Oktober 2026', '2026-09-01', '2026-10-30', false], ['1 sampai 15 Desember 2025', '2026-08-20', '2026-08-20', true],
            ['dua minggu lalu sampai Senin', '2026-12-17', '2026-12-29', true], ['sejak minggu lalu', '2026-12-21', '2026-12-29', false],
            // Nama bulan harus utuh atau singkatan baku
            ['gimana kondisi market', '2026-12-29', '2026-12-29', true], ['jangan yang gorengan', '2026-12-29', '2026-12-29', true], ['saham apa yang sepi', '2026-12-29', '2026-12-29', true], ['decent junk maybe', '2026-12-29', '2026-12-29', true], ['Okt', '2026-10-01', '2026-10-30', false], ['5 Sept', '2026-09-04', '2026-09-04', true],
            // Yang belum terjadi
            ['Senin depan', '2026-12-28', '2026-12-28', true], ['minggu depan', '2026-12-29', '2026-12-29', true], ['besok', '2026-12-29', '2026-12-29', true],
            // Angka lain bukan tanggal
            ['PER antara 5 dan 10', '2026-12-29', '2026-12-29', true], ['volume naik 2 sampai 3 kali kemarin', '2026-12-29', '2026-12-29', false],
        ];
    }

    #[DataProvider('waktu')]
    public function test_waktu_dibaca_menurut_hari_bursa(string $teks, string $dari, string $sampai, bool $catatan): void
    {
        $r = app(RentangBursa::class)->baca($teks);
        $this->assertSame([$dari, $sampai, $catatan], [$r['dari'], $r['sampai'], $r['catatan'] !== null], $teks);
    }

    public function test_senin_kemarin_menemukan_yang_melonjak_dan_kriterianya_ditulis(): void
    {
        $h = $this->alat('screening', ['periode' => 'hari Senin kemarin']);
        $this->assertSame('Senin, 28 Des 2026', $h['tanggal']);
        $this->assertContains('ADRO', self::kode($h));
        $this->assertStringContainsString('rata-rata transaksi 20 sesi minimal Rp1 B', $h['kriteria']);
        foreach (['gaya' => 'teraktif', 'saringan' => 'harga > 0'] as $k => $v) {
            $semua = self::kode($this->alat('screening', [$k => $v, 'jumlah' => '99']));
            $this->assertNotContains('SEPI', $semua, 'nyaris tidak ditransaksikan');
            $this->assertNotContains('STOP', $semua, 'suspensi');
            $this->assertCount(10, $semua);
        }
    }

    public function test_angkanya_sama_dengan_hitungan_langsung(): void
    {
        $t = app(PasarHarian::class)->tabel('2026-12-28', '2026-12-29')['emiten'];
        foreach (['ADRO', 'BBRI', 'GOTO'] as $k) {
            $x = DB::table('stock_prices')->where('kode', $k)->orderBy('date')->get();
            [$akhir, $lalu, $dua] = [$x->last(), $x[$x->count() - 3], $x->slice(-2)];
            $this->assertEqualsWithDelta(round(($akhir->close / $lalu->close - 1) * 100, 2), $t[$k]['ubah'], 0.001);
            $this->assertEqualsWithDelta($dua->avg('value'), $t[$k]['nilai'], 1);
            $this->assertEqualsWithDelta($dua->sum(fn ($r) => $r->foreign_net * $r->close), $t[$k]['asing'], 1, 'net asing dalam rupiah, bukan lembar');
            $this->assertEqualsWithDelta($dua->avg('volume') / $x->slice(-22, 20)->avg('volume'), $t[$k]['volume_x'], 0.006);
        }
        // Laba empat kuartal: 4Q25 ditambah tiga kuartal 2026 yang 25% lebih besar
        $r = $this->alat('rasio', ['kode' => 'BBCA']);
        $kap = DB::table('stock_prices')->where('kode', 'BBCA')->orderByDesc('date')->first();
        $laba = 1400 * (1 + 3 * 1.25);
        $this->assertSame(Screening::tulis('per', round($kap->close * $kap->listed_shares / 1e9 / $laba, 1)), $r['PER']);
        $this->assertSame(Screening::tulis('roe', round($laba / 25000 * 100, 1)), $r['ROE']);
        $this->assertSame('+25%', $r['laba_yoy']);
        $this->assertArrayNotHasKey('PER', $this->alat('rasio', ['kode' => 'GOTO']), 'laba minus tidak punya PER');
    }

    public function test_kriteria_sendiri_dibaca_dan_yang_tidak_terbaca_disebut(): void
    {
        $this->assertSame([[['per', '<', 15.0], ['roe', '>=', 12.5], ['harga', '>', 'ma20'], ['nilai', '>', 10e9], ['asing', '>', 5e9], ['macd', '>', 0.0], ['breakout', '=', 1.0]], ['warna = biru']], Screening::baca('PER < 15; roe >= 12,5%; harga > MA 20; nilai transaksi > 10; net asing > 5 miliar; macd positif; breakout; warna = biru'));
        $h = $this->alat('screening', ['saringan' => 'per < 15 dan roe > 10; bulan purnama', 'sektor' => 'perbankan', 'urut' => 'roe terbesar']);
        $this->assertSame(['BBCA', 'BBRI', 'BMRI'], collect(self::kode($h))->sort()->values()->all());
        $this->assertStringContainsString('bulan purnama', $h['catatan']);
        $this->assertStringContainsString('PER di bawah 15x, ROE di atas 10%, sektor Keuangan', $h['kriteria']);
        $this->assertStringContainsString('jadi dipakai 45 emiten', $this->alat('screening', ['gaya' => 'turun', 'indeks' => 'LQ45'])['catatan']);
        $this->assertStringContainsString('Tidak ada emiten', $this->alat('screening', ['saringan' => 'per < 0,1'])['tidak_ada_yang_lolos']);
    }

    /** pertanyaan, bisa dijawab alat lama?, alat yang masuk akal sekarang (null: datanya memang tidak ada), isiannya */
    public static function pertanyaan(): array
    {
        return [
            ['Coba screening saham menarik hari Senin kemarin', false, 'screening', ['periode' => 'Senin kemarin']], ['Coba salah tener', false, 'screening', []], ['Saham apa yang menarik hari ini?', false, 'screening', []], ['Rekomendasi saham buat besok dong', false, 'screening', []],
            ['Top gainer hari ini', false, 'screening', ['gaya' => 'naik']], ['Top loser kemarin', false, 'screening', ['gaya' => 'turun', 'periode' => 'kemarin']], ['Saham yang volumenya melonjak', false, 'screening', ['gaya' => 'volume']], ['Asing borong saham apa minggu ini?', false, 'screening', ['gaya' => 'asing_beli', 'periode' => 'minggu ini']],
            ['Asing jual apa kemarin?', false, 'screening', ['gaya' => 'asing_jual', 'periode' => 'kemarin']], ['Bandar lagi akumulasi apa?', false, 'screening', ['gaya' => 'broker_beli']], ['Ada saham breakout nggak?', false, 'screening', ['gaya' => 'breakout']], ['Saham yang RSI-nya di bawah 40', false, 'screening', ['saringan' => 'rsi < 40']],
            ['Saham bank yang PER-nya di bawah 15', false, 'screening', ['saringan' => 'per < 15', 'sektor' => 'bank']], ['ROE di atas 15 dan PBV di bawah 3', false, 'screening', ['saringan' => 'roe > 15; pbv < 3']], ['Emiten yang labanya tumbuh di atas 20 persen', false, 'screening', ['saringan' => 'laba_yoy > 20']],
            ['Saham syariah yang lagi uptrend', false, 'screening', ['gaya' => 'tren_naik', 'indeks' => 'syariah']], ['Saham LQ45 yang paling turun sebulan terakhir', false, 'screening', ['gaya' => 'turun', 'indeks' => 'LQ45', 'periode' => '1 bulan']], ['Saham paling ramai ditransaksikan', false, 'screening', ['gaya' => 'teraktif']],
            ['Gimana market hari ini?', false, 'pasar', []], ['Berapa saham yang naik dan turun kemarin?', false, 'pasar', ['periode' => 'kemarin']], ['Sektor apa yang paling kuat minggu lalu?', false, 'sektor', ['periode' => 'minggu lalu']], ['Sektor energi gimana sebulan ini?', false, 'sektor', ['sektor' => 'energi', 'periode' => '1 bulan']],
            ['Broker apa yang paling banyak beli BBCA?', false, 'broker', ['kode' => 'BBCA']], ['YP lagi beli apa?', false, 'broker', ['broker' => 'YP']], ['Broker mana yang paling banyak net buy hari ini?', false, 'broker', []], ['Bandingkan BBCA, BBRI, sama BMRI', true, 'bandingkan', ['kode_emiten' => 'BBCA, BBRI, BMRI']],
            ['PER BBCA berapa?', false, 'rasio', ['kode' => 'BBCA']], ['PBV BBRI dibanding bank lain?', false, 'rasio', ['kode' => 'BBRI']], ['ADRO sudah naik berapa persen tiga bulan ini?', false, 'kinerja_harga', ['kode' => 'ADRO', 'periode' => '3 bulan']], ['Harga tertinggi BBCA sebulan terakhir', false, 'kinerja_harga', ['kode' => 'BBCA', 'periode' => '1 bulan']],
            ['Harga BBCA tanggal 21 Desember', false, 'kinerja_harga', ['kode' => 'BBCA', 'periode' => '21 Desember']], ['Berita terbaru BBRI', false, 'berita', ['kode' => 'BBRI']], ['Ada berita apa hari ini?', false, 'berita', []], ['Minggu depan ada rilis data apa?', false, 'kalender', []], ['ADRO bergerak di bidang apa?', false, 'profil', ['kode' => 'ADRO']],
            ['Harga BBCA sekarang', true, 'teknikal', ['kode' => 'BBCA']], ['Laba BBCA kuartal terakhir', true, 'keuangan', ['kode' => 'BBCA']], ['RSI BBRI berapa?', true, 'teknikal', ['kode' => 'BBRI']], ['BI Rate sekarang berapa?', true, 'makro', []], ['Watchlist-ku gimana?', true, 'watchlist', []],
            ['Kapan BBCA bagi dividen?', false, null, []], ['Beta ADRO berapa?', false, null, []],
        ];
    }

    /** Model tiruannya memilih alat yang masuk akal. Yang diuji: alatnya ada, isinya keluar, dan kalimat dari isinya tidak dibuang pemeriksa. */
    public function test_empat_puluh_dua_pertanyaan_sehari_hari(): void
    {
        [$sebelum, $sesudah, $kosong] = [0, 0, []];
        foreach (self::pertanyaan() as [$tanya, $lama, $alat, $x]) {
            $sebelum += $lama ? 0 : 1;
            $h = $alat ? $this->alat($alat, $x) : ['tidak_ada' => 'memang tidak ada datanya'];
            if (isset($h['tidak_ada'])) {
                $sesudah++;
                $kosong[] = $tanya;

                continue;
            }
            $this->assertArrayNotHasKey('tidak_ada_yang_lolos', $h, $tanya);
            $p = new PenjagaJawaban;
            $p->sahkan($tanya, false);
            $p->sahkan(json_encode($h, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            foreach ($this->kalimat($alat, $h) as $k) {
                $this->assertSame($k, $p->alirkan($k.' ').$p->akhiri() === $k.' ' ? $k : 'dibuang', "$tanya: $k");
            }
        }
        $this->assertSame(['Kapan BBCA bagi dividen?', 'Beta ADRO berapa?'], $kosong);
        $this->assertSame([36, 2, 42], [$sebelum, $sesudah, count(self::pertanyaan())]);
    }

    /** Kalimat yang wajar ditulis model dari hasil alatnya */
    private function kalimat(string $alat, array $h): array
    {
        $e = $h['emiten'][0] ?? null;

        return array_filter(match ($alat) {
            'screening' => ["Kubaca sebagai screener, dan ada {$h['jumlah_lolos']} emiten yang lolos kriteria di {$h['tanggal']}.", "Yang paling menonjol {$e['kode']}, ditutup di {$e['harga']} atau {$e['ubah']}, dengan {$e['rincian']}.", "Kriterianya: {$h['kriteria']}.", 'Ini lolos kriteria, bukan rekomendasi.', 'Mau kusaring lagi per sektor atau pakai hari lain?'],
            'pasar' => ["IHSG ditutup di {$h['ihsg']}, dengan {$h['naik']} naik dan {$h['turun']} turun.", "Asing {$h['asing_seluruh_pasar']} di seluruh pasar.", "Kenaikan terbesar: {$h['naik_terbesar'][0]}."],
            'sektor' => isset($h['naik']) ? ["Sektor {$h['sektor']} bergerak {$h['perubahan']}, dengan {$h['naik']} naik."] : ['Yang paling kuat sektor '.array_key_first($h['sektor']).', '.reset($h['sektor'])['perubahan'].'.'],
            'broker' => isset($h['beli_bersih_terbesar']) ? ["{$h['broker']} paling banyak beli bersih di {$h['beli_bersih_terbesar'][0]}."] : ["Pembeli bersih terbesarnya {$h['pembeli_bersih_terbesar'][0]}."],
            'bandingkan' => ["PER BBCA {$h['emiten']['BBCA']['PER']}, BBRI {$h['emiten']['BBRI']['PER']}, dan BMRI {$h['emiten']['BMRI']['PER']}.", "Sebulan terakhir BBCA {$h['emiten']['BBCA']['sebulan']}, BBRI {$h['emiten']['BBRI']['sebulan']}."],
            'rasio' => ["PER-nya {$h['PER']}, PBV {$h['PBV']}, dan ROE {$h['ROE']}.", 'Nilai tengah sektornya belum bisa dihitung.'],
            'kinerja_harga' => ["{$h['kode']} bergerak {$h['perubahan']} di {$h['tanggal']}, tertinggi {$h['tertinggi']} dan terendah {$h['terendah']}."],
            'berita' => ["Yang terbaru: {$h['berita'][0]['judul']}, dari {$h['berita'][0]['sumber']}."],
            'kalender' => ["Berikutnya {$h['jadwal_makro'][0]['acara']} {$h['jadwal_makro'][0]['periode']}, {$h['jadwal_makro'][0]['tanggal']} jam {$h['jadwal_makro'][0]['jam']}."],
            default => [],
        });
    }

    public function test_berita_draf_tidak_ikut(): void
    {
        $h = $this->alat('berita', ['kode' => 'BBRI']);
        $this->assertSame(['BBRI membuka cabang uji'], array_column($h['berita'], 'judul'));
        $this->assertSame('29 Des 2026', $h['berita'][0]['waktu']);
    }

    public function test_jawaban_ai_membawa_kartu_daftar(): void
    {
        $dikirim = [];
        $n = 0;
        $d = fn (array $delta, ?string $f = null) => 'data: '.json_encode(['choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => $f]]]);
        $pakai = 'data: '.json_encode(['choices' => [['delta' => ['content' => '']]], 'usage' => ['prompt_tokens' => 3000, 'completion_tokens' => 100, 'cost' => 0.0004]]);
        $balas = [
            [$d(['tool_calls' => [['index' => 0, 'id' => 'p0', 'function' => ['name' => 'screening', 'arguments' => '{"periode":"Senin kemarin"}']]]]), $d([], 'tool_calls'), $pakai],
            [$d(['content' => "Senin kemarin ada beberapa emiten yang lolos kriteria.\n\nMau kusaring per sektor?"]), $d([], 'stop'), $pakai],
            [$d(['content' => 'Itu ADRO. Mau kubuka datanya?']), $d([], 'stop'), $pakai],
        ];
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['openrouter.ai/*' => function (Request $r) use (&$dikirim, &$n, $balas) {
            $dikirim[] = $r->data();

            return Http::response(implode("\n\n", [...$balas[$n++], 'data: [DONE]', '']), 200, ['Content-Type' => 'text/event-stream']);
        }]);
        $tanya = fn (string $x) => last(json_decode(last(array_filter(explode("\n", $this->actingAs($this->admin)->postJson('/api/my-avenir/pesan/alir', ['isi' => $x])->assertOk()->streamedContent()))), true)['keadaan']['pesan']);
        $p = $tanya('Coba screening saham menarik hari Senin kemarin');
        $this->assertSame('ai', $p['lampiran']['jenis']);
        $this->assertSame('Senin, 28 Des 2026', $p['lampiran']['daftar']['per']);
        $this->assertContains('ADRO', array_column($p['lampiran']['daftar']['baris'], 0));
        $this->assertSame([['nama' => 'Harga harian Avenir', 'per' => 'Senin, 28 Des 2026', 'panel' => null, 'kode' => null]], $p['lampiran']['rujukan']);
        $this->assertSame([], array_values(array_filter($dikirim[0]['tools'], fn ($t) => $t['function']['name'] === 'screening'))[0]['function']['parameters']['required']);
        $p = $tanya('yang nomor satu apa?');
        $this->assertArrayNotHasKey('daftar', $p['lampiran'], 'kartu lama tidak terbawa');
        $this->assertStringContainsString('Kartu yang tampil, berurutan: ', json_encode($dikirim[2]['messages']));
    }

    /** Waktu AI mati, permintaan seluruh pasar tetap dijawab aturan */
    public function test_tanpa_ai_screening_tetap_dijawab(): void
    {
        config(['services.openrouter.api_key' => null]);
        $kirim = fn (string $x) => last($this->actingAs($this->admin)->postJson('/api/my-avenir/pesan', ['isi' => $x])->assertSuccessful()->json('pesan') ?? $this->getJson('/api/my-avenir/keadaan')->json('pesan'));
        foreach (['Coba screening saham menarik hari Senin kemarin' => 'Senin, 28 Des 2026', 'coba salah tener' => 'Selasa, 29 Des 2026', 'top gainer kemarin' => 'Selasa, 29 Des 2026', 'asing borong saham apa minggu ini' => '28 Des 2026 sampai 29 Des 2026'] as $x => $per) {
            $p = $kirim($x);
            $this->assertSame(['daftar', $per], [$p['lampiran']['jenis'] ?? $p['isi'], $p['lampiran']['daftar']['per'] ?? null], $x);
            $this->assertStringContainsString('lolos kriteria', $p['isi']);
        }
        // Kriteria berangka di kalimatnya benar-benar dipakai (EE260)
        foreach (['screening PER di bawah 10' => ['PER di bawah 10x', 'per'], 'saham bank yang ROE-nya minimal 15 persen' => ['ROE minimal 15%', 'roe'], 'saham dengan RSI antara 30 dan 60' => ['RSI minimal 30, RSI paling tinggi 60', 'rsi'], 'saham transaksi di atas 100 miliar minggu ini' => ['nilai transaksi di atas Rp100 B', 'nilai']] as $x => [$k]) {
            $d = $kirim($x)['lampiran']['daftar'] ?? [];
            $this->assertStringStartsWith($k, $d['ket'] ?? 'tidak ada kartu', $x);
        }
        $this->assertSame('1 Des 2026 sampai 15 Des 2026', $kirim('top gainer 1 sampai 15 Desember')['lampiran']['daftar']['per']);
        $this->assertStringContainsString('belum terjadi', $kirim('saham menarik buat besok')['lampiran']['daftar']['catatan']);
        $this->assertStringContainsString('Data hari ini belum ada', $kirim('top gainer hari ini')['lampiran']['daftar']['catatan']);
        $this->assertStringContainsString('IHSG 7.100', $kirim('gimana market hari ini')['isi']);
        $this->assertStringContainsString('- Energi', $kirim('sektor apa yang naik minggu ini')['isi']);
        $this->assertStringContainsString('tidak memberi ajakan', $kirim('rekomendasi saham dong')['isi']);
        // Yang lama tidak berubah
        foreach (['harga BBCA berapa', 'big money saham bbca gimana', 'pangsa pasar gimana', 'kabari kalau saham BBCA turun 5%', 'laba bbri naik nggak'] as $x) {
            $this->assertNotSame('daftar', $kirim($x)['lampiran']['jenis'] ?? null, $x);
        }
        $this->assertFalse(AgenAvenir::perluAturan('saham menarik hari ini'));
    }
}
