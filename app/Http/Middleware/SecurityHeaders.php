<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Handle an incoming request and apply standard security headers.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // X-Frame-Options: Prevent clickjacking while allowing same origin framing
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // X-Content-Type-Options: Prevent MIME-type sniffing
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // Referrer-Policy: Protect privacy while preserving origin for external navigation
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Permissions-Policy: Restrict access to browser features
        // Mikrofon cuma dibuka di halaman yang memintanya. Peramban tetap meminta izin pemakainya.
        $mikrofon = $request->attributes->get('izin_mikrofon') ? '(self)' : '()';
        $response->headers->set('Permissions-Policy', "camera=(), microphone={$mikrofon}, geolocation=(), payment=()");

        // Strict-Transport-Security: Enforce HTTPS when request is secure or in production
        if ($request->isSecure() || app()->environment('production')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Content-Security-Policy: Mitigate XSS and data injection attacks
        $isLocal = app()->environment('local', 'testing');
        $localDevSources = $isLocal ? ' http://localhost:* http://127.0.0.1:* ws://localhost:* ws://127.0.0.1:*' : '';

        $csp = [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://www.googletagmanager.com https://www.google-analytics.com https://pagead2.googlesyndication.com https://partner.googleadservices.com https://tpc.googlesyndication.com https://*.doubleclick.net https://*.adtrafficquality.google https://s3.tradingview.com https://charting-library.tradingview.com https://cdnjs.cloudflare.com https://code.jquery.com https://cdn.jsdelivr.net{$localDevSources}",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net{$localDevSources}",
            "font-src 'self' https://fonts.gstatic.com data:{$localDevSources}",
            "img-src 'self' data: blob: https:{$localDevSources}",
            "connect-src 'self' https: wss: ws:{$localDevSources}",
            "frame-src 'self' https://pagead2.googlesyndication.com https://googleads.g.doubleclick.net https://*.adtrafficquality.google https://www.google.com https://*.tradingview.com https://*.tradingview-widget.com",
            "object-src 'none'",
            "base-uri 'self'",
        ];

        $response->headers->set('Content-Security-Policy', implode('; ', array_filter($csp)));

        return $response;
    }
}