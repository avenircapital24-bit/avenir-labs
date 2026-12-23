<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Support\Facades\Storage;

use App\Notifications\CustomVerifyEmailNotification;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles, HasUuids;

    /**
     * Send the email verification notification.
     *
     * @return void
     */
    public function sendEmailVerificationNotification()
    {
        $this->notify(new CustomVerifyEmailNotification);
    }

    /**
     * Determine if the user has verified their email address.
     * Role Admin & Tim Internal tidak memerlukan aktivasi email.
     *
     * @return bool
     */
    public function hasVerifiedEmail()
    {
        if ($this->hasRole('admin') || $this->hasRole('tim_internal')) {
            return true;
        }

        return ! is_null($this->email_verified_at);
    }



    protected $fillable = [
        'name',
        'email',
        'password',
        'is_migrated',
        'profile_photo_path',
        'google_id',
        'google2fa_secret',
        'recovery_codes',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
        'google2fa_secret',
        'recovery_codes',
    ];

    /**
     * Data penulis yang dipakai halaman publik. Kolom lain di akun tidak perlu ikut terkirim ke browser.
     */
    public const PUBLIC_AUTHOR_FIELDS = ['name', 'profile_photo_url'];

    /**
     * Batasi hasil serialisasi akun ini ke data penulis publik. Pakai untuk tiap penulis yang dikirim ke halaman publik.
     */
    public function asPublicAuthor(): static
    {
        return $this->setVisible(self::PUBLIC_AUTHOR_FIELDS);
    }

    protected $appends = [
        'profile_photo_url',
        'is_subscriber',
        'has_verified_email',
    ];

    /**
     * Get the has_verified_email status attribute for Inertia JSON serialization.
     *
     * @return bool
     */
    public function getHasVerifiedEmailAttribute(): bool
    {
        return $this->hasVerifiedEmail();
    }


    /**
     * Get the URL to the user's profile photo.
     *
     * @return string
     */
    public function getProfilePhotoUrlAttribute()
    {
        if (! $this->profile_photo_path) {
            return $this->defaultProfilePhotoUrl();
        }

        if (str_starts_with($this->profile_photo_path, 'http://') || str_starts_with($this->profile_photo_path, 'https://')) {
            return $this->profile_photo_path;
        }

        return asset('storage/' . ltrim($this->profile_photo_path, '/'));
    }

    protected function defaultProfilePhotoUrl()
    {
        return asset('favicon.png');
    }

    /**
     * Determine if the user is a subscriber with active premium.
     *
     * @return bool
     */
    public function getIsSubscriberAttribute()
    {
        return $this->hasActivePremium();
    }

    /**
     * Determine if user has active premium status.
     * Active verified mitra (kontributor) automatically receive active premium.
     *
     * @return bool
     */
    public function hasActivePremium()
    {
        if ($this->hasRole('mitra') && $this->partner && $this->partner->is_verified) {
            return true;
        }

        $profile = \Illuminate\Support\Facades\DB::table('user_profiles')
            ->where('user_id', $this->id)
            ->first();

        if ($profile && $profile->is_subscriber) {
            if ($profile->subscription_ends_at) {
                return \Carbon\Carbon::parse($profile->subscription_ends_at)->isFuture();
            }
            return true;
        }

        // Fallback to checking payment_submissions
        $activeSub = $this->subscriptions()->latest('verified_at')->first();
        if (!$activeSub) return false;

        if ($activeSub->verified_at && $activeSub->durasi_hari) {
            $expiresAt = \Carbon\Carbon::parse($activeSub->verified_at)->addDays($activeSub->durasi_hari);
            return now()->lessThan($expiresAt);
        }

        return true;
    }

    /**
     * Determine whether this account is eligible to activate the 7-day free trial.
     */
    public function isEligibleForTrial(): bool
    {
        if (! $this->hasVerifiedEmail() || $this->hasAnyRole(['admin', 'tim_internal'])) {
            return false;
        }

        if ($this->hasActivePremium()) {
            return false;
        }

        $profile = \Illuminate\Support\Facades\DB::table('user_profiles')
            ->where('user_id', $this->id)
            ->first();

        if ($profile && ($profile->subscription_ends_at !== null || filled($profile->subscription_package_id ?? null))) {
            return false;
        }

        if ($this->subscriptions()->exists()) {
            return false;
        }

        return true;
    }

    /**
     * Determine whether the active subscription grants a named product feature.
     */
    public function hasAccessTo(string $feature): bool
    {
        if ($this->hasAnyRole(['admin', 'tim_internal'])) {
            return true;
        }

        $isVerifiedMitra = $this->hasRole('mitra') && $this->partner && $this->partner->is_verified;

        if (! $this->hasActivePremium()) {
            return false;
        }

        $packageId = $this->activeSubscriptionPackageId();

        // Legacy packages are intentionally left unchanged in the database,
        // but they must not regain access through the new package rules.
        if (in_array($packageId, ['1bulan', '3bulan'], true)) {
            return $isVerifiedMitra && in_array($feature, ['research_desk', 'articles', 'market_news'], true);
        }

        // Retain access only for legacy accounts whose package cannot be
        // recovered from either the profile or verified payment history.
        if (blank($packageId) || $packageId === 'trial' || str_starts_with($packageId, 'bundle_') || $packageId === 'permanent') {
            return true;
        }

        $features = match (true) {
            str_starts_with($packageId, 'pro_') => [
                'research_desk', 'articles', 'market_news', 'desk_brief', 'watchlist',
            ],
            str_starts_with($packageId, 'plat_') => [
                'research_desk', 'articles', 'market_news', 'desk_brief', 'watchlist', 'terminal', 'ownership',
            ],
            default => [],
        };

        if ($isVerifiedMitra) {
            $features = array_unique(array_merge($features, ['research_desk', 'articles', 'market_news']));
        }

        return in_array($feature, $features, true);
    }

    /**
     * Resolve the selected package for both new subscriptions and records
     * created before package IDs were persisted on user_profiles.
     */
    public function activeSubscriptionPackageId(): ?string
    {
        $packageId = \Illuminate\Support\Facades\DB::table('user_profiles')
            ->where('user_id', $this->id)
            ->value('subscription_package_id');

        if (filled($packageId)) {
            return $packageId;
        }

        $subPackage = $this->subscriptions()
            ->latest('verified_at')
            ->value('paket');

        if (filled($subPackage)) {
            return $subPackage;
        }

        if ($this->hasRole('mitra') && $this->partner && $this->partner->is_verified) {
            return 'pro_mitra';
        }

        return null;
    }

    public function subscriptions()
    {
        return $this->hasMany(PaymentSubmission::class, 'user_id')->where('status', 'verified');
    }

    public function watchlists()
    {
        return $this->hasMany(Watchlist::class);
    }

    public function articles()
    {
        return $this->hasMany(Article::class);
    }

    public function researches()
    {
        return $this->hasMany(Research::class, 'author_id');
    }

    public function partner()
    {
        return $this->hasOne(Partner::class);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'recovery_codes' => 'array',
        ];
    }
}
