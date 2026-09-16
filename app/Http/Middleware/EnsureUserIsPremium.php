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
            return redirect()->route('login');
        }

        $user = $request->user();
        $hasAccess = $feature
            ? $user->hasAccessTo($feature)
            : ($user->hasActivePremium() || $user->hasAnyRole(['admin', 'tim_internal']));

        if (! $hasAccess) {
            return redirect()->route('langganan')->with('error', 'Maaf, paket langganan Anda belum mencakup fitur ini. Silakan pilih paket yang sesuai.');
        }

        return $next($request);
    }
}
