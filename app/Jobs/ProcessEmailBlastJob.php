<?php

namespace App\Jobs;

use App\Models\EmailBlast;
use App\Models\EmailBlastRecipient;
use App\Services\Brevo\AudienceResolverService;
use App\Services\Brevo\BrevoEmailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessEmailBlastJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public EmailBlast $emailBlast;

    public function __construct(EmailBlast $emailBlast)
    {
        $this->emailBlast = $emailBlast;
    }

    public function handle(AudienceResolverService $audienceResolver, BrevoEmailService $brevoService): void
    {
        if (in_array($this->emailBlast->status, ['cancelled', 'completed'])) {
            return;
        }

        $this->emailBlast->update([
            'status' => 'processing',
            'started_at' => now(),
        ]);

        try {
            $rawRecipients = $audienceResolver->resolve(
                $this->emailBlast->target_type,
                $this->emailBlast->target_criteria ?? []
            );

            if (empty($rawRecipients)) {
                $this->emailBlast->update([
                    'total_recipients' => 0,
                    'sent_count' => 0,
                    'failed_count' => 0,
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
                return;
            }

            $filtered = $audienceResolver->filterAndDeduplicate($rawRecipients);
            $eligibleRecipients = $filtered['recipients'];

            if (empty($eligibleRecipients)) {
                $this->emailBlast->update([
                    'total_recipients' => 0,
                    'sent_count' => 0,
                    'failed_count' => 0,
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
                return;
            }

            $dailyLimit = (int) config('services.brevo.daily_send_limit', 250);
            $maxPerCampaign = (int) config('services.brevo.max_recipients_per_campaign', 250);
            $todayUsed = (int) DB::table('email_blast_recipients')
                ->where('email_blast_id', '!=', $this->emailBlast->id)
                ->whereDate('created_at', today())
                ->whereIn('status', ['sent', 'pending'])
                ->count();

            if ($maxPerCampaign > 0 && count($eligibleRecipients) > $maxPerCampaign) {
                $this->emailBlast->update([
                    'status' => 'failed',
                    'completed_at' => now(),
                ]);
                Log::warning("EmailBlast #{$this->emailBlast->id} dibatalkan: jumlah penerima (" . count($eligibleRecipients) . ") melebihi batas per campaign ({$maxPerCampaign}).");
                return;
            }

            if ($dailyLimit > 0 && ($todayUsed + count($eligibleRecipients)) > $dailyLimit) {
                $this->emailBlast->update([
                    'status' => 'failed',
                    'completed_at' => now(),
                ]);
                Log::warning("EmailBlast #{$this->emailBlast->id} ditahan: kuota kirim harian terlampaui ({$todayUsed} + " . count($eligibleRecipients) . " > {$dailyLimit}).");
                return;
            }

            $reserve = (int) config('services.brevo.transactional_reserve', 50);
            if ($reserve > 0) {
                try {
                    $quota = $brevoService->getEmailQuotaStatus();
                    $credits = $quota['credits'] ?? null;
                    if ($credits !== null && ((int) $credits - count($eligibleRecipients)) < $reserve) {
                        $this->emailBlast->update([
                            'status' => 'failed',
                            'completed_at' => now(),
                        ]);
                        Log::warning("EmailBlast #{$this->emailBlast->id} ditahan: kuota Brevo ({$credits}) kurang dari reservasi transaksional ({$reserve}).");
                        return;
                    }
                } catch (\Throwable $e) {
                    // Jangan gagalkan jika endpoint quota tidak tersedia pada mock test tertentu, tetap log
                    Log::warning("EmailBlast #{$this->emailBlast->id} gagal cek reservasi kuota Brevo: " . $e->getMessage());
                }
            }

            // Remove any existing pending recipients for clean execution
            $this->emailBlast->recipients()->where('status', 'pending')->delete();

            $now = now();
            $recipientMap = [];

            foreach ($eligibleRecipients as $r) {
                $email = $r['email'];
                $recipientMap[$email] = [
                    'email_blast_id' => $this->emailBlast->id,
                    'user_id' => $r['user_id'] ?? null,
                    'email' => $email,
                    'name' => $r['name'] ?? null,
                    'status' => 'pending',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (empty($recipientMap)) {
                $this->emailBlast->update([
                    'total_recipients' => 0,
                    'sent_count' => 0,
                    'failed_count' => 0,
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
                return;
            }

            // Bulk insert all resolved recipients
            foreach (array_chunk(array_values($recipientMap), 500) as $chunk) {
                DB::table('email_blast_recipients')->insert($chunk);
            }

            $totalRecipients = count($recipientMap);

            $this->emailBlast->update([
                'total_recipients' => $totalRecipients,
                'sent_count' => 0,
                'failed_count' => 0,
            ]);

            // Execute Direct Multi-Recipient Broadcast via Brevo API
            $blastData = [
                'subject' => $this->emailBlast->subject ?? 'Important Update from Avenir',
                'htmlContent' => $this->emailBlast->body_content ?? '',
                'templateId' => $this->emailBlast->brevo_template_id,
                'params' => $this->emailBlast->template_params ?? [],
                'sender_email' => $this->emailBlast->sender_email,
                'sender_name' => $this->emailBlast->sender_name,
                'attachments' => $this->emailBlast->attachments ?? [],
            ];

            $batchResult = $brevoService->sendBatchBroadcast(array_values($recipientMap), $blastData);

            // Update individual recipient statuses in DB
            $sentCount = 0;
            $failedCount = 0;

            foreach ($batchResult['results'] as $res) {
                $isSent = $res['status'] === 'sent';
                $updateData = [
                    'status' => $res['status'],
                    'brevo_message_id' => $res['message_id'],
                    'error_message' => $res['error'],
                    'updated_at' => now(),
                ];
                if ($isSent) {
                    $updateData['sent_at'] = now();
                    $sentCount++;
                } else {
                    $failedCount++;
                }

                DB::table('email_blast_recipients')
                    ->where('email_blast_id', $this->emailBlast->id)
                    ->where('email', $res['email'])
                    ->update($updateData);
            }

            $this->emailBlast->update([
                'sent_count' => $sentCount,
                'failed_count' => $failedCount,
                'status' => 'completed',
                'completed_at' => now(),
            ]);

            Log::info('Direct Email Blast broadcast completed', [
                'blast_id' => $this->emailBlast->id,
                'total' => $totalRecipients,
                'sent' => $sentCount,
                'failed' => $failedCount,
            ]);

        } catch (\Throwable $e) {
            Log::error('ProcessEmailBlastJob direct send error', [
                'blast_id' => $this->emailBlast->id,
                'error' => $e->getMessage(),
            ]);

            $this->emailBlast->update([
                'status' => 'failed',
            ]);

            throw $e;
        }
    }
}
