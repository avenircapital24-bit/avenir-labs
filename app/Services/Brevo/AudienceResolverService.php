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
}
