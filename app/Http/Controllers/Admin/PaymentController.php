<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Models\PaymentSubmission;
use App\Models\User;
use App\Models\SubscriptionPackage;
use App\Mail\UserSubscriptionActiveNotification;
use App\Mail\UserPaymentRejectedNotification;

class PaymentController extends Controller
{
    public function index()
    {
        $payments = DB::table('payment_submissions')
            ->leftJoin('users', 'payment_submissions.user_id', '=', 'users.id')
            ->leftJoin('user_profiles', 'payment_submissions.user_id', '=', 'user_profiles.user_id')
            ->select(
                'payment_submissions.*',
                'users.name as user_name',
                'users.email as user_email',
                'user_profiles.subscription_ends_at'
            )
            ->orderBy('payment_submissions.created_at', 'desc')
            ->get();

        return Inertia::render('Admin/Payments/Index', [
            'payments' => $payments
        ]);
    }

    public function verify(Request $request, $id)
    {
        $payment = PaymentSubmission::findOrFail($id);
        
        $payment->update([
            'status' => 'verified',
            'verified_at' => now(),
            'verified_by' => auth()->id()
        ]);

        // Assign role 'subscriber' to user
        $user = User::find($payment->user_id);
        $newEndsAt = null;

        if ($user) {
            $user->assignRole('subscriber');
            
            $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();
            
            // Calculate new expiration date
            $isCurrentlyTrial = $profile && $profile->subscription_package_id === 'trial';
            
            // If user is transitioning from trial, remaining trial days are forfeited and duration starts strictly from now().
            // If renewing an active paid subscription, stack the duration on top of currentEndsAt.
            $currentEndsAt = ($profile && $profile->subscription_ends_at && !$isCurrentlyTrial)
                ? Carbon::parse($profile->subscription_ends_at)
                : now();

            if ($currentEndsAt->isPast()) {
                $currentEndsAt = now();
            }
            $newEndsAt = $currentEndsAt->copy()->addDays($payment->durasi_hari);

            DB::table('user_profiles')->updateOrInsert(
                ['user_id' => $user->id],
                [
                    'is_subscriber' => true,
                    'subscription_package_id' => $payment->paket,
                    'subscription_ends_at' => $newEndsAt,
                    'updated_at' => now(),
                ]
            );
        }

        // Send activation notification email to user
        $userEmail = $payment->user_email ?: ($user?->email);
        if ($userEmail) {
            try {
                $package = SubscriptionPackage::find($payment->paket);
                $packageName = $package ? $package->name : ucfirst((string)$payment->paket);
                $startDateFormatted = now()->translatedFormat('d M Y');
                $endDateFormatted = $newEndsAt 
                    ? $newEndsAt->translatedFormat('d M Y') 
                    : now()->addDays($payment->durasi_hari)->translatedFormat('d M Y');

                $mailable = new UserSubscriptionActiveNotification(
                    userNama: $payment->user_nama ?: ($user?->name ?: 'Member'),
                    userEmail: $userEmail,
                    packageName: $packageName,
                    nominal: $payment->nominal,
                    startDate: $startDateFormatted,
                    endDate: $endDateFormatted,
                    durationDays: (int)$payment->durasi_hari,
                    packageId: (string)$payment->paket
                );

                Mail::to($userEmail)->send($mailable);
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim email aktivasi langganan ke user: ' . $e->getMessage());
            }
        }

        return redirect()->back()->with('success', 'Pembayaran berhasil diverifikasi.');
    }

    public function reject(Request $request, $id)
    {
        $payment = PaymentSubmission::findOrFail($id);
        
        $payment->update([
            'status' => 'rejected',
            'verified_at' => now(),
            'verified_by' => auth()->id()
        ]);

        // Send rejection notification email to user
        $user = User::find($payment->user_id);
        $userEmail = $payment->user_email ?: ($user?->email);
        if ($userEmail) {
            try {
                $package = SubscriptionPackage::find($payment->paket);
                $packageName = $package ? $package->name : ucfirst((string)$payment->paket);
                $submittedAtFormatted = $payment->submitted_at 
                    ? Carbon::parse($payment->submitted_at)->translatedFormat('d M Y, H:i') . ' WIB'
                    : ($payment->created_at ? Carbon::parse($payment->created_at)->translatedFormat('d M Y, H:i') . ' WIB' : now()->translatedFormat('d M Y, H:i') . ' WIB');

                $mailable = new UserPaymentRejectedNotification(
                    userNama: $payment->user_nama ?: ($user?->name ?: 'Member'),
                    userEmail: $userEmail,
                    packageName: $packageName,
                    nominal: $payment->nominal,
                    submittedAt: $submittedAtFormatted,
                    resubmitUrl: url('/langganan'),
                    packageId: (string)$payment->paket
                );

                Mail::to($userEmail)->send($mailable);
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim email penolakan pembayaran ke user: ' . $e->getMessage());
            }
        }

        return redirect()->back()->with('success', 'Pembayaran ditolak.');
    }
}
