<?php

namespace App\Console\Commands;

use App\Services\ResearchPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class MovePremiumResearchPdfs extends Command
{
    protected $signature = 'research:privatize-pdfs {--apply : Move files after inventory validation}';
    protected $description = 'Inventory premium research PDFs; move to private storage only with --apply';

    public function handle(): int
    {
        try {
            $files = [];
            $free = [];
            $rows = DB::table('research')->whereNotNull('pdf_path')->where('pdf_path', '!=', '')
                ->get(['pdf_path', 'is_premium']);
            foreach ($rows as $row) {
                $name = ResearchPdf::filename($row->pdf_path);
                if (!$row->is_premium) {
                    $free[$name] = true;
                    continue;
                }
                $files[$name] = $row->pdf_path;
            }
            if (array_intersect_key($files, $free)) {
                throw new RuntimeException('PDF dipakai bersama riset gratis dan premium.');
            }
            $moves = [];
            foreach ($files as $reference) {
                $source = ResearchPdf::path($reference, false);
                $target = ResearchPdf::path($reference, true);
                if (is_file($target) && !file_exists($source)) {
                    continue;
                }
                if (!is_file($source) || file_exists($target) || !str_starts_with(ltrim($reference, '/'), 'storage/')) {
                    throw new RuntimeException('File tidak ditemukan atau tujuan sudah terisi.');
                }
                $moves[$source] = $target;
            }
            $this->info('Premium: '.count($files).'; already private: '.(count($files)-count($moves)).'; to move: '.count($moves));
            if (!$this->option('apply') || !$moves) {
                return self::SUCCESS;
            }
            $directory = dirname(reset($moves));
            File::ensureDirectoryExists($directory, 0750);
            if (realpath($directory) !== $directory) {
                throw new RuntimeException('Lokasi privat tidak aman.');
            }
            foreach ($moves as $source => $target) {
                // Hard links never overwrite an existing destination. Both directories must share a filesystem.
                if (!@link($source, $target) || !@unlink($source)) {
                    throw new RuntimeException('Perpindahan terhenti; periksa kedua lokasi sebelum melanjutkan.');
                }
            }
            $this->info('Moved: '.count($moves));

            return self::SUCCESS;
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}