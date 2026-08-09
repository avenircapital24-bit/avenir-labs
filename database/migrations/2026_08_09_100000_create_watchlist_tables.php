<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('screener_outcome', function (Blueprint $table) {
            $table->date('trade_date');
            $table->string('screener_id', 50);
            $table->string('symbol', 10);
            $table->smallInteger('horizon'); // 1, 3, atau 5 hari bursa
            $table->decimal('ret_pct', 10, 4)->nullable(); // NULL sebelum hasil tersedia
            $table->boolean('is_win')->nullable(); // ret_pct > 0
            $table->timestamps();

            $table->primary(['trade_date', 'screener_id', 'symbol', 'horizon']);
            $table->index(['screener_id', 'horizon', 'trade_date']);
        });

        Schema::create('market_outcome', function (Blueprint $table) {
            $table->date('trade_date');
            $table->string('symbol', 10);
            $table->smallInteger('horizon'); // 1, 3, atau 5 hari bursa
            $table->decimal('ret_pct', 10, 4)->nullable();
            $table->boolean('is_win')->nullable();
            $table->timestamps();

            $table->primary(['trade_date', 'symbol', 'horizon']);
            $table->index(['horizon', 'trade_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('market_outcome');
        Schema::dropIfExists('screener_outcome');
    }
};
