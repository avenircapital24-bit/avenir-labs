<?php

namespace App\Services\Brevo;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AudienceResolverService
{
    /**
     * Resolve list of recipient records [{email, name, user_id}] based on target_type and criteria.
     *
     * @param string $targetType 'all_users', 'subscription_status', 'role', 'manual_list', 'custom_csv'
     * @param array<string, mixed> $criteria
     * @return array<int, array{email: string, name: ?string, user_id: ?string}>
     */
    public function resolve(string $targetType, array $criteria = []): array
    {
        return match ($targetType) {
            'all_users' => $this->resolveAllUsers(),
            'subscription_status' => $this->resolveBySubscriptionStatus($criteria['statuses'] ?? []),
            'role' => $this->resolveByRoles($criteria['roles'] ?? []),
            'manual_list', 'custom_csv' => $this->resolveFromManualOrCsv(
                array_merge(
                    (array) ($criteria['selected_emails'] ?? []),
                    is_array($criteria['raw_emails'] ?? null)
                        ? $criteria['raw_emails']
                        : preg_split('/[\r\n,;]+/', (string) ($criteria['raw_emails'] ?? ''))
                )
            ),
            default => [],
        };
    }

    /**
     * Resolve all registered users with valid emails
     */
    protected function resolveAllUsers(): array
    {
        return User::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get(['id', 'name', 'email'])
            ->filter(fn ($u) => filter_var($u->email, FILTER_VALIDATE_EMAIL))
            ->map(fn ($u) => [
                'user_id' => $u->id,
                'email' => strtolower(trim($u->email)),
                'name' => $u->name,
            ])
            ->unique('email')
            ->values()
            ->all();
    }

    /**
     * Resolve users by subscription statuses: 'active', 'trial', 'expired', 'free'
     */
    protected function resolveBySubscriptionStatus(array $statuses): array
    {
        if (empty($statuses)) {
            return [];
        }

        $now = now();
        $query = User::query()
            ->whereNotNull('email')
            ->where('email', '!=', '');

        $userIds = collect();

        foreach ($statuses as $status) {
            switch ($status) {
                case 'active':
                    // Users with profile is_subscriber = 1 and (subscription_ends_at is null OR > now()) and package != 'trial'
                    $activeProfileUserIds = DB::table('user_profiles')
                        ->where('is_subscriber', 1)
                        ->where(function ($q) use ($now) {
                            $q->whereNull('subscription_ends_at')
                              ->orWhere('subscription_ends_at', '>', $now);
                        })
                        ->where(function ($q) {
                            $q->whereNull('subscription_package_id')
                              ->orWhere('subscription_package_id', '!=', 'trial');
                        })
                        ->pluck('user_id');

                    // Verified Mitra also get active premium access
                    $verifiedMitraUserIds = DB::table('partners')
                        ->where('is_verified', 1)
                        ->pluck('user_id');

                    $userIds = $userIds->merge($activeProfileUserIds)->merge($verifiedMitraUserIds);
                    break;

                case 'trial':
                    $trialUserIds = DB::table('user_profiles')
                        ->where('is_subscriber', 1)
                        ->where('subscription_package_id', 'trial')
                        ->where('subscription_ends_at', '>', $now)
                        ->pluck('user_id');

                    $userIds = $userIds->merge($trialUserIds);
                    break;

                case 'expired':
                    $expiredUserIds = DB::table('user_profiles')
                        ->whereNotNull('subscription_ends_at')
                        ->where('subscription_ends_at', '<=', $now)
                        ->pluck('user_id');

                    $userIds = $userIds->merge($expiredUserIds);
                    break;

                case 'free':
                    // Users with no profile or is_subscriber = 0 or no subscription_ends_at and not active
                    $subscribedUserIds = DB::table('user_profiles')
                        ->where('is_subscriber', 1)
                        ->orWhereNotNull('subscription_ends_at')
                        ->pluck('user_id');

                    $freeUserIds = User::whereNotIn('id', $subscribedUserIds)->pluck('id');
                    $userIds = $userIds->merge($freeUserIds);
                    break;
            }
        }

        return User::whereIn('id', $userIds->unique())
            ->get(['id', 'name', 'email'])
            ->filter(fn ($u) => filter_var($u->email, FILTER_VALIDATE_EMAIL))
            ->map(fn ($u) => [
                'user_id' => $u->id,
                'email' => strtolower(trim($u->email)),
                'name' => $u->name,
            ])
            ->unique('email')
            ->values()
            ->all();
    }

