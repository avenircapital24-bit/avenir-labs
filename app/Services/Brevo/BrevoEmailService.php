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

        $senderEmail = $blastData['sender_email'] ?? $this->senderEmail;
        $senderName = $blastData['sender_name'] ?? $this->senderName;
        $templateId = $blastData['templateId'] ?? null;
        $rawSubject = $blastData['subject'] ?? 'Avenir Broadcast';
        $rawHtml = $blastData['htmlContent'] ?? '';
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
}
