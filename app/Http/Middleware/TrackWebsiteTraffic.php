<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TrackWebsiteTraffic
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Hanya catat request GET yang sukses (HTTP 200 OK)
        if ($request->isMethod('GET') && $response->getStatusCode() === 200) {
            $path = $request->path();

            // Abaikan rute internal admin, mitra, asset statis, dan endpoint API
            if (!$this->shouldSkipPath($path, $request)) {
                $this->recordPageView($request);
            }
        }

        return $response;
    }

    /**
     * Cek apakah path harus diabaikan dari tracking traffic.
     */
    protected function shouldSkipPath(string $path, Request $request): bool
    {
        // Abaikan aktivitas pengguna ber-role admin atau tim internal agar data traffic murni dari pengunjung/user
        if (auth()->check()) {
            $user = auth()->user();
            if (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('superadmin') || $user->hasRole('tim_internal'))) {
                return true;
            }
        }

        // Skip admin, mitra portal, endpoint API (AJAX data internal), asset build/storage, and system tools
        if (
            str_starts_with($path, 'admin') ||
            str_starts_with($path, 'mitra') ||
            str_starts_with($path, 'api') ||
            str_starts_with($path, 'sanctum') ||
            str_starts_with($path, 'build') ||
            str_starts_with($path, 'storage') ||
            str_starts_with($path, 'up') ||
            str_starts_with($path, 'horizon') ||
            str_starts_with($path, 'telescope') ||
            str_contains($path, '.php')
        ) {
            return true;
        }

        // Skip static file extensions
        if (preg_match('/\.(png|jpg|jpeg|gif|webp|svg|ico|css|js|woff|woff2|ttf|map|json)$/i', $path)) {
            return true;
        }

        // Skip bot / crawler sederhana
        $userAgent = strtolower($request->header('User-Agent', ''));
        if (preg_match('/(bot|crawl|spider|slurp|facebookexternalhit|bingbot|googlebot)/i', $userAgent)) {
            return true;
        }

        return false;
    }

    /**
     * Catat log pageview ke database.
     */
    protected function recordPageView(Request $request): void
    {
        try {
            $ip = $request->ip();
            $url = '/' . ltrim($request->path(), '/');
            $routeName = optional($request->route())->getName();
            $userId = auth()->id();

            // Cek apakah kunjungan ini unik dari IP tersebut dalam 30 menit terakhir
            $recentVisitExists = DB::table('website_page_views')
                ->where('ip_address', $ip)
                ->where('created_at', '>=', now()->subMinutes(30))
                ->exists();

            $isUnique = !$recentVisitExists;

            DB::table('website_page_views')->insert([
                'url' => substr($url, 0, 500),
                'route_name' => $routeName ? substr($routeName, 0, 255) : null,
                'ip_address' => $ip ? substr($ip, 0, 45) : null,
                'user_agent' => substr($request->header('User-Agent', ''), 0, 1000),
                'user_id' => $userId,
                'is_unique' => $isUnique,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Silently swallow errors to never disrupt user experience
            \Illuminate\Support\Facades\Log::warning('Traffic tracking failed: ' . $e->getMessage());
        }
    }
}
