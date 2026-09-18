<?php

namespace App\Services\Subscription;

use App\Mail\SubscriptionExpiredNotification;
use App\Mail\TrialExpiredNotification;
use App\Models\SubscriptionPackage;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CheckSubscriptionExpiration
{
    /**
     * Check and process subscription or trial expiration for a given user.
     */
    public static function check(User $user): bool
    {
        try {
            $profile = DB::table('user_profiles')
                ->where('user_id', $user->id)
                ->first();

            if (! $profile || ! $profile->is_subscriber || empty($profile->subscription_ends_at)) {
                return false;
            }

            $endsAt = Carbon::parse($profile->subscription_ends_at);
            if (! $endsAt->isPast()) {
                return false;
            }

            $packageId = $profile->subscription_package_id;
            $formattedDate = $endsAt->translatedFormat('d F Y');

            // Send appropriate notification
            if ($packageId === 'trial') {
                Mail::to($user->email)->send(
                    new TrialExpiredNotification(
                        $user->name,
                        $user->email,
                        $formattedDate
                    )
                );
            } else {
                $packageName = 'Paket Langganan';
                if ($packageId) {
                    $pkgModel = SubscriptionPackage::find($packageId);
                    if ($pkgModel) {
                        $packageName = $pkgModel->name;
                    } else {
                        $packageName = match ($packageId) {
                            'pro_bulan' => 'Paket Pro Bulanan',
                            'pro_tahunan' => 'Paket Pro Tahunan',
                            'plat_bulan' => 'Paket Platinum Bulanan',
                            'plat_tahunan' => 'Paket Platinum Tahunan',
                            'bundle_bulan' => 'Paket All-in-One (Pro + Platinum) Bulanan',
                            'bundle_tahunan' => 'Paket All-in-One (Pro + Platinum) Tahunan',
                            default => 'Paket Langganan',
                        };
                    }
                }

                Mail::to($user->email)->send(
                    new SubscriptionExpiredNotification(
                        $user->name,
                        $user->email,
                        $packageName,
                        $formattedDate,
                        $packageId
                    )
                );
            }

            // Deactivate subscriber status to prevent repeat emails (idempotent)
            DB::table('user_profiles')
                ->where('user_id', $user->id)
                ->update([
                    'is_subscriber' => false,
                    'updated_at' => now(),
                ]);

            return true;
        } catch (\Throwable $e) {
            Log::error("Error checking subscription expiration for user {$user->id}: " . $e->getMessage());
            return false;
        }
    }
}
