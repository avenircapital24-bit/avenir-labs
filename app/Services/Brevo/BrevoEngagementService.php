<?php

namespace App\Services\Brevo;

use App\Models\EmailBlast;
use App\Models\EmailBlastRecipient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Sinkronisasi event engagement Brevo (delivery, bounce, unique open/proxy, unique click, unsubscribe)
 * dan kalkulasi metrik terverifikasi per campaign EmailBlast.
 */
class BrevoEngagementService
{
    protected const BASE_URL = 'https://api.brevo.com/v3';

    protected const EVENT_MAP = [
        'delivered' => 'delivered_at',
        'opened' => 'opened_at',
        'unique_opened' => 'opened_at',
        'loadedbyproxy' => 'proxy_opened_at',
        'loaded_by_proxy' => 'proxy_opened_at',
        'proxy_open' => 'proxy_opened_at',
        'clicks' => 'clicked_at',
        'click' => 'clicked_at',
        'unique_click' => 'clicked_at',
        'softbounces' => 'soft_bounced_at',
        'soft_bounce' => 'soft_bounced_at',
        'hardbounces' => 'hard_bounced_at',
        'hard_bounce' => 'hard_bounced_at',
        'unsubscribed' => 'unsubscribed_at',
        'unsubscribe' => 'unsubscribed_at',
        'spam' => 'spam_reported_at',
        'complaint' => 'spam_reported_at',
    ];

    protected ?string $apiKey;

    public function __construct(?string $apiKey = null)
    {
        $this->apiKey = $apiKey ?? Config::get('services.brevo.api_key');
    }

    /**
     * Sinkronkan event Brevo ke email_blast_recipients untuk 1 campaign.
     *
     * @return array{synced: bool, matched_events: int, updated_recipients: int, reason?: string}
     */
    public function syncCampaign(EmailBlast $blast, bool $force = false): array
    {
        if (empty($this->apiKey)) {
            return ['synced' => false, 'matched_events' => 0, 'updated_recipients' => 0, 'reason' => 'missing_api_key'];
        }

        if (!$this->hasEngagementColumns()) {
            return ['synced' => false, 'matched_events' => 0, 'updated_recipients' => 0, 'reason' => 'migration_pending'];
        }

        if (!$force) {
            $recentSync = $blast->recipients()->where('last_synced_at', '>=', now()->subMinutes(5))->exists();
            if ($recentSync) {
                return ['synced' => false, 'matched_events' => 0, 'updated_recipients' => 0, 'reason' => 'fresh_cache'];
            }
        }

        $msgMap = $blast->recipients()
            ->whereNotNull('brevo_message_id')
            ->pluck('id', 'brevo_message_id')
            ->all();

        if (empty($msgMap)) {
            return ['synced' => false, 'matched_events' => 0, 'updated_recipients' => 0, 'reason' => 'no_message_ids'];
        }

        $startDate = ($blast->started_at ?? $blast->created_at ?? now())->copy()->timezone('UTC')->toDateString();
        $endDate = now()->timezone('UTC')->toDateString();

        $events = $this->fetchEvents($startDate, $endDate);
        $perRecipient = [];
        $matchedEvents = 0;

        foreach ($events as $ev) {
            $mid = (string) ($ev['messageId'] ?? $ev['message-id'] ?? '');
            if ($mid === '' || !isset($msgMap[$mid])) {
                continue;
            }
            $col = self::EVENT_MAP[strtolower((string) ($ev['event'] ?? ''))] ?? null;
            if (!$col) {
                continue;
            }

            $matchedEvents++;
            $rid = $msgMap[$mid];
            $ts = $this->parseEventTime($ev['date'] ?? $ev['ts_event'] ?? null);

            if (!isset($perRecipient[$rid])) {
                $perRecipient[$rid] = ['cols' => [], 'opens' => 0, 'clicks' => 0];
            }
            if (!isset($perRecipient[$rid]['cols'][$col]) || $ts->lt($perRecipient[$rid]['cols'][$col])) {
                $perRecipient[$rid]['cols'][$col] = $ts;
            }
            if ($col === 'opened_at') {
                $perRecipient[$rid]['opens']++;
            } elseif ($col === 'clicked_at') {
                $perRecipient[$rid]['clicks']++;
            }
        }

        $now = now();
        $updated = 0;

        DB::transaction(function () use ($blast, $perRecipient, $now, &$updated) {
            foreach ($perRecipient as $rid => $agg) {
                $rec = EmailBlastRecipient::find($rid);
                if (!$rec) {
                    continue;
                }
                foreach ($agg['cols'] as $col => $ts) {
                    if ($rec->{$col} === null) {
                        $rec->{$col} = $ts;
                    }
                }
                if ($agg['opens'] > (int) $rec->open_count) {
                    $rec->open_count = $agg['opens'];
                }
                if ($agg['clicks'] > (int) $rec->click_count) {
                    $rec->click_count = $agg['clicks'];
                }
                $rec->last_synced_at = $now;
                $rec->save();
                $updated++;
            }

            $blast->recipients()
                ->whereNotNull('brevo_message_id')
                ->update(['last_synced_at' => $now]);
        });

        return [
            'synced' => true,
            'matched_events' => $matchedEvents,
            'updated_recipients' => $updated,
        ];
    }

