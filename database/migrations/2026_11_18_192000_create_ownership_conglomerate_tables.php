<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ownership_conglomerate_groups', function (Blueprint $table) {
            $table->id();
            $table->string('group_code', 32)->unique();
            $table->string('name', 191)->index();
            $table->string('category', 191)->nullable();
            $table->string('ubo_identity', 255)->nullable();
            $table->string('audit_tier', 16)->nullable()->index();
            $table->string('audit_tier_label', 255)->nullable();
            $table->string('audit_type', 191)->nullable();
            $table->string('anchor_ticker', 20)->nullable()->index();
            $table->text('chain_note')->nullable();
            $table->text('source_url')->nullable();
            $table->date('review_date')->nullable();
            $table->string('priority', 128)->nullable();
            $table->json('alias_names')->nullable();
            $table->json('core_tickers')->nullable();
            $table->json('other_tickers')->nullable();
            $table->timestamps();
        });

        Schema::create('ownership_conglomerate_claims', function (Blueprint $table) {
            $table->id();
            $table->string('group_code', 32)->nullable()->index();
            $table->string('group_name', 191)->index();
            $table->string('ticker', 20)->index();
            $table->string('legal_holder', 255)->nullable();
            $table->decimal('direct_pct', 8, 4)->nullable();
            $table->string('snapshot_date', 64)->nullable();
            $table->string('relation_type', 191)->nullable();
            $table->text('audit_status')->nullable();
            $table->text('chain_note')->nullable();
            $table->string('source_sheet', 64)->nullable()->index();
            $table->text('source_url')->nullable();
            $table->timestamps();
        });

        Schema::create('ownership_conglomerate_universe', function (Blueprint $table) {
            $table->id();
            $table->string('ticker', 20)->unique();
            $table->string('issuer_name', 255)->nullable();
            $table->string('universe_status', 191)->nullable();
            $table->string('ultimate_group', 191)->nullable()->index();
            $table->string('ubo_controller', 255)->nullable();
            $table->string('control_status', 255)->nullable();
            $table->text('minority_groups')->nullable();
            $table->unsignedInteger('core_count')->default(0);
            $table->unsignedInteger('other_count')->default(0);
            $table->text('chain_note')->nullable();
            $table->string('direct_holder', 255)->nullable();
            $table->decimal('direct_pct', 8, 4)->nullable();
            $table->boolean('is_delisted')->default(false)->index();
            $table->string('delisted_effective_date', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ownership_conglomerate_universe');
        Schema::dropIfExists('ownership_conglomerate_claims');
        Schema::dropIfExists('ownership_conglomerate_groups');
    }
};

