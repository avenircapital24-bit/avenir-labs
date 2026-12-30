<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** My Avenir di Live baru untuk akun admin. Tamu dan akun lain mendapat 404, seolah alamatnya tidak ada. */
class BukaMyAvenir
{
    public const ALAMAT = ['my-avenir', 'my-avenir/*', 'api/my-avenir', 'api/my-avenir/*'];

    public static function terbuka(?User $user): bool
    {
        return config('my_avenir.aktif') && (bool) $user?->hasRole('admin');
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::terbuka($request->user()), 404);
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
