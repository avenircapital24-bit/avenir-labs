<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ClearPythonBridgeCache extends Command
{
    protected $signature = 'python:clear-cache';
    protected $description = 'Membersihkan semua data cache / output python di storage/app/python_bridge agar script python di-run ulang dengan logika terbaru.';

    public function handle(): int
    {
        $path = storage_path('app/python_bridge');
        
        if (!File::exists($path)) {
            $this->info("Folder {$path} tidak ditemukan.");
            return self::SUCCESS;
        }

        // Hapus semua folder dan file di dalam python_bridge
        $directories = File::directories($path);
        $files = File::files($path);
        
        $countDirs = count($directories);
        $countFiles = count($files);

        foreach ($directories as $dir) {
            File::deleteDirectory($dir);
        }

        foreach ($files as $file) {
            File::delete($file);
        }

        $this->info("Berhasil menghapus {$countDirs} direktori dan {$countFiles} file dari cache Python Bridge.");
        $this->comment("Hasil perhitungan Python selanjutnya akan dieksekusi ulang dari nol menggunakan script terbaru.");

        return self::SUCCESS;
    }
}
