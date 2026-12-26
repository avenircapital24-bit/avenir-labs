<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\InvezgoQuotaNotificationService;

class CheckInvezgoQuotaCommand extends Command
{
    protected $signature = 'invezgo:check-quota
                            {--notify : Kirim notifikasi alert ke Telegram & Email jika status tidak aman}
                            {--force  : Paksa kirim notifikasi uji coba ke Telegram & Email terlepas dari status kuota}';

    protected $description = 'Periksa sisa kuota Invezgo API dan estimasi kecukupan untuk hari bursa berikutnya (Senin-Jumat).';

    public function handle(InvezgoQuotaNotificationService $quotaNotifier): int
    {
        $this->info("=== Audit Sisa Kuota Invezgo API ===");

        $force = (bool) $this->option('force');
        $notify = (bool) $this->option('notify') || $force;

        $quota = $quotaNotifier->getQuotaStatus();

        $this->table(
            ['Metrik Kuota', 'Nilai'],
            [
                ['Sisa Kuota Token',          number_format($quota['remaining'], 0, ',', '.') . ' Token'],
                ['Terpakai Bulan Ini',        number_format($quota['used_this_month'], 0, ',', '.') . ' Token'],
                ['Batas Kuota Bulanan',       number_format($quota['monthly_limit'], 0, ',', '.') . ' Token'],
                ['Kebutuhan Harian Bursa',    '~' . number_format($quota['daily_requirement'], 0, ',', '.') . ' Token / hari bursa'],
                ['Estimasi Daya Tahan',       '± ' . $quota['days_remaining'] . ' Hari Kerja Bursa'],
                ['Cukup untuk Hari Kerja Besok?', $quota['is_sufficient_for_tomorrow'] ? '✅ YA (CUKUP)' : '❌ TIDAK (KURANG / HABIS)'],
                ['Status API',                $quota['api_status']],
                ['Status Monitoring',         $quota['status_label']],
            ]
        );

        if ($notify) {
            $this->info("Mengirim notifikasi alert kuota...");
            $res = $quotaNotifier->checkAndNotify(force: $force, context: 'Dipicu via command invezgo:check-quota');
            if ($res['notified']) {
                $ch = $res['channels'];
                $this->info("Hasil Pengiriman Notifikasi:");
                $this->line("• Telegram Bot (Avenir Monitoring) : " . ($ch['telegram'] ? '✅ Terkirim' : '❌ Gagal'));
                $this->line("• Email Admin (avenircapital24)     : " . ($ch['email'] ? '✅ Terkirim' : '❌ Gagal'));
                $this->line("• Sistem Log & Database            : " . ($ch['system'] ? '✅ Tercatat' : '❌ Gagal'));
            } else {
                $alasan = $quota['status'] === 'safe' ? 'kuota masih aman' : 'status yang sama sudah dikabarkan hari ini';
                $this->info("ℹ️ Notifikasi tidak dikirim karena {$alasan} (Gunakan flag --force jika ingin test kirim).");
            }
        }

        return self::SUCCESS;
    }
}

