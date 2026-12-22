<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\PicksOAuthController;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PicksOAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_12_21_210000_create_picks_oauth_tables.php'))->up();
    }

    public function test_only_the_configured_owner_can_issue_a_single_use_pkce_code_for_demo(): void
    {
        $base = 'https://demo.researchavenir.com';
        $redirect = 'https://chatgpt.com/test-callback';
        $secret = str_repeat('s', 40);
        $verifier = str_repeat('v', 43);
        config(['services.picks_mcp' => [
            'demo_database' => DB::connection()->getDatabaseName(), 'owner_id' => 'owner',
            'client_id' => 'picks-test', 'client_secret' => $secret, 'redirect_uri' => $redirect,
        ]]);
        $call = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];
        $this->postJson(PicksOAuthController::RESOURCE, $call)->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.PicksOAuthController::RESOURCE_METADATA.'"');
        $this->getJson(PicksOAuthController::RESOURCE_METADATA)->assertOk()->assertJsonPath('resource', PicksOAuthController::RESOURCE);
        $this->getJson($base.'/.well-known/oauth-authorization-server/picks-mcp')->assertOk()
            ->assertJsonPath('token_endpoint', PicksOAuthController::RESOURCE.'/token');
        $this->getJson('https://researchavenir.com/.well-known/oauth-authorization-server/picks-mcp')->assertNotFound();

        $query = ['client_id' => 'picks-test', 'redirect_uri' => $redirect, 'response_type' => 'code', 'state' => 'state-test',
            'code_challenge_method' => 'S256', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
        $url = $base.'/picks-mcp/authorize';
        $owner = new User;
        $owner->id = 'owner';
        $owner->email_verified_at = now();
        $owner->setRelation('roles', collect());
        $other = clone $owner;
        $other->id = 'other';
        $this->actingAs($other)->get($url.'?'.http_build_query($query))->assertForbidden();
        $this->actingAs($owner)->get($url.'?'.http_build_query(['redirect_uri' => 'https://example.com/callback'] + $query))->assertBadRequest();
        $this->get($url.'?'.http_build_query($query))->assertOk()->assertSee('Izinkan sampai dicabut');
        $response = $this->post($url)->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith($redirect.'?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $callback);
        $this->assertSame('state-test', $callback['state']);
        $this->assertSame($base.'/picks-mcp', $callback['iss']);

        $exchange = ['grant_type' => 'authorization_code', 'client_id' => 'picks-test', 'client_secret' => $secret,
            'redirect_uri' => $redirect, 'code' => $callback['code'], 'code_verifier' => $verifier];
        $tokenUrl = PicksOAuthController::RESOURCE.'/token';
        $this->postJson($tokenUrl, ['client_secret' => 'wrong'] + $exchange)->assertUnauthorized();
        $this->postJson($tokenUrl, ['resource' => 'https://demo.researchavenir.com/api/mcp'] + $exchange)->assertBadRequest();
        $this->postJson($tokenUrl, ['code_verifier' => str_repeat('x', 43)] + $exchange)->assertBadRequest();
        $token = $this->postJson($tokenUrl, $exchange)->assertOk()->assertJsonPath('expires_in', 3600)->json('access_token');
        $this->postJson($tokenUrl, $exchange)->assertBadRequest();
        $tools = $this->withToken($token)->postJson(PicksOAuthController::RESOURCE, $call)
            ->assertOk()->assertJsonCount(4, 'result.tools')->json('result.tools');
        $this->assertSame(['get_picks_watchlist', 'get_investing_watchlist', 'get_picks_portfolio', 'get_picks_consensus_history'], array_column($tools, 'name'));
        foreach (['queue_picks_decision', 'confirm_picks_entry'] as $name) {
            $this->postJson(PicksOAuthController::RESOURCE, [
                'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => []],
            ])->assertOk()->assertJsonPath('result.isError', true)
                ->assertJsonPath('result.content.0.text', 'Operasi tulis MCP Picks belum diizinkan.');
        }
        config(['services.picks_mcp.allow_write' => true]);
        $this->postJson(PicksOAuthController::RESOURCE, $call)->assertUnauthorized();
        $this->get($url.'?'.http_build_query(['scope' => 'picks:demo'] + $query))->assertOk();
        parse_str(parse_url($this->post($url)->assertRedirect()->headers->get('Location'), PHP_URL_QUERY), $readCallback);
        $readToken = $this->postJson($tokenUrl, ['code' => $readCallback['code']] + $exchange)->assertOk()->assertJsonPath('scope', 'picks:demo')->json('access_token');
        $this->withToken($readToken)->postJson(PicksOAuthController::RESOURCE, $call)->assertOk()->assertJsonCount(4, 'result.tools');
        $this->travel(2)->minutes();
        $this->get($url.'?'.http_build_query(['scope' => 'picks:demo picks:demo:order-desk:write'] + $query))->assertOk();
        parse_str(parse_url($this->post($url)->assertRedirect()->headers->get('Location'), PHP_URL_QUERY), $writeCallback);
        $writeToken = $this->postJson($tokenUrl, ['code' => $writeCallback['code']] + $exchange)->assertOk()->assertJsonPath('scope', 'picks:demo picks:demo:order-desk:write')->json('access_token');
        $this->withToken($writeToken)->postJson(PicksOAuthController::RESOURCE, $call)->assertOk()->assertJsonCount(6, 'result.tools');
        $this->postJson('https://researchavenir.com/api/mcp/picks', $call)->assertNotFound();
        config(['services.picks_mcp.allow_write' => false]);
        $this->postJson(PicksOAuthController::RESOURCE, $call)->assertUnauthorized();
        $this->withToken($token);
        $this->travel(61)->minutes();
        $this->postJson(PicksOAuthController::RESOURCE, $call)->assertUnauthorized();
        $this->travelBack();
    }

    public function test_chatgpt_metadata_client_requires_owner_consent_and_pkce_without_manual_secret(): void
    {
        $client = 'https://chatgpt.com/oauth/client.json';
        $redirect = 'https://chatgpt.com/connector_platform_oauth_redirect';
        $base = 'https://demo.researchavenir.com';
        $verifier = str_repeat('v', 43);
        config(['services.picks_mcp' => [
            'demo_database' => DB::connection()->getDatabaseName(), 'owner_id' => 'owner',
            'client_id' => $client, 'redirect_uri' => $redirect,
        ]]);
        Http::preventStrayRequests();
        Http::fake([$client => Http::response([
            'client_id' => $client, 'redirect_uris' => [$redirect],
            'token_endpoint_auth_methods_supported' => ['none', 'private_key_jwt'],
        ])]);
        $this->getJson($base.'/.well-known/oauth-authorization-server/picks-mcp')->assertOk()
            ->assertJsonPath('client_id_metadata_document_supported', true)
            ->assertJsonPath('grant_types_supported', ['authorization_code', 'refresh_token'])
            ->assertJsonPath('authorization_response_iss_parameter_supported', true)
            ->assertJsonPath('token_endpoint_auth_methods_supported', ['none']);
        $owner = new User;
        $owner->id = 'owner';
        $owner->email_verified_at = now();
        $owner->setRelation('roles', collect());
        $query = ['client_id' => $client, 'redirect_uri' => $redirect, 'response_type' => 'code',
            'state' => 'test', 'code_challenge_method' => 'S256', 'resource' => PicksOAuthController::RESOURCE,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
        $url = $base.'/picks-mcp/authorize';
        $this->actingAs($owner)->get($url.'?'.http_build_query(['client_id' => 'https://example.com/client.json'] + $query))->assertBadRequest();
        Http::assertNothingSent();
        $this->get($url.'?'.http_build_query($query))->assertOk();
        Http::assertSentCount(1);
        $location = $this->post($url)->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $callback);
        $this->assertSame($base.'/picks-mcp', $callback['iss']);
        $exchange = ['grant_type' => 'authorization_code', 'client_id' => $client, 'redirect_uri' => $redirect,
            'code' => $callback['code'], 'code_verifier' => $verifier, 'resource' => PicksOAuthController::RESOURCE];
        $tokenUrl = PicksOAuthController::RESOURCE.'/token';
        $this->postJson($tokenUrl, ['client_secret' => 'unexpected'] + $exchange)->assertUnauthorized();
        $this->postJson($tokenUrl, ['code_verifier' => str_repeat('x', 43)] + $exchange)->assertBadRequest();
        $tokens = $this->postJson($tokenUrl, $exchange)->assertOk()->json();
        $token = $tokens['access_token'];
        $this->postJson($tokenUrl, $exchange)->assertBadRequest();
        $call = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];
        $this->withToken($token)->postJson(PicksOAuthController::RESOURCE, $call)->assertOk()->assertJsonCount(4, 'result.tools');
        $this->travel(15)->minutes();
        $this->postJson(PicksOAuthController::RESOURCE, $call)->assertOk();
        $this->travel(46)->minutes();
        $this->postJson(PicksOAuthController::RESOURCE, $call)->assertUnauthorized();

        $refresh = ['grant_type' => 'refresh_token', 'client_id' => $client, 'refresh_token' => $tokens['refresh_token'], 'resource' => PicksOAuthController::RESOURCE];
        $this->postJson($tokenUrl, ['client_id' => 'wrong'] + $refresh)->assertUnauthorized();
        $this->postJson($tokenUrl, ['scope' => 'other'] + $refresh)->assertJsonPath('error', 'invalid_scope');
        $this->postJson($tokenUrl, ['resource' => 'https://researchavenir.com/api/mcp/picks'] + $refresh)->assertBadRequest();
        $this->postJson('https://researchavenir.com/api/mcp/picks/token', $refresh)->assertNotFound();
        config(['services.picks_mcp.allow_write' => true]);
        $this->postJson($tokenUrl, $refresh)->assertJsonPath('error', 'invalid_grant');
        config(['services.picks_mcp.allow_write' => false]);
        $rotated = $this->postJson($tokenUrl, $refresh)->assertOk()->assertJsonPath('expires_in', 3600)->json();
        $this->assertNotSame($tokens['refresh_token'], $rotated['refresh_token']);
        $this->withToken($rotated['access_token'])->postJson(PicksOAuthController::RESOURCE, $call)->assertOk();
        $this->postJson($tokenUrl, $refresh)->assertJsonPath('error', 'invalid_grant');
        $this->postJson(PicksOAuthController::RESOURCE, $call)->assertUnauthorized();
        $this->postJson($tokenUrl, ['refresh_token' => $rotated['refresh_token']] + $refresh)->assertJsonPath('error', 'invalid_grant');

        // Consent survives cache flush and remains refreshable beyond seven days.
        $this->get($url.'?'.http_build_query($query))->assertOk();
        parse_str(parse_url($this->post($url)->assertRedirect()->headers->get('Location'), PHP_URL_QUERY), $callback);
        $new = $this->postJson($tokenUrl, ['code' => $callback['code']] + $exchange)->assertOk()->json();
        $this->travel(30)->days();
        Cache::flush();
        $last = $this->postJson($tokenUrl, ['refresh_token' => $new['refresh_token']] + $refresh)->assertOk()->assertJsonPath('expires_in', 3600)->json();
        $this->withToken($last['access_token'])->postJson(PicksOAuthController::RESOURCE, $call)->assertOk();
        $other = clone $owner;
        $other->id = 'other';
        $this->actingAs($other)->post($base.'/picks-mcp/revoke')->assertForbidden();
        $this->actingAs($owner)->get($base.'/picks-mcp/connections')->assertOk()->assertSee('Koneksi OAuth aktif: 1');
        $this->get($url.'?'.http_build_query($query))->assertOk();
        parse_str(parse_url($this->post($url)->assertRedirect()->headers->get('Location'), PHP_URL_QUERY), $pending);
        $this->post($base.'/picks-mcp/revoke')->assertRedirect('/picks-mcp/connections');
        $this->get($base.'/picks-mcp/connections')->assertOk()->assertSee('Koneksi OAuth aktif: 0');
        $this->postJson($tokenUrl, ['code' => $pending['code']] + $exchange)->assertJsonPath('error', 'invalid_grant');
        $this->withToken($last['access_token'])->postJson(PicksOAuthController::RESOURCE, $call)->assertUnauthorized();
        $this->postJson($tokenUrl, ['refresh_token' => $last['refresh_token']] + $refresh)->assertJsonPath('error', 'invalid_grant');
        $this->assertDatabaseHas('picks_oauth_tokens', ['hash' => hash('sha256', $last['refresh_token'])]);
        $this->assertDatabaseMissing('picks_oauth_tokens', ['hash' => $last['refresh_token']]);
        $this->travelBack();
    }
}