<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Client\ConnectionException;

class PicksOAuthController extends Controller
{
    public const RESOURCE = 'https://demo.researchavenir.com/api/mcp/picks';
    public const RESOURCE_METADATA = 'https://demo.researchavenir.com/.well-known/oauth-protected-resource/api/mcp/picks';
    private const ISSUER = 'https://demo.researchavenir.com/picks-mcp';
    private const SCOPE = 'picks:demo';
    private const CHATGPT_CLIENT = 'https://chatgpt.com/oauth/client.json';
    private const CHATGPT_REDIRECT = 'https://chatgpt.com/connector_platform_oauth_redirect';

    private static function isCimd(): bool
    {
        return config('services.picks_mcp.client_id') === self::CHATGPT_CLIENT;
    }

    public static function requireDemo(Request $request): void
    {
        $database = config('services.picks_mcp.demo_database');
        abort_unless($request->getHost() === 'demo.researchavenir.com' && is_string($database)
            && $database !== '' && DB::connection()->getDatabaseName() === $database, 404);
    }

    public static function enabled(): bool
    {
        $c = config('services.picks_mcp');
        $redirect = parse_url((string) ($c['redirect_uri'] ?? '')) ?: [];

        if (self::isCimd()) {
            return !empty($c['owner_id']) && ($c['redirect_uri'] ?? null) === self::CHATGPT_REDIRECT;
        }

        return !empty($c['owner_id']) && !empty($c['client_id']) && strlen((string) ($c['client_secret'] ?? '')) >= 32
            && ($redirect['scheme'] ?? null) === 'https'
            && in_array($redirect['host'] ?? null, ['chatgpt.com', 'chat.openai.com'], true)
            && !isset($redirect['user']) && !isset($redirect['pass']) && !isset($redirect['fragment'])
            && !isset($redirect['query']) && !isset($redirect['port']) && !empty($redirect['path']);
    }

    public function resource(Request $request)
    {
        $this->guard($request);

        return response()->json(['resource' => self::RESOURCE, 'authorization_servers' => [self::ISSUER],
            'scopes_supported' => [self::SCOPE], 'bearer_methods_supported' => ['header']]);
    }

