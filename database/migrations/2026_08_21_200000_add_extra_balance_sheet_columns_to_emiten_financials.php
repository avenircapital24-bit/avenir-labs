<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emiten_financials', function (Blueprint $table) {
            if (!Schema::hasColumn('emiten_financials', 'receivables')) {
                $table->decimal('receivables', 20, 2)->nullable()->after('cash_and_equivalents');
            }
            if (!Schema::hasColumn('emiten_financials', 'current_assets')) {
                $table->decimal('current_assets', 20, 2)->nullable()->after('inventory');
            }
            if (!Schema::hasColumn('emiten_financials', 'non_current_assets')) {
                $table->decimal('non_current_assets', 20, 2)->nullable()->after('current_assets');
            }
            if (!Schema::hasColumn('emiten_financials', 'short_term_liabilities')) {
                $table->decimal('short_term_liabilities', 20, 2)->nullable()->after('total_liabilities');
            }
            if (!Schema::hasColumn('emiten_financials', 'long_term_liabilities')) {
                $table->decimal('long_term_liabilities', 20, 2)->nullable()->after('short_term_liabilities');
            }
        });
    }

    public function down(): void
    {
        Schema::table('emiten_financials', function (Blueprint $table) {
            $table->dropColumn([
                'receivables',
                'current_assets',
                'non_current_assets',
                'short_term_liabilities',
                'long_term_liabilities'
            ]);
        });
    }
};