    /**
     * Rekam 1 payload webhook dari Brevo ke email_blast_recipients.
     */
    public function recordWebhookEvent(array $payload): bool
    {
        if (!$this->hasEngagementColumns()) {
            return false;
        }

        $mid = (string) ($payload['message-id'] ?? $payload['messageId'] ?? '');
        $eventName = strtolower((string) ($payload['event'] ?? ''));
        $col = self::EVENT_MAP[$eventName] ?? null;

        if ($mid === '' || !$col) {
            return false;
        }

        $rec = EmailBlastRecipient::where('brevo_message_id', $mid)->first();
        if (!$rec) {
            return false;
        }

        $ts = $this->parseEventTime($payload['date'] ?? $payload['ts_event'] ?? null);
        if ($rec->{$col} === null) {
            $rec->{$col} = $ts;
        }
        if ($col === 'opened_at') {
            $rec->open_count = (int) $rec->open_count + 1;
        } elseif ($col === 'clicked_at') {
            $rec->click_count = (int) $rec->click_count + 1;
        }
        $rec->last_synced_at = now();
        $rec->save();

        if (in_array($eventName, ['unsubscribed', 'unsubscribe', 'hard_bounce', 'spam', 'blocked'], true)) {
            $this->suppressEmail(
                strtolower(trim((string) $rec->email)),
                $eventName === 'unsubscribe' ? 'unsubscribed' : $eventName,
                'webhook',
                $ts
            );
        }

        return true;
    }