    /**
     * Resolve users by Spatie roles
     */
    protected function resolveByRoles(array $roles): array
    {
        if (empty($roles)) {
            return [];
        }

        return User::role($roles)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get(['id', 'name', 'email'])
            ->filter(fn ($u) => filter_var($u->email, FILTER_VALIDATE_EMAIL))
            ->map(fn ($u) => [
                'user_id' => $u->id,
                'email' => strtolower(trim($u->email)),
                'name' => $u->name,
            ])
            ->unique('email')
            ->values()
            ->all();
    }

    /**
     * Resolve from raw multi-line/csv input
     * Formats supported:
     * - email@domain.com
     * - Name <email@domain.com>
     * - email@domain.com, Name
     */
    protected function resolveFromManualOrCsv(string|array $input): array
    {
        if (is_array($input)) {
            $rawLines = $input;
        } else {
            $rawLines = preg_split('/[\r\n,;]+/', $input);
        }

        $recipients = collect();

        foreach ($rawLines as $entry) {
            $entry = trim((string) $entry);
            if (empty($entry)) {
                continue;
            }

            // Pattern: Name <email@example.com>
            if (preg_match('/^(.*?)\s*<([^>]+)>$/', $entry, $matches)) {
                $name = trim($matches[1]);
                $email = strtolower(trim($matches[2]));
            } else {
                $name = null;
                $email = strtolower(trim($entry));
            }

            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $recipients->push([
                    'user_id' => null,
                    'email' => $email,
                    'name' => $name,
                ]);
            }
        }

        return $recipients->unique('email')->values()->all();
    }

    /**
     * Saring penerima berdasarkan STOP/unsubscribe, consent (marketing_opt_in), dan deduplikasi email.
     *
     * @return array{
     *   recipients: array<int, array<string, mixed>>,
     *   eligible_count: int,
     *   suppressed_count: int,
     *   no_consent_count: int,
     *   dedup_removed_count: int
     * }
     */
    public function filterAndDeduplicate(array $rawRecipients): array
    {
        $suppressedEmails = $this->suppressedEmailsSet();
        $noConsentEmails = $this->noConsentEmailsSet();

        $seen = [];
        $suppressed = 0;
        $noConsent = 0;
        $dedupRemoved = 0;

        foreach ($rawRecipients as $item) {
            $email = strtolower(trim((string) ($item['email'] ?? '')));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($suppressedEmails[$email])) {
                $suppressed++;
                continue;
            }
            if (isset($noConsentEmails[$email])) {
                $noConsent++;
                continue;
            }
            if (isset($seen[$email])) {
                $dedupRemoved++;
                continue;
            }
            $seen[$email] = [
                'user_id' => $item['user_id'] ?? null,
                'email' => $email,
                'name' => $item['name'] ?? null,
            ];
        }

        return [
            'recipients' => array_values($seen),
            'eligible_count' => count($seen),
            'suppressed_count' => $suppressed,
            'no_consent_count' => $noConsent,
            'dedup_removed_count' => $dedupRemoved,
        ];
    }

    public function suppressedEmailsSet(): array
    {
        $emails = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('users') && \Illuminate\Support\Facades\Schema::hasColumn('users', 'email_unsubscribed')) {
            foreach (DB::table('users')->where('email_unsubscribed', 1)->pluck('email') as $e) {
                $emails[strtolower(trim((string) $e))] = true;
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('email_suppressions')) {
            foreach (DB::table('email_suppressions')->pluck('email') as $e) {
                $emails[strtolower(trim((string) $e))] = true;
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('email_blast_recipients') && \Illuminate\Support\Facades\Schema::hasColumn('email_blast_recipients', 'unsubscribed_at')) {
            $hist = DB::table('email_blast_recipients')
                ->where(function ($q) {
                    $q->whereNotNull('unsubscribed_at');
                    if (\Illuminate\Support\Facades\Schema::hasColumn('email_blast_recipients', 'hard_bounced_at')) {
                        $q->orWhereNotNull('hard_bounced_at');
                    }
                })
                ->pluck('email');
            foreach ($hist as $e) {
                $emails[strtolower(trim((string) $e))] = true;
            }
        }
        return $emails;
    }

    public function noConsentEmailsSet(): array
    {
        $emails = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('users') && \Illuminate\Support\Facades\Schema::hasColumn('users', 'marketing_opt_in')) {
            foreach (DB::table('users')->where('marketing_opt_in', 0)->pluck('email') as $e) {
                $emails[strtolower(trim((string) $e))] = true;
            }
        }
        return $emails;
    }
}
