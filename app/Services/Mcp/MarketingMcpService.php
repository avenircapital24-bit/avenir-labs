<?php

namespace App\Services\Mcp;

use App\Models\EmailBlast;
use App\Services\Brevo\AudienceResolverService;
use App\Services\Brevo\BrevoEmailService;
use App\Services\Brevo\BrevoEngagementService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/**
 * Layanan isolated MCP untuk Email Marketing (Brevo) pada CMS Admin.
 */
class MarketingMcpService
{
    public const TOOLS = [
        'marketing_get_quota_and_audience',
        'marketing_list_campaigns',
        'marketing_create_draft',
        'marketing_update_draft',
        'marketing_preview_campaign',
        'marketing_send_test',
        'marketing_schedule_campaign',
        'marketing_get_campaign_status',
        'marketing_sync_campaign_stats',
    ];

    protected BrevoEngagementService $engagementService;

    public function __construct(
        protected BrevoEmailService $brevoService,
        protected AudienceResolverService $audienceResolver,
        ?BrevoEngagementService $engagementService = null,
    ) {
        $this->engagementService = $engagementService ?? app(BrevoEngagementService::class);
    }

    public static function toolsSchema(): array
    {
        return [
            [
                'name' => 'marketing_get_quota_and_audience',
                'description' => 'Cek sisa kuota email Brevo dan hitung jumlah penerima opt-in yang valid setelah deduplikasi dan penyaringan.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'target_type' => [
                            'type' => 'string',
                            'enum' => ['all_users', 'subscription_status', 'role', 'manual_list', 'custom_csv'],
                            'description' => 'Jenis target penerima (default: subscription_status).',
                        ],
                        'target_criteria' => [
                            'type' => 'object',
                            'description' => 'Kriteria target, misal {"statuses": ["active"]} atau {"roles": ["subscriber"]}.',
                        ],
                    ],
                ],
            ],
            [
                'name' => 'marketing_list_campaigns',
                'description' => 'Daftar campaign Email Marketing (draft, scheduled, processing, completed, cancelled).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['draft', 'scheduled', 'processing', 'completed', 'cancelled']],
                        'limit' => ['type' => 'integer', 'description' => 'Maksimal jumlah baris (default 20, maks 50).'],
                    ],
                ],
            ],
            [
                'name' => 'marketing_create_draft',
                'description' => 'Buat draft campaign Email Marketing HTML baru (mendukung personalisasi {{name}} dan {{email}}). Selalu tersimpan sebagai draft.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'Judul internal campaign.'],
                        'subject' => ['type' => 'string', 'description' => 'Subjek email (mendukung {{name}}).'],
                        'body_content' => ['type' => 'string', 'description' => 'Isi HTML email (mendukung {{name}} dan {{email}}).'],
                        'target_type' => ['type' => 'string', 'enum' => ['all_users', 'subscription_status', 'role', 'manual_list', 'custom_csv']],
                        'target_criteria' => ['type' => 'object'],
                        'sender_name' => ['type' => 'string'],
                        'sender_email' => ['type' => 'string'],
                    ],
                    'required' => ['title', 'subject', 'body_content', 'target_type'],
                ],
            ],
            [
                'name' => 'marketing_update_draft',
                'description' => 'Perbarui campaign yang masih berstatus draft atau scheduled.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'campaign_id' => ['type' => 'integer'],
                        'title' => ['type' => 'string'],
                        'subject' => ['type' => 'string'],
                        'body_content' => ['type' => 'string'],
                        'target_type' => ['type' => 'string', 'enum' => ['all_users', 'subscription_status', 'role', 'manual_list', 'custom_csv']],
                        'target_criteria' => ['type' => 'object'],
                    ],
                    'required' => ['campaign_id'],
                ],
            ],
            [
                'name' => 'marketing_preview_campaign',
                'description' => 'Render preview subjek & HTML dengan contoh nama/email user serta estimasi jumlah penerima opt-in.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'campaign_id' => ['type' => 'integer'],
                        'sample_name' => ['type' => 'string', 'description' => 'Nama contoh untuk preview {{name}} (default: Member Avenir).'],
                        'sample_email' => ['type' => 'string', 'description' => 'Email contoh untuk preview {{email}}.'],
                    ],
                    'required' => ['campaign_id'],
                ],
            ],
            [
                'name' => 'marketing_send_test',
                'description' => 'Kirim email uji coba [TEST] ke SATU alamat email tujuan saja (tidak pernah broadcast ke member).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'campaign_id' => ['type' => 'integer'],
                        'test_email' => ['type' => 'string', 'description' => 'Satu alamat email valid penerima uji coba.'],
                        'test_name' => ['type' => 'string', 'description' => 'Nama contoh untuk personalisasi {{name}}.'],
                    ],
                    'required' => ['campaign_id', 'test_email'],
                ],
            ],
            [
                'name' => 'marketing_schedule_campaign',
                'description' => 'Jadwalkan campaign draft untuk dikirim pada waktu mendatang setelah cek kuota Brevo dan penerima.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'campaign_id' => ['type' => 'integer'],
                        'scheduled_at' => ['type' => 'string', 'description' => 'Waktu jadwal pengiriman (ISO 8601 / Y-m-d H:i:s, harus di masa depan).'],
                    ],
                    'required' => ['campaign_id', 'scheduled_at'],
                ],
            ],
            [
                'name' => 'marketing_get_campaign_status',
                'description' => 'Cek status, statistik pengiriman, engagement Brevo terverifikasi (delivered, bounce, unique open, unique click, unsubscribe), dan konversi subscription campaign.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'campaign_id' => ['type' => 'integer'],
                        'sync' => ['type' => 'boolean', 'description' => 'Sinkronkan event terbaru dari Brevo API bila data >5 menit (default: true).'],
                    ],
                    'required' => ['campaign_id'],
                ],
            ],
            [
                'name' => 'marketing_sync_campaign_stats',
                'description' => 'Paksa sinkronisasi ulang event engagement Brevo (delivered, bounce, open, click, unsubscribe) untuk campaign tertentu.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'campaign_id' => ['type' => 'integer'],
                    ],
                    'required' => ['campaign_id'],
                ],
            ],
        ];
    }

    public function execute(string $toolName, array $args): array
    {
        return match ($toolName) {
            'marketing_get_quota_and_audience' => $this->getQuotaAndAudience($args),
            'marketing_list_campaigns' => $this->listCampaigns($args),
            'marketing_create_draft' => $this->createDraft($args),
            'marketing_update_draft' => $this->updateDraft($args),
            'marketing_preview_campaign' => $this->previewCampaign($args),
            'marketing_send_test' => $this->sendTest($args),
            'marketing_schedule_campaign' => $this->scheduleCampaign($args),
            'marketing_get_campaign_status' => $this->getCampaignStatus($args),
            'marketing_sync_campaign_stats' => $this->syncCampaignStats($args),
            default => ['status' => 'error', 'message' => "Tool marketing tidak dikenal: {$toolName}"],
        };
    }

    protected function getQuotaAndAudience(array $args): array
    {
        $targetType = (string) ($args['target_type'] ?? 'subscription_status');
        $criteria = is_array($args['target_criteria'] ?? null) ? $args['target_criteria'] : ['statuses' => ['active']];

        $quota = $this->safeQuotaStatus();
        $audience = $this->resolveOptInAudience($targetType, $criteria);

        $credits = $quota['credits'];
        $sufficient = $credits === null ? false : ($credits === -1 || $credits >= $audience['eligible_count']);

        return [
            'status' => 'success',
            'brevo_quota' => $quota,
            'target_type' => $targetType,
            'target_criteria' => $criteria,
            'eligible_count' => $audience['eligible_count'],
            'dedup_removed_count' => $audience['dedup_removed_count'],
            'suppressed_count' => $audience['suppressed_count'],
            'no_consent_count' => $audience['no_consent_count'],
            'quota_sufficient' => $sufficient,
        ];
    }

    protected function listCampaigns(array $args): array
    {
        $limit = max(1, min(50, (int) ($args['limit'] ?? 20)));
        $query = EmailBlast::query()->orderByDesc('id');

        if (!empty($args['status'])) {
            $query->where('status', (string) $args['status']);
        }

        $items = $query->limit($limit)->get([
            'id', 'title', 'status', 'target_type', 'total_recipients',
            'sent_count', 'failed_count', 'scheduled_at', 'created_at', 'updated_at',
        ])->map(fn (EmailBlast $b) => [
            'id' => $b->id,
            'title' => $b->title,
            'status' => $b->status,
            'target_type' => $b->target_type,
            'total_recipients' => (int) $b->total_recipients,
            'sent_count' => (int) $b->sent_count,
            'failed_count' => (int) $b->failed_count,
            'scheduled_at' => $b->scheduled_at?->toIso8601String(),
            'created_at' => $b->created_at?->toIso8601String(),
        ])->all();

        return [
            'status' => 'success',
            'count' => count($items),
            'campaigns' => $items,
        ];
    }

    protected function createDraft(array $args): array
    {
        $title = trim((string) ($args['title'] ?? ''));
        $subject = trim((string) ($args['subject'] ?? ''));
        $body = (string) ($args['body_content'] ?? '');
        $targetType = (string) ($args['target_type'] ?? 'subscription_status');
        $criteria = is_array($args['target_criteria'] ?? null) ? $args['target_criteria'] : [];

        if ($title === '' || $subject === '' || trim($body) === '') {
            return ['status' => 'error', 'message' => 'title, subject, dan body_content wajib diisi.'];
        }
        if (!in_array($targetType, ['all_users', 'subscription_status', 'role', 'manual_list', 'custom_csv'], true)) {
            return ['status' => 'error', 'message' => 'target_type tidak valid.'];
        }

        $blast = EmailBlast::create([
            'title' => $title,
            'mode' => 'custom_content',
            'subject' => $subject,
            'body_content' => $body,
            'sender_name' => $args['sender_name'] ?? config('services.brevo.sender_name'),
            'sender_email' => $args['sender_email'] ?? config('services.brevo.sender_email'),
            'target_type' => $targetType,
            'target_criteria' => $criteria,
            'status' => 'draft',
            'created_by' => $this->resolveAdminCreatorId(),
        ]);

        $this->logAction('mcp_marketing_create_draft', "Draft email marketing #{$blast->id} ({$blast->title}) dibuat via MCP.");

        return [
            'status' => 'success',
            'campaign_id' => $blast->id,
            'campaign_status' => $blast->status,
            'title' => $blast->title,
        ];
    }

    protected function updateDraft(array $args): array
    {
        $blast = EmailBlast::find((int) ($args['campaign_id'] ?? 0));
        if (!$blast) {
            return ['status' => 'error', 'message' => 'Campaign tidak ditemukan.'];
        }
        if (!in_array($blast->status, ['draft', 'scheduled'], true)) {
            return ['status' => 'error', 'message' => "Campaign berstatus '{$blast->status}' tidak bisa diubah."];
        }

        $updates = [];
        foreach (['title', 'subject', 'body_content', 'target_type', 'target_criteria'] as $field) {
            if (array_key_exists($field, $args) && $args[$field] !== null) {
                $updates[$field] = $args[$field];
            }
        }
        if (empty($updates)) {
            return ['status' => 'error', 'message' => 'Tidak ada field yang diperbarui.'];
        }

        $blast->update($updates);
        $this->logAction('mcp_marketing_update_draft', "Draft email marketing #{$blast->id} diperbarui via MCP.");

        return [
            'status' => 'success',
            'campaign_id' => $blast->id,
            'campaign_status' => $blast->status,
            'updated_fields' => array_keys($updates),
        ];
    }

    protected function previewCampaign(array $args): array
    {
        $blast = EmailBlast::find((int) ($args['campaign_id'] ?? 0));
        if (!$blast) {
            return ['status' => 'error', 'message' => 'Campaign tidak ditemukan.'];
        }

        $sampleName = trim((string) ($args['sample_name'] ?? 'Member Avenir')) ?: 'Member Avenir';
        $sampleEmail = trim((string) ($args['sample_email'] ?? 'member@example.com')) ?: 'member@example.com';

        $renderedSubject = str_replace(['{{name}}', '{{email}}'], [$sampleName, $sampleEmail], (string) $blast->subject);
        $renderedHtml = str_replace(['{{name}}', '{{email}}'], [$sampleName, $sampleEmail], (string) $blast->body_content);
        $audience = $this->resolveOptInAudience($blast->target_type, $blast->target_criteria ?? []);

        return [
            'status' => 'success',
            'campaign_id' => $blast->id,
            'campaign_status' => $blast->status,
            'rendered_subject' => $renderedSubject,
            'rendered_html' => $renderedHtml,
            'eligible_count' => $audience['eligible_count'],
            'dedup_removed_count' => $audience['dedup_removed_count'],
            'suppressed_count' => $audience['suppressed_count'],
            'no_consent_count' => $audience['no_consent_count'],
        ];
    }

    protected function sendTest(array $args): array
    {
        $blast = EmailBlast::find((int) ($args['campaign_id'] ?? 0));
        if (!$blast) {
            return ['status' => 'error', 'message' => 'Campaign tidak ditemukan.'];
        }

        $testEmail = strtolower(trim((string) ($args['test_email'] ?? '')));
        if (!filter_var($testEmail, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'message' => 'test_email harus berupa satu alamat email yang valid.'];
        }

        $rateKey = 'mcp_marketing_send_test';
        if (RateLimiter::tooManyAttempts($rateKey, 10)) {
            return ['status' => 'error', 'message' => 'Batas kirim test tercapai (maksimal 10 kali per jam).'];
        }

        $testName = trim((string) ($args['test_name'] ?? 'Tester Avenir')) ?: 'Tester Avenir';
        $subject = '[TEST] ' . str_replace(['{{name}}', '{{email}}'], [$testName, $testEmail], (string) ($blast->subject ?: 'Email Preview'));
        $htmlContent = str_replace(['{{name}}', '{{email}}'], [$testName, $testEmail], (string) ($blast->body_content ?: '<p>Test Email Content</p>'));

        $this->brevoService->assertEmailQuotaAvailable();
        $result = $this->brevoService->sendTransactionalEmail([
            'to' => [['email' => $testEmail, 'name' => $testName]],
            'subject' => $subject,
            'htmlContent' => $htmlContent,
        ]);

        RateLimiter::hit($rateKey, 3600);
        $this->logAction('mcp_marketing_send_test', "Test email campaign #{$blast->id} dikirim ke {$testEmail} via MCP.");

        return [
            'status' => 'success',
            'campaign_id' => $blast->id,
            'sent_to' => $testEmail,
            'subject' => $subject,
            'brevo_response' => $result,
        ];
    }

    protected function scheduleCampaign(array $args): array
    {
        $blast = EmailBlast::find((int) ($args['campaign_id'] ?? 0));
        if (!$blast) {
            return ['status' => 'error', 'message' => 'Campaign tidak ditemukan.'];
        }
        if (!in_array($blast->status, ['draft', 'scheduled'], true)) {
            return ['status' => 'error', 'message' => "Campaign berstatus '{$blast->status}' tidak bisa dijadwalkan."];
        }

        try {
            $scheduledAt = Carbon::parse((string) ($args['scheduled_at'] ?? ''));
        } catch (\Throwable) {
            return ['status' => 'error', 'message' => 'Format scheduled_at tidak valid.'];
        }

        if (!$scheduledAt->isFuture()) {
            return ['status' => 'error', 'message' => 'scheduled_at harus waktu di masa depan.'];
        }

        $quota = $this->brevoService->getEmailQuotaStatus();
        if (empty($quota['available'])) {
            return ['status' => 'error', 'message' => 'Kuota email Brevo tidak tersedia.'];
        }

        $audience = $this->resolveOptInAudience($blast->target_type, $blast->target_criteria ?? []);
        if ($audience['eligible_count'] <= 0) {
            return ['status' => 'error', 'message' => 'Tidak ada penerima opt-in yang valid untuk target campaign ini.'];
        }

        $reserve = (int) config('services.brevo.transactional_reserve', 50);
        $credits = $quota['credits'] ?? null;
        if ($credits !== null && $reserve > 0 && ((int) $credits - $audience['eligible_count']) < $reserve) {
            return [
                'status' => 'error',
                'message' => "Kuota Brevo tersisa ({$credits}) tidak mencukupi setelah reservasi email transaksional ({$reserve}).",
            ];
        }

        $dailyLimit = (int) config('services.brevo.daily_send_limit', 250);
        $maxPerCampaign = (int) config('services.brevo.max_recipients_per_campaign', 250);
        if ($maxPerCampaign > 0 && $audience['eligible_count'] > $maxPerCampaign) {
            return [
                'status' => 'error',
                'message' => "Jumlah penerima ({$audience['eligible_count']}) melebihi batas per campaign ({$maxPerCampaign}).",
            ];
        }
        $todayUsed = (int) DB::table('email_blast_recipients')
            ->whereDate('created_at', today())
            ->whereIn('status', ['sent', 'pending'])
            ->count();
        if ($dailyLimit > 0 && ($todayUsed + $audience['eligible_count']) > $dailyLimit) {
            return [
                'status' => 'error',
                'message' => "Batas kirim harian terlampaui ({$todayUsed} terpakai + {$audience['eligible_count']} > {$dailyLimit}).",
            ];
        }

        $blast->update([
            'status' => 'scheduled',
            'scheduled_at' => $scheduledAt,
            'total_recipients' => $audience['eligible_count'],
        ]);

        $this->logAction('mcp_marketing_schedule', "Campaign #{$blast->id} dijadwalkan pada {$scheduledAt->toIso8601String()} ({$audience['eligible_count']} penerima).");

        return [
            'status' => 'success',
            'campaign_id' => $blast->id,
            'campaign_status' => 'scheduled',
            'scheduled_at' => $scheduledAt->toIso8601String(),
            'eligible_count' => $audience['eligible_count'],
        ];
    }

    protected function getCampaignStatus(array $args, bool $forceSync = false): array
    {
        $blast = EmailBlast::find((int) ($args['campaign_id'] ?? 0));
        if (!$blast) {
            return ['status' => 'error', 'message' => 'Campaign tidak ditemukan.'];
        }

        $shouldSync = $forceSync || (($args['sync'] ?? true) && in_array($blast->status, ['completed', 'processing'], true));
        $syncResult = $shouldSync
            ? $this->engagementService->syncCampaign($blast, $forceSync)
            : ['synced' => false, 'matched_events' => 0, 'updated_recipients' => 0, 'reason' => 'skipped'];

        $breakdown = $blast->recipients()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $recentErrors = $blast->recipients()
            ->where('status', 'failed')
            ->latest('id')
            ->limit(10)
            ->get(['status', 'error_message', 'updated_at'])
            ->map(fn ($r) => [
                'status' => $r->status,
                'error' => $r->error_message,
                'updated_at' => $r->updated_at?->toIso8601String(),
            ])
            ->all();

        return [
            'status' => 'success',
            'campaign' => [
                'id' => $blast->id,
                'title' => $blast->title,
                'status' => $blast->status,
                'total_recipients' => (int) $blast->total_recipients,
                'sent_count' => (int) $blast->sent_count,
                'failed_count' => (int) $blast->failed_count,
                'scheduled_at' => $blast->scheduled_at?->toIso8601String(),
                'started_at' => $blast->started_at?->toIso8601String(),
                'completed_at' => $blast->completed_at?->toIso8601String(),
            ],
            'engagement' => $this->engagementService->summarizeCampaign($blast),
            'sync_result' => $syncResult,
            'recipient_breakdown' => $breakdown,
            'recent_errors' => $recentErrors,
        ];
    }

    protected function syncCampaignStats(array $args): array
    {
        return $this->getCampaignStatus($args, true);
    }

    protected function resolveOptInAudience(string $targetType, array $criteria): array
    {
        $raw = $this->audienceResolver->resolve($targetType, $criteria);
        $filtered = $this->audienceResolver->filterAndDeduplicate($raw);

        return [
            'eligible_count' => $filtered['eligible_count'],
            'dedup_removed_count' => $filtered['dedup_removed_count'],
            'suppressed_count' => $filtered['suppressed_count'],
            'no_consent_count' => $filtered['no_consent_count'],
        ];
    }

    protected function safeQuotaStatus(): array
    {
        try {
            $quota = $this->brevoService->getEmailQuotaStatus();
            return [
                'available' => (bool) ($quota['available'] ?? false),
                'credits' => $quota['credits'] ?? null,
            ];
        } catch (\Throwable $e) {
            return [
                'available' => false,
                'credits' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    protected function resolveAdminCreatorId(): ?string
    {
        if (!Schema::hasTable('users')) {
            return null;
        }
        $id = DB::table('users')->orderBy('id')->value('id');
        return $id !== null ? (string) $id : null;
    }

    protected function logAction(string $action, string $description): void
    {
        Log::info($action, ['description' => $description, 'ip' => request()->ip()]);
        if (Schema::hasTable('activity_logs')) {
            DB::table('activity_logs')->insert([
                'user_id' => null,
                'action' => $action,
                'description' => $description,
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 500),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
