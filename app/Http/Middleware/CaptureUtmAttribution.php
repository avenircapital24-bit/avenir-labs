<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menangkap parameter UTM (last-touch) ke session & cookie 7 hari untuk atribusi konversi subscription.
 */
class CaptureUtmAttribution
{
    public const SESSION_KEY = 'avenir_utm_attribution';
    public const COOKIE_NAME = 'avenir_utm_attr';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && ($request->filled('utm_source') || $request->filled('utm_campaign') || $request->filled('utm_medium'))) {
            $utmCampaign = trim((string) $request->query('utm_campaign', ''));
            $blastId = preg_match('/^blast_(\d+)$/', $utmCampaign, $m) ? (int) $m[1] : null;

            $attr = [
                'utm_source' => mb_substr(trim((string) $request->query('utm_source', '')), 0, 100) ?: null,
                'utm_medium' => mb_substr(trim((string) $request->query('utm_medium', '')), 0, 100) ?: null,
                'utm_campaign' => mb_substr($utmCampaign, 0, 150) ?: null,
                'email_blast_id' => $blastId,
                'captured_at' => now()->toIso8601String(),
            ];

            if ($request->hasSession()) {
                $request->session()->put(self::SESSION_KEY, $attr);
            }
            Cookie::queue(self::COOKIE_NAME, json_encode($attr), 60 * 24 * 7);
        }

        return $next($request);
    }

    /**
     * Parameter UTM di alamat yang diminta, untuk diteruskan saat pengunjung dialihkan. Parameter lain tidak ikut.
     *
     * @return array<string, string>
     */
    public static function parameterUtm(Request $request): array
    {
        $utm = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $nama) {
            $isi = $request->query($nama);
            if (is_string($isi) && trim($isi) !== '') {
                $utm[$nama] = mb_substr(trim($isi), 0, 150);
            }
        }

        return $utm;
    }

    /**
     * Ambil atribusi UTM terakhir dari session atau cookie.
     * Kolom asal iklan untuk profil akun yang baru mendaftar. Kosong selama kolomnya belum ada, supaya pendaftaran tidak pernah gagal karenanya.
     *
     * @return array<string, ?string>
     */
    public static function untukPendaftaran(Request $request): array
    {
        if (! Schema::hasColumn('user_profiles', 'utm_campaign')) {
            return [];
        }
        $attr = self::resolve($request);

        return ['utm_source' => $attr['utm_source'], 'utm_medium' => $attr['utm_medium'], 'utm_campaign' => $attr['utm_campaign']];
    }

    /**
     * Asal iklan yang tercatat waktu mendaftar, paling lama 30 hari yang lalu.
     *
     * @return array<string, mixed>
     */
    private static function dariPendaftaran(Request $request): array
    {
        $id = $request->user()?->id;
        if (! $id || ! Schema::hasColumn('user_profiles', 'utm_campaign')) {
            return [];
        }
        $profil = DB::table('user_profiles')->where('user_id', $id)->where('created_at', '>=', now()->subDays(30))->first(['utm_source', 'utm_medium', 'utm_campaign']);
        if (! $profil) {
            return [];
        }

        return (array) $profil + ['email_blast_id' => preg_match('/^blast_(\d+)$/', (string) $profil->utm_campaign, $m) ? (int) $m[1] : null];
    }

    /**
     * Ambil atribusi UTM terakhir dari session atau cookie, lalu dari catatan pendaftaran.
     *
     * @return array{utm_source: ?string, utm_medium: ?string, utm_campaign: ?string, email_blast_id: ?int}
     */
    public static function resolve(Request $request): array
    {
        $attr = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        if (!is_array($attr)) {
            $raw = $request->cookie(self::COOKIE_NAME);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            $attr = is_array($decoded) ? $decoded : self::dariPendaftaran($request);
        }

        return [
            'utm_source' => $attr['utm_source'] ?? null,
            'utm_medium' => $attr['utm_medium'] ?? null,
            'utm_campaign' => $attr['utm_campaign'] ?? null,
            'email_blast_id' => isset($attr['email_blast_id']) ? (int) $attr['email_blast_id'] : null,
        ];
    }
}