    protected function suppressEmail(string $email, string $reason, string $source, $ts): void
    {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $now = $ts ?? now();
        if (\Illuminate\Support\Facades\Schema::hasTable('email_suppressions')) {
            \Illuminate\Support\Facades\DB::table('email_suppressions')->updateOrInsert(
                ['email' => $email],
                [
                    'reason' => $reason,
                    'source' => $source,
                    'suppressed_at' => $now,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('users') && \Illuminate\Support\Facades\Schema::hasColumn('users', 'email_unsubscribed')) {
            $updates = ['email_unsubscribed' => true, 'updated_at' => now()];
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'unsubscribed_at')) {
                $updates['unsubscribed_at'] = $now;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'marketing_opt_in')) {
                $updates['marketing_opt_in'] = false;
            }
            \Illuminate\Support\Facades\DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->update($updates);
        }
    }

    /**
     * Ringkasan statistik engagement & konversi subscription terverifikasi per campaign.
     */
    public function summarizeCampaign(EmailBlast $blast): array
    {
        $sent = (int) $blast->sent_count;
        $failed = (int) $blast->failed_count;

        if (!$this->hasEngagementColumns()) {
            return [
                'tracking_ready' => false,
                'sent' => $sent,
                'failed' => $failed,
            ];
        }

        $stats = $blast->recipients()
            ->selectRaw('
                COUNT(*) as total_rows,
                SUM(CASE WHEN delivered_at IS NOT NULL THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN soft_bounced_at IS NOT NULL THEN 1 ELSE 0 END) as soft_bounces,
                SUM(CASE WHEN hard_bounced_at IS NOT NULL THEN 1 ELSE 0 END) as hard_bounces,
                SUM(CASE WHEN opened_at IS NOT NULL THEN 1 ELSE 0 END) as unique_opens_human,
                SUM(CASE WHEN proxy_opened_at IS NOT NULL THEN 1 ELSE 0 END) as unique_opens_proxy,
                SUM(CASE WHEN opened_at IS NOT NULL OR proxy_opened_at IS NOT NULL THEN 1 ELSE 0 END) as unique_opens_any,
                SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as unique_clicks,
                COALESCE(SUM(open_count), 0) as total_opens,
                COALESCE(SUM(click_count), 0) as total_clicks,
                SUM(CASE WHEN unsubscribed_at IS NOT NULL THEN 1 ELSE 0 END) as unsubscribed,
                SUM(CASE WHEN spam_reported_at IS NOT NULL THEN 1 ELSE 0 END) as spam_reports,
                MAX(last_synced_at) as last_synced_at
            ')
            ->first();

        $delivered = (int) ($stats->delivered ?? 0);
        $uniqueOpensHuman = (int) ($stats->unique_opens_human ?? 0);
        $uniqueOpensAny = (int) ($stats->unique_opens_any ?? 0);
        $uniqueClicks = (int) ($stats->unique_clicks ?? 0);

        $pct = static fn (int $num, int $den): float => $den > 0 ? round(($num / $den) * 100, 2) : 0.0;

        // Konversi subscription (berbasis recipient user_id sejak waktu kirim campaign)
        $conversion = $this->computeRecipientConversions($blast);

        return [
            'tracking_ready' => true,
            'sent' => $sent,
            'failed' => $failed,
            'delivered' => $delivered,
            'soft_bounces' => (int) ($stats->soft_bounces ?? 0),
            'hard_bounces' => (int) ($stats->hard_bounces ?? 0),
            'delivery_rate_pct' => $pct($delivered, $sent),
            'unique_opens_human' => $uniqueOpensHuman,
            'unique_opens_proxy' => (int) ($stats->unique_opens_proxy ?? 0),
            'unique_opens_any' => $uniqueOpensAny,
            'total_opens' => (int) ($stats->total_opens ?? 0),
            'open_rate_human_pct' => $pct($uniqueOpensHuman, $delivered),
            'open_rate_any_pct' => $pct($uniqueOpensAny, $delivered),
            'unique_clicks' => $uniqueClicks,
            'total_clicks' => (int) ($stats->total_clicks ?? 0),
            'ctr_pct' => $pct($uniqueClicks, $delivered),
            'ctor_pct' => $pct($uniqueClicks, $uniqueOpensHuman),
            'unsubscribed' => (int) ($stats->unsubscribed ?? 0),
            'spam_reports' => (int) ($stats->spam_reports ?? 0),
            'conversion' => $conversion,
            'last_synced_at' => $stats->last_synced_at ? Carbon::parse($stats->last_synced_at)->toIso8601String() : null,
        ];
    }

    protected function computeRecipientConversions(EmailBlast $blast): array
    {
        if (!Schema::hasTable('payment_submissions')) {
            return [
                'utm_attributed_submitted' => 0,
                'utm_attributed_paid' => 0,
                'utm_attributed_nominal' => 0,
                'submitted_count' => 0,
                'paid_verified_count' => 0,
                'paid_verified_nominal' => 0,
            ];
        }

        $since = $blast->started_at ?? $blast->created_at;
        $userIds = $blast->recipients()->whereNotNull('user_id')->pluck('user_id')->unique()->values()->all();
        $hasUtmCols = Schema::hasColumn('payment_submissions', 'email_blast_id');

        $utmRows = collect();
        if ($hasUtmCols) {
            $utmRows = DB::table('payment_submissions')
                ->where(function ($q) use ($blast) {
                    $q->where('email_blast_id', $blast->id)
                        ->orWhere('utm_campaign', 'blast_' . $blast->id);
                })
                ->get(['id', 'status', 'nominal']);
        }

        $recipientRows = collect();
        if (!empty($userIds) && $since) {
            $recipientRows = DB::table('payment_submissions')
                ->whereIn('user_id', $userIds)
                ->where('created_at', '>=', $since)
                ->get(['id', 'status', 'nominal']);
        }

        $combined = $utmRows->merge($recipientRows)->unique('id');
        $isPaid = static fn ($r): bool => in_array(strtolower((string) $r->status), ['verified', 'approved'], true);

        $utmPaid = $utmRows->filter($isPaid);
        $allPaid = $combined->filter($isPaid);

        return [
            'utm_attributed_submitted' => $utmRows->count(),
            'utm_attributed_paid' => $utmPaid->count(),
            'utm_attributed_nominal' => (int) $utmPaid->sum('nominal'),
            'submitted_count' => $combined->count(),
            'paid_verified_count' => $allPaid->count(),
            'paid_verified_nominal' => (int) $allPaid->sum('nominal'),
            'attribution_method' => $hasUtmCols ? 'utm_and_recipient_user_match' : 'recipient_user_match_since_send',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function fetchEvents(string $startDate, string $endDate): array
    {
        $all = [];
        for ($offset = 0; $offset < 2000; $offset += 100) {
            try {
                $resp = Http::withHeaders([
                    'api-key' => $this->apiKey,
                    'accept' => 'application/json',
                ])->timeout(20)->get(self::BASE_URL . '/smtp/statistics/events', [
                    'startDate' => $startDate,
                    'endDate' => $endDate,
                    'limit' => 100,
                    'offset' => $offset,
                ]);

                if (!$resp->successful()) {
                    Log::warning('Brevo events fetch failed', ['status' => $resp->status(), 'body' => $resp->body()]);
                    break;
                }

                $evs = $resp->json('events') ?? [];
                if (empty($evs)) {
                    break;
                }
                array_push($all, ...$evs);
                if (count($evs) < 100) {
                    break;
                }
            } catch (\Throwable $e) {
                Log::warning('Brevo events fetch exception', ['error' => $e->getMessage()]);
                break;
            }
        }

        return $all;
    }

    protected function parseEventTime(mixed $raw): Carbon
    {
        if (is_numeric($raw)) {
            return Carbon::createFromTimestamp((int) $raw);
        }
        if (is_string($raw) && $raw !== '') {
            try {
                return Carbon::parse($raw);
            } catch (\Throwable) {
                // fallback
            }
        }
        return now();
    }

    protected function hasEngagementColumns(): bool
    {
        return Schema::hasColumn('email_blast_recipients', 'delivered_at');
    }
}
