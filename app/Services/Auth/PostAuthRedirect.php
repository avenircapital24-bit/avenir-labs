<?php

namespace App\Services\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PostAuthRedirect
{
    /** Halaman premium yang tadinya mau dibuka, dituju lagi begitu trial aktif. */
    public const TUJUAN = 'avenir.tujuan_setelah_trial';

    private const HALAMAN = [
        '/desk-brief', '/desk-brief/what-changed', '/desk-brief/ownership-intelligence', '/desk-brief/terminal', '/desk-brief/watchlist',
        '/avenir-terminal', '/dashboard-makro/domestik', '/dashboard-makro/global',
    ];

    /** Alamat di situs ini saja, dan cuma halaman yang terbuka dengan trial. Selain itu null. */
    public static function halamanPremium(mixed $alamat): ?string
    {
        $bagian = is_string($alamat) ? parse_url($alamat) : false;
        if (! $bagian || ! in_array($bagian['path'] ?? '', self::HALAMAN, true)) {
            return null;
        }

        return mb_substr($bagian['path'].(isset($bagian['query']) ? '?'.$bagian['query'] : ''), 0, 500);
    }

    public static function trialActivationUrl(bool $verified = false): string
    {
        return route('profile.edit', $verified ? ['verified' => 1] : [], absolute: false) . '#trial-activation';
    }

    public static function toTrialActivation(
        ?Request $request = null,
        ?string $successMessage = null,
        bool $verified = false
    ): RedirectResponse {
        $sesi = $request ? $request->session() : session();
        if ($tujuan = self::halamanPremium($sesi->pull('url.intended'))) {
            $sesi->put(self::TUJUAN, $tujuan);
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
