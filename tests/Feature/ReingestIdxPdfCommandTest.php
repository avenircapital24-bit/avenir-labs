<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ReingestIdxPdfCommandTest extends TestCase
{
    public function test_dry_run_preserves_files_and_replay_removes_quarantined_copies(): void
    {
        $root = sys_get_temp_dir() . '/avenir-idx-' . bin2hex(random_bytes(8));
        $originalStorage = $this->app->storagePath();
        $path = getenv('PATH');
        $this->app->useStoragePath($root);

        try {
            $public = $root . '/app/public';
            File::ensureDirectoryExists($public . '/idx_pdfs');
            File::ensureDirectoryExists($public . '/ownership_data');
            $stub = $root . '/pdftotext';
            file_put_contents($stub, "#!/bin/sh\ncat -- \"\$2\"\n");
            chmod($stub, 0700);
            putenv("PATH={$root}:{$path}");

            file_put_contents($public . '/idx_pdfs/lsip.pdf', "Nama Perusahaan Tbk : LSIP - Test\nNama (sesuai SID) : null\n");
            $legacy = ['ticker' => 'LSIP', 'pdfUrl' => '/storage/idx_pdfs/lsip.pdf'];
            $unrelated = ['ticker' => 'TEST'];
            $core = $public . '/ownership_data/ownership_data_1.json';
            $history = $public . '/ownership_data/ownership_history_1.json';
            file_put_contents($core, json_encode(['changes' => [$legacy, $unrelated]], JSON_THROW_ON_ERROR));
            file_put_contents($history, json_encode(['insiderData' => ['snapshots' => [
                ['issuers' => ['LSIP' => [$legacy], 'TEST' => [$unrelated]]],
            ]]], JSON_THROW_ON_ERROR));

            $before = [file_get_contents($core), file_get_contents($history)];
            $this->artisan('ownership:reingest-idx', ['--pdf' => ['lsip.pdf'], '--snapshot' => '1', '--dry-run' => true])->assertSuccessful();
            $this->assertSame($before, [file_get_contents($core), file_get_contents($history)]);

            $this->artisan('ownership:reingest-idx', ['--pdf' => ['lsip.pdf']])->assertSuccessful();
            $after = [file_get_contents($core), file_get_contents($history)];
            $this->assertSame([$unrelated], json_decode($after[0], true)['changes']);
            $this->assertSame(['LSIP' => [], 'TEST' => [$unrelated]], json_decode($after[1], true)['insiderData']['snapshots'][0]['issuers']);

            $this->artisan('ownership:reingest-idx', ['--pdf' => ['lsip.pdf']])->assertSuccessful();
            $this->assertSame($after, [file_get_contents($core), file_get_contents($history)]);
        } finally {
            putenv($path === false ? 'PATH' : "PATH={$path}");
            $this->app->useStoragePath($originalStorage);
            File::deleteDirectory($root);
        }
    }
}