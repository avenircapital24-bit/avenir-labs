<?php

namespace App\Console\Commands;

use App\Services\Idx\IdxXlsxFetcher;
use App\Services\LaporanKeuangan\LaporanTertukar;
use App\Services\LaporanKeuangan\PengisiLaporan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TarikIdxCommand extends Command
{
    protected $signature = 'fs:tarik-idx
        {--kode= : Daftar kode emiten dipisah koma, mis. ADMR,TOWR}
        {--tahun=2025,2026 : Daftar tahun laporan dipisah koma}
        {--periode=I,II,III,Tahunan : Daftar periode dipisah koma}
        {--detik=180 : Batas waktu eksekusi dalam detik}
        {--jeda=300 : Jeda antar unduhan dalam milidetik agar server ringan}
        {--coba : Cek ketersediaan URL saja tanpa mengunduh atau menulis ke DB}';

    protected $description = 'Tarik laporan keuangan XLSX yang belum ada di DB langsung dari idx.id dengan pengaman RAM/disk';

    public function handle(IdxXlsxFetcher $fetcher, PengisiLaporan $pengisi): int
    {
        $lock = fopen(storage_path('framework/cache/fs-tarik-idx.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->warn('Proses fs:tarik-idx lain sedang berjalan.');

            return self::FAILURE;
        }

        try {
            if ($alasan = $pengisi->alasanBerhenti()) {
                $this->warn("Ditunda demi keamanan server: {$alasan}");

                return self::SUCCESS;
            }

            $tickers = $this->parseCsvOption((string) $this->option('kode'));
            if (empty($tickers)) {
                $tickers = DB::table('master_stocks')->orderBy('code')->pluck('code')->all();
            }

            $years = array_map('intval', $this->parseCsvOption((string) $this->option('tahun')));
            $periods = $this->parseCsvOption((string) $this->option('periode'));
            $maxSeconds = max(10, (int) $this->option('detik'));
            $delayUs = max(0, (int) $this->option('jeda')) * 1000;
            $dryRun = (bool) $this->option('coba');
            $deadline = microtime(true) + $maxSeconds;

            $existing = $this->loadExistingFilings($tickers, $years);
            $stats = ['ok' => 0, 'ada' => 0, 'tidak_ada' => 0, 'gagal' => 0];

            foreach ($tickers as $kode) {
                $kode = strtoupper(trim($kode));
                foreach ($years as $year) {
                    foreach ($periods as $period) {
                        if (microtime(true) >= $deadline) {
                            $this->warn("Batas waktu {$maxSeconds} detik tercapai.");
                            break 3;
                        }
                        if ($alasan = $pengisi->alasanBerhenti()) {
                            $this->warn("Berhenti aman: {$alasan}");
                            break 3;
                        }

                        $norm = IdxXlsxFetcher::normalizePeriod($period);
                        if (! $norm) {
                            continue;
                        }
                        $key = "{$kode}|{$year}|{$norm[1]}";
                        if (isset($existing[$key])) {
                            $stats['ada']++;
                            continue;
                        }

                        if ($dryRun) {
                            $url = IdxXlsxFetcher::buildIdxIdUrl($kode, $year, $period);
                            $ok = $url && $fetcher->probeUrl($url);
                            $this->line(($ok ? '[ADA] ' : '[404] ') . "{$kode} {$year} {$norm[1]}");
                            $stats[$ok ? 'ok' : 'tidak_ada']++;
                        } else {
                            $res = $fetcher->fetchAndIngest($kode, $year, $period);
                            if ($res['status'] === 'ok') {
                                $stats['ok']++;
                                $this->line("[OK] {$kode} {$year} {$norm[1]} -> filing #" . ($res['filing_id'] ?? '-'));
                            } elseif ($res['status'] === 'not_found') {
                                $stats['tidak_ada']++;
                            } elseif ($res['status'] === 'skipped_busy') {
                                $this->warn("Berhenti aman: {$res['message']}");
                                break 3;
                            } else {
                                $stats['gagal']++;
                                $this->warn("[GAGAL] {$kode} {$year} {$norm[1]}: {$res['message']}");
                            }
                        }

                        if ($delayUs > 0) {
                            usleep($delayUs);
                        }
                    }
                }
            }

            $this->info('Ringkasan fs:tarik-idx: ' . json_encode($stats));

            return self::SUCCESS;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return list<string> */
    private function parseCsvOption(string $raw): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($v) => $v !== ''));
    }

    /** @return array<string, bool> */
    private function loadExistingFilings(array $tickers, array $years): array
    {
        $map = [];
        $q = DB::table('fs_filings as f')->leftJoin('fs_source_documents as d', 'd.id', '=', 'f.source_document_id')->whereIn('f.fiscal_year', $years);
        if (! empty($tickers)) {
            $q->whereIn('f.kode', array_map('strtoupper', $tickers));
        }
        foreach ($q->get(['f.id', 'f.kode', 'f.fiscal_year', 'f.quarter', 'd.original_filename']) as $row) {
            // Yang isinya milik emiten lain belum dihitung ada, supaya laporan aslinya tetap ditarik.
            $nama = LaporanTertukar::kodeDiNama($row->original_filename);
            if ($nama !== null && $nama !== $row->kode && in_array((int) $row->id, LaporanTertukar::ditahan($row->kode), true)) {
                continue;
            }
            $norm = IdxXlsxFetcher::normalizePeriod((string) $row->quarter);
            if ($norm) {
                $map["{$row->kode}|{$row->fiscal_year}|{$norm[1]}"] = true;
            }
        }

        return $map;
    }
}
