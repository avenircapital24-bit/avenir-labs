<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\ImageService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;


class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $hasActivePremium = $user->hasActivePremium() || $user->hasRole('admin');
        $subscriptionEndsAt = null;
        $activePackage = null;
        $profile = \Illuminate\Support\Facades\DB::table('user_profiles')->where('user_id', $user->id)->first();

        if ($hasActivePremium) {
            $subscriptionEndsAt = $profile ? $profile->subscription_ends_at : null;
            
            $latestPayment = \Illuminate\Support\Facades\DB::table('payment_submissions')
                ->where('user_id', $user->id)
                ->where('status', 'verified')
                ->orderBy('verified_at', 'desc')
                ->first();

            $pkgId = $profile ? $profile->subscription_package_id : null;
            if (!$pkgId && $latestPayment) {
                $pkgId = $latestPayment->paket;
            }

            if ($user->hasRole('admin')) {
                $activePackage = 'Platinum (Administrator)';
            } elseif ($user->hasRole('tim_internal')) {
                $activePackage = 'Platinum (Tim Internal)';
            } elseif ($profile && $profile->subscription_package_id === 'trial') {
                $activePackage = 'Trial 7 Hari';
            } elseif ($user->hasRole('mitra') && $user->partner && $user->partner->is_verified) {
                $activePackage = 'Mitra Analis (Pro)';
            } elseif ($pkgId) {
                $pkgIdLower = strtolower($pkgId);
                if (str_starts_with($pkgIdLower, 'pro_')) {
                    $period = str_contains($pkgIdLower, 'tahun') ? ' (Tahunan)' : (str_contains($pkgIdLower, 'bulan') ? ' (Bulanan)' : '');
                    $activePackage = 'Basic' . $period;
                } elseif (str_starts_with($pkgIdLower, 'plat_')) {
                    $period = str_contains($pkgIdLower, 'tahun') ? ' (Tahunan)' : (str_contains($pkgIdLower, 'bulan') ? ' (Bulanan)' : '');
                    $activePackage = 'Pro' . $period;
                } elseif (str_starts_with($pkgIdLower, 'bundle_') || $pkgIdLower === 'permanent') {
                    $period = str_contains($pkgIdLower, 'tahun') ? ' (Tahunan)' : (str_contains($pkgIdLower, 'bulan') ? ' (Bulanan)' : '');
                    $activePackage = 'Platinum' . $period;
                } elseif ($pkgId === '1bulan' || $pkgId === '3bulan' || $pkgId === '6bulan' || $pkgId === '12bulan') {
                    $activePackage = 'Basic (Legacy)';
                } else {
                    $activePackage = ucfirst($pkgId);
                }
            } else {
                $activePackage = 'Platinum';
            }
            
            if ($subscriptionEndsAt) {
                $subscriptionEndsAt = \Carbon\Carbon::parse($subscriptionEndsAt)->translatedFormat('d F Y');
            } else if ($user->hasRole('mitra') && $user->partner && $user->partner->is_verified) {
                $subscriptionEndsAt = 'Akses Mitra Aktif';
            } else if (!$user->hasRole('admin')) {
                $subscriptionEndsAt = 'Akses Seumur Hidup';
            }
        }

        $canActivateTrial = $user->isEligibleForTrial();
        $isTrial = ($profile && $profile->subscription_package_id === 'trial') || ($activePackage === 'Masa Percobaan (Trial 7 Hari)');
        $isPaidSubscriber = $user->hasAnyRole(['admin', 'tim_internal', 'mitra', 'kontributor']) || ($hasActivePremium && !$isTrial);

        return Inertia::render('V2/Profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'hasActivePremium' => $hasActivePremium,
            'isPaidSubscriber' => $isPaidSubscriber,
            'subscriptionEndsAt' => $subscriptionEndsAt,
            'activePackage' => $activePackage,
            'canActivateTrial' => $canActivateTrial,
            'focusTrial' => (bool) $request->session()->get('focus_trial', false),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        if ($request->hasFile('photo')) {
            if ($user->profile_photo_path && !str_starts_with($user->profile_photo_path, 'http')) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($user->profile_photo_path);
            }
            $path = ImageService::uploadAsWebP($request->file('profile_photo'), 'profile-photos', 85, 400);
            $user->profile_photo_path = $path;
        }

        $user->save();

        // Synchronize first_name and last_name in user_profiles
        $nameParts = explode(' ', trim($user->name), 2);
        $fname = $nameParts[0];
        $lname = isset($nameParts[1]) ? $nameParts[1] : '';

        \Illuminate\Support\Facades\DB::table('user_profiles')->updateOrInsert(
            ['user_id' => $user->id],
            [
                'first_name' => $fname,
                'last_name' => $lname,
                'updated_at' => now(),
            ]
        );

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->hasRole('admin')) {
            return Redirect::back()->with('error', 'Akun administrator tidak dapat dihapus.');
        }

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
