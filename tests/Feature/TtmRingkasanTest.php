<?php

namespace Tests\Feature;

use App\Services\LaporanKeuangan\SusunanBaris;
use App\Services\LaporanKeuangan\TtmRingkasan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** TTM 3Q26 untuk emiten yang laporan setahun penuhnya tidak ada di xlsx: FY25 dari emiten_financials + 9M26 - 9M25. */
class TtmRingkasanTest extends TestCase
{
    private const NERACA = ['periode' => [['kunci' => '2026-3'], ['kunci' => '2025-4']], 'baris' => [['k' => 'jumlah_aset', 'nilai' => [900e9, 800e9]]]];
    /** nama, 9M26, 9M25 (miliar) */
    private const UMUM = [['Penjualan dan pendapatan usaha', 400, 300], ['Beban pokok penjualan dan pendapatan', 250, 200], ['Jumlah laba bruto', 150, 100], ['Beban penjualan', 20, 15], ['Beban umum dan administrasi', 30, 25],
        ['Beban bunga dan keuangan', 10, 8], ['Keuntungan (kerugian) selisih kurs mata uang asing', -6, 4], ['Keuntungan (kerugian) lainnya', 1, 2], ['Jumlah laba (rugi) sebelum pajak penghasilan', 85, 58],
        ['Pendapatan (beban) pajak', -17, -12], ['Jumlah laba (rugi)', 68, 46], ['Laba (rugi) yang dapat diatribusikan ke entitas induk', 60, 40], ['Laba (rugi) yang dapat diatribusikan ke kepentingan non-pengendali', 8, 6]];
    private const LAMA = ['revenue' => 300, 'gross_profit' => 100, 'profit_before_tax' => 58, 'net_profit' => 46, 'net_profit_parent' => 40, 'selling_expenses' => 15, 'general_admin_expenses' => 25, 'interest_expense' => 8, 'finance_cost' => 8];
    private const SETAHUN = ['revenue' => 420, 'gross_profit' => 145, 'profit_before_tax' => 80, 'net_profit' => 63, 'net_profit_parent' => 55, 'selling_expenses' => 21, 'general_admin_expenses' => 34, 'interest_expense' => 11, 'finance_cost' => 11];
    private const KINI = ['revenue' => 400, 'gross_profit' => 150, 'profit_before_tax' => 85, 'net_profit' => 68, 'net_profit_parent' => 60, 'selling_expenses' => 20, 'general_admin_expenses' => 30];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('emiten_financials')) {
            Schema::create('emiten_documents', fn ($t) => $t->id());
            Schema::create('financial_ratio_uploads', function ($t) {
                $t->id();
                $t->string('filename');
            });
            foreach (glob(database_path('migrations/*emiten_financials*.php')) as $m) {
                (require $m)->up();
            }
        }
    }

    private function income(array $baris, string $lembar = '1311000', array $kunci = ['2026-3', '2025-3']): array
    {
        return ['periode' => array_map(fn ($k) => ['kunci' => $k, 'label' => '9M ' . substr($k, 0, 4), 'lembar' => $lembar], $kunci),
            'baris' => array_map(fn ($b) => ['k' => SusunanBaris::kunci($b[0]), 'nama' => $b[0], 'en' => null, 'peran' => preg_match('/^(jumlah|laba \(rugi\) yang)/i', $b[0]) ? 'TOTAL' : 'DETAIL', 'induk' => null, 'lvl' => 0,
                'nilai' => [$b[1] * 1e9, $b[2] * 1e9, ...array_fill(0, count($kunci) - 2, 1e9)], 'sel' => [6, 6]], $baris)];
    }

    /** Ringkasan disimpan dalam jutaan, seperti di Live. */
    private function ringkasan(array $setahun = self::SETAHUN, array $lama = self::LAMA, ?array $kini = self::KINI, float $satuan = 1e3): void
    {
        foreach (['2025-Q3' => [$lama, 700], '2025-Q4' => [$setahun, 800], '2026-Q3' => [$kini, 900]] as $p => [$isi, $aset]) {
            if ($isi) {
                DB::table('emiten_financials')->insert(['kode' => 'UJIX', 'period_type' => 'Quarterly', 'period' => $p, 'year' => substr($p, 0, 4), 'quarter' => substr($p, 5), 'currency' => 'IDR', 'unit' => 'full', 'data_source' => 'excel']
                    + array_map(fn ($v) => $v === null ? null : $v * $satuan, ['total_assets' => $aset] + $isi));
            }
        }
    }

    private function ttm(?array $income = null): ?array
    {
        return TtmRingkasan::susun('UJIX', $income ?? $this->income(self::UMUM), self::NERACA, 'IDR');
    }

    /** @return array<string, float> TTM tiap baris, miliar */
    private function hasil(array $t): array
    {
        return array_combine(array_column($t['baris'], 'nama'), array_map(fn ($b) => round((($b['nilai'][0] ?? 0) + ($b['nilai'][1] ?? 0) - ($b['nilai'][2] ?? 0)) / 1e9, 6), $t['baris']));
    }

    public function test_akun_yang_terbukti_berdiri_sendiri_dan_sisanya_digabung_bukan_dihitung_nol(): void
    {
        $this->ringkasan();
        $t = $this->ttm();
        $this->assertSame(['2026-3', '2025-4', '2025-3'], array_column($t['periode'], 'kunci'));
        $h = $this->hasil($t);
        $this->assertEquals(['Penjualan dan pendapatan usaha' => 520, 'Beban pokok penjualan dan pendapatan' => 325, 'Jumlah laba bruto' => 195, 'Beban penjualan' => 26, 'Beban umum dan administrasi' => 39, 'Beban bunga dan keuangan' => 13,
            'Pos lain (belum dirinci)' => -10, 'Jumlah laba (rugi) sebelum pajak penghasilan' => 107, 'Pendapatan (beban) pajak' => -22, 'Jumlah laba (rugi)' => 85,
            'Laba (rugi) yang dapat diatribusikan ke entitas induk' => 75, 'Laba (rugi) yang dapat diatribusikan ke kepentingan non-pengendali' => 10], $h);
        // Tiap kolom sendiri juga harus mengalir pas.
        foreach ([0, 1, 2] as $i) {
            $v = array_combine(array_column($t['baris'], 'nama'), array_map(fn ($b) => $b['nilai'][$i] ?? 0, $t['baris']));
            $this->assertEqualsWithDelta($v['Jumlah laba (rugi) sebelum pajak penghasilan'], $v['Penjualan dan pendapatan usaha'] - $v['Beban pokok penjualan dan pendapatan'] - $v['Beban penjualan'] - $v['Beban umum dan administrasi'] - $v['Beban bunga dan keuangan']
                + $v['Pos lain (belum dirinci)'], 1);
        }
        $this->assertSame(['Keuntungan (kerugian) selisih kurs mata uang asing', 'Keuntungan (kerugian) lainnya'], $t['baris'][6]['gabungan']);
    }

    public function test_akun_yang_kosong_atau_beda_di_ringkasan_masuk_gabungan(): void
    {
        $this->ringkasan(['selling_expenses' => null] + self::SETAHUN, ['general_admin_expenses' => 99] + self::LAMA);
        $t = $this->ttm();
        $h = $this->hasil($t);
        // Akun yang setahun penuhnya tidak diketahui tidak ditampilkan separuh: seluruhnya masuk satu pos, dan namanya disebut.
        $this->assertEquals([107, -75], [$h['Jumlah laba (rugi) sebelum pajak penghasilan'], $h['Pos lain (belum dirinci)']]);
        $gabungan = array_column(array_filter($t['baris'], fn ($b) => isset($b['gabungan'])), 'gabungan');
        $this->assertSame([['Beban penjualan', 'Beban umum dan administrasi', 'Keuntungan (kerugian) selisih kurs mata uang asing', 'Keuntungan (kerugian) lainnya']], $gabungan);
        $this->assertArrayNotHasKey('Beban penjualan', $h);
    }

    public function test_satuan_setahun_penuh_dipastikan_dari_neraca(): void
    {
        $this->ringkasan(satuan: 1e9); // rupiah penuh, bukan jutaan
        $this->assertEquals(520, $this->hasil($this->ttm())['Penjualan dan pendapatan usaha']);
        DB::table('emiten_financials')->where('year', 2025)->where('quarter', 'Q4')->update(['total_assets' => 37e9]); // aset bukan milik laporan itu
        $this->assertNull($this->ttm());
    }

    public function test_pembanding_yang_disajikan_ulang_memakai_periode_lama_dari_ringkasan(): void
    {
        $ulang = self::UMUM;
        $ulang[0][2] = 310; // pendapatan 9M25 disajikan ulang
        $ulang[1][2] = 210;
        $this->ringkasan();
        $t = $this->ttm($this->income($ulang));
        $this->assertTrue($t['disajikan_ulang']);
        $this->assertEquals([520, 325, 107, 85], array_values(array_intersect_key($this->hasil($t), array_flip(['Penjualan dan pendapatan usaha', 'Beban pokok penjualan dan pendapatan', 'Jumlah laba (rugi) sebelum pajak penghasilan', 'Jumlah laba (rugi)']))));
        // Tanpa bukti bahwa ringkasannya membaca baris yang benar, patokannya kolom pembanding di xlsx.
        DB::table('emiten_financials')->where('year', 2026)->update(['revenue' => 1]);
        $t = $this->ttm($this->income($ulang));
        $this->assertFalse($t['disajikan_ulang']);
        $this->assertEquals(510, $this->hasil($t)['Penjualan dan pendapatan usaha']);
    }

    public function test_bank_dengan_pendapatan_salah_baris_tidak_dipakai(): void
    {
        $bank = [['Pendapatan bunga', 90, 80], ['Pendapatan pengelolaan dana oleh bank sebagai mudharib', 10, 8], ['Beban bunga', 30, 28], ['Beban umum dan administrasi', 20, 18], ['Pendapatan operasional lainnya', 12, 9], ['Jumlah laba operasional', 62, 51],
            ['Jumlah laba (rugi) sebelum pajak penghasilan', 62, 51], ['Pendapatan (beban) pajak', -12, -10], ['Jumlah laba (rugi)', 50, 41]];
        $lama = ['revenue' => 88, 'interest_expense' => 28, 'general_admin_expenses' => 18, 'operating_profit' => 51, 'profit_before_tax' => 51, 'net_profit' => 41, 'other_operating_income' => 9];
        $setahun = ['revenue' => 120, 'interest_expense' => 38, 'general_admin_expenses' => 25, 'operating_profit' => 70, 'profit_before_tax' => 70, 'net_profit' => 56, 'other_operating_income' => 13];
        $this->ringkasan($setahun, $lama, null);
        $h = $this->hasil($this->ttm($this->income($bank, '4322000')));
        $this->assertEquals(['Pendapatan bunga dan syariah' => 132, 'Beban bunga' => 40, 'Beban umum dan administrasi' => 27, 'Pendapatan operasional lainnya' => 16, 'Jumlah laba operasional' => 81, 'Jumlah laba (rugi) sebelum pajak penghasilan' => 81,
            'Pendapatan (beban) pajak' => -16, 'Jumlah laba (rugi)' => 65], $h);
        // Hanya 9M25-nya yang salah baris: pendapatan FY25 masih wajar dibanding xlsx, jadi dipakai.
        DB::table('emiten_financials')->where('quarter', 'Q3')->update(['revenue' => 0.2]);
        $this->assertEquals(132, $this->hasil($this->ttm($this->income($bank, '4322000')))['Pendapatan bunga dan syariah']);
        DB::table('emiten_financials')->update(['revenue' => 0.2]);
        $this->assertNull($this->ttm($this->income($bank, '4322000')));
    }

    public function test_tidak_dibuat_kalau_xlsx_setahun_penuhnya_ada_atau_setahunnya_tidak_masuk_akal(): void
    {
        $this->ringkasan();
        $this->assertNull($this->ttm($this->income(self::UMUM, kunci: ['2026-3', '2025-3', '2025-4'])));
        DB::table('emiten_financials')->where('quarter', 'Q4')->update(['revenue' => 100e3]); // sepertiga sembilan bulannya
        $this->assertNull($this->ttm());
        DB::table('emiten_financials')->delete();
        $this->assertNull($this->ttm());
    }

    public function test_isat_laporan_menurut_sifat_beban(): void
    {
        // FY25 dari emiten_financials Live 30 Des 2026 (juta rupiah), tanpa laba bruto dan rincian beban. Angka 9M-nya contoh.
        $isat = [['Penjualan dan pendapatan usaha', 45000, 41900], ['Beban penyusutan', 12000, 11500], ['Beban manfaat karyawan', 2600, 2400], ['Beban operasional lainnya', 19000, 18700], ['Beban bunga dan keuangan', 3600, 3100],
            ['Jumlah laba (rugi) sebelum pajak penghasilan', 7800, 6200], ['Pendapatan (beban) pajak', -1500, -1250], ['Jumlah laba (rugi)', 6300, 4950]];
        $this->ringkasan(['revenue' => 56518.141, 'operating_profit' => 11485.934, 'interest_expense' => 4201.287, 'profit_before_tax' => 7284.647, 'net_profit' => 5817.506, 'net_profit_parent' => 5509.703],
            ['revenue' => 41900, 'operating_profit' => 9300, 'interest_expense' => 3100, 'profit_before_tax' => 6200, 'net_profit' => 4950], null);
        $h = $this->hasil($this->ttm($this->income($isat, '1321000')));
        $this->assertEqualsWithDelta(59618.141, $h['Penjualan dan pendapatan usaha'], 0.001);
        $this->assertEqualsWithDelta(4701.287, $h['Beban bunga dan keuangan'], 0.001);
        $this->assertEqualsWithDelta(13585.934, $h['Laba usaha'], 0.001); // 11.400 + 11.485,934 - 9.300
        $this->assertEqualsWithDelta($h['Laba usaha'], $h['Penjualan dan pendapatan usaha'] + $h['Pos lain (belum dirinci)'], 0.001);
        $this->assertEqualsWithDelta(8884.647, $h['Laba usaha'] - $h['Beban bunga dan keuangan'], 0.001);
    }

    public function test_keadaan_di_live_yang_dulu_ditolak(): void
    {
        $h = fn () => $this->hasil($this->ttm())['Penjualan dan pendapatan usaha'] ?? null;
        $ubah = function (string $q, array $isi) {
            DB::table('emiten_financials')->where('year', 2025)->where('quarter', $q)->update($isi);
        };
        $this->ringkasan();
        $ubah('Q3', ['revenue' => null, 'net_profit' => null, 'profit_before_tax' => null]); // DATA, OBMD: ringkasan 9M25 kosong
        $this->assertEquals(520, $h());
        $ubah('Q3', ['revenue' => 44]); // TIRA, ZYRX: ringkasan 9M25 salah baris
        $this->assertEquals(520, $h());
        DB::table('emiten_financials')->where('year', 2025)->where('quarter', 'Q3')->delete(); // SPMA, KOKA: baris 9M25 tidak ada
        $this->assertEquals(520, $h());
        $t = $this->ttm();
        $this->assertEquals([107, 85], array_values(array_intersect_key($this->hasil($t), array_flip(['Jumlah laba (rugi) sebelum pajak penghasilan', 'Jumlah laba (rugi)']))));

        DB::table('emiten_financials')->delete();
        $this->ringkasan();
        DB::table('emiten_financials')->where('quarter', 'Q3')->where('year', 2025)->update(array_map(fn ($v) => DB::raw("{$v} * 1000000"), array_combine($k = ['revenue', 'net_profit', 'profit_before_tax', 'gross_profit', 'total_assets'], $k))); // KLBF: satuan tiap baris beda
        $this->assertEquals(520, $h());
        $ubah('Q4', ['revenue' => 1800e3]); // POLL, KOTA: proyek menumpuk di 4Q
        $this->assertEquals(1900, $h());
        $ubah('Q4', ['revenue' => 290e3]); // FUTR, URBN: setahun sedikit lebih kecil
        $this->assertEquals(390, $h());
        $this->assertTrue($this->ttm()['pendapatan_turun']);
    }

    public function test_pendapatan_salah_diganti_jumlah_segmen_kalau_tidak_dobel(): void
    {
        $segmen = fn (array $v) => json_encode(array_map(fn ($n, $v) => ['name' => $n, 'value' => $v], array_keys($v), $v));
        $this->ringkasan(['revenue' => 4] + self::SETAHUN);
        DB::table('emiten_financials')->where('quarter', 'Q4')->update(['rev_segments' => $segmen(['Lokal' => 300e3, 'Ekspor' => 120e3])]); // TCID
        $h = $this->hasil($this->ttm());
        $this->assertEquals([520, 107], [$h['Penjualan dan pendapatan usaha'], $h['Jumlah laba (rugi) sebelum pajak penghasilan']]);
        $this->assertArrayNotHasKey('Jumlah laba bruto', $h);
        DB::table('emiten_financials')->where('quarter', 'Q4')->update(['rev_segments' => $segmen(['Barang' => 420e3, 'Lokal' => 300e3, 'Ekspor' => 120e3])]);
        $this->assertNull($this->ttm());
    }

    public function test_satu_kuartal_adalah_selisih_dua_laporan_bukan_sepertiga_sembilan_bulan(): void
    {
        $kuartal = fn (?array $income = null) => TtmRingkasan::kuartal('UJIX', $income ?? $this->income(self::UMUM), self::NERACA, 'IDR');
        $hasil = fn (array $t) => array_combine(array_column($t['baris'], 'nama'), array_map(fn ($b) => round(($b['nilai'][0] - $b['nilai'][1]) / 1e9, 6), $t['baris']));
        $this->ringkasan();
        $this->assertNull($kuartal()); // 6M26 tidak ada di mana pun: tidak ditaksir
        $enam = ['revenue' => 250, 'gross_profit' => 95, 'profit_before_tax' => 52, 'net_profit' => 41, 'net_profit_parent' => 36, 'selling_expenses' => 13, 'general_admin_expenses' => null, 'total_assets' => 850];
        DB::table('emiten_financials')->insert(['kode' => 'UJIX', 'period_type' => 'Quarterly', 'period' => '2026-Q2', 'year' => '2026', 'quarter' => 'Q2', 'currency' => 'IDR', 'unit' => 'full', 'data_source' => 'excel'] + array_map(fn ($v) => $v === null ? null : $v * 1e3, $enam));
        $t = $kuartal();
        $this->assertSame(['2026-3', '2026-2'], array_column($t['periode'], 'kunci'));
        $this->assertEquals(['Penjualan dan pendapatan usaha' => 150, 'Beban pokok penjualan dan pendapatan' => 95, 'Jumlah laba bruto' => 55, 'Beban penjualan' => 7, 'Pos lain (belum dirinci)' => -15, 'Jumlah laba (rugi) sebelum pajak penghasilan' => 33,
            'Pendapatan (beban) pajak' => -6, 'Jumlah laba (rugi)' => 27, 'Laba (rugi) yang dapat diatribusikan ke entitas induk' => 24, 'Laba (rugi) yang dapat diatribusikan ke kepentingan non-pengendali' => 3], $hasil($t));
        $this->assertNull($kuartal($this->income(self::UMUM, kunci: ['2026-3', '2025-3', '2026-2']))); // xlsx 6M26 ada, jadi itu yang dipakai
        DB::table('emiten_financials')->where('quarter', 'Q2')->update(['revenue' => 400e3]); // pendapatan tidak bertambah
        $this->assertNull($kuartal());
    }

    public function test_biaya_yang_dipindah_antarakun_tidak_menghilangkan_laba_bruto(): void
    {
        // KLBF: 9M25 disajikan ulang, 4 miliar pindah dari beban umum ke beban pokok. Pendapatan dan labanya tetap.
        $ulang = self::UMUM;
        $ulang[1][2] = 204;
        $ulang[2][2] = 96;
        $ulang[4][2] = 21;
        $this->ringkasan();
        $t = $this->ttm($this->income($ulang));
        $h = $this->hasil($t);
        $this->assertFalse($t['disajikan_ulang']);
        $this->assertEquals([520, 325, 195, 39], [$h['Penjualan dan pendapatan usaha'], $h['Beban pokok penjualan dan pendapatan'], $h['Jumlah laba bruto'], $h['Beban umum dan administrasi']]);
    }
}
