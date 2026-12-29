<?php

namespace App\Services\Brevo;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BrevoEmailService
{
    protected ?string $apiKey;
    protected ?string $senderEmail;
    protected ?string $senderName;
    protected string $baseUrl = 'https://api.brevo.com/v3';

    public function __construct(?string $apiKey = null, ?string $senderEmail = null, ?string $senderName = null)
    {
        $this->apiKey = $apiKey ?? Config::get('services.brevo.api_key');
        $this->senderEmail = $senderEmail ?? Config::get('services.brevo.sender_email') ?? 'marketing@avenirresearch.web.id';
        $this->senderName = $senderName ?? Config::get('services.brevo.sender_name') ?? 'Tim Avenir Research';
    }

    public function buildUnsubscribeUrl(string $email): string
    {
        try {
            if (\Illuminate\Support\Facades\Route::has('email.unsubscribe')) {
                return \Illuminate\Support\Facades\URL::signedRoute('email.unsubscribe', [
                    'email' => strtolower(trim($email)),
                ]);
            }
        } catch (\Throwable) {
            // Fallback jika route belum terdaftar di context test minimal
        }
        return '';
    }

    /**
     * Send transactional email using Brevo v3 API
     *
     * @param array{
     *     to: array<int, array{email: string, name?: string}>,
     *     sender?: array{email: string, name?: string},
     *     subject?: string,
     *     htmlContent?: string,
     *     textContent?: string,
     *     templateId?: int,
     *     params?: array<string, mixed>,
     *     tags?: array<int, string>,
     *     headers?: array<string, string>,
     *     replyTo?: array{email: string, name?: string}
     * } $payload
     * @return array
     * @throws BrevoApiException
     */
    public function sendTransactionalEmail(array $payload): array
    {
        if (empty($this->apiKey)) {
            throw new BrevoApiException('Brevo API key is not configured.');
        }

        // Set default sender if not explicitly passed
        if (empty($payload['sender'])) {
            $payload['sender'] = [
                'email' => $this->senderEmail,
                'name' => $this->senderName,
            ];
        }

        // Otomatis sisipkan tautan STOP / Unsubscribe & header List-Unsubscribe (RFC 8058) untuk email marketing
        $primaryEmail = strtolower(trim((string) ($payload['to'][0]['email'] ?? '')));
        if ($primaryEmail !== '' && filter_var($primaryEmail, FILTER_VALIDATE_EMAIL) && !empty($payload['htmlContent'])) {
            $unsubUrl = $this->buildUnsubscribeUrl($primaryEmail);
            if ($unsubUrl !== '') {
                $html = str_replace('{{unsubscribe}}', $unsubUrl, (string) $payload['htmlContent']);
                if (!str_contains($html, '/email/unsubscribe') && !empty($payload['tags'])) {
                    $html .= '<div style="margin-top:24px;padding-top:12px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;text-align:center;">'
                        . 'Tidak ingin menerima email lagi? <a href="' . e($unsubUrl) . '" style="color:#0f766e;">Berhenti berlangganan (STOP)</a>.'
                        . '</div>';
                }
                $payload['htmlContent'] = $html;
                $payload['headers'] = array_merge($payload['headers'] ?? [], [
                    'List-Unsubscribe' => "<{$unsubUrl}>",
                    'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
                ]);
            }
        }

        try {
            $response = Http::withHeaders([
                'api-key' => $this->apiKey,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ])->post("{$this->baseUrl}/smtp/email", $payload);

            if ($response->failed()) {
                $errorData = $response->json();
                $errorMessage = $errorData['message'] ?? $response->body();
                $statusCode = $response->status();

                Log::error('Brevo API error', [
                    'status' => $statusCode,
                    'error' => $errorData,
                    'payload_to' => $payload['to'] ?? null,
                ]);

                throw new BrevoApiException("Brevo API Error ({$statusCode}): {$errorMessage}", $statusCode);
            }

            return $response->json();
        } catch (BrevoApiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Brevo API connection failed', ['error' => $e->getMessage()]);
            throw new BrevoApiException('Brevo API connection failed: ' . $e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    /**
     * Send quick test preview email
     */
    public function sendTestEmail(
        string $recipientEmail,
        string $recipientName = '',
        string $subject = '[TEST] Email Preview',
        ?string $htmlContent = null,
        ?int $templateId = null,
        array $params = []
    ): array {
        $payload = [
            'to' => [
                [
                    'email' => $recipientEmail,
                    'name' => $recipientName ?: 'Test Recipient',
                ],
            ],
            'subject' => $subject,
        ];

        if ($templateId) {
            $payload['templateId'] = $templateId;
            if (!empty($params)) {
                $payload['params'] = $params;
            }
        } else {
            $payload['htmlContent'] = $htmlContent ?? '<p>Test Email Content</p>';
        }

        return $this->sendTransactionalEmail($payload);
    }

    /**
     * Send direct broadcast to multiple recipients using Brevo messageVersions / batching.
     *
     * @param array<int, array{email: string, name?: string}> $recipients
     * @param array{
     *     subject: string,
     *     htmlContent?: string,
     *     templateId?: int,
     *     params?: array<string, mixed>,
     *     sender_email?: string,
     *     sender_name?: string,
     *     attachments?: array
     * } $blastData
     * @return array{success_count: int, failed_count: int, results: array}
     */
    public function sendBatchBroadcast(array $recipients, array $blastData): array
    {
        if (empty($this->apiKey)) {
            throw new BrevoApiException('Brevo API key is not configured.');
        }

        if (empty($recipients)) {
            return ['success_count' => 0, 'failed_count' => 0, 'results' => []];
        }

        $this->assertEmailQuotaAvailable();

        $senderEmail = $blastData['sender_email'] ?? $this->senderEmail;
        $senderName = $blastData['sender_name'] ?? $this->senderName;
        $templateId = $blastData['templateId'] ?? null;
        $rawSubject = $blastData['subject'] ?? 'Avenir Broadcast';
        $rawBody = !empty($blastData['id'])
            ? self::appendUtmToInternalLinks((string) ($blastData['htmlContent'] ?? ''), (int) $blastData['id'])
            : (string) ($blastData['htmlContent'] ?? '');
        $rawHtml = self::wrapCleanEmailHtml($rawBody, $rawSubject, $senderName ?? 'Avenir Research');
        $attachments = $blastData['attachments'] ?? [];

        // Prepare formatted attachments
        $formattedAttachments = [];
        if (!empty($attachments) && is_array($attachments)) {
            foreach ($attachments as $att) {
                $attItem = ['name' => $att['name'] ?? 'attachment'];
                if (!empty($att['path']) && \Illuminate\Support\Facades\Storage::disk('public')->exists($att['path'])) {
                    $attItem['content'] = base64_encode(\Illuminate\Support\Facades\Storage::disk('public')->get($att['path']));
                } elseif (!empty($att['url'])) {
                    $attItem['url'] = $att['url'];
                }
                $formattedAttachments[] = $attItem;
            }
        }

        $results = [];
        $successCount = 0;
        $failedCount = 0;

        // Process in chunks of 50 recipients per Brevo API call
        $chunks = array_chunk($recipients, 50);

        foreach ($chunks as $chunk) {
            $messageVersions = [];

            foreach ($chunk as $r) {
                $recEmail = $r['email'];
                $recName = $r['name'] ?: 'Member';

                $mv = [
                    'to' => [
                        [
                            'email' => $recEmail,
                            'name' => $recName,
                        ],
                    ],
                ];

                if ($templateId) {
                    $params = $blastData['params'] ?? [];
                    $params['name'] = $recName;
                    $params['email'] = $recEmail;
                    $mv['params'] = $params;
                } else {
                    $mv['subject'] = str_replace(['{{name}}', '{{email}}'], [$recName, $recEmail], $rawSubject);
                    $mv['htmlContent'] = str_replace(['{{name}}', '{{email}}'], [$recName, $recEmail], $rawHtml);
                }

                $messageVersions[] = $mv;
            }

            $payload = [
                'sender' => [
                    'email' => $senderEmail,
                    'name' => $senderName,
                ],
                'messageVersions' => $messageVersions,
            ];

            if ($templateId) {
                $payload['templateId'] = (int) $templateId;
            } else {
                $payload['subject'] = $rawSubject;
                $payload['htmlContent'] = $rawHtml;
            }

            if (!empty($formattedAttachments)) {
                $payload['attachment'] = $formattedAttachments;
            }
            if (!empty($blastData['id'])) {
                $payload['tags'] = ['blast_' . $blastData['id']];
            }

            try {
                $response = $this->sendTransactionalEmail($payload);
                $messageIds = $response['messageIds'] ?? (isset($response['messageId']) ? [$response['messageId']] : []);

                foreach ($chunk as $idx => $r) {
                    $mId = $messageIds[$idx] ?? ($messageIds[0] ?? null);
                    $results[] = [
                        'email' => $r['email'],
                        'status' => 'sent',
                        'message_id' => $mId,
                        'error' => null,
                    ];
                    $successCount++;
                }
            } catch (\Throwable $e) {
                Log::warning('Batch Brevo send failed for chunk, falling back to individual send', [
                    'chunk_size' => count($chunk),
                    'error' => $e->getMessage(),
                ]);

                // Fallback: send individually to isolate failing recipient emails
                foreach ($chunk as $r) {
                    $recEmail = $r['email'];
                    $recName = $r['name'] ?: 'Member';

                    try {
                        $indPayload = [
                            'sender' => [
                                'email' => $senderEmail,
                                'name' => $senderName,
                            ],
                            'to' => [
                                [
                                    'email' => $recEmail,
                                    'name' => $recName,
                                ],
                            ],
                        ];

                        if ($templateId) {
                            $indPayload['templateId'] = (int) $templateId;
                            $params = $blastData['params'] ?? [];
                            $params['name'] = $recName;
                            $params['email'] = $recEmail;
                            $indPayload['params'] = $params;
                        } else {
                            $indPayload['subject'] = str_replace(['{{name}}', '{{email}}'], [$recName, $recEmail], $rawSubject);
                            $indPayload['htmlContent'] = str_replace(['{{name}}', '{{email}}'], [$recName, $recEmail], $rawHtml);
                        }

                        if (!empty($formattedAttachments)) {
                            $indPayload['attachment'] = $formattedAttachments;
                        }

                        $indRes = $this->sendTransactionalEmail($indPayload);
                        $results[] = [
                            'email' => $recEmail,
                            'status' => 'sent',
                            'message_id' => $indRes['messageId'] ?? null,
                            'error' => null,
                        ];
                        $successCount++;
                    } catch (\Throwable $indErr) {
                        $results[] = [
                            'email' => $recEmail,
                            'status' => 'failed',
                            'message_id' => null,
                            'error' => $indErr->getMessage(),
                        ];
                        $failedCount++;
                    }
                }
            }
        }

        return [
            'success_count' => $successCount,
            'failed_count' => $failedCount,
            'results' => $results,
        ];
    }

    /**
     * Get Brevo account information
     */
    public function getAccountInfo(): array
    {
        if (empty($this->apiKey)) {
            throw new BrevoApiException('Brevo API key is not configured.');
        }

        $response = Http::withHeaders([
            'api-key' => $this->apiKey,
            'Accept' => 'application/json',
        ])->get("{$this->baseUrl}/account");

        if ($response->failed()) {
            throw new BrevoApiException("Brevo API Error ({$response->status()}): " . $response->body());
        }

        return $response->json();
    }

    /**
     * Return the remaining email send quota from the Brevo account payload.
     * A null value means the account response did not expose a recognizable
     * email quota, while -1 represents an unlimited allocation.
     */
    public function getEmailCredits(?array $account = null): ?int
    {
        $account ??= $this->getAccountInfo();
        $plans = $account['plan'] ?? [];

        foreach ($plans as $plan) {
            $planType = strtolower((string) ($plan['type'] ?? ''));
            $creditsType = strtolower((string) ($plan['creditsType'] ?? ''));

            if (
                array_key_exists('credits', $plan)
                && $creditsType === 'sendlimit'
                && !in_array($planType, ['sms', 'whatsapp'], true)
            ) {
                return (int) $plan['credits'];
            }
        }

        // Backward-compatible fallback for older Brevo account responses
        // which do not include creditsType.
        foreach ($plans as $plan) {
            $planType = strtolower((string) ($plan['type'] ?? ''));
            if (
                array_key_exists('credits', $plan)
                && !in_array($planType, ['sms', 'whatsapp'], true)
            ) {
                return (int) $plan['credits'];
            }
        }

        foreach (($account['planVerticals'] ?? []) as $vertical) {
            if (
                strtolower((string) ($vertical['planCategory'] ?? '')) === 'marketing'
                && array_key_exists('credits', $vertical)
            ) {
                return (int) $vertical['credits'];
            }
        }

        return null;
    }

    public function getEmailQuotaStatus(?array $account = null): array
    {
        $credits = $this->getEmailCredits($account);

        return [
            'credits' => $credits,
            'available' => $credits === null ? null : ($credits === -1 || $credits > 0),
        ];
    }

    public function assertEmailQuotaAvailable(): void
    {
        $credits = $this->getEmailCredits();

        if ($credits !== null && $credits !== -1 && $credits <= 0) {
            throw new BrevoApiException(
                'Kuota pengiriman email Brevo sudah habis. Tambah kuota atau tunggu kuota diperbarui sebelum mengirim email.'
            );
        }
    }

    /**
     * Health check connectivity to Brevo
     */
    public function ping(): bool
    {
        try {
            $account = $this->getAccountInfo();
            return !empty($account['email']);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Wrap clean rich text / plain email content in a standard corporate responsive HTML shell
     */
    public static function wrapCleanEmailHtml(string $content, string $subject = 'Siaran Avenir', string $senderName = 'Avenir Research'): string
    {
        $trimmed = trim($content);
        if (empty($trimmed)) {
            return '<p></p>';
        }

        if (str_contains($content, '<html') || str_contains($content, '<!DOCTYPE') || str_contains($content, '<table role="presentation"')) {
            return $content;
        }

        $safeSubject = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
        $safeSenderName = htmlspecialchars($senderName, ENT_QUOTES, 'UTF-8');

        return '<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>' . $safeSubject . '</title>
</head>
<body style="margin: 0; padding: 0; background-color: #060a08; font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased; color: #e2e8f0;">
  <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="background-color: #060a08; min-height: 100vh; padding: 32px 16px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="max-width: 600px; background-color: #0c120f; border: 1px solid #1f2e26; border-radius: 16px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.5);">
          <!-- Header -->
          <tr>
            <td style="padding: 24px 32px; background-color: #121815; border-bottom: 1px solid #1f2e26;">
              <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">
                <tr>
                  <td align="left">
                    <span style="font-size: 18px; font-weight: 800; letter-spacing: 0.05em; color: #10b981; text-transform: uppercase;">AVENIR<span style="color: #ffffff;"> RESEARCH</span></span>
                  </td>
                  <td align="right">
                    <span style="font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase;">' . $safeSenderName . '</span>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
          <!-- Body Content -->
          <tr>
            <td style="padding: 32px; font-size: 15px; line-height: 1.7; color: #cbd5e1;">
              ' . $content . '
            </td>
          </tr>
          <!-- Footer -->
          <tr>
            <td style="padding: 24px 32px; background-color: #090d0b; border-top: 1px solid #1f2e26; text-align: center; font-size: 12px; color: #64748b; line-height: 1.6;">
              <p style="margin: 0 0 8px 0; color: #94a3b8; font-weight: 600;">PT Avenir Riset Ekosistem</p>
              <p style="margin: 0;">Email ini dikirimkan secara resmi kepada Anda sebagai member atau mitra terdaftar Avenir.</p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';
    }

    /**
     * Sisipkan parameter UTM (utm_source=brevo, utm_medium=email, utm_campaign=blast_{id})
     * secara otomatis pada tautan internal Avenir di body email jika belum ada.
     */
    public static function appendUtmToInternalLinks(string $html, int $blastId): string
    {
        if ($html === '' || $blastId <= 0) {
            return $html;
        }

        return (string) preg_replace_callback(
            '/(<a\b[^>]*\bhref=["\'])([^"\']+)(["\'])/i',
            static function (array $m) use ($blastId): string {
                $prefix = $m[1];
                $url = $m[2];
                $suffix = $m[3];

                if (
                    str_starts_with($url, '#')
                    || preg_match('/^(mailto:|tel:|javascript:)/i', $url)
                    || str_contains(strtolower($url), 'unsubscribe')
                    || str_contains($url, 'utm_campaign=')
                ) {
                    return $m[0];
                }

                $isInternal = str_starts_with($url, '/')
                    || (bool) preg_match('#^https?://(?:[a-z0-9-]+\.)?researchavenir\.com(?:/|$|\?)#i', $url);

                if (!$isInternal) {
                    return $m[0];
                }

                $fragment = '';
                $hashPos = strpos($url, '#');
                if ($hashPos !== false) {
                    $fragment = substr($url, $hashPos);
                    $url = substr($url, 0, $hashPos);
                }

                $sep = str_contains($url, '?') ? '&' : '?';
                $utm = 'utm_source=brevo&utm_medium=email&utm_campaign=blast_' . $blastId;

                return $prefix . $url . $sep . $utm . $fragment . $suffix;
            },
            $html
        );
    }
}
