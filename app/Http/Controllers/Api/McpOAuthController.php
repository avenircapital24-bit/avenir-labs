<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class McpOAuthController extends Controller
{
    /**
     * .well-known/oauth-protected-resource
     */
    public function protectedResource(Request $request)
    {
        $path = $request->path();
        $resource = str_ends_with($path, '/api/mcp/sse')
            ? url('/api/mcp/sse')
            : (str_ends_with($path, '/api/mcp') ? url('/api/mcp') : url('/'));

        return response()->json([
            'resource' => $resource,
            'authorization_servers' => [
                url('/')
            ],
            'scopes_supported' => ['read'],
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'Avenir Research MCP Server'
        ], 200, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-API-Key, X-MCP-KEY',
        ]);
    }

    /**
     * .well-known/oauth-authorization-server
     */
    public function authorizationServer()
    {
        return response()->json([
            'issuer' => url('/') . '/',
            'authorization_endpoint' => url('/oauth/authorize'),
            'token_endpoint' => url('/oauth/token'),
            'registration_endpoint' => url('/oauth/register'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'code_challenge_methods_supported' => ['S256'],
            'scopes_supported' => ['read']
        ], 200, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-API-Key',
        ]);
    }

    /**
     * Dynamic Client Registration untuk Claude
     * POST /oauth/register
     */
    public function register(Request $request)
    {
        $redirectUris = $request->input('redirect_uris', ['https://claude.ai/api/auth/callback/custom-connector']);

        return response()->json([
            'client_id' => 'avenir-claude-' . bin2hex(random_bytes(8)),
            'client_secret' => bin2hex(random_bytes(16)),
            'redirect_uris' => $redirectUris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'client_name' => 'Claude Web Connector'
        ], 201, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization',
        ]);
    }

    /**
     * Authorization Endpoint untuk MCP Utama (/api/mcp & /api/mcp/sse)
     * GET / POST /oauth/authorize
     */
    public function authorizeClaude(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }

        $expectedKey = (string)(config('services.mcp.secret') ?: env('MCP_SECRET_KEY', ''));
        if ($expectedKey === '') {
            return response('MCP_SECRET_KEY belum dikonfigurasi di server.', 503);
        }

        $redirectUri = (string)$request->input('redirect_uri', 'https://claude.ai');
        $state = (string)$request->input('state', '');
        $codeChallenge = (string)$request->input('code_challenge', '');
        $codeChallengeMethod = (string)$request->input('code_challenge_method', 'S256');
        $clientId = (string)$request->input('client_id', '');

        $errorMsg = null;
        if ($request->isMethod('POST')) {
            $providedKey = trim((string)$request->input('mcp_token', ''));
            if ($providedKey !== '' && hash_equals($expectedKey, $providedKey)) {
                $code = $this->signNewsPayload([
                    'scope' => 'full',
                    'redirect_uri' => $redirectUri,
                    'cc' => $codeChallenge,
                    'ccm' => $codeChallengeMethod,
                    'exp' => time() + 300,
                ], 'avn_fcode_', self::getFullSigningSecret());

                $delimiter = str_contains($redirectUri, '?') ? '&' : '?';
                $targetUrl = $redirectUri . $delimiter . 'code=' . urlencode($code);
                if ($state !== '') {
                    $targetUrl .= '&state=' . urlencode($state);
                }
                return redirect()->away($targetUrl);
            }
            $errorMsg = 'Token akses MCP tidak valid.';
        }

        $csrf = csrf_token();
        $e = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $errHtml = $errorMsg ? '<div style="margin-bottom:14px;padding:10px 12px;border-radius:6px;background:rgba(220,38,38,.15);border:1px solid rgba(248,113,113,.4);color:#fca5a5;font-size:13px;">' . $e($errorMsg) . '</div>' : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Otorisasi Researchavenir MCP — AvenirLabs</title>
