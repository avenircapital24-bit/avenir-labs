<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('exchange_rates', function (Blueprint $table) {
            if (!Schema::hasColumn('exchange_rates', 'rate_closing')) {
                $table->decimal('rate_closing', 15, 4)->nullable()->after('rate');
            }
            if (!Schema::hasColumn('exchange_rates', 'rate_avg')) {
                $table->decimal('rate_avg', 15, 4)->nullable()->after('rate_closing');
            }
        });

        // Set initial rate_closing from existing rate
        DB::table('exchange_rates')->whereNull('rate_closing')->update([
            'rate_closing' => DB::raw('rate'),
            'rate_avg' => DB::raw('rate')
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('exchange_rates', function (Blueprint $table) {
            if (Schema::hasColumn('exchange_rates', 'rate_avg')) {
                $table->dropColumn('rate_avg');
            }
            if (Schema::hasColumn('exchange_rates', 'rate_closing')) {
                $table->dropColumn('rate_closing');
            }
        });
    }
};
