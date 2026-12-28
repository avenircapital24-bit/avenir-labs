<?php

namespace App\Jobs;

use App\Models\EmailBlastRecipient;
use App\Services\Brevo\BrevoEmailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendBrevoEmailRecipientJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public EmailBlastRecipient $recipient;

    public function __construct(EmailBlastRecipient $recipient)
    {
        $this->recipient = $recipient;
    }

    public function handle(BrevoEmailService $brevoService): void
    {
        $blast = $this->recipient->emailBlast;

        if (!$blast || $blast->status === 'cancelled') {
            return;
        }

        if ($this->recipient->status === 'sent') {
            return;
        }

        $recipientName = $this->recipient->name ?: 'Member';
        $recipientEmail = $this->recipient->email;

        try {
            $payload = [
                'to' => [
                    [
                        'email' => $recipientEmail,
                        'name' => $recipientName,
                    ],
                ],
                'tags' => ['blast_' . $blast->id],
            ];

            if ($blast->sender_email) {
                $payload['sender'] = [
                    'email' => $blast->sender_email,
                    'name' => $blast->sender_name ?: config('services.brevo.sender_name', 'Avenir'),
                ];
            }

            if ($blast->mode === 'brevo_template' && $blast->brevo_template_id) {
                $payload['templateId'] = (int) $blast->brevo_template_id;
                $params = $blast->template_params ?? [];
                $params['name'] = $recipientName;
                $params['email'] = $recipientEmail;
                $payload['params'] = $params;
            } else {
                $subject = str_replace(
                    ['{{name}}', '{{email}}'],
                    [$recipientName, $recipientEmail],
                    $blast->subject ?? 'Important Update from Avenir'
                );

                $htmlContent = str_replace(
                    ['{{name}}', '{{email}}'],
                    [$recipientName, $recipientEmail],
                    $blast->body_content ?? ''
                );
                $htmlContent = BrevoEmailService::appendUtmToInternalLinks($htmlContent, (int) $blast->id);

                $payload['subject'] = $subject;
                $payload['htmlContent'] = $htmlContent;
            }

            // Handle Attachments
            if (!empty($blast->attachments) && is_array($blast->attachments)) {
                $formattedAttachments = [];
                foreach ($blast->attachments as $att) {
                    $attItem = ['name' => $att['name'] ?? 'attachment'];
                    if (!empty($att['path']) && \Illuminate\Support\Facades\Storage::disk('public')->exists($att['path'])) {
                        $attItem['content'] = base64_encode(\Illuminate\Support\Facades\Storage::disk('public')->get($att['path']));
                    } elseif (!empty($att['url'])) {
                        $attItem['url'] = $att['url'];
                    }
                    $formattedAttachments[] = $attItem;
                }
                if (!empty($formattedAttachments)) {
                    $payload['attachment'] = $formattedAttachments;
                }
            }

            $result = $brevoService->sendTransactionalEmail($payload);
            $messageId = $result['messageId'] ?? null;

            $this->recipient->update([
                'status' => 'sent',
                'brevo_message_id' => $messageId,
                'error_message' => null,
                'sent_at' => now(),
            ]);

            DB::table('email_blasts')
                ->where('id', $blast->id)
                ->increment('sent_count');

        } catch (\Throwable $e) {
            Log::warning('SendBrevoEmailRecipientJob delivery failed', [
                'blast_id' => $blast->id,
                'recipient_id' => $this->recipient->id,
                'email' => $recipientEmail,
                'error' => $e->getMessage(),
            ]);

            $this->recipient->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            DB::table('email_blasts')
                ->where('id', $blast->id)
                ->increment('failed_count');
        } finally {
            $this->checkIfBlastCompleted($blast->id);
        }
    }

    protected function checkIfBlastCompleted(int $blastId): void
    {
        $blast = DB::table('email_blasts')->where('id', $blastId)->first();
        if (!$blast) {
            return;
        }

        if (
            in_array($blast->status, ['processing', 'scheduled']) &&
            ($blast->sent_count + $blast->failed_count) >= $blast->total_recipients
        ) {
            DB::table('email_blasts')
                ->where('id', $blastId)
                ->where('status', 'processing')
                ->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
        }
    }
}
