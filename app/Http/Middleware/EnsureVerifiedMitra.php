<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerifiedMitra
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->hasRole('mitra') || !$user->partner?->is_verified) {
            return redirect()
                ->route('mitra.dashboard')
                ->with('warning', 'Akun Mitra Anda belum diverifikasi. Dashboard tetap dapat diakses.');
        }

        return $next($request);
    }
}
