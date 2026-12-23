<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_prices', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_prices', 'foreign_buy')) {
                $table->bigInteger('foreign_buy')->nullable()->default(null)->after('listed_shares');
            }
            if (!Schema::hasColumn('stock_prices', 'foreign_sell')) {
                $table->bigInteger('foreign_sell')->nullable()->default(null)->after('foreign_buy');
            }
            if (!Schema::hasColumn('stock_prices', 'foreign_net')) {
                $table->bigInteger('foreign_net')->nullable()->default(null)->after('foreign_sell');
            }
        });

        // Add index on (date, foreign_net) for fast Top Movers net buy/sell queries
        $indexExists = Schema::hasIndex('stock_prices', 'stock_prices_date_foreign_net_index');

        if (!$indexExists) {
            Schema::table('stock_prices', function (Blueprint $table) {
                $table->index(['date', 'foreign_net'], 'stock_prices_date_foreign_net_index');
            });
        }
    }

    public function down(): void
    {
        Schema::table('stock_prices', function (Blueprint $table) {
            foreach (['foreign_buy', 'foreign_sell', 'foreign_net'] as $col) {
                if (Schema::hasColumn('stock_prices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
