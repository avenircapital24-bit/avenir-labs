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
        Schema::table('master_stocks', function (Blueprint $table) {
            if (!Schema::hasColumn('master_stocks', 'avg_eps')) {
                $table->decimal('avg_eps', 15, 4)->nullable()->after('roe');
            }
            if (!Schema::hasColumn('master_stocks', 'avg_bvps')) {
                $table->decimal('avg_bvps', 15, 4)->nullable()->after('avg_eps');
            }
            if (!Schema::hasColumn('master_stocks', 'avg_per')) {
                $table->decimal('avg_per', 15, 4)->nullable()->after('avg_bvps');
            }
            if (!Schema::hasColumn('master_stocks', 'avg_pbv')) {
                $table->decimal('avg_pbv', 15, 4)->nullable()->after('avg_per');
            }
            if (!Schema::hasColumn('master_stocks', 'avg_der')) {
                $table->decimal('avg_der', 15, 4)->nullable()->after('avg_pbv');
            }
        });

        if (!Schema::hasTable('industry_financial_ratios')) {
            Schema::create('industry_financial_ratios', function (Blueprint $table) {
                $table->string('sector', 255)->primary();
                $table->decimal('avg_eps', 15, 4)->nullable();
                $table->decimal('avg_bvps', 15, 4)->nullable();
                $table->decimal('avg_per', 15, 4)->nullable();
                $table->decimal('avg_pbv', 15, 4)->nullable();
                $table->decimal('avg_der', 15, 4)->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('master_stocks', function (Blueprint $table) {
            $cols = ['avg_eps', 'avg_bvps', 'avg_per', 'avg_pbv', 'avg_der'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('master_stocks', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('industry_financial_ratios');
    }
};
