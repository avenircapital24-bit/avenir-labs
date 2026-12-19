<?php

namespace App\Services\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PostAuthRedirect
{
    public static function trialActivationUrl(bool $verified = false): string
    {
        return route('profile.edit', $verified ? ['verified' => 1] : [], absolute: false) . '#trial-activation';
    }

    public static function toTrialActivation(
        ?Request $request = null,
        ?string $successMessage = null,
        bool $verified = false
    ): RedirectResponse {
        if ($request) {
            $request->session()->forget('url.intended');
        } else {
            session()->forget('url.intended');
        }

        $response = redirect()
            ->to(self::trialActivationUrl($verified))
            ->with('focus_trial', true);

        if ($successMessage !== null) {
            $response->with('success', $successMessage);
        }

        return $response;
    }
}
