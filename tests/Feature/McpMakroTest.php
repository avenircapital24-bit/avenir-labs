<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\MacroSeries;
use App\Services\Makro\IsianMassal;
use App\Services\Makro\Simpanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Data Makro lewat MCP. Kunci dan angkanya buatan. */
class McpMakroTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.mcp.secret' => 'kunci-uji-utama', 'services.mcp.articles_secret' => 'kunci-uji-artikel', 'services.mcp.news_secret' => 'kunci-uji-berita', 'services.mcp.marketing_secret' => 'kunci-uji-marketing']);
        $this->travelTo(Carbon::parse('2026-12-30 18:00', 'Asia/Jakarta'));
    }

    private function mcp(string $alat, array $isi = [], ?string $kunci = 'kunci-uji-utama', string $alamat = '/api/mcp')
    {
        return $this->postJson($alamat, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $alat, 'arguments' => $isi]], $kunci ? ['Authorization' => 'Bearer '.$kunci] : []);
    }

    private function alat(string $alat, array $isi = []): array
    {
        return json_decode($this->mcp($alat, $isi)->assertOk()->json('result.content.0.text'), true);
    }

    private function baris(string $id, string $per, mixed $nilai, array $o = []): array
    {
        return $o + ['id' => $id, 'per' => $per, 'nilai' => $nilai, 'sumber' => 'Penerbit Uji', 'tautan' => 'https://contoh.test/data'];
    }

    private function periksa(array ...$baris): array
    {
        return $this->alat('check_macro_values', ['pengisi' => 'Baskara', 'baris' => $baris]);
    }

    public function test_hanya_kunci_utama_yang_bisa_dan_saklar_tulis_dihormati(): void
    {
        $isi = ['pengisi' => 'Baskara', 'baris' => [$this->baris('sbn_1y', '2026-12-30', 7.67)]];
        $this->mcp('check_macro_values', $isi, null)->assertUnauthorized();
        $this->mcp('check_macro_values', $isi, 'kunci-salah')->assertUnauthorized();
        foreach (['news' => 'kunci-uji-berita', 'articles' => 'kunci-uji-artikel', 'marketing' => 'kunci-uji-marketing'] as $s => $k) {
            foreach (['list_macro_series', 'check_macro_values', 'save_macro_values', 'undo_macro_values'] as $a) {
                $j = json_decode($this->mcp($a, $isi, $k, "/api/mcp/{$s}")->assertOk()->json('result.content.0.text'), true);
                $this->assertSame('error', $j['status'], "$s $a");
                $this->assertStringContainsString('Akses ditolak', $j['message']);
            }
        }
        $kode = $this->periksa($this->baris('sbn_1y', '2026-12-30', 7.67))['kode_periksa'];
        config(['services.makro.mcp_tulis' => false]);
        $this->assertStringContainsString('dinonaktifkan', $this->alat('save_macro_values', ['pengisi' => 'Baskara', 'kode_periksa' => $kode])['message']);
        $this->assertStringContainsString('dinonaktifkan', $this->alat('undo_macro_values', ['pengisi' => 'Baskara', 'batch' => 'x'])['message']);
        $this->assertSame('success', $this->alat('list_macro_series')['status']);
        $this->assertSame('success', $this->periksa($this->baris('sbn_1y', '2026-12-30', 7.67))['status']);
        // Saklar ini cuma untuk alat makro. Alat artikel tetap memakai pemeriksaannya sendiri.
        $this->assertStringNotContainsString('dinonaktifkan', $this->alat('create_article', ['title' => ''])['message']);
        $this->assertSame(0, MacroSeries::count());
    }

    /** Nilainya harus ikut tersimpan di config:cache, dan env() tidak dibaca lagi waktu permintaan datang. */
    public function test_saklar_tulis_dibaca_dari_config(): void
    {
        $asal = $_SERVER['MCP_ALLOW_WRITE'] ?? null;
        try {
            foreach (['false' => false, '0' => false, 'true' => true] as $isi => $harap) {
                $_SERVER['MCP_ALLOW_WRITE'] = (string) $isi;
                $this->assertSame($harap, (require config_path('services.php'))['makro']['mcp_tulis'], (string) $isi);
            }
            unset($_SERVER['MCP_ALLOW_WRITE']);
            $this->assertTrue((require config_path('services.php'))['makro']['mcp_tulis']);
            // Seperti sesudah config:cache: config bilang mati, env-nya tidak terbaca
            config(['services.makro.mcp_tulis' => false]);
            $kode = $this->periksa($this->baris('sbn_1y', '2026-12-30', 7.67))['kode_periksa'];
            $this->assertSame('error', $this->alat('save_macro_values', ['pengisi' => 'Baskara', 'kode_periksa' => $kode])['status']);
            config(['services.makro.mcp_tulis' => true]);
            $this->assertSame('success', $this->alat('save_macro_values', ['pengisi' => 'Baskara', 'kode_periksa' => $kode])['status']);
        } finally {
            unset($_SERVER['MCP_ALLOW_WRITE']);
            if ($asal !== null) {
                $_SERVER['MCP_ALLOW_WRITE'] = $asal;
            }
        }
    }

    public function test_ihsg_salinan_kemarin_tidak_tampil_sebagai_angka_hari_ini(): void
    {
        foreach ([['2026-12-28', 5173.86, 'pdf_upload'], ['2026-12-29', 5120.603, 'pdf_upload'], ['2026-12-30', 5120.6, 'ringkasan_saham']] as [$d, $v, $s]) {
            DB::table('market_snapshots')->insert(['date' => $d, 'symbol_or_metric' => 'IHSG', 'value' => $v, 'change_abs' => $s === 'ringkasan_saham' ? 0 : -53.26, 'source' => $s, 'created_at' => now(), 'updated_at' => now()]);
        }
        $x = $this->alat('list_macro_series')['tidak_bisa_diisi_di_sini'][0];
        $this->assertSame(['IHSG', '2026-12-29', 5120.603], [$x['nama'], $x['tanggal'], $x['nilai']]);
    }

    public function test_daftar_memuat_semua_seri_dengan_umur_dan_tanda_lama(): void
    {
        Simpanan::simpan('sbn_1y', '2026-12-29', 7.66, 'Penarik');
        Simpanan::simpan('gold', '2026-12-02', 3643.1, 'Berkas');
        Simpanan::simpan('cpi_yoy', '2026-11-30', 3.01, 'BPS', 'Nov 2026', null, 'Rilis 2026-12-01. https://www.bps.go.id/rilis');
        Simpanan::simpan('unemployment_rate', '2026-08-31', 4.8, 'BPS', 'Agu 2026');
        Simpanan::simpan('us_pce_yoy', '2026-08-31', 2.9, 'BEA', 'Agu 2026');
        DB::table('market_snapshots')->insert(['date' => '2026-12-29', 'symbol_or_metric' => 'IHSG', 'value' => 5120.6, 'source' => 'uji', 'created_at' => now(), 'updated_at' => now()]);
        $r = $this->alat('list_macro_series');
        $this->assertSame(count(IsianMassal::daftar()), $r['jumlah']);
        $s = collect($r['seri'])->keyBy('id');
        $this->assertSame([false, true, false, false, true, true], array_map(fn ($k) => $s[$k]['lama'], ['sbn_1y', 'gold', 'cpi_yoy', 'unemployment_rate', 'us_pce_yoy', 'kre']));
        $this->assertSame([1, 28, null], [$s['sbn_1y']['umur_hari'], $s['gold']['umur_hari'], $s['kre']['umur_hari']]);
        $this->assertSame('https://www.bps.go.id/rilis', $s['cpi_yoy']['terakhir']['tautan']);
        $this->assertSame(['IHSG', '2026-12-29'], [$r['tidak_bisa_diisi_di_sini'][0]['nama'], $r['tidak_bisa_diisi_di_sini'][0]['tanggal']]);
        $this->assertSame(['sbn_1y'], array_values(array_intersect(array_column($this->alat('list_macro_series', ['cari' => 'SBN 1 '])['seri'], 'id'), ['sbn_1y', 'gold'])));
        $this->assertNotContains('sbn_1y', array_column($this->alat('list_macro_series', ['hanya_lama' => true])['seri'], 'id'));
    }

    public function test_pemeriksaan_tidak_menyimpan_dan_menolak_yang_salah(): void
    {
        foreach ([
            $this->baris('sbn_1y', '2026-12-27', 7.67), $this->baris('sbn_1y', '2026-12-31', 7.67), $this->baris('sbn_1y', '2026-12-30', 77), $this->baris('sbn_1y', 'Des 2026', 7.67), $this->baris('emas', '2026-12-30', 1), $this->baris('sbn_1y', '2026-12-30', '7,67'), $this->baris('sbn_1y', '2026-12-30', '7.67'), $this->baris('sbn_1y', '2026-12-30', null),
            $this->baris('sbn_1y', '2026-12-30', 7.67, ['sumber' => ' ']), $this->baris('sbn_1y', '2026-12-30', 7.67, ['tautan' => '']), $this->baris('sbn_1y', '2026-12-30', 7.67, ['tautan' => 'javascript:alert(1)']), $this->baris('sbn_1y', '2026-12-30', 7.67, ['tautan' => 'https://contoh.test/x?api_key=rahasia']), $this->baris('cpi_yoy', '2026-12-01', 3.01),
        ] as $i => $b) {
            $r = $this->periksa($this->baris('sbn_2y', '2026-12-30', 7.7), $b);
            $this->assertSame([null, 'ditolak'], [$r['kode_periksa'], $r['baris'][1]['hasil']], (string) $i);
            $this->assertNotEmpty($r['baris'][1]['pesan']);
        }
        $ganda = $this->periksa($this->baris('sbn_1y', '2026-12-30', 7.67), $this->baris('sbn_1y', '2026-12-30', 7.68));
        $this->assertNull($ganda['kode_periksa']);
        foreach ([[], ['pengisi' => 'Baskara'], ['pengisi' => 'Baskara', 'baris' => []], ['pengisi' => 'Baskara', 'baris' => 'x'], ['pengisi' => 'Baskara', 'baris' => ['x']], ['pengisi' => 'Baskara', 'baris' => [['id' => ['x']]]], ['pengisi' => 'x', 'baris' => [$this->baris('sbn_1y', '2026-12-30', 7.67)]], ['pengisi' => 'Baskara', 'baris' => array_fill(0, 151, $this->baris('sbn_1y', '2026-12-30', 7.67))]] as $i => $a) {
            $this->assertSame('error', $this->alat('check_macro_values', $a)['status'], (string) $i);
        }
        $this->assertSame([0, 0], [MacroSeries::count(), DB::table('macro_isian')->count()]);
    }

    public function test_menyimpan_dua_langkah_tercatat_dan_bisa_dibatalkan(): void
    {
        Simpanan::simpan('sbn_1y', '2026-12-29', 7.66, 'Penarik');
        $semula = DB::table('macro_series')->get(['id', 'value', 'previous_value', 'source', 'status', 'updated_by'])->toJson();
        $p = $this->periksa($this->baris('sbn_1y', '2026-12-30', 7.67), $this->baris('sbn_1y', '2026-12-29', 7.65), $this->baris('cpi_yoy', 'Nov 2026', 3.01, ['catatan' => 'Uji']));
        $this->assertSame([false, true, false], array_column($p['baris'], 'perlu_disetujui'));
        $this->assertSame(1, MacroSeries::count());

        $kirim = ['pengisi' => 'Baskara', 'kode_periksa' => $p['kode_periksa']];
        $this->assertStringContainsString('Baris 2', $this->alat('save_macro_values', $kirim)['message']);
        $this->assertSame('error', $this->alat('save_macro_values', ['pengisi' => 'Orang Lain', 'setujui' => [2]] + $kirim)['status']);
        $this->assertSame('error', $this->alat('save_macro_values', ['kode_periksa' => str_repeat('a', 32)] + $kirim)['status']);
        $this->assertSame(1, MacroSeries::count());

        $r = $this->alat('save_macro_values', $kirim + ['setujui' => [2]]);
        $this->assertSame(['success', true, 3], [$r['status'], $r['tersimpan'], $r['jumlah']]);
        $this->assertDatabaseHas('macro_series', ['series_key' => 'sbn_1y', 'value' => 7.67, 'previous_value' => 7.65, 'source' => 'Penerbit Uji', 'status' => 'manual', 'updated_by' => null]);
        $this->assertDatabaseHas('macro_isian', ['series_key' => 'sbn_1y', 'jalur' => 'mcp', 'oleh' => 'Baskara', 'nilai' => 7.65, 'nilai_lama' => 7.66, 'tautan' => 'https://contoh.test/data', 'batch' => $r['batch']]);
        $this->assertStringContainsString('Baskara mengisi 3 angka', ActivityLog::where('action', 'cms.makro.mcp.simpan')->sole()->description);
        // Dikirim ulang: jawabannya sama, tidak tersimpan dua kali
        $this->assertSame($r['batch'], $this->alat('save_macro_values', $kirim + ['setujui' => [2]])['batch']);
        $this->assertSame([3, 3], [MacroSeries::count(), DB::table('macro_isian')->count()]);
        // Penarik otomatis tidak menimpanya
        Simpanan::banyak('sbn_1y', ['2026-12-29' => 7.5, '2026-12-30' => 7.5], 'Penarik');
        $this->assertSame([7.65, 7.67], MacroSeries::where('series_key', 'sbn_1y')->orderBy('as_of_date')->pluck('value')->all());

        $h = $this->alat('get_macro_history', ['id' => 'sbn_1y']);
        $this->assertSame(['Baskara', 7.66, false], [$h['angka'][0]['diisi_oleh'], $h['isian'][0]['menggantikan'] ?? $h['isian'][1]['menggantikan'], $h['isian'][0]['dibatalkan']]);

        $this->assertSame(3, $this->alat('undo_macro_values', ['pengisi' => 'Baskara', 'batch' => $r['batch'], 'alasan' => 'uji'])['jumlah']);
        $this->assertSame($semula, DB::table('macro_series')->get(['id', 'value', 'previous_value', 'source', 'status', 'updated_by'])->toJson());
        $this->assertSame(3, DB::table('macro_isian')->whereNotNull('dibatalkan_at')->count());
        $this->assertSame('error', $this->alat('undo_macro_values', ['pengisi' => 'Baskara', 'batch' => $r['batch']])['status']);
        $this->assertNull($this->alat('get_macro_history', ['id' => 'sbn_1y'])['angka'][0]['diisi_oleh']);
    }

    public function test_data_yang_berubah_sesudah_diperiksa_atau_diisi_tidak_ditimpa_diam_diam(): void
    {
        $p = $this->periksa($this->baris('sbn_1y', '2026-12-30', 7.67));
        Simpanan::simpan('sbn_1y', '2026-12-30', 7.6, 'Penarik');
        $this->assertStringContainsString('berubah sejak diperiksa', $this->alat('save_macro_values', ['pengisi' => 'Baskara', 'kode_periksa' => $p['kode_periksa']])['message']);
        $this->assertSame(7.6, MacroSeries::sole()->value);

        $p = $this->periksa($this->baris('sbn_2y', '2026-12-30', 7.7));
        $this->travel(31)->minutes();
        $this->assertSame('error', $this->alat('save_macro_values', ['pengisi' => 'Baskara', 'kode_periksa' => $p['kode_periksa']])['status']);

        $p = $this->periksa($this->baris('sbn_2y', '2026-12-30', 7.7));
        $batch = $this->alat('save_macro_values', ['pengisi' => 'Baskara', 'kode_periksa' => $p['kode_periksa']])['batch'];
        MacroSeries::where('series_key', 'sbn_2y')->update(['value' => 7.8]);
        $this->assertStringContainsString('diubah lagi', $this->alat('undo_macro_values', ['pengisi' => 'Baskara', 'batch' => $batch])['message']);
        $this->assertSame(7.8, MacroSeries::where('series_key', 'sbn_2y')->sole()->value);
    }
}
