<?php

namespace Tests\Feature;

use App\Services\AvenirPicksAgent\PicksAgentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderDeskAgentApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $migration = require database_path('migrations/2026_12_22_150000_create_avenir_picks_agent_tables.php');
        $migration->down();
        $migration->up();

        Schema::dropIfExists('stock_prices');
        Schema::create('stock_prices', function (Blueprint $table) {
            $table->id();
            $table->string('kode');
            $table->date('date');
            $table->decimal('open', 15, 2)->nullable();
            $table->decimal('high', 15, 2)->nullable();
            $table->decimal('low', 15, 2)->nullable();
            $table->decimal('close', 15, 2)->nullable();
            $table->decimal('last_price', 15, 2)->nullable();
            $table->bigInteger('volume')->nullable();
            $table->decimal('value', 20, 2)->nullable();
        });
    }

    private function agentHeaders(string $token = 'agent-secret'): array
    {
        return ['Authorization' => "Bearer {$token}"];
    }

    public function test_order_desk_agent_propose_idempotency_execute_exit_and_pause(): void
    {
        config()->set('services.order_desk_agent.token', 'agent-secret');

        $this->getJson('/api/order-desk/portfolios/avenir-picks-paper')->assertStatus(401);
        $this->getJson('/api/order-desk/portfolios/unknown-pf', $this->agentHeaders())->assertStatus(403);

        $pf = $this->getJson('/api/order-desk/portfolios/avenir-picks-paper', $this->agentHeaders())
            ->assertOk()
            ->assertJsonPath('rulesVersion', 'hybrid-1.0')
            ->json();

        $this->assertEquals(100_000_000, $pf['cash']);

        $payload = [
            'execDate' => '2026-12-23',
            'symbol' => 'BBCA',
            'side' => 'BUY',
            'orderType' => 'OPEN',
            'lots' => 5,
            'refPrice' => 10000,
            'stopLoss' => 9700,
            'takeProfit' => 10450,
            'model' => 'BOTH',
            'note' => 'BRK55 + konsensus +4',
        ];

        $headers = array_merge($this->agentHeaders(), ['Idempotency-Key' => 'plan-2026-12-22-BBCA-BUY']);
        $created = $this->postJson('/api/order-desk/portfolios/avenir-picks-paper/proposals', $payload, $headers)
            ->assertStatus(201)
            ->json();

        $this->assertSame('PROPOSED', $created['status']);

        // Idempotency-Key yang sama mengembalikan 409
        $this->postJson('/api/order-desk/portfolios/avenir-picks-paper/proposals', $payload, $headers)
            ->assertStatus(409)
            ->assertJsonPath('proposalId', $created['proposalId']);

        // Eksekusi proposal
        $this->postJson("/api/order-desk/proposals/{$created['proposalId']}/execute", ['fillPrice' => 10000], $this->agentHeaders())
            ->assertOk()
            ->assertJsonPath('status', 'FILLED');

        // Eksekusi ulang harus ditolak 409
        $this->postJson("/api/order-desk/proposals/{$created['proposalId']}/execute", ['fillPrice' => 10000], $this->agentHeaders())
            ->assertStatus(409);

        $positions = $this->getJson('/api/order-desk/portfolios/avenir-picks-paper/positions', $this->agentHeaders())
            ->assertOk()
            ->json('positions');

        $this->assertCount(1, $positions);
        $this->assertSame('BBCA', $positions[0]['symbol']);
        $this->assertSame(500, (int)$positions[0]['qty']);

        // Exit via STOP_TRAIL
        $this->postJson('/api/order-desk/portfolios/avenir-picks-paper/orders', [
            'positionId' => $positions[0]['id'],
            'exitPrice' => 10450,
            'exitType' => 'STOP_TRAIL',
            'execDate' => '2026-12-24',
        ], $this->agentHeaders())->assertStatus(201)->assertJsonPath('status', 'FILLED');

        $this->getJson('/api/order-desk/portfolios/avenir-picks-paper/positions', $this->agentHeaders())
            ->assertOk()
            ->assertJsonCount(0, 'positions');

        // Manual pause
        $this->postJson('/api/order-desk/portfolios/avenir-picks-paper/pause', ['reason' => 'Uji darurat'], $this->agentHeaders())
            ->assertOk()
            ->assertJsonPath('status', 'PAUSED');
    }

    public function test_picks_agent_data_check_and_reconciliation_pause_on_anomaly(): void
    {
        $agent = app(PicksAgentService::class);
        $agent->getOrInitPortfolio('avenir-picks-paper');

        // Data check gagal jika < 100 bar
        DB::table('stock_prices')->insert([
            'kode' => 'BBCA', 'date' => '2026-12-22', 'open' => 10000, 'high' => 10100, 'low' => 9950, 'close' => 10050, 'last_price' => 10000, 'volume' => 1000, 'value' => 10000000,
        ]);
        $check = $agent->dataCheck('2026-12-22');
        $this->assertFalse($check['ok']);

        // Rekonsiliasi selisih kas > 10.000 otomatis PAUSED
        $rec = $agent->reconcile('avenir-picks-paper', '2026-12-22', 0, 50_000_000);
        $this->assertSame('MISMATCH', $rec['status']);
        $state = DB::table('agent_portfolio_states')->where('portfolio_id', 'avenir-picks-paper')->first();
        $this->assertSame('PAUSED', $state->status);
    }
}
