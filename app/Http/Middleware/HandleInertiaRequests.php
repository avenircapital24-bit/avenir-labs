<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /** Versi aset yang tidak cocok dijawab 409. Untuk alamat My Avenir yang tertutup jawabannya tetap 404. */
    public function onVersionChange(Request $request, Response $response): Response
    {
        return $response->getStatusCode() === 404 && $request->is(...BukaMyAvenir::ALAMAT) ? $response : parent::onVersionChange($request, $response);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $hasActivePremium = false;
        $isTrial = false;
        $isPaidSubscriber = false;
        $tierName = null;
        $activePackageId = null;

        if ($user) {
            \App\Services\Subscription\CheckSubscriptionExpiration::check($user);
            $user->load(['partner', 'roles']);
            $hasActivePremium = $user->hasActivePremium() || $user->hasRole('admin');
            $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();
            if ($hasActivePremium) {
                $isTrial = ($profile && ($profile->subscription_package_id ?? null) === 'trial');
                $isPaidSubscriber = $user->hasAnyRole(['admin', 'tim_internal', 'mitra', 'kontributor']) || (!$isTrial && $hasActivePremium);
            }
            $activePackageId = $user->activeSubscriptionPackageId();
            if ($isPaidSubscriber) {
                if ($user->hasRole('admin')) {
                    $tierName = 'Platinum';
                } elseif ($activePackageId && str_starts_with($activePackageId, 'pro_')) {
                    $tierName = 'Basic';
                } elseif ($activePackageId && str_starts_with($activePackageId, 'plat_')) {
                    $tierName = 'Pro';
                } elseif ($activePackageId && (str_starts_with($activePackageId, 'bundle_') || $activePackageId === 'permanent')) {
                    $tierName = 'Platinum';
                } else {
                    $tierName = 'Platinum';
                }
            }
        }
        
        $startingSubscriptionPrice = 'Rp 99.000 / bulan';
        try {
            $minPrice = \App\Models\SubscriptionPackage::where('is_active', true)->get()->map(fn($p) => $p->active_price)->min();
            if ($minPrice && $minPrice > 0) {
                $startingSubscriptionPrice = 'Rp ' . number_format($minPrice, 0, ',', '.') . ' / bulan';
            }
        } catch (\Throwable $e) {
            // fallback
        }

        return [

            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'hasActivePremium' => $hasActivePremium,
                'isTrial' => $isTrial,
                'isPaidSubscriber' => $isPaidSubscriber,
                'activePackageId' => $activePackageId,
                'tierName' => $tierName,
            ] + (BukaMyAvenir::terbuka($user) ? ['menuTambahan' => [['label' => 'My Avenir', 'href' => '/my-avenir', 'key' => 'my-avenir', 'rel' => 'nofollow']]] : []),
            'admin_unread_idx_reports_count' => ($user && $user->hasAnyRole(['admin', 'tim_internal'])) ? (function () {
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('idx_financial_reports')) {
                        return \App\Models\IdxFinancialReport::unread()->count();
                    }
                } catch (\Throwable $e) {}
                return 0;
            })() : 0,
            'starting_subscription_price' => $startingSubscriptionPrice,
            'notifications' => (function () {
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('notifications')) {
                        return DB::table('notifications')
                            ->orderBy('created_at', 'desc')
                            ->limit(10)
                            ->get()
                            ->map(fn($n) => [
                                'id'           => $n->id,
                                'title'        => $n->title,
                                'category'     => $n->category ?? 'General',
                                'url'          => $n->url ?? null,
                                'is_new'       => $n->is_new ?? true,
                                'published_at' => $n->published_at ?? $n->created_at,
                            ])->toArray();
                    }
                } catch (\Throwable $e) {}
                return [];
            })(),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'info' => $request->session()->get('info'),
                'status' => $request->session()->get('status'),
                'generated_news' => $request->session()->get('generated_news'),
                'preview_slug' => $request->session()->get('preview_slug'),
                'ga4_event' => $request->session()->get('ga4_event'),
            ],
        ];
    }
}
