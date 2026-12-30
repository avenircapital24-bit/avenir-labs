<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\PostAuthRedirect;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VerifyEmailController extends Controller
{
    private function verifiedRedirect(): RedirectResponse
    {
        // The signed link may have updated the same user through another model instance.
        $user = Auth::user()?->fresh();

        if ($user?->hasAnyRole(['admin', 'tim_internal'])) {
            return redirect()->route('admin.dashboard');
        }

        if ($user?->isEligibleForTrial()) {
            return PostAuthRedirect::toTrialActivation(
                null,
                'Email berhasil diverifikasi! Silakan aktifkan Trial 7 Hari gratis Anda di profil.',
                verified: true
            );
        }

        // Preserve an existing intended URL (for example, a premium page the
        // reader tried to open), otherwise continue to the next conversion step.
        return redirect()->intended(route('langganan', absolute: false).'?verified=1');
    }

    /**
     * Mark the user's email address as verified.
     */
    public function __invoke(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::find($id);

        if (! $user) {
            return redirect()->route('login')->with('error', 'Pengguna tidak ditemukan.');
        }

        if (! hash_equals((string) $hash, sha1($user->getEmailForVerification()))) {
            return redirect()->route('login')->with('error', 'Link verifikasi tidak valid.');
        }

        if (! $request->session()->has('url.intended') && ($ke = PostAuthRedirect::halamanPremium($request->query('ke')))) {
            $request->session()->put('url.intended', $ke);
        }

        if ($user->hasVerifiedEmail()) {
            if (! Auth::check()) {
                Auth::login($user);
            }
            return $this->verifiedRedirect();
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));

            try {
                \Illuminate\Support\Facades\Mail::to($user->email)->send(
                    new \App\Mail\EmailVerifiedSuccessNotification($user->name, $user->email)
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error("Gagal mengirim email verifikasi sukses ke {$user->email}: " . $e->getMessage());
            }
        }

        if (! Auth::check()) {
            Auth::login($user);
        }

        return $this->verifiedRedirect();
    }
}
