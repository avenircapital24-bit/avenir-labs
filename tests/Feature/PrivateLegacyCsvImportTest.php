<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PrivateLegacyCsvImportTest extends TestCase
{
    public function test_import_refuses_missing_private_directory_and_csv_symlinks(): void
    {
        $original = $this->app->storagePath();
        $temporary = sys_get_temp_dir() . '/avenir-legacy-test-' . bin2hex(random_bytes(8));
        $this->app->useStoragePath($temporary);

        try {
            $this->artisan('avenir:import-legacy-data')
                ->expectsOutputToContain('Legacy import requires a real directory')
                ->assertFailed();

            $directory = $temporary . '/app/private/legacy-import/csv-supabase';
            File::ensureDirectoryExists($directory);
            file_put_contents($temporary . '/fixture.csv', "id\n1\n");
            symlink($temporary . '/fixture.csv', $directory . '/research_meta_rows.csv');

            $this->artisan('avenir:import-legacy-data')
                ->expectsOutputToContain('Legacy import only accepts regular CSV files')
                ->assertFailed();
        } finally {
            $this->app->useStoragePath($original);
            File::deleteDirectory($temporary);
        }
    }
}