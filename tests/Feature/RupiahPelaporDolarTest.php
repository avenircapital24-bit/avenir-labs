<?php

namespace Tests\Feature;

use App\Console\Commands\BuildTerminalDataCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Emiten pelapor dolar yang kuartal lamanya tersimpan rupiah dengan kurs bulat harus menghasilkan grafik yang sama dengan kalau semuanya tersimpan dolar. */
class RupiahPelaporDolarTest extends TestCase
{
    private const POS = ['revenue' => 300e6, 'net_profit' => 80e6, 'net_profit_parent' => 78e6, 'operating_cash_flow' => 90e6, 'capex' => 30e6];
    private const NERACA = ['total_assets' => 1500e6, 'total_equity' => 900e6, 'total_liabilities' => 600e6];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('exchange_rates')) {
            Schema::create('emiten_documents', fn ($t) => $t->id());
            Schema::create('financial_ratio_uploads', function ($t) {
                $t->id();
                $t->string('filename');
            });
            foreach ([...glob(database_path('migrations/*exchange_rates*.php')), ...glob(database_path('migrations/*emiten_financials*.php'))] as $m) {
                (require $m)->up();
            }
        }
        foreach ([2024 => [[15871, 15871], [16335, 16335], [15163, 15163], [16191, 16191]], 2025 => [[16637, 16354], [16230, 16515], [16676, 16379], [16716, 16663]], 2026 => [[16965, 16860], [17903, 17560], [17891, 17856]]] as $tahun => $isi) {
            foreach ($isi as $i => [$tutup, $rata]) {
                DB::table('exchange_rates')->updateOrInsert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => $tahun, 'quarter' => $i + 1], ['rate' => $tutup, 'rate_closing' => $tutup, 'rate_avg' => $rata, 'period_date' => "{$tahun}-01-01"]);
            }
        }
    }

    public function test_kuartal_lama_rupiah_sama_dengan_kalau_disimpan_dolar(): void
    {
        [$dolar, $campur] = [$this->grafik(false), $this->grafik(true)];

        $this->assertSame(11, count($dolar['labels']));
        foreach (['rev', 'po', 'as', 'eq', 'cfo', 'capex', 'fcf', 'rev_ttm', 'fcf_ttm', 'eps_q', 'per', 'pbv', 'roe'] as $k) {
            foreach ($dolar[$k] as $i => $v) {
                $this->assertEqualsWithDelta($v, $campur[$k][$i], max(0.02, abs((float) $v) * 1e-4), "{$k} {$dolar['labels'][$i]}");
            }
        }
        foreach (['rev', 'po', 'as', 'eps'] as $k) {
            $this->assertEqualsWithDelta($dolar['annual'][$k][1], $campur['annual'][$k][1], 0.1, "setahun {$k}");
        }
        // 3Q26 saja: pendapatan US$300 juta memakai kurs rata-rata 3Q26, aset memakai kurs penutupannya. Tidak dikonversi dua kali.
        $this->assertEqualsWithDelta(300e6 * 17856 / 1e9, end($campur['rev']), 0.01);
        $this->assertEqualsWithDelta(1530e6 * 17891 / 1e9, end($campur['as']), 0.01);
        // Setahun 2025: rata-rata kurs keempat kuartalnya
        $this->assertEqualsWithDelta(1200e6 * (16354 + 16515 + 16379 + 16663) / 4 / 1e9, $campur['annual']['rev'][1], 0.01);
    }

    public function test_pe_sektor_memakai_eps_rupiah_dari_laba_dan_saham_beredar(): void
    {
        $kosong = array_fill_keys(Schema::getColumnListing('emiten_financials'), null);
        $baris = fn (string $kode, string $uang) => collect([(object) (self::POS + self::NERACA + ['id' => 1, 'kode' => $kode, 'period_type' => 'Quarterly', 'period' => '2026 Q1', 'year' => 2026, 'quarter' => 'Q1', 'currency' => $uang, 'unit' => 'full', 'eps' => 0.01] + $kosong)]);
        $perintah = app(BuildTerminalDataCommand::class);
        $eps = (new \ReflectionMethod($perintah, 'epsRupiah'))->invoke($perintah, ['ADMR' => $baris('ADMR', 'USD'), 'CPIN' => $baris('CPIN', 'IDR')], ['ADMR' => 4e10], []);

        $this->assertSame(['ADMR'], array_keys($eps), 'emiten rupiah tidak disentuh');
        $kurs = \App\Services\CurrencyExchangeService::rataSejakAwalTahun(2026, 1);
        $this->assertEqualsWithDelta((self::POS['net_profit_parent'] ?? self::POS['net_profit']) * $kurs / 4e10, $eps['ADMR']['2026-1'], 0.01);
    }

    private function grafik(bool $lamaRupiah): array
    {
        $kolom = array_fill_keys([...Schema::getColumnListing('emiten_financials'), 'price'], null);
        $baris = $tahunan = [];
        foreach ([2024 => 15800, 2025 => 16000, 2026 => 16000] as $tahun => $kurs) {
            foreach ($tahun === 2026 ? [1, 2, 3] : [1, 2, 3, 4] as $q) {
                $isi = array_map(fn ($v) => $v * $q, self::POS) + array_map(fn ($v) => $v + 10e6 * $q, self::NERACA);
                $rupiah = $lamaRupiah && "{$tahun}{$q}" !== '20263';
                $baris[] = (object) (array_map(fn ($v) => $rupiah ? $v * $kurs : $v, $isi) + ['id' => count($baris) + 1, 'kode' => 'ADMR', 'period_type' => 'Quarterly', 'period' => "{$tahun} Q{$q}", 'year' => $tahun, 'quarter' => "Q{$q}",
                    'currency' => $rupiah ? 'IDR' : 'USD', 'unit' => 'full'] + $kolom);
                if ($rupiah && $q === 4) {
                    // Baris tahunan lama memakai kurs lain dan tanpa laba induk
                    $tahunan[] = (object) (['period_type' => 'Annual', 'quarter' => 'FY', 'net_profit_parent' => null, 'revenue' => $isi['revenue'] * 16736.46] + (array) end($baris));
                }
            }
        }
        $perintah = app(BuildTerminalDataCommand::class);
        $satuan = $isu = [];

        return (new \ReflectionMethod($perintah, 'buildFundamentalDataForStock'))->invokeArgs($perintah, ['ADMR', (object) ['code' => 'ADMR', 'name' => 'ADMR', 'sector' => 'X', 'sub_industry' => 'X', 'sub_industry_code' => null, 'book_value' => null],
            collect($baris), collect($tahunan), 1500.0, 4.0882e10, &$isu, &$satuan, null, []]);
    }
}
