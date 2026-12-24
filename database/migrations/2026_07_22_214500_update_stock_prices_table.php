<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('stock_prices', 'listed_shares')) {
            Schema::table('stock_prices', function (Blueprint $table) {
                $table->bigInteger('listed_shares')->nullable()->after('frequency');
            });
        }

        if (!Schema::hasIndex('stock_prices', 'stock_prices_kode_date_unique')) {
            Schema::table('stock_prices', function (Blueprint $table) {
                $table->unique(['kode', 'date'], 'stock_prices_kode_date_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stock_prices', 'listed_shares')) {
            Schema::table('stock_prices', function (Blueprint $table) {
                $table->dropColumn('listed_shares');
            });
        }

        if (Schema::hasIndex('stock_prices', 'stock_prices_kode_date_unique')) {
            Schema::table('stock_prices', function (Blueprint $table) {
                $table->dropUnique('stock_prices_kode_date_unique');
            });
        }
    }
};
