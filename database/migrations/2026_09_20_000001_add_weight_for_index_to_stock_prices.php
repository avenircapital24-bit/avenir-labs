<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_prices', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_prices', 'weight_for_index')) {
                $table->bigInteger('weight_for_index')->nullable()->after('listed_shares');
            }
            if (!Schema::hasColumn('stock_prices', 'sector_code')) {
                $table->string('sector_code', 10)->nullable()->after('weight_for_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_prices', function (Blueprint $table) {
            if (Schema::hasColumn('stock_prices', 'weight_for_index')) {
                $table->dropColumn('weight_for_index');
            }
            if (Schema::hasColumn('stock_prices', 'sector_code')) {
                $table->dropColumn('sector_code');
            }
        });
    }
};
