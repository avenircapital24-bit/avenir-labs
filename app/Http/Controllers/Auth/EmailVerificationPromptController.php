<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\PostAuthRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationPromptController extends Controller
{
    /**
     * Display the email verification prompt.
     */
    public function __invoke(Request $request): RedirectResponse|Response
    {
        if ($request->user()->hasVerifiedEmail()) {
            if ($request->user()->hasAnyRole(['admin', 'tim_internal'])) {
                return redirect()->route('admin.dashboard');
            }

            if ($request->user()->isEligibleForTrial()) {
                return PostAuthRedirect::toTrialActivation($request);
            }

            return redirect()->intended(route('langganan', absolute: false));
        }

        if (!session()->has('status') && !session()->has('success') && !session()->has('warning') && !session()->has('error')) {
            session()->flash('warning', 'Silakan verifikasi alamat email Anda terlebih dahulu untuk membuka seluruh akses fitur.');
        }

        return Inertia::render('V2/Auth/VerifyEmail', ['status' => $request->query('status', session('status'))]);
    }
}
