<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Menjalankan skrip cadangan Demo dengan mysqldump dan artisan tiruan. Tidak ada database yang disentuh. */
class CadanganDemoTest extends TestCase
{
    private const SKRIP = __DIR__.'/../../scripts/deploy/cadangan-demo.sh';

    private const UTUH = 'echo "CREATE TABLE \`migrations\` ("; echo "CREATE TABLE \`users\` ("; head -c 3000 /dev/urandom | base64; echo; echo "-- Dump completed on 2026-12-29 10:00:00"';

    private string $kerja;

    protected function setUp(): void
    {
        parent::setUp();
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Skripnya untuk server Linux.');
        }
        $this->kerja = sys_get_temp_dir().'/cadangan-'.bin2hex(random_bytes(6));
        mkdir($this->kerja.'/bin', 0777, true);
        mkdir($this->kerja.'/demo');
    }

    protected function tearDown(): void
    {
        if (isset($this->kerja)) {
            (new Process(['rm', '-rf', $this->kerja]))->run();
        }
        parent::tearDown();
    }

    private function tiruan(string $nama, string $isi): void
    {
        file_put_contents("$this->kerja/bin/$nama", "#!/usr/bin/env bash\n$isi\n");
        chmod("$this->kerja/bin/$nama", 0755);
    }

    private function jalan(array $argumen, int $minimal = 2000): Process
    {
        $p = new Process(['bash', self::SKRIP, ...$argumen], null, ['PATH' => "$this->kerja/bin:".getenv('PATH'), 'MIN_BYTE' => (string) $minimal]);
        $p->run();

        return $p;
    }

    /** @return string[] */
    private function berkas(string $folder = 'demo'): array
    {
        return array_values(array_diff(scandir("$this->kerja/$folder"), ['.', '..', 'sebelum-migrasi']));
    }

    private function lama(string $folder, int $jumlah): void
    {
        @mkdir("$this->kerja/$folder");
        for ($i = 1; $i <= $jumlah; $i++) {
            file_put_contents("$this->kerja/$folder/db_uji_2026-12-0{$i}_100000.sql.gz", 'lama');
        }
    }

    public function test_cadangan_utuh_disimpan_dan_yang_lama_dirapikan(): void
    {
        $this->tiruan('mysqldump', self::UTUH);
        $this->lama('demo', 3);
        $p = $this->jalan(['buat', "$this->kerja/demo", 'db_uji']);

        $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
        $this->assertFileExists(trim($p->getOutput()));
        $this->assertStringContainsString('2 tabel', $p->getErrorOutput());
        $this->assertSame(['db_uji_2026-12-03_100000.sql.gz', basename(trim($p->getOutput()))], $this->berkas());
    }

    public static function cadanganBuruk(): array
    {
        return [
            'mysqldump gagal' => ['echo "mysqldump: Got error: 2002" >&2; exit 2', 'gagal dibuat'],
            'gagal di tengah' => [self::UTUH.'; exit 3', 'gagal dibuat'],
            'kosong' => ['exit 0', 'minimal 2000'],
            'database tanpa tabel' => ['head -c 3000 /dev/urandom | base64; echo "-- Dump completed on 2026-12-29"', 'tidak berisi tabel'],
            'tanpa isi yang dikenal' => ['head -c 3000 /dev/urandom | base64', 'kosong atau rusak'],
            'terpotong tanpa pesan gagal' => ['echo "CREATE TABLE \`migrations\` ("; head -c 3000 /dev/urandom | base64', 'terpotong'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cadanganBuruk')]
    public function test_cadangan_buruk_menghentikan_pemasangan_dan_yang_lama_tetap_ada(string $mysqldump, string $pesan): void
    {
        $this->tiruan('mysqldump', $mysqldump);
        $this->lama('demo', 3);
        $sebelum = $this->berkas();
        $p = $this->jalan(['buat', "$this->kerja/demo", 'db_uji']);

        $this->assertSame(1, $p->getExitCode());
        $this->assertSame('', $p->getOutput());
        $this->assertStringContainsString('PEMASANGAN DIHENTIKAN', $p->getErrorOutput());
        $this->assertStringContainsString($pesan, $p->getErrorOutput());
        $this->assertSame($sebelum, $this->berkas());
    }

    public function test_berkas_gzip_yang_rusak_ketahuan(): void
    {
        $this->tiruan('mysqldump', self::UTUH);
        // gzip tiruan memotong hasilnya, seperti disk yang penuh tanpa pesan
        $this->tiruan('gzip', 'if [ "$1" = "-dc" ]; then exec /usr/bin/env -i PATH=/usr/bin:/bin gzip "$@"; fi; /usr/bin/env -i PATH=/usr/bin:/bin gzip | head -c 2500');
        $p = $this->jalan(['buat', "$this->kerja/demo", 'db_uji']);

        $this->assertSame(1, $p->getExitCode());
        $this->assertStringContainsString('kosong atau rusak', $p->getErrorOutput());
        $this->assertSame([], $this->berkas());
    }

    public function test_cadangan_sebelum_migrasi_disimpan_terpisah(): void
    {
        $this->lama('demo', 1);
        $this->lama('demo/sebelum-migrasi', 6);
        $berkas = "$this->kerja/demo/db_uji_2026-12-09_100000.sql.gz";
        // Status yang tidak terbaca juga dianggap ada migrasi
        foreach (['echo "2026_12_29_baru .... Pending"', 'echo "Migration table not found." >&2; exit 1'] as $i => $artisan) {
            $this->tiruan('artisan', $artisan);
            $berkas = "$this->kerja/demo/db_uji_2026-12-1{$i}_100000.sql.gz";
            file_put_contents($berkas, 'baru');
            $p = $this->jalan(['sebelum-migrasi', $berkas, 'artisan']);
            $this->assertSame(0, $p->getExitCode(), $p->getErrorOutput());
            $this->assertFileDoesNotExist($berkas);
            $this->assertContains(basename($berkas), $this->berkas('demo/sebelum-migrasi'));
            $this->assertCount(5, $this->berkas('demo/sebelum-migrasi'));
        }
        $this->assertSame(['db_uji_2026-12-01_100000.sql.gz'], $this->berkas());

        // Cadangan biasa berikutnya tidak menghapus yang sebelum migrasi
        $this->tiruan('mysqldump', self::UTUH);
        $this->assertSame(0, $this->jalan(['buat', "$this->kerja/demo", 'db_uji'])->getExitCode());
        $this->assertCount(5, $this->berkas('demo/sebelum-migrasi'));
    }

    public function test_tanpa_migrasi_baru_cadangannya_tetap_di_tempat(): void
    {
        $this->lama('demo', 1);
        $this->tiruan('artisan', 'echo "$*" > "'.$this->kerja.'/perintah"; echo "  INFO  No pending migrations."');
        $berkas = "$this->kerja/demo/db_uji_2026-12-01_100000.sql.gz";
        $this->assertSame(0, $this->jalan(['sebelum-migrasi', $berkas, 'artisan'])->getExitCode());
        $this->assertFileExists($berkas);
        $this->assertSame("migrate:status --pending --no-ansi\n", file_get_contents("$this->kerja/perintah"));
        $this->assertSame(1, $this->jalan(['sebelum-migrasi', "$this->kerja/demo/hilang.sql.gz", 'artisan'])->getExitCode());
    }

    public function test_alur_demo_memeriksa_cadangan_sebelum_kode_dan_migrasi(): void
    {
        $alur = file_get_contents(__DIR__.'/../../.github/workflows/deploy-demo.yml');
        $urutan = array_map(fn ($x) => strpos($alur, $x), ['git fetch origin master', ' buat ', 'git checkout -f master', ' sebelum-migrasi ', 'artisan migrate --force']);
        $this->assertNotContains(false, $urutan);
        $rapi = $urutan;
        sort($rapi);
        $this->assertSame($rapi, $urutan);
    }
}
