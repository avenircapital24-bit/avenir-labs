<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsPremium
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $feature = null): Response
    {
        if (!auth()->check()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            return redirect()->guest(route('login'))->with('error', 'Silakan masuk ke akun Anda terlebih dahulu untuk mengakses fitur ini.');
        }

        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email belum terverifikasi.',
                ], 403);
            }

            return redirect()->route('verification.notice')->with('warning', 'Silakan verifikasi alamat email Anda terlebih dahulu untuk membuka akses penuh.');
        }

        $hasAccess = $feature
            ? $user->hasAccessTo($feature)
            : ($user->hasActivePremium() || $user->hasAnyRole(['admin', 'tim_internal']));

        if (! $hasAccess) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Paket langganan Anda belum mencakup fitur ini.',
                ], 403);
            }

            return redirect()->route('langganan', CaptureUtmAttribution::parameterUtm($request))->with('error', 'Maaf, paket langganan Anda belum mencakup fitur ini. Silakan pilih paket yang sesuai.');
        }

        return $next($request);
    }
}
