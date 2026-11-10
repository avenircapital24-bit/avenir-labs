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
        if (!Schema::hasTable('exchange_rates')) {
            Schema::create('exchange_rates', function (Blueprint $table) {
                $table->id();
                $table->string('currency', 10)->default('USD');
                $table->string('target_currency', 10)->default('IDR');
                $table->decimal('rate', 15, 4);
                $table->integer('year');
                $table->integer('quarter');
                $table->date('period_date');
                $table->string('source', 50)->default('JISDOR');
                $table->timestamps();

                $table->unique(['currency', 'target_currency', 'year', 'quarter'], 'uk_curr_year_q');
                $table->index('period_date');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