    public function metadata(Request $request)
    {
        $this->guard($request);

        return response()->json([
            'issuer' => self::ISSUER, 'authorization_endpoint' => self::ISSUER.'/authorize', 'token_endpoint' => self::RESOURCE.'/token',
            'response_types_supported' => ['code'], 'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'], 'token_endpoint_auth_methods_supported' => self::isCimd() ? ['none'] : ['client_secret_basic', 'client_secret_post'],
            'client_id_metadata_document_supported' => self::isCimd(),
            'authorization_response_iss_parameter_supported' => true,
            'scopes_supported' => [self::SCOPE],
        ]);
    }

    public function authorizeClient(Request $request)
    {
        $this->owner($request);
        $pending = $this->authorizationRequest($request);
        $request->session()->put('picks_oauth_pending', $pending + ['expires' => now()->timestamp + 300]);

        return response()->view('picks-mcp-consent')->header('Cache-Control', 'no-store')
            ->header('Content-Security-Policy', "default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'")
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function approve(Request $request)
    {
        $this->owner($request);
        $pending = $request->session()->pull('picks_oauth_pending');
        abort_unless(is_array($pending) && $pending['expires'] > now()->timestamp && $pending['binding'] === self::binding(), 400);
        $code = bin2hex(random_bytes(32));
        Cache::put(self::key('code', $code), $pending + ['consent_expires' => now()->addDays(7)->timestamp], now()->addMinutes(2));

        return redirect()->away($pending['redirect_uri'].'?'.http_build_query(['code' => $code, 'state' => $pending['state'], 'iss' => self::ISSUER], '', '&', PHP_QUERY_RFC3986))
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function token(Request $request)
    {
        $this->guard($request);
        $c = config('services.picks_mcp');
        $client = $request->getUser() ?? $request->input('client_id');
        $secret = $request->getPassword() ?? $request->input('client_secret');
        $validClient = is_string($client) && hash_equals((string) $c['client_id'], $client)
            && (self::isCimd() ? $secret === null && !$request->has('client_assertion') : is_string($secret) && hash_equals((string) $c['client_secret'], $secret));
        if (!$validClient) {
            return $this->error('invalid_client', 401)->header('WWW-Authenticate', 'Basic realm="Avenir Picks"');
        }
        if ($request->input('grant_type') === 'refresh_token') {
            return $this->refresh($request);
        }
        if ($request->input('grant_type') !== 'authorization_code') {
            return $this->error('unsupported_grant_type');
        }
        $code = $request->input('code');
        $verifier = $request->input('code_verifier');
        if (!is_string($code) || !preg_match('/^[a-f0-9]{64}$/D', $code) || !is_string($verifier)
            || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $verifier)
            || $request->input('redirect_uri') !== $c['redirect_uri'] || $request->input('resource', self::RESOURCE) !== self::RESOURCE) {
            return $this->error('invalid_grant');
        }

        $key = self::key('code', $code);
        // ponytail: single demo deployment uses Laravel's shared atomic cache; use a managed OAuth issuer before broader rollout.
        $lock = Cache::lock($key.':exchange', 10);
        if (!$lock->get()) {
            return $this->error('invalid_grant');
        }
        try {
            $pending = Cache::get($key);
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
            if (!is_array($pending) || $pending['expires'] <= now()->timestamp || ($pending['consent_expires'] ?? 0) <= now()->timestamp || $pending['binding'] !== self::binding()
                || !hash_equals($pending['challenge'], $challenge)) {
                return $this->error('invalid_grant');
            }
            Cache::forget($key);
            return $this->issueTokens(bin2hex(random_bytes(32)), $pending['consent_expires']);
        } finally {
            $lock->release();
        }
    }

    private function issueTokens(string $family, int $expires)
    {
        $access = 'picks_'.bin2hex(random_bytes(32));
        $refresh = 'picks_refresh_'.bin2hex(random_bytes(32));
        $remaining = $expires - now()->timestamp;
        abort_if($remaining <= 0, 400);
        $ttl = min(3600, $remaining);

        // Keep only hashed token keys. The family has a fixed expiry from consent, not from the latest refresh.
        Cache::put(self::key('refresh', $refresh), $family, $remaining);
        Cache::put(self::key('access', $access), ['family' => $family, 'binding' => self::binding()], $ttl);
        Cache::put(self::key('family', $family), [
            'current' => self::key('refresh', $refresh), 'binding' => self::binding(), 'expires' => $expires,
        ], $remaining);

        return response()->json(['access_token' => $access, 'refresh_token' => $refresh, 'token_type' => 'Bearer', 'expires_in' => $ttl, 'scope' => self::SCOPE])
            ->header('Cache-Control', 'no-store')->header('Pragma', 'no-cache');
    }

    private function refresh(Request $request)
    {
        $refresh = $request->input('refresh_token');
        if ($request->input('scope', self::SCOPE) !== self::SCOPE) {
            return $this->error('invalid_scope');
        }
        if ($request->input('resource', self::RESOURCE) !== self::RESOURCE || !is_string($refresh) || !preg_match('/^picks_refresh_[a-f0-9]{64}$/D', $refresh)) {
            return $this->error('invalid_grant');
        }

        $key = self::key('refresh', $refresh);
        $family = Cache::get($key);
        if (!is_string($family)) {
            Log::info('Picks OAuth refresh rejected', ['reason' => 'unknown_or_expired']);
            return $this->error('invalid_grant');
        }
        $familyKey = self::key('family', $family);
        $lock = Cache::lock($familyKey.':exchange', 10);
        if (!$lock->get()) {
            return $this->error('temporarily_unavailable', 503);
        }
        try {
            $grant = Cache::get($familyKey);
            if (!is_array($grant) || $grant['expires'] <= now()->timestamp || $grant['binding'] !== self::binding()) {
                Log::info('Picks OAuth refresh rejected', ['reason' => 'consent_expired_revoked_or_changed']);
                return $this->error('invalid_grant');
            }
            if ($grant['current'] !== $key) {
                // Reuse of a rotated public-client token revokes the entire grant.
                Cache::forget($familyKey);
                Log::warning('Picks OAuth refresh rejected', ['reason' => 'rotated_token_reused']);
                return $this->error('invalid_grant');
            }

            return $this->issueTokens($family, $grant['expires']);
        } finally {
            $lock->release();
        }
    }

    public static function validAccessToken(string $token): bool
    {
        if (!self::enabled() || !preg_match('/^picks_[a-f0-9]{64}$/D', $token)) {
            Log::info('Picks OAuth access rejected', ['reason' => self::enabled() ? 'missing_or_invalid_format' : 'oauth_disabled']);
            return false;
        }
        $access = Cache::get(self::key('access', $token));
        $grant = is_array($access) ? Cache::get(self::key('family', $access['family'])) : null;
        $valid = is_array($grant) && $grant['expires'] > now()->timestamp
            && $grant['binding'] === self::binding() && $access['binding'] === $grant['binding'];
        if (!$valid) {
            Log::info('Picks OAuth access rejected', ['reason' => $access === null ? 'unknown_or_expired' : 'consent_revoked_or_changed']);
        }

        return $valid;
    }

    private static function binding(): string
    {
        $c = config('services.picks_mcp');

        return hash('sha256', serialize([$c['client_id'], $c['client_secret'] ?? null, $c['redirect_uri'], $c['owner_id'], $c['demo_database'], self::RESOURCE, ($c['allow_write'] ?? false) === true]));
    }

    private static function key(string $type, string $value): string
    {
        return 'picks-oauth:'.$type.':'.hash('sha256', $value);
    }

    private function guard(Request $request): void
    {
        self::requireDemo($request);
        abort_unless(self::enabled(), 404);
    }

    private function owner(Request $request): void
    {
        $this->guard($request);
        abort_unless((string) $request->user()->getAuthIdentifier() === (string) config('services.picks_mcp.owner_id'), 403);
    }

    private function authorizationRequest(Request $request): array
    {
        $c = config('services.picks_mcp');
        $challenge = $request->query('code_challenge');
        $state = $request->query('state');
        abort_unless($request->query('client_id') === (string) $c['client_id'] && $request->query('redirect_uri') === $c['redirect_uri']
            && $request->query('response_type') === 'code' && $request->query('scope', self::SCOPE) === self::SCOPE
            && $request->query('resource', self::RESOURCE) === self::RESOURCE && $request->query('code_challenge_method') === 'S256'
            && is_string($challenge) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge)
            && is_string($state) && $state !== '' && strlen($state) <= 1024, 400);

        if (self::isCimd()) {
            // Only fetch the pinned official metadata URL, never a caller-supplied URL.
            try {
                $metadata = Http::acceptJson()->withoutRedirecting()->timeout(5)->get(self::CHATGPT_CLIENT);
            } catch (ConnectionException) {
                abort(503, 'Metadata client ChatGPT belum tersedia.');
            }
            abort_unless($metadata->successful() && $metadata->json('client_id') === self::CHATGPT_CLIENT
                && in_array(self::CHATGPT_REDIRECT, (array) $metadata->json('redirect_uris'), true)
                && in_array('none', (array) $metadata->json('token_endpoint_auth_methods_supported', [$metadata->json('token_endpoint_auth_method')]), true), 400);
        }

        return ['redirect_uri' => $c['redirect_uri'], 'challenge' => $challenge, 'state' => $state, 'binding' => self::binding()];
    }

    private function error(string $code, int $status = 400)
    {
        return response()->json(['error' => $code], $status)->header('Cache-Control', 'no-store');
    }
}