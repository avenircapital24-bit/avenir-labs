<?php

namespace Tests\Feature;

use App\Console\Commands\SinyalTerminalCommand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Daftar sinyal semua emiten: jalan sekali per data baru, dan tidak diulang terus sesudah gagal. */
class SinyalTerminalTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/sinyal-'.uniqid();
        File::ensureDirectoryExists($this->folder.'/app/terminal/terminal-data');
        $this->app->useStoragePath($this->folder);
        Cache::flush();
        // hitung ulang Fundamental dianggap sudah selesai
        File::put($this->folder.'/app/terminal/fundamental-sekali.json', json_encode(['versi' => \App\Console\Commands\BangunFundamentalSekaliCommand::VERSI, 'selesai' => 'ya', 'coba' => 1, 'sudah' => 1]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_dihitung_sekali_per_data_baru(): void
    {
        $this->assertFalse(SinyalTerminalCommand::perlu(), 'data Terminal belum ada');
        File::put($this->folder.'/app/terminal/avenir-terminal-data.js', 'window.__TERMINAL_DB = {};');
        $this->assertTrue(SinyalTerminalCommand::perlu());

        $hari = array_map(fn ($i) => date('Y-m-d', strtotime("2025-01-06 +{$i} weekdays")), range(0, 119));
        $harga = array_map(fn ($i) => 1000 + 40 * ($i % 7), range(0, 119));
        File::put($this->folder.'/app/terminal/terminal-data/BBCA.json', json_encode(['RISKDATA' => ['dates' => $hari, 'close' => $harga, 'high' => $harga, 'low' => $harga, 'vol' => array_fill(0, 120, 1e8)]]));
        config(['services.laporan_keuangan.folder_proc' => $this->folder]);
        $proses = function (string $perintah) {
            File::ensureDirectoryExists($this->folder.'/4242');
            File::put($this->folder.'/4242/cmdline', "php\0artisan\0{$perintah}\0--detik=200\0");
        };
        $proses('terminal:build-data');
        $this->artisan('terminal:sinyal')->assertSuccessful();
        $this->assertFileDoesNotExist(SinyalTerminalCommand::hasil(), 'menunggu data Terminal selesai dibangun');
        $proses('fs:isi');   // pembaca xlsx hampir selalu jalan, jadi tidak boleh ditunggu
        $this->artisan('terminal:sinyal')->assertSuccessful();
        $this->assertSame(1, json_decode(File::get(SinyalTerminalCommand::hasil()), true)['hitung']['emiten']);
        $this->assertArrayHasKey('fwedge', json_decode(gzdecode(File::get(SinyalTerminalCommand::pola())), true)['jenis'], 'pola untuk Technical Labs ditulis di hitungan yang sama');
        $this->assertFalse(SinyalTerminalCommand::perlu(), 'data yang sama tidak dihitung dua kali');

        touch($this->folder.'/app/terminal/avenir-terminal-data.js', time() + 60);
        $this->assertTrue(SinyalTerminalCommand::perlu());
        File::delete($this->folder.'/app/terminal/terminal-data/BBCA.json');
        $this->artisan('terminal:sinyal')->assertFailed();
        $this->assertFalse(SinyalTerminalCommand::perlu(), 'sesudah gagal menunggu dulu');
        $this->assertFileExists(SinyalTerminalCommand::hasil(), 'hasil lama tetap ada');
    }
}
