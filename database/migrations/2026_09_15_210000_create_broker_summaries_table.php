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
        if (!Schema::hasTable('broker_summaries')) {
            Schema::create('broker_summaries', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 10)->index();
                $table->date('date')->index();
                $table->string('broker_code', 10);
                $table->double('buy_value')->default(0);
                $table->double('buy_lot')->default(0);
                $table->integer('buy_freq')->default(0);
                $table->double('buy_avg')->nullable();
                $table->double('sell_value')->default(0);
                $table->double('sell_lot')->default(0);
                $table->integer('sell_freq')->default(0);
                $table->double('sell_avg')->nullable();
                $table->timestamps();

                $table->unique(['kode', 'date', 'broker_code']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('broker_summaries');
    }
};
