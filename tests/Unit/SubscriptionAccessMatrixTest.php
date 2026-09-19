<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

class TestableAccessUser extends User
{
    public bool $mockHasActivePremium = true;
    public ?string $mockPackageId = null;
    public array $mockRoles = ['user', 'subscriber'];
    public bool $mockVerifiedMitra = false;

    public function hasAnyRole(...$roles): bool
    {
        $flattened = [];
        foreach ($roles as $role) {
            if (is_array($role)) {
                $flattened = array_merge($flattened, $role);
            } else {
                $flattened[] = $role;
            }
        }
        return !empty(array_intersect($flattened, $this->mockRoles));
    }

    public function hasRole($role, $guard = null): bool
    {
        return in_array($role, $this->mockRoles, true);
    }

    public function hasActivePremium(): bool
    {
        if ($this->hasAnyRole(['admin', 'tim_internal'])) {
            return true;
        }
        return $this->mockHasActivePremium;
    }

    public function activeSubscriptionPackageId(): ?string
    {
        return $this->mockPackageId;
    }
}

class SubscriptionAccessMatrixTest extends TestCase
{
    public function test_basic_package_pro_id_has_only_basic_features(): void
    {
        $user = new TestableAccessUser();
        $user->mockPackageId = 'pro_bulan';
        $user->mockHasActivePremium = true;

        // Basic Features: ALLOWED
        $this->assertTrue($user->hasAccessTo('research_desk'), 'Basic tier should access research_desk');
        $this->assertTrue($user->hasAccessTo('articles'), 'Basic tier should access articles');
        $this->assertTrue($user->hasAccessTo('market_news'), 'Basic tier should access market_news');

        // Pro & Platinum Features: FORBIDDEN
        $this->assertFalse($user->hasAccessTo('desk_brief'), 'Basic tier should NOT access desk_brief');
        $this->assertFalse($user->hasAccessTo('ownership'), 'Basic tier should NOT access ownership intelligence');
        $this->assertFalse($user->hasAccessTo('terminal'), 'Basic tier should NOT access terminal');
        $this->assertFalse($user->hasAccessTo('watchlist'), 'Basic tier should NOT access watchlist');
        $this->assertFalse($user->hasAccessTo('whatsapp_vip'), 'Basic tier should NOT access whatsapp_vip');
        $this->assertFalse($user->hasAccessTo('webinar'), 'Basic tier should NOT access webinar');
    }

    public function test_pro_package_plat_id_has_only_pro_features(): void
    {
        $user = new TestableAccessUser();
        $user->mockPackageId = 'plat_bulan';
        $user->mockHasActivePremium = true;

        // Pro Features: ALLOWED
        $this->assertTrue($user->hasAccessTo('desk_brief'), 'Pro tier should access desk_brief');
        $this->assertTrue($user->hasAccessTo('ownership'), 'Pro tier should access ownership');
        $this->assertTrue($user->hasAccessTo('terminal'), 'Pro tier should access terminal');
        $this->assertTrue($user->hasAccessTo('watchlist'), 'Pro tier should access watchlist');

        // Basic & Platinum Features: FORBIDDEN
        $this->assertFalse($user->hasAccessTo('research_desk'), 'Pro tier should NOT access research_desk');
        $this->assertFalse($user->hasAccessTo('articles'), 'Pro tier should NOT access articles');
        $this->assertFalse($user->hasAccessTo('market_news'), 'Pro tier should NOT access market_news');
        $this->assertFalse($user->hasAccessTo('whatsapp_vip'), 'Pro tier should NOT access whatsapp_vip');
        $this->assertFalse($user->hasAccessTo('webinar'), 'Pro tier should NOT access webinar');
    }

    public function test_platinum_package_bundle_id_has_all_combined_features(): void
    {
        $user = new TestableAccessUser();
        $user->mockPackageId = 'bundle_tahun';
        $user->mockHasActivePremium = true;

        // Basic Features: ALLOWED
        $this->assertTrue($user->hasAccessTo('research_desk'), 'Platinum should access research_desk');
        $this->assertTrue($user->hasAccessTo('articles'), 'Platinum should access articles');
        $this->assertTrue($user->hasAccessTo('market_news'), 'Platinum should access market_news');

        // Pro Features: ALLOWED
        $this->assertTrue($user->hasAccessTo('desk_brief'), 'Platinum should access desk_brief');
        $this->assertTrue($user->hasAccessTo('ownership'), 'Platinum should access ownership');
        $this->assertTrue($user->hasAccessTo('terminal'), 'Platinum should access terminal');
        $this->assertTrue($user->hasAccessTo('watchlist'), 'Platinum should access watchlist');

        // Platinum Exclusive Perks: ALLOWED
        $this->assertTrue($user->hasAccessTo('whatsapp_vip'), 'Platinum should access whatsapp_vip');
        $this->assertTrue($user->hasAccessTo('webinar'), 'Platinum should access webinar');
    }

    public function test_admin_and_tim_internal_have_unrestricted_access(): void
    {
        $admin = new TestableAccessUser();
        $admin->mockRoles = ['admin'];
        $admin->mockHasActivePremium = false;
        $admin->mockPackageId = null;

        $this->assertTrue($admin->hasAccessTo('research_desk'));
        $this->assertTrue($admin->hasAccessTo('desk_brief'));
        $this->assertTrue($admin->hasAccessTo('ownership'));
        $this->assertTrue($admin->hasAccessTo('terminal'));
        $this->assertTrue($admin->hasAccessTo('watchlist'));
        $this->assertTrue($admin->hasAccessTo('whatsapp_vip'));
    }

    public function test_expired_or_non_subscriber_has_no_access(): void
    {
        $user = new TestableAccessUser();
        $user->mockPackageId = 'plat_bulan';
        $user->mockHasActivePremium = false; // Expired

        $this->assertFalse($user->hasAccessTo('research_desk'));
        $this->assertFalse($user->hasAccessTo('desk_brief'));
        $this->assertFalse($user->hasAccessTo('ownership'));
        $this->assertFalse($user->hasAccessTo('terminal'));
        $this->assertFalse($user->hasAccessTo('watchlist'));
    }
}
