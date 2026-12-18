<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\PostAuthRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            if ($request->user()->hasAnyRole(['admin', 'tim_internal'])) {
                return redirect()->route('admin.dashboard');
            }

            if ($request->user()->isEligibleForTrial()) {
                return PostAuthRedirect::toTrialActivation($request);
            }

            return redirect()->intended('/');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()
            ->with('status', 'verification-link-sent')
            ->with('success', 'Email aktivasi berhasil dikirim! Silakan periksa kotak masuk atau folder spam email Anda.');
    }
}
