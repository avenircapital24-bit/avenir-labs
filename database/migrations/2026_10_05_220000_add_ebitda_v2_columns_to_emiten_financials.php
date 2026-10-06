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
            if (!Schema::hasColumn('emiten_financials', 'other_operating_income')) {
                $table->decimal('other_operating_income', 20, 2)->nullable()->after('general_admin_expenses');
            }
            if (!Schema::hasColumn('emiten_financials', 'other_operating_expenses')) {
                $table->decimal('other_operating_expenses', 20, 2)->nullable()->after('other_operating_income');
            }
            if (!Schema::hasColumn('emiten_financials', 'depreciation_ppe')) {
                $table->decimal('depreciation_ppe', 20, 2)->nullable()->after('depreciation');
            }
            if (!Schema::hasColumn('emiten_financials', 'depreciation_rou')) {
                $table->decimal('depreciation_rou', 20, 2)->nullable()->after('depreciation_ppe');
            }
            if (!Schema::hasColumn('emiten_financials', 'amortization_intangible')) {
                $table->decimal('amortization_intangible', 20, 2)->nullable()->after('depreciation_rou');
            }
            if (!Schema::hasColumn('emiten_financials', 'depletion')) {
                $table->decimal('depletion', 20, 2)->nullable()->after('amortization_intangible');
            }
            if (!Schema::hasColumn('emiten_financials', 'da_total')) {
                $table->decimal('da_total', 20, 2)->nullable()->after('depletion');
            }
            if (!Schema::hasColumn('emiten_financials', 'ebitda_reported')) {
                $table->decimal('ebitda_reported', 20, 2)->nullable()->after('ebitda');
            }
            if (!Schema::hasColumn('emiten_financials', 'finance_income')) {
                $table->decimal('finance_income', 20, 2)->nullable()->after('interest_expense');
            }
            if (!Schema::hasColumn('emiten_financials', 'finance_cost')) {
                $table->decimal('finance_cost', 20, 2)->nullable()->after('finance_income');
            }
            if (!Schema::hasColumn('emiten_financials', 'share_profit_associate')) {
                $table->decimal('share_profit_associate', 20, 2)->nullable()->after('finance_cost');
            }
            if (!Schema::hasColumn('emiten_financials', 'share_profit_jv')) {
                $table->decimal('share_profit_jv', 20, 2)->nullable()->after('share_profit_associate');
            }
            if (!Schema::hasColumn('emiten_financials', 'final_tax_expense')) {
                $table->decimal('final_tax_expense', 20, 2)->nullable()->after('share_profit_jv');
            }
            if (!Schema::hasColumn('emiten_financials', 'other_non_operating_income')) {
                $table->decimal('other_non_operating_income', 20, 2)->nullable()->after('final_tax_expense');
            }
            if (!Schema::hasColumn('emiten_financials', 'other_non_operating_expense')) {
                $table->decimal('other_non_operating_expense', 20, 2)->nullable()->after('other_non_operating_income');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('emiten_financials', function (Blueprint $table) {
            $cols = [
                'other_operating_income', 'other_operating_expenses',
                'depreciation_ppe', 'depreciation_rou', 'amortization_intangible', 'depletion', 'da_total',
                'ebitda_reported', 'finance_income', 'finance_cost',
                'share_profit_associate', 'share_profit_jv', 'final_tax_expense',
                'other_non_operating_income', 'other_non_operating_expense'
            ];
            $toDrop = array_filter($cols, fn($c) => Schema::hasColumn('emiten_financials', $c));
            if (!empty($toDrop)) {
                $table->dropColumn($toDrop);
            }
        });
    }
};
