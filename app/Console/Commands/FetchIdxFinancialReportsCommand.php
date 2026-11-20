<?php

namespace App\Console\Commands;

use App\Services\Idx\IdxFinancialReportService;
use Illuminate\Console\Command;

class FetchIdxFinancialReportsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'idx:fetch-financial-reports 
                            {--force : Abaikan cooldown rate-limit}
                            {--limit=50 : Jumlah maksimal data yang ditarik dari IDX}
                            {--year= : Tahun laporan keuangan (default tahun berjalan)}
                            {--period= : Periode laporan keuangan (TW1, TW2, TW3, audit, tahunan)}
                            {--test-telegram : Kirim notifikasi uji coba ke grup Telegram}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Memeriksa dan mengambil daftar laporan keuangan terbaru beserta file XLSX dari website resmi IDX';

    /**
     * Execute the console command.
     */
    public function handle(IdxFinancialReportService $service): int
    {
        if ($this->option('test-telegram')) {
            $this->info('Mengirim notifikasi uji coba ke Telegram...');
            $sent = $service->sendTelegramNotification([], isTest: true);
            if ($sent) {
                $this->info('Pesan uji coba berhasil dikirim ke grup Telegram!');
                return self::SUCCESS;
            } else {
                $this->error('Gagal mengirim pesan uji coba ke Telegram. Pastikan bot token dan chat ID sudah benar.');
                return self::FAILURE;
            }
        }

        $this->info('Memulai pengecekan laporan keuangan terbaru dari IDX...');

        $force = (bool) $this->option('force');
        $limit = (int) $this->option('limit');
        $year = $this->option('year') ?: null;
        $period = $this->option('period') ?: null;

        $result = $service->fetchLatestReports(
            pageSize: $limit,
            year: $year,
            period: $period,
            force: $force
        );

        if ($result['status'] === 'success') {
            $this->info($result['message']);
            $this->table(
                ['Status', 'Total Diambil dari IDX', 'Laporan Baru Disimpan'],
                [['Sukses', $result['total_fetched'], $result['new_count']]]
            );
            return self::SUCCESS;
        }

        if ($result['status'] === 'cooldown') {
            $this->warn($result['message']);
            return self::SUCCESS;
        }

        $this->error($result['message']);
        return self::FAILURE;
    }
}
