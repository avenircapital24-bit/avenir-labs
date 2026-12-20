<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\PicksOAuthController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PicksOAuthTest extends TestCase
{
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
        $this->get($url.'?'.http_build_query($query))->assertOk()->assertSee('Izinkan selama satu jam');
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
            ->assertOk()->assertJsonCount(3, 'result.tools')->json('result.tools');
        $this->assertSame(['get_picks_watchlist', 'get_investing_watchlist', 'get_picks_portfolio'], array_column($tools, 'name'));
        foreach (['queue_picks_decision', 'confirm_picks_entry'] as $name) {
            $this->postJson(PicksOAuthController::RESOURCE, [
                'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => []],
            ])->assertOk()->assertJsonPath('result.isError', true)
                ->assertJsonPath('result.content.0.text', 'Operasi tulis MCP Picks belum diizinkan.');
        }
        config(['services.picks_mcp.allow_write' => true]);
        $this->postJson(PicksOAuthController::RESOURCE, $call)->assertUnauthorized();
        config(['services.picks_mcp.allow_write' => false]);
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
        $token = $this->postJson($tokenUrl, $exchange)->assertOk()->json('access_token');
        $this->postJson($tokenUrl, $exchange)->assertBadRequest();
        $this->withToken($token)->postJson(PicksOAuthController::RESOURCE, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk()->assertJsonCount(3, 'result.tools');
    }
}