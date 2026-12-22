<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_rules', function (Blueprint $table) {
            $table->id();
            $table->string('version', 64)->unique();
            $table->json('params');
            $table->date('active_from');
            $table->boolean('is_active')->default(true);
            $table->string('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_portfolio_states', function (Blueprint $table) {
            $table->id();
            $table->string('portfolio_id', 64)->unique();
            $table->string('status', 20)->default('ACTIVE'); // ACTIVE | PAUSED
            $table->string('paused_reason')->nullable();
            $table->string('paused_by')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->string('rules_version', 64)->default('hybrid-1.0');
            $table->decimal('cash', 20, 2)->default(100000000);
            $table->decimal('nav', 20, 2)->default(100000000);
            $table->decimal('peak_nav', 20, 2)->default(100000000);
            $table->timestamps();
        });

        Schema::create('agent_runs', function (Blueprint $table) {
            $table->id();
            $table->date('trade_date')->index();
            $table->string('job', 64);
            $table->string('status', 32); // running | success | failed | skipped | blocked
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error')->nullable();
            $table->string('rules_version', 64)->default('hybrid-1.0');
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_plan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->nullable()->constrained('agent_runs')->nullOnDelete();
            $table->string('proposal_id', 64)->unique();
            $table->string('idempotency_key', 128)->unique();
            $table->string('portfolio_id', 64)->index();
            $table->date('trade_date')->index();
            $table->date('exec_date')->index();
            $table->string('symbol', 16)->index();
            $table->string('action', 16); // BUY | SELL | HOLD
            $table->string('order_type', 16)->default('OPEN'); // OPEN | STOP | STOP_GAP | STOP_TRAIL
            $table->string('model', 24)->default('BOTH'); // BREAKOUT | CONSENSUS | BOTH
            $table->string('status', 24)->default('PLANNED'); // PLANNED | PROPOSED | EXECUTING | FILLED | EXPIRED | PARTIAL | BLOCKED
            $table->string('source', 24)->default('AGENT');
            $table->string('rules_version', 64)->default('hybrid-1.0');
            $table->decimal('priority', 16, 4)->default(0);
            $table->unsignedInteger('lot')->default(0);
            $table->decimal('ref_price', 15, 2)->default(0);
            $table->decimal('fill_price', 15, 2)->nullable();
            $table->decimal('sl', 15, 2)->nullable();
            $table->decimal('tp1', 15, 2)->nullable();
            $table->string('reason', 255)->nullable();
            $table->json('inputs')->nullable();
            $table->json('forecast')->nullable();
            $table->json('guard_result')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_positions', function (Blueprint $table) {
            $table->id();
            $table->string('portfolio_id', 64)->index();
            $table->string('symbol', 16)->index();
            $table->unsignedInteger('qty'); // lembar saham (kelipatan 100)
            $table->decimal('avg_cost', 15, 2);
            $table->date('entry_date');
            $table->decimal('entry_price', 15, 2);
            $table->decimal('sl', 15, 2)->nullable();
            $table->decimal('tp1', 15, 2)->nullable();
            $table->boolean('tp_hit')->default(false);
            $table->decimal('peak_close', 15, 2)->nullable();
            $table->string('cycle_id', 64)->index();
            $table->string('model', 24)->default('BOTH');
            $table->string('status', 16)->default('OPEN'); // OPEN | CLOSED
            $table->timestamps();
        });

        Schema::create('agent_ledger_daily', function (Blueprint $table) {
            $table->id();
            $table->string('portfolio_id', 64);
            $table->date('date');
            $table->decimal('nav', 20, 2);
            $table->decimal('cash', 20, 2);
            $table->decimal('realized', 20, 2)->default(0);
            $table->decimal('unrealized', 20, 2)->default(0);
            $table->decimal('fees', 20, 2)->default(0);
            $table->decimal('drawdown_pct', 8, 4)->default(0);
            $table->unsignedInteger('n_positions')->default(0);
            $table->boolean('market_strong')->default(true);
            $table->string('rules_version', 64)->default('hybrid-1.0');
            $table->timestamps();

            $table->unique(['portfolio_id', 'date']);
        });

        Schema::create('agent_reconciliation', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('portfolio_id', 64)->index();
            $table->integer('diff_qty')->default(0);
            $table->decimal('diff_cash', 20, 2)->default(0);
            $table->string('status', 24); // OK | MISMATCH
            $table->json('detail')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('level', 16)->default('warning'); // info | warning | critical
            $table->string('code', 64)->index();
            $table->text('message');
            $table->json('context')->nullable();
            $table->string('acked_by')->nullable();
            $table->timestamp('acked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_alerts');
        Schema::dropIfExists('agent_reconciliation');
        Schema::dropIfExists('agent_ledger_daily');
        Schema::dropIfExists('agent_positions');
        Schema::dropIfExists('agent_plan');
        Schema::dropIfExists('agent_runs');
        Schema::dropIfExists('agent_portfolio_states');
        Schema::dropIfExists('agent_rules');
    }
};
