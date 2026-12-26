<?php

namespace App\Services;

use App\Console\Commands\SyncBrokerSummaryFromInvezgoCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class InvezgoQuotaNotificationService
{
    /**
     * Hitung status kuota Invezgo API bulan berjalan dan evaluasi kecukupan untuk hari bursa berikutnya.
     */
    public function getQuotaStatus(bool $hit429 = false, bool $hit401 = false): array
    {
        $monthlyLimit = (int) config('services.invezgo.monthly_limit', env('INVEZGO_MONTHLY_LIMIT', 30000));

        // Hitung total credits terpakai bulan ini dari api_sync_logs (provider invezgo)
        $logs = DB::table('api_sync_logs')
            ->where('provider', 'invezgo')
            ->whereNotIn('status', ['quota_alert', 'quota_exhausted'])
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year);
        $usedThisMonth = (int) (clone $logs)->sum('credits_used');

        // Fallback jika log belum tercatat: hitung data unik emiten di broker_summaries bulan berjalan
        if (!(clone $logs)->where('endpoint', 'like', '/analysis/summary/stock/%')->where('endpoint', '!=', '/analysis/summary/stock/batch')->exists()) {
            $usedThisMonth = (int) DB::query()->fromSub(DB::table('broker_summaries')
                ->where('date', '>=', now()->startOfMonth()->toDateString())
                ->where('date', '<=', now()->endOfMonth()->toDateString())
                ->where('market', 'RG')->select('kode', 'date')->distinct(), 'sessions')->count();
        }

        $remaining = max(0, $monthlyLimit - $usedThisMonth);

        // Kebutuhan rata-rata 1 hari kerja bursa (~850 - 900 emiten aktif transaksi reguler)
        $dailyRequirement = 900;
        $daysRemaining = $remaining > 0 ? (int) floor($remaining / $dailyRequirement) : 0;
        $isSufficientForTomorrow = $remaining >= $dailyRequirement;

        // Tentukan status kuota
        if ($hit401) {
            $status = 'expired';
            $statusLabel = 'UNAUTHORIZED (HTTP 401)';
            $statusColor = '#ef4444'; // Red
        } elseif ($hit429) {
            $status = 'rate_limited';
            $statusLabel = 'RATE LIMIT / KUOTA (HTTP 429)';
            $statusColor = '#ef4444';
        } elseif ($remaining <= 0) {
            $status = 'exhausted';
            $statusLabel = 'ESTIMASI KUOTA HABIS';
            $statusColor = '#ef4444'; // Red
        } elseif (!$isSufficientForTomorrow) {
            $status = 'critical';
            $statusLabel = 'KRITIS (Tidak Cukup untuk Besok)';
            $statusColor = '#f97316'; // Orange-Red
        } elseif ($remaining < ($dailyRequirement * 3)) {
            $status = 'warning';
            $statusLabel = 'PERINGATAN (< 3 Hari Bursa)';
            $statusColor = '#eab308'; // Yellow
        } else {
            $status = 'safe';
            $statusLabel = 'AMAN';
            $statusColor = '#10b981'; // Green
        }

        return [
            'monthly_limit'              => $monthlyLimit,
            'used_this_month'            => $usedThisMonth,
            'remaining'                  => $remaining,
            'daily_requirement'          => $dailyRequirement,
            'days_remaining'             => $daysRemaining,
            'is_sufficient_for_tomorrow' => $isSufficientForTomorrow,
            'api_status'                 => $hit401 ? 'UNAUTHORIZED (HTTP 401)' : ($hit429 ? 'RATE LIMIT / KUOTA (HTTP 429)' : 'Tidak ada penolakan 401/429 yang dilaporkan'),
            'status'                     => $status,
            'status_label'               => $statusLabel,
            'status_color'               => $statusColor,
            'hit_429'                    => $hit429,
            'hit_401'                    => $hit401,
        ];
    }

    private function sudahDikabarkan(array $quota): bool
    {
        return DB::table('api_sync_logs')
            ->where('provider', 'invezgo')
            ->where('endpoint', '/quota-alert')
            ->where('created_at', '>=', now()->startOfDay())
            ->where('error_message', 'like', "%Status: {$quota['status_label']}.%")
            ->exists();
    }

    /** Kabar malam hari kalau broker summary satu tanggal masih kurang sesudah percobaan terakhir. */
    public function kabariBelumLengkap(array $tanggal, string $market = 'RG'): bool
    {
        $token = 0;
        $rincian = array_map(function ($t) use ($market, &$token) {
            $aktif = DB::table('stock_prices')->where('date', $t)->where('volume', '>', 0)->distinct()->pluck('kode')
                ->filter(fn ($k) => SyncBrokerSummaryFromInvezgoCommand::isSyncableStockCode((string) $k));
            $masuk = DB::table('broker_summaries')->where('date', $t)->where('market', $market)->distinct()->pluck('kode');
            $kurang = $aktif->diff($masuk)->count();
            $token += $kurang;

            return "{$t}: " . ($aktif->count() - $kurang) . " dari {$aktif->count()} emiten";
        }, $tanggal);
        Log::alert('BROKSUM_BELUM_LENGKAP: ' . implode('; ', $rincian));

        $botToken = config('services.telegram.bot_token');
        $chatId = config('services.telegram.chat_id');
        if (empty($botToken) || empty($chatId)) {
            return false;
        }

        try {
            return Http::asForm()->timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                'chat_id' => $chatId,
                'parse_mode' => 'HTML',
                'text' => "⚠️ <b>BROKER SUMMARY BELUM LENGKAP</b>\n\n" . implode("\n", $rincian)
                    . "\n\nPercobaan otomatis malam ini sudah selesai. Ambil ulang tanggal itu dari Admin, EOD Uploads, Broker Summary. Yang sudah masuk dilewati, yang masih kosong ditanyakan lagi, paling banyak sekitar " . number_format($token, 0, ',', '.') . ' token.',
            ])->successful();
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim kabar broker summary belum lengkap: ' . $e->getMessage());

            return false;
        }
    }

    private function recommendedAction(array $quota): string
    {
        return match ($quota['status']) {
            'expired' => 'Periksa validitas API token dan status langganan Invezgo. HTTP 401 bukan bukti kuota habis.',
            'rate_limited' => 'Periksa batas request dan saldo resmi Invezgo sebelum mencoba ulang. HTTP 429 belum membuktikan kuota bulanan habis.',
            'exhausted', 'critical', 'warning' => 'Cek saldo resmi Invezgo. Top-up hanya jika saldo resmi tidak mencukupi.',
            default => 'Pantau estimasi pemakaian dan cocokkan dengan saldo resmi Invezgo.',
        };
    }

    /**
     * Kirim notifikasi lengkap (Telegram Bot, Email Admin, & Sistem Log) jika kuota kritis/habis.
     */
    public function checkAndNotify(bool $hit429 = false, bool $force = false, ?string $context = null, bool $hit401 = false): array
    {
        $quota = $this->getQuotaStatus($hit429, $hit401);

        // Hanya kirim notifikasi jika status tidak aman (warning, critical, exhausted) atau dipaksa ($force)
        if ($quota['status'] === 'safe' && !$force) {
            return [
                'notified' => false,
                'quota'    => $quota,
                'reason'   => 'Quota is safe',
            ];
        }

        // Sinkron dicoba tiap 15 menit, jadi status yang sama cukup dikabarkan sekali sehari
        if (!$force && $this->sudahDikabarkan($quota)) {
            return [
                'notified' => false,
                'quota'    => $quota,
                'reason'   => 'Already notified today',
            ];
        }

        $results = [
            'telegram' => false,
            'email'    => false,
            'system'   => false,
        ];

        // 1. Kirim Telegram Bot Alert ke grup AVENIR MONITORING
        $results['telegram'] = $this->sendTelegramAlert($quota, $context);

        // 2. Kirim Email Alert ke Admin (avenircapital24@gmail.com & admin)
        $results['email'] = $this->sendEmailAlert($quota, $context);

        // 3. Catat ke Sistem (Log Alert & api_sync_logs)
        $results['system'] = $this->logSystemAlert($quota, $context);

        return [
            'notified' => true,
            'quota'    => $quota,
            'channels' => $results,
        ];
    }

    /**
     * Kirim pesan alert ke Telegram Bot grup AVENIR MONITORING.
     */
    public function sendTelegramAlert(array $quota, ?string $context = null): bool
    {
        $botToken = config('services.telegram.bot_token', env('TELEGRAM_MONITORING_BOT_TOKEN', '8576860546:AAFUnFYRs9bttwsxgKBMyYvh5LJ4B9LCads'));
        $chatId   = config('services.telegram.chat_id', env('TELEGRAM_MONITORING_CHAT_ID', '-1004413785531'));

        if (empty($botToken) || empty($chatId)) {
            Log::warning('InvezgoQuotaNotification: Telegram bot token or chat ID is empty.');
            return false;
        }

        $timeStr = now()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') . ' WIB';
        $icon = ($quota['status'] === 'exhausted') ? '🚨' : (($quota['status'] === 'critical') ? '⚠️' : 'ℹ️');

        $message = "{$icon} <b>PERINGATAN KUOTA TOKEN INVEZGO API — AVENIR MONITORING</b>\n\n";
        $message .= "🕒 <b>Waktu:</b> {$timeStr}\n";
        $message .= "📊 <b>Status API:</b> {$quota['api_status']}\n";
        $message .= "<b>Estimasi kuota harian:</b> " . ($quota['is_sufficient_for_tomorrow'] ? 'CUKUP' : 'TIDAK CUKUP') . "\n\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "• <b>Sisa Kuota Estimasi:</b> " . number_format($quota['remaining'], 0, ',', '.') . " Token\n";
        $message .= "• <b>Estimasi Terpakai Bulan Ini:</b> " . number_format($quota['used_this_month'], 0, ',', '.') . " Token\n";
        $message .= "• <b>Batas Bulanan:</b> " . number_format($quota['monthly_limit'], 0, ',', '.') . " Token\n";
        $message .= "• <b>Kebutuhan Harian:</b> ~" . number_format($quota['daily_requirement'], 0, ',', '.') . " Token / hari kerja bursa\n";
        $message .= "• <b>Estimasi Daya Tahan:</b> ± {$quota['days_remaining']} Hari Kerja Bursa\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

        if (!$quota['is_sufficient_for_tomorrow']) {
            $message .= "🔴 <b>PERINGATAN KERJA BESOK:</b>\n";
            $message .= "Kuota saat ini <b>TIDAK CUKUP</b> untuk menjalankan penarikan data Broker Summary pada hari kerja besok (Senin–Jumat).\n\n";
        }

        if ($context) {
            $message .= "📝 <b>Catatan Sistem:</b> {$context}\n\n";
        }

        $message .= "👉 <b>Tindakan Diperlukan:</b>\n";
        $message .= $this->recommendedAction($quota) . "\n\n";
        $message .= "• <a href=\"https://researchavenir.com/admin/eod-uploads\">Buka Halaman Admin EOD & Broker Sync</a>";

        try {
            $response = Http::asForm()->timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                'chat_id'                  => $chatId,
                'text'                     => $message,
                'parse_mode'               => 'HTML',
                'disable_web_page_preview' => false,
            ]);

            $json = $response->json();
            if (!$response->successful() && !empty($json['parameters']['migrate_to_chat_id'])) {
                $migratedId = (string) $json['parameters']['migrate_to_chat_id'];
                $retryResponse = Http::asForm()->timeout(10)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                    'chat_id'                  => $migratedId,
                    'text'                     => $message,
                    'parse_mode'               => 'HTML',
                    'disable_web_page_preview' => false,
                ]);
                return $retryResponse->successful();
            }

            return $response->successful();

        } catch (\Throwable $e) {
            Log::error('InvezgoQuotaNotification: Gagal mengirim telegram alert: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Kirim email alert ke admin utama & email CC avenircapital24@gmail.com.
     */
    public function sendEmailAlert(array $quota, ?string $context = null): bool
    {
        $primaryEmail = env('INVEZGO_ALERT_EMAIL', env('ADMIN_CC_EMAIL', 'avenircapital24@gmail.com'));
        $adminEmail   = env('ADMIN_NOTIFICATION_EMAIL', 'admin@researchavenir.com');
        $senderEmail  = env('MAIL_FROM_ADDRESS', 'admin@avenirfortuna.com');
        $senderName   = env('MAIL_FROM_NAME', 'Avenir Research Monitor');

        $recipients = array_unique(array_filter([$primaryEmail, $adminEmail]));
        if (empty($recipients)) {
            Log::warning('InvezgoQuotaNotification: Tidak ada recipient email yang valid.');
            return false;
        }

        $subject = "[MONITORING] Invezgo API — {$quota['status_label']}";

        $timeStr = now()->timezone('Asia/Jakarta')->format('d F Y, H:i:s') . ' WIB';

        $html = "
        <div style=\"font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background-color: #0b0f17; color: #f1f5f9; padding: 30px; border-radius: 12px; max-width: 650px; margin: 0 auto; border: 1px solid #1e293b;\">
            <div style=\"border-bottom: 2px solid {$quota['status_color']}; padding-bottom: 16px; margin-bottom: 24px;\">
                <h2 style=\"margin: 0; color: #f8fafc; font-size: 20px;\">
                    <span style=\"color: {$quota['status_color']};\">●</span> Laporan Pemantauan Kuota Invezgo API
                </h2>
                <p style=\"margin: 6px 0 0; color: #94a3b8; font-size: 13px;\">Avenir Research Intelligence Server • {$timeStr}</p>
            </div>

            <div style=\"background-color: #151d2c; border-left: 4px solid {$quota['status_color']}; padding: 16px; border-radius: 8px; margin-bottom: 24px;\">
                <p style=\"margin: 0; font-size: 14px; font-weight: 600; color: #f8fafc;\">
                    Status: <span style=\"color: {$quota['status_color']}; text-transform: uppercase;\">{$quota['status_label']}</span>
                </p>
                <p style=\"margin: 6px 0 0; font-size: 13px; color: #cbd5e1; line-height: 1.5;\">
                    Status API: {$quota['api_status']}. Estimasi kuota harian: " . ($quota['is_sufficient_for_tomorrow'] ? 'CUKUP' : 'TIDAK CUKUP') . ".
                </p>
            </div>

            <table style=\"width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 13px;\">
                <tr style=\"border-bottom: 1px solid #1e293b;\">
                    <td style=\"padding: 10px 0; color: #94a3b8;\">Estimasi Sisa Kuota</td>
                    <td style=\"padding: 10px 0; font-weight: 700; color: {$quota['status_color']}; text-align: right;\">" . number_format($quota['remaining'], 0, ',', '.') . " Token</td>
                </tr>
                <tr style=\"border-bottom: 1px solid #1e293b;\">
                    <td style=\"padding: 10px 0; color: #94a3b8;\">Estimasi Token Terpakai Bulan Ini</td>
                    <td style=\"padding: 10px 0; font-weight: 600; color: #f8fafc; text-align: right;\">" . number_format($quota['used_this_month'], 0, ',', '.') . " Token</td>
                </tr>
                <tr style=\"border-bottom: 1px solid #1e293b;\">
                    <td style=\"padding: 10px 0; color: #94a3b8;\">Batas Kuota Bulanan</td>
                    <td style=\"padding: 10px 0; font-weight: 600; color: #f8fafc; text-align: right;\">" . number_format($quota['monthly_limit'], 0, ',', '.') . " Token</td>
                </tr>
                <tr style=\"border-bottom: 1px solid #1e293b;\">
                    <td style=\"padding: 10px 0; color: #94a3b8;\">Estimasi Kebutuhan Harian</td>
                    <td style=\"padding: 10px 0; color: #cbd5e1; text-align: right;\">~" . number_format($quota['daily_requirement'], 0, ',', '.') . " Token / Hari</td>
                </tr>
                <tr>
                    <td style=\"padding: 10px 0; color: #94a3b8;\">Daya Tahan Kuota</td>
                    <td style=\"padding: 10px 0; font-weight: 700; color: {$quota['status_color']}; text-align: right;\">± {$quota['days_remaining']} Hari Kerja Bursa</td>
                </tr>
            </table>

            " . ($context ? "<p style=\"font-size: 12px; color: #94a3b8; background: #0f172a; padding: 10px; border-radius: 6px;\"><b>Konteks:</b> {$context}</p>" : "") . "

            <div style=\"background-color: #0d1522; padding: 18px; border-radius: 8px; text-align: center; margin-top: 24px;\">
                <p style=\"margin: 0 0 12px; font-size: 13px; color: #cbd5e1;\">" . $this->recommendedAction($quota) . "</p>
                <a href=\"https://researchavenir.com/admin/eod-uploads\" style=\"display: inline-block; background-color: #10b981; color: #022c22; font-weight: 700; font-size: 13px; padding: 10px 22px; border-radius: 6px; text-decoration: none;\">Buka Admin Panel Avenir</a>
            </div>
        </div>
        ";

        try {
            Mail::html($html, function ($message) use ($recipients, $subject, $senderEmail, $senderName) {
                $message->from($senderEmail, $senderName)
                        ->to($recipients)
                        ->subject($subject);
            });
            return true;
        } catch (\Throwable $e) {
            Log::error('InvezgoQuotaNotification: Gagal mengirim email alert: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Catat alert ke database api_sync_logs dan Laravel system log.
     */
    public function logSystemAlert(array $quota, ?string $context = null): bool
    {
        Log::alert("INVEZGO_QUOTA_ALERT: Status={$quota['status']}, Sisa={$quota['remaining']}/{$quota['monthly_limit']}. Cukup untuk besok=" . ($quota['is_sufficient_for_tomorrow'] ? 'YA' : 'TIDAK'));

        try {
            DB::table('api_sync_logs')->insert([
                'provider'      => 'invezgo',
                'endpoint'      => '/quota-alert',
                'status'        => ($quota['status'] === 'exhausted') ? 'quota_exhausted' : 'quota_alert',
                'credits_used'  => 0,
                'error_message' => "Sisa kuota: {$quota['remaining']}/{$quota['monthly_limit']}. Status: {$quota['status_label']}." . ($context ? " ({$context})" : ''),
                'started_at'    => now(),
                'completed_at'  => now(),
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
            return true;
        } catch (\Throwable $e) {
            Log::warning('InvezgoQuotaNotification: Gagal menyimpan log alert ke DB: ' . $e->getMessage());
            return false;
        }
    }
}

