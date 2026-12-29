<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Harga\IsiKisaranDemo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** My Avenir masih kerangka: tertutup di Live, dan di Demo cuma untuk admin dan tim internal. Yang lain mendapat 404, seolah halamannya tidak ada. */
class BukaMyAvenir
{
    public static function terbuka(?User $user): bool
    {
        $aktif = config('my_avenir.aktif');

        return ($aktif === null || $aktif === '' ? IsiKisaranDemo::diDemo() : filter_var($aktif, FILTER_VALIDATE_BOOLEAN))
            && (bool) $user?->hasAnyRole(['admin', 'tim_internal']);
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::terbuka($request->user()), 404);

        return $next($request);
    }
}
