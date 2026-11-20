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
        Schema::table('emiten_financials', function (Blueprint $table) {
            if (!Schema::hasColumn('emiten_financials', 'selling_expenses')) {
                $table->decimal('selling_expenses', 20, 2)->nullable()->after('operating_profit');
            }
            if (!Schema::hasColumn('emiten_financials', 'general_admin_expenses')) {
                $table->decimal('general_admin_expenses', 20, 2)->nullable()->after('selling_expenses');
            }
            if (!Schema::hasColumn('emiten_financials', 'interest_expense')) {
                $table->decimal('interest_expense', 20, 2)->nullable()->after('profit_before_tax');
            }
            if (!Schema::hasColumn('emiten_financials', 'depreciation')) {
                $table->decimal('depreciation', 20, 2)->nullable()->after('interest_expense');
            }
            if (!Schema::hasColumn('emiten_financials', 'rev_segments')) {
                $table->json('rev_segments')->nullable()->after('revenue');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('emiten_financials', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('emiten_financials', 'selling_expenses')) $cols[] = 'selling_expenses';
            if (Schema::hasColumn('emiten_financials', 'general_admin_expenses')) $cols[] = 'general_admin_expenses';
            if (Schema::hasColumn('emiten_financials', 'interest_expense')) $cols[] = 'interest_expense';
            if (Schema::hasColumn('emiten_financials', 'depreciation')) $cols[] = 'depreciation';
            if (Schema::hasColumn('emiten_financials', 'rev_segments')) $cols[] = 'rev_segments';
            
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
