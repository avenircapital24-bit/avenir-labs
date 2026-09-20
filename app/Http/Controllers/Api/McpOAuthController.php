<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class McpOAuthController extends Controller
{
    /**
     * .well-known/oauth-protected-resource
     */
    public function protectedResource()
    {
        return response()->json([
            'resource' => url('/'),
            'authorization_servers' => [
                url('/')
            ],
            'scopes_supported' => ['read'],
            'resource_name' => 'Avenir Research MCP Server'
        ], 200, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, X-API-Key',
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
     * Authorization Endpoint (Auto-Approve untuk Claude)
     * GET /oauth/authorize
     */
    public function authorizeClaude(Request $request)
    {
        $redirectUri = $request->query('redirect_uri', 'https://claude.ai');
        $state = $request->query('state', '');
        $code = 'avenir_code_' . bin2hex(random_bytes(12));

        $delimiter = str_contains($redirectUri, '?') ? '&' : '?';
        $targetUrl = $redirectUri . $delimiter . 'code=' . urlencode($code);
        if (!empty($state)) {
            $targetUrl .= '&state=' . urlencode($state);
        }

        return redirect()->away($targetUrl);
    }

    /**
     * Token Endpoint
     * POST /oauth/token
     */
    public function token(Request $request)
    {
        return response()->json([
            'access_token' => 'avenir_token_' . bin2hex(random_bytes(16)),
            'token_type' => 'Bearer',
            'expires_in' => 86400 * 365,
            'scope' => 'read'
        ], 200, [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization',
        ]);
    }
}