</head>
<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#080E0A;color:#E2EFE6;font-family:Inter,-apple-system,BlinkMacSystemFont,sans-serif;padding:20px;">
  <div style="width:100%;max-width:420px;background:#0F1712;border:1px solid #1F2E24;border-radius:12px;padding:28px;">
    <div style="font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#6B9E5B;margin-bottom:8px;">AvenirLabs MCP OAuth</div>
    <h1 style="margin:0 0 8px;font-size:20px;font-weight:700;color:#FFFFFF;">Otorisasi Researchavenir MCP</h1>
    <p style="margin:0 0 18px;font-size:13px;line-height:1.6;color:#9CA3AF;">Masukkan MCP Secret Key server untuk menghubungkan Claude / ChatGPT ke Researchavenir MCP.</p>
    {$errHtml}
    <form method="POST" action="{$e(url('/oauth/authorize'))}">
      <input type="hidden" name="_token" value="{$e($csrf)}" />
      <input type="hidden" name="redirect_uri" value="{$e($redirectUri)}" />
      <input type="hidden" name="state" value="{$e($state)}" />
      <input type="hidden" name="code_challenge" value="{$e($codeChallenge)}" />
      <input type="hidden" name="code_challenge_method" value="{$e($codeChallengeMethod)}" />
      <input type="hidden" name="client_id" value="{$e($clientId)}" />
      <label style="display:block;font-size:12px;font-weight:600;color:#CBD5E1;margin-bottom:6px;">MCP Secret Key</label>
      <input type="password" name="mcp_token" required autofocus placeholder="Masukkan MCP Secret Key..." style="width:100%;box-sizing:border-box;padding:10px 12px;border-radius:8px;border:1px solid #2A3B30;background:#080E0A;color:#FFFFFF;font-size:14px;margin-bottom:16px;" />
      <button type="submit" style="width:100%;padding:11px 16px;border:0;border-radius:8px;background:#10B981;color:#052E16;font-size:14px;font-weight:700;cursor:pointer;">Izinkan Akses MCP</button>
    </form>
  </div>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Token Endpoint
     * POST /oauth/token
     */
    public function token(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $secret = self::getFullSigningSecret();
        if ($secret === '') {
            return response()->json(['error' => 'server_error', 'error_description' => 'MCP_SECRET_KEY belum dikonfigurasi.'], 503, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $grantType = (string)$request->input('grant_type', 'authorization_code');

        if ($grantType === 'refresh_token') {
            $refreshToken = (string)$request->input('refresh_token', '');
            $payload = $this->verifySignedNewsPayload($refreshToken, 'avn_fref_', $secret);
            if (!$payload || ($payload['scope'] ?? '') !== 'full') {
                return response()->json(['error' => 'invalid_grant', 'error_description' => 'Refresh token tidak valid atau kedaluwarsa.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
            }
        } elseif ($grantType === 'authorization_code') {
            $code = (string)$request->input('code', '');
            $payload = $this->verifySignedNewsPayload($code, 'avn_fcode_', $secret);
            if (!$payload || ($payload['scope'] ?? '') !== 'full') {
                return response()->json(['error' => 'invalid_grant', 'error_description' => 'Authorization code tidak valid atau kedaluwarsa.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
            }

            $expectedChallenge = (string)($payload['cc'] ?? '');
            if ($expectedChallenge !== '') {
                $verifier = (string)$request->input('code_verifier', '');
                $method = strtoupper((string)($payload['ccm'] ?? 'S256'));
                $computed = $method === 'PLAIN'
                    ? $verifier
                    : rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
                if ($verifier === '' || !hash_equals($expectedChallenge, $computed)) {
                    return response()->json(['error' => 'invalid_grant', 'error_description' => 'PKCE code_verifier tidak cocok.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
                }
            }
        } else {
            return response()->json(['error' => 'unsupported_grant_type'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $accessToken = $this->signNewsPayload([
            'scope' => 'full',
            'exp' => time() + (86400 * 365),
        ], 'avenir_full_oauth_', $secret);

        $newRefreshToken = $this->signNewsPayload([
            'scope' => 'full',
            'exp' => time() + (86400 * 365),
        ], 'avn_fref_', $secret);

        return response()->json([
            'access_token' => $accessToken,
            'refresh_token' => $newRefreshToken,
            'token_type' => 'Bearer',
            'expires_in' => 86400 * 365,
            'scope' => 'read'
        ], 200, $this->newsCorsHeaders('POST, OPTIONS'));
    }

    private function newsCorsHeaders(string $methods = 'GET, POST, OPTIONS'): array
    {
        return [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => $methods,
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-API-Key, X-MCP-KEY',
        ];
    }

    private static function getFullSigningSecret(): string
    {
        $mcpSecret = (string)(config('services.mcp.secret') ?: env('MCP_SECRET_KEY', ''));
        if ($mcpSecret === '') {
            return '';
        }
        return hash_hmac('sha256', 'avenir_full_mcp_oauth_v1|' . $mcpSecret, (string)config('app.key', 'avenir'));
    }

    private static function getNewsSigningSecret(): string
    {
        $newsSecret = (string)(config('services.mcp.news_secret') ?: env('MCP_NEWS_SECRET_KEY', ''));
        if ($newsSecret === '') {
            return '';
        }
        return hash_hmac('sha256', 'avenir_news_mcp_oauth_v1|' . $newsSecret, (string)config('app.key', 'avenir'));
    }

    private static function getArticlesSigningSecret(): string
    {
        $articlesSecret = (string)(config('services.mcp.articles_secret')
            ?: env('MCP_ARTICLES_SECRET_KEY')
            ?: config('services.mcp.secret')
            ?: env('MCP_SECRET_KEY', ''));
        if ($articlesSecret === '') {
            return '';
        }
        return hash_hmac('sha256', 'avenir_articles_mcp_oauth_v1|' . $articlesSecret, (string)config('app.key', 'avenir'));
    }

    private static function getMarketingSigningSecret(): string
    {
        $marketingSecret = (string)(config('services.mcp.marketing_secret') ?: env('MCP_MARKETING_SECRET_KEY', ''));
        if ($marketingSecret === '') {
            return '';
        }
        return hash_hmac('sha256', 'avenir_marketing_mcp_oauth_v1|' . $marketingSecret, (string)config('app.key', 'avenir'));
    }

    public static function verifyFullOAuthToken(?string $token): bool
    {
        return self::verifyScopedOAuthToken($token, 'avenir_full_oauth_', 'full', self::getFullSigningSecret());
    }

    public static function verifyNewsOAuthToken(?string $token): bool
    {
        return self::verifyScopedOAuthToken($token, 'avenir_news_oauth_', 'news', self::getNewsSigningSecret());
    }

    public static function verifyArticlesOAuthToken(?string $token): bool
    {
        return self::verifyScopedOAuthToken($token, 'avenir_articles_oauth_', 'articles', self::getArticlesSigningSecret());
    }

    public static function verifyMarketingOAuthToken(?string $token): bool
    {
        return self::verifyScopedOAuthToken($token, 'avenir_mkt_oauth_', 'marketing', self::getMarketingSigningSecret());
    }

    private static function verifyScopedOAuthToken(?string $token, string $prefix, string $expectedScope, string $secret): bool
    {
        if (!$token || !str_starts_with($token, $prefix) || $secret === '') {
            return false;
        }
        $raw = substr($token, strlen($prefix));
        $parts = explode('.', $raw, 2);
        if (count($parts) !== 2) {
            return false;
        }
        [$b64Payload, $sig] = $parts;
        $expectedSig = rtrim(strtr(base64_encode(hash_hmac('sha256', $b64Payload, $secret, true)), '+/', '-_'), '=');
        if (!hash_equals($expectedSig, $sig)) {
            return false;
        }
        $payload = json_decode(base64_decode(strtr($b64Payload, '-_', '+/')), true);
        if (!is_array($payload) || ($payload['scope'] ?? '') !== $expectedScope) {
            return false;
        }
        return (int)($payload['exp'] ?? 0) > time();
    }

    private function signNewsPayload(array $payload, string $prefix, ?string $secretOverride = null): string
    {
        $secret = $secretOverride ?? self::getNewsSigningSecret();
        $b64 = rtrim(strtr(base64_encode(json_encode($payload, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $b64, $secret, true)), '+/', '-_'), '=');
        return $prefix . $b64 . '.' . $sig;
    }

    private function verifySignedNewsPayload(string $token, string $prefix, ?string $secretOverride = null): ?array
    {
        if (!str_starts_with($token, $prefix)) {
            return null;
        }
        $secret = $secretOverride ?? self::getNewsSigningSecret();
        if ($secret === '') {
            return null;
        }
        $raw = substr($token, strlen($prefix));
        $parts = explode('.', $raw, 2);
        if (count($parts) !== 2) {
            return null;
        }
        [$b64, $sig] = $parts;
        $expectedSig = rtrim(strtr(base64_encode(hash_hmac('sha256', $b64, $secret, true)), '+/', '-_'), '=');
        if (!hash_equals($expectedSig, $sig)) {
            return null;
        }
        $payload = json_decode(base64_decode(strtr($b64, '-_', '+/')), true);
        if (!is_array($payload) || (int)($payload['exp'] ?? 0) <= time()) {
            return null;
        }
        return $payload;
    }

    public function newsProtectedResource(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }

        return response()->json([
            'resource' => url('/api/mcp/news/sse'),
            'authorization_servers' => [url('/oauth/news')],
            'scopes_supported' => ['news:read', 'news:write'],
            'bearer_methods_supported' => ['header', 'query'],
            'resource_name' => 'AvenirLabs News MCP Server',
        ], 200, $this->newsCorsHeaders());
    }

    public function newsAuthorizationServer(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }

        return response()->json([
            'issuer' => url('/oauth/news'),
            'authorization_endpoint' => url('/oauth/news/authorize'),
            'token_endpoint' => url('/oauth/news/token'),
            'registration_endpoint' => url('/oauth/news/register'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post'],
            'code_challenge_methods_supported' => ['S256', 'plain'],
            'scopes_supported' => ['news:read', 'news:write'],
        ], 200, $this->newsCorsHeaders());
    }

    public function newsRegister(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $redirectUris = $request->input('redirect_uris', ['https://chatgpt.com/connector_platform_oauth_redirect']);

        return response()->json([
            'client_id' => 'avenir-news-' . bin2hex(random_bytes(8)),
            'client_secret' => bin2hex(random_bytes(16)),
            'redirect_uris' => $redirectUris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'client_name' => (string)$request->input('client_name', 'ChatGPT News Connector'),
        ], 201, $this->newsCorsHeaders('POST, OPTIONS'));
    }

    public function newsAuthorize(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }

        $expectedKey = (string)(config('services.mcp.news_secret') ?: env('MCP_NEWS_SECRET_KEY', ''));
        if ($expectedKey === '') {
            return response('MCP_NEWS_SECRET_KEY belum dikonfigurasi di server.', 503);
        }

        $redirectUri = (string)$request->input('redirect_uri', '');
        $state = (string)$request->input('state', '');
        $codeChallenge = (string)$request->input('code_challenge', '');
        $codeChallengeMethod = (string)$request->input('code_challenge_method', 'S256');
        $clientId = (string)$request->input('client_id', '');

        $errorMsg = null;
        if ($request->isMethod('POST')) {
            $providedKey = trim((string)$request->input('news_token', ''));
            if ($providedKey !== '' && hash_equals($expectedKey, $providedKey)) {
                $code = $this->signNewsPayload([
                    'scope' => 'news',
                    'redirect_uri' => $redirectUri,
                    'cc' => $codeChallenge,
                    'ccm' => $codeChallengeMethod,
                    'exp' => time() + 300,
                ], 'avn_ncode_');

                $delimiter = str_contains($redirectUri, '?') ? '&' : '?';
                $targetUrl = $redirectUri . $delimiter . 'code=' . urlencode($code);
                if ($state !== '') {
                    $targetUrl .= '&state=' . urlencode($state);
                }
                return redirect()->away($targetUrl);
            }
            $errorMsg = 'Token akses News MCP tidak valid.';
        }

        $csrf = csrf_token();
        $e = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $errHtml = $errorMsg ? '<div style="margin-bottom:14px;padding:10px 12px;border-radius:6px;background:rgba(220,38,38,.15);border:1px solid rgba(248,113,113,.4);color:#fca5a5;font-size:13px;">' . $e($errorMsg) . '</div>' : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Otorisasi News MCP — AvenirLabs</title>
</head>
<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#080E0A;color:#E2EFE6;font-family:Inter,-apple-system,BlinkMacSystemFont,sans-serif;padding:20px;">
  <div style="width:100%;max-width:420px;background:#0F1712;border:1px solid #1F2E24;border-radius:12px;padding:28px;">
    <div style="font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#6B9E5B;margin-bottom:8px;">AvenirLabs MCP OAuth</div>
    <h1 style="margin:0 0 8px;font-size:20px;font-weight:700;color:#FFFFFF;">Otorisasi Konektor News</h1>
    <p style="margin:0 0 18px;font-size:13px;line-height:1.6;color:#9CA3AF;">Masukkan token khusus News MCP untuk memberi izin baca, buat, edit, dan publish News saja (tanpa akses hapus atau modul lain).</p>
    {$errHtml}
    <form method="POST" action="{$e(url('/oauth/news/authorize'))}">
      <input type="hidden" name="_token" value="{$e($csrf)}" />
      <input type="hidden" name="redirect_uri" value="{$e($redirectUri)}" />
      <input type="hidden" name="state" value="{$e($state)}" />
      <input type="hidden" name="code_challenge" value="{$e($codeChallenge)}" />
      <input type="hidden" name="code_challenge_method" value="{$e($codeChallengeMethod)}" />
      <input type="hidden" name="client_id" value="{$e($clientId)}" />
      <label style="display:block;font-size:12px;font-weight:600;color:#CBD5E1;margin-bottom:6px;">Token News MCP</label>
      <input type="password" name="news_token" required autofocus placeholder="avn_news_..." style="width:100%;box-sizing:border-box;padding:10px 12px;border-radius:8px;border:1px solid #2A3B30;background:#080E0A;color:#FFFFFF;font-size:14px;margin-bottom:16px;" />
      <button type="submit" style="width:100%;padding:11px 16px;border:0;border-radius:8px;background:#10B981;color:#052E16;font-size:14px;font-weight:700;cursor:pointer;">Izinkan Akses News</button>
    </form>
  </div>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function newsToken(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $grantType = (string)$request->input('grant_type', 'authorization_code');

        if ($grantType === 'refresh_token') {
            $refreshToken = (string)$request->input('refresh_token', '');
            $payload = $this->verifySignedNewsPayload($refreshToken, 'avn_nref_');
            if (!$payload || ($payload['scope'] ?? '') !== 'news') {
                return response()->json(['error' => 'invalid_grant', 'error_description' => 'Refresh token tidak valid atau kedaluwarsa.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
            }
        } elseif ($grantType === 'authorization_code') {
            $code = (string)$request->input('code', '');
            $payload = $this->verifySignedNewsPayload($code, 'avn_ncode_');
            if (!$payload || ($payload['scope'] ?? '') !== 'news') {
                return response()->json(['error' => 'invalid_grant', 'error_description' => 'Authorization code tidak valid atau kedaluwarsa.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
            }

            $expectedChallenge = (string)($payload['cc'] ?? '');
            if ($expectedChallenge !== '') {
                $verifier = (string)$request->input('code_verifier', '');
                $method = strtoupper((string)($payload['ccm'] ?? 'S256'));
                $computed = $method === 'PLAIN'
                    ? $verifier
                    : rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
                if ($verifier === '' || !hash_equals($expectedChallenge, $computed)) {
                    return response()->json(['error' => 'invalid_grant', 'error_description' => 'PKCE code_verifier tidak cocok.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
                }
            }
        } else {
            return response()->json(['error' => 'unsupported_grant_type'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $accessToken = $this->signNewsPayload([
            'scope' => 'news',
            'exp' => time() + (86400 * 365),
        ], 'avenir_news_oauth_');

        $newRefreshToken = $this->signNewsPayload([
            'scope' => 'news',
            'exp' => time() + (86400 * 365),
        ], 'avn_nref_');

        return response()->json([
            'access_token' => $accessToken,
            'refresh_token' => $newRefreshToken,
            'token_type' => 'Bearer',
            'expires_in' => 86400 * 365,
            'scope' => 'news:read news:write',
        ], 200, $this->newsCorsHeaders('POST, OPTIONS'));
    }

    public function articlesProtectedResource(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }

        return response()->json([
            'resource' => url('/api/mcp/articles/sse'),
            'authorization_servers' => [url('/oauth/articles')],
            'scopes_supported' => ['articles:read', 'articles:editorial'],
            'bearer_methods_supported' => ['header', 'query'],
            'resource_name' => 'AvenirLabs Articles Editorial MCP Server',
        ], 200, $this->newsCorsHeaders());
    }

    public function articlesAuthorizationServer(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }

        return response()->json([
            'issuer' => url('/oauth/articles'),
            'authorization_endpoint' => url('/oauth/articles/authorize'),
            'token_endpoint' => url('/oauth/articles/token'),
            'registration_endpoint' => url('/oauth/articles/register'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post'],
            'code_challenge_methods_supported' => ['S256', 'plain'],
            'scopes_supported' => ['articles:read', 'articles:editorial'],
        ], 200, $this->newsCorsHeaders());
    }

    public function articlesRegister(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $redirectUris = $request->input('redirect_uris', ['https://chatgpt.com/connector_platform_oauth_redirect']);

        return response()->json([
            'client_id' => 'avenir-articles-' . bin2hex(random_bytes(8)),
            'client_secret' => bin2hex(random_bytes(16)),
            'redirect_uris' => $redirectUris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'client_name' => (string)$request->input('client_name', 'ChatGPT Articles Editorial Connector'),
        ], 201, $this->newsCorsHeaders('POST, OPTIONS'));
    }

    public function articlesAuthorize(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }

        $expectedKey = (string)(config('services.mcp.articles_secret')
            ?: env('MCP_ARTICLES_SECRET_KEY')
            ?: config('services.mcp.secret')
            ?: env('MCP_SECRET_KEY', ''));
        if ($expectedKey === '') {
            return response('MCP_ARTICLES_SECRET_KEY / MCP_SECRET_KEY belum dikonfigurasi di server.', 503);
        }

        $redirectUri = (string)$request->input('redirect_uri', '');
        $state = (string)$request->input('state', '');
        $codeChallenge = (string)$request->input('code_challenge', '');
        $codeChallengeMethod = (string)$request->input('code_challenge_method', 'S256');
        $clientId = (string)$request->input('client_id', '');

        $errorMsg = null;
        if ($request->isMethod('POST')) {
            $providedKey = trim((string)$request->input('articles_token', ''));
            if ($providedKey !== '' && hash_equals($expectedKey, $providedKey)) {
                $code = $this->signNewsPayload([
                    'scope' => 'articles',
                    'redirect_uri' => $redirectUri,
                    'cc' => $codeChallenge,
                    'ccm' => $codeChallengeMethod,
                    'exp' => time() + 300,
                ], 'avn_acode_', self::getArticlesSigningSecret());

                $delimiter = str_contains($redirectUri, '?') ? '&' : '?';
                $targetUrl = $redirectUri . $delimiter . 'code=' . urlencode($code);
                if ($state !== '') {
                    $targetUrl .= '&state=' . urlencode($state);
                }
                return redirect()->away($targetUrl);
            }
            $errorMsg = 'Token akses Articles Editorial MCP tidak valid.';
        }

        $csrf = csrf_token();
        $e = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $errHtml = $errorMsg ? '<div style="margin-bottom:14px;padding:10px 12px;border-radius:6px;background:rgba(220,38,38,.15);border:1px solid rgba(248,113,113,.4);color:#fca5a5;font-size:13px;">' . $e($errorMsg) . '</div>' : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Otorisasi Articles Editorial MCP — AvenirLabs</title>
</head>
<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#080E0A;color:#E2EFE6;font-family:Inter,-apple-system,BlinkMacSystemFont,sans-serif;padding:20px;">
  <div style="width:100%;max-width:420px;background:#0F1712;border:1px solid #1F2E24;border-radius:12px;padding:28px;">
    <div style="font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#6B9E5B;margin-bottom:8px;">AvenirLabs MCP OAuth</div>
    <h1 style="margin:0 0 8px;font-size:20px;font-weight:700;color:#FFFFFF;">Otorisasi CMS Artikel (Baskara)</h1>
    <p style="margin:0 0 18px;font-size:13px;line-height:1.6;color:#9CA3AF;">Izin terbatas hanya untuk melihat draft artikel internal, mengunggah cover 16:9, mengaktifkan Pilihan Editor, dan approve/publish artikel internal yang belum tayang.</p>
    {$errHtml}
    <form method="POST" action="{$e(url('/oauth/articles/authorize'))}">
      <input type="hidden" name="_token" value="{$e($csrf)}" />
      <input type="hidden" name="redirect_uri" value="{$e($redirectUri)}" />
      <input type="hidden" name="state" value="{$e($state)}" />
      <input type="hidden" name="code_challenge" value="{$e($codeChallenge)}" />
      <input type="hidden" name="code_challenge_method" value="{$e($codeChallengeMethod)}" />
      <input type="hidden" name="client_id" value="{$e($clientId)}" />
      <label style="display:block;font-size:12px;font-weight:600;color:#CBD5E1;margin-bottom:6px;">Token Articles MCP</label>
      <input type="password" name="articles_token" required autofocus placeholder="Token MCP..." style="width:100%;box-sizing:border-box;padding:10px 12px;border-radius:8px;border:1px solid #2A3B30;background:#080E0A;color:#FFFFFF;font-size:14px;margin-bottom:16px;" />
      <button type="submit" style="width:100%;padding:11px 16px;border:0;border-radius:8px;background:#10B981;color:#052E16;font-size:14px;font-weight:700;cursor:pointer;">Izinkan Akses CMS Artikel</button>
    </form>
  </div>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function articlesToken(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $secret = self::getArticlesSigningSecret();
        $grantType = (string)$request->input('grant_type', 'authorization_code');

        if ($grantType === 'refresh_token') {
            $refreshToken = (string)$request->input('refresh_token', '');
            $payload = $this->verifySignedNewsPayload($refreshToken, 'avn_aref_', $secret);
            if (!$payload || ($payload['scope'] ?? '') !== 'articles') {
                return response()->json(['error' => 'invalid_grant', 'error_description' => 'Refresh token tidak valid atau kedaluwarsa.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
            }
        } elseif ($grantType === 'authorization_code') {
            $code = (string)$request->input('code', '');
            $payload = $this->verifySignedNewsPayload($code, 'avn_acode_', $secret);
            if (!$payload || ($payload['scope'] ?? '') !== 'articles') {
                return response()->json(['error' => 'invalid_grant', 'error_description' => 'Authorization code tidak valid atau kedaluwarsa.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
            }

            $expectedChallenge = (string)($payload['cc'] ?? '');
            if ($expectedChallenge !== '') {
                $verifier = (string)$request->input('code_verifier', '');
                $method = strtoupper((string)($payload['ccm'] ?? 'S256'));
                $computed = $method === 'PLAIN'
                    ? $verifier
                    : rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
                if ($verifier === '' || !hash_equals($expectedChallenge, $computed)) {
                    return response()->json(['error' => 'invalid_grant', 'error_description' => 'PKCE code_verifier tidak cocok.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
                }
            }
        } else {
            return response()->json(['error' => 'unsupported_grant_type'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $accessToken = $this->signNewsPayload([
            'scope' => 'articles',
            'exp' => time() + (86400 * 365),
        ], 'avenir_articles_oauth_', $secret);

        $newRefreshToken = $this->signNewsPayload([
            'scope' => 'articles',
            'exp' => time() + (86400 * 365),
        ], 'avn_aref_', $secret);

        return response()->json([
            'access_token' => $accessToken,
            'refresh_token' => $newRefreshToken,
            'token_type' => 'Bearer',
            'expires_in' => 86400 * 365,
            'scope' => 'articles:read articles:editorial',
        ], 200, $this->newsCorsHeaders('POST, OPTIONS'));
    }

    /* ---------- Marketing (Brevo) MCP OAuth ---------- */

    public function marketingProtectedResource(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }
        $resource = str_ends_with($request->path(), '/sse') ? url('/api/mcp/marketing/sse') : url('/api/mcp/marketing');

        return response()->json([
            'resource' => $resource,
            'authorization_servers' => [url('/oauth/marketing')],
            'scopes_supported' => ['marketing:read', 'marketing:write'],
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'Avenir Marketing (Brevo) MCP Server',
        ], 200, $this->newsCorsHeaders('GET, OPTIONS'));
    }

    public function marketingAuthorizationServer(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }

        return response()->json([
            'issuer' => url('/oauth/marketing'),
            'authorization_endpoint' => url('/oauth/marketing/authorize'),
            'token_endpoint' => url('/oauth/marketing/token'),
            'registration_endpoint' => url('/oauth/marketing/register'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'code_challenge_methods_supported' => ['S256'],
            'scopes_supported' => ['marketing:read', 'marketing:write'],
        ], 200, $this->newsCorsHeaders('GET, OPTIONS'));
    }

    public function marketingRegister(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        return response()->json([
            'client_id' => 'avenir-mkt-' . bin2hex(random_bytes(8)),
            'redirect_uris' => $request->input('redirect_uris', ['https://claude.ai/api/auth/callback/custom-connector']),
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'client_name' => $request->input('client_name', 'Avenir Marketing MCP Client'),
        ], 201, $this->newsCorsHeaders('POST, OPTIONS'));
    }

    public function marketingAuthorize(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders());
        }

        $expectedKey = (string)(config('services.mcp.marketing_secret') ?: env('MCP_MARKETING_SECRET_KEY', ''));
        if ($expectedKey === '') {
            return response('MCP_MARKETING_SECRET_KEY belum dikonfigurasi di server.', 503);
        }

        $redirectUri = (string)$request->input('redirect_uri', '');
        $state = (string)$request->input('state', '');
        $codeChallenge = (string)$request->input('code_challenge', '');
        $codeChallengeMethod = (string)$request->input('code_challenge_method', 'S256');
        $clientId = (string)$request->input('client_id', '');

        $errorMsg = null;
        if ($request->isMethod('POST')) {
            $providedKey = trim((string)$request->input('marketing_token', ''));
            if ($providedKey !== '' && hash_equals($expectedKey, $providedKey)) {
                $code = $this->signNewsPayload([
                    'scope' => 'marketing',
                    'redirect_uri' => $redirectUri,
                    'cc' => $codeChallenge,
                    'ccm' => $codeChallengeMethod,
                    'exp' => time() + 300,
                ], 'avn_mcode_', self::getMarketingSigningSecret());

                $delimiter = str_contains($redirectUri, '?') ? '&' : '?';
                $targetUrl = $redirectUri . $delimiter . 'code=' . urlencode($code);
                if ($state !== '') {
                    $targetUrl .= '&state=' . urlencode($state);
                }
                return redirect()->away($targetUrl);
            }
            $errorMsg = 'Token akses Marketing MCP tidak valid.';
        }

        $csrf = csrf_token();
        $e = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $errHtml = $errorMsg ? '<div style="margin-bottom:14px;padding:10px 12px;border-radius:6px;background:rgba(220,38,38,.15);border:1px solid rgba(248,113,113,.4);color:#fca5a5;font-size:13px;">' . $e($errorMsg) . '</div>' : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Otorisasi Marketing MCP — AvenirLabs</title>
</head>
<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#080E0A;color:#E2EFE6;font-family:Inter,-apple-system,BlinkMacSystemFont,sans-serif;padding:20px;">
  <div style="width:100%;max-width:420px;background:#0F1712;border:1px solid #1F2E24;border-radius:12px;padding:28px;">
    <div style="font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#6B9E5B;margin-bottom:8px;">AvenirLabs MCP OAuth</div>
    <h1 style="margin:0 0 8px;font-size:20px;font-weight:700;color:#FFFFFF;">Otorisasi Konektor Email Marketing</h1>
    <p style="margin:0 0 18px;font-size:13px;line-height:1.6;color:#9CA3AF;">Masukkan token khusus Marketing MCP untuk akses Email Marketing Brevo (kuota, draft, preview, kirim test, jadwal, status).</p>
    {$errHtml}
    <form method="POST" action="{$e(url('/oauth/marketing/authorize'))}">
      <input type="hidden" name="_token" value="{$e($csrf)}" />
      <input type="hidden" name="redirect_uri" value="{$e($redirectUri)}" />
      <input type="hidden" name="state" value="{$e($state)}" />
      <input type="hidden" name="code_challenge" value="{$e($codeChallenge)}" />
      <input type="hidden" name="code_challenge_method" value="{$e($codeChallengeMethod)}" />
      <input type="hidden" name="client_id" value="{$e($clientId)}" />
      <label style="display:block;font-size:12px;font-weight:600;color:#CBD5E1;margin-bottom:6px;">Token Marketing MCP</label>
      <input type="password" name="marketing_token" required autofocus placeholder="avn_mkt_..." style="width:100%;box-sizing:border-box;padding:10px 12px;border-radius:8px;border:1px solid #2A3B30;background:#080E0A;color:#FFFFFF;font-size:14px;margin-bottom:16px;" />
      <button type="submit" style="width:100%;padding:11px 16px;border:0;border-radius:8px;background:#10B981;color:#052E16;font-size:14px;font-weight:700;cursor:pointer;">Izinkan Akses Marketing</button>
    </form>
  </div>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function marketingToken(Request $request)
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $secret = self::getMarketingSigningSecret();
        if ($secret === '') {
            return response()->json(['error' => 'server_error', 'error_description' => 'MCP_MARKETING_SECRET_KEY belum dikonfigurasi.'], 503, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        $grantType = (string)$request->input('grant_type', 'authorization_code');
        if ($grantType === 'refresh_token') {
            $payload = $this->verifySignedNewsPayload((string)$request->input('refresh_token', ''), 'avn_mref_', $secret);
            if (!$payload || ($payload['scope'] ?? '') !== 'marketing') {
                return response()->json(['error' => 'invalid_grant', 'error_description' => 'Refresh token tidak valid atau kedaluwarsa.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
            }
        } elseif ($grantType === 'authorization_code') {
            $payload = $this->verifySignedNewsPayload((string)$request->input('code', ''), 'avn_mcode_', $secret);
            if (!$payload || ($payload['scope'] ?? '') !== 'marketing') {
                return response()->json(['error' => 'invalid_grant', 'error_description' => 'Authorization code tidak valid atau kedaluwarsa.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
            }
            $expectedChallenge = (string)($payload['cc'] ?? '');
            if ($expectedChallenge !== '') {
                $verifier = (string)$request->input('code_verifier', '');
                $method = strtoupper((string)($payload['ccm'] ?? 'S256'));
                $computed = $method === 'PLAIN' ? $verifier : rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
                if ($verifier === '' || !hash_equals($expectedChallenge, $computed)) {
                    return response()->json(['error' => 'invalid_grant', 'error_description' => 'PKCE code_verifier tidak cocok.'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
                }
            }
        } else {
            return response()->json(['error' => 'unsupported_grant_type'], 400, $this->newsCorsHeaders('POST, OPTIONS'));
        }

        return response()->json([
            'access_token' => $this->signNewsPayload(['scope' => 'marketing', 'exp' => time() + (86400 * 365)], 'avenir_mkt_oauth_', $secret),
            'refresh_token' => $this->signNewsPayload(['scope' => 'marketing', 'exp' => time() + (86400 * 365)], 'avn_mref_', $secret),
            'token_type' => 'Bearer',
            'expires_in' => 86400 * 365,
            'scope' => 'marketing:read marketing:write',
        ], 200, $this->newsCorsHeaders('POST, OPTIONS'));
    }
}
