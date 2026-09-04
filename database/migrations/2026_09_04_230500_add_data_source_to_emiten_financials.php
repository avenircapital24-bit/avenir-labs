<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('emiten_financials', 'data_source')) {
            Schema::table('emiten_financials', function (Blueprint $table) {
                $table->string('data_source')->default('excel')->after('validation_status');
            });

            // Backfill data_source: first set all to 'api'
            DB::table('emiten_financials')->update(['data_source' => 'api']);

            // Set 'excel' for tickers that exist in financial_ratio_uploads
            $ratioFiles = DB::table('financial_ratio_uploads')->pluck('filename')->toArray();
            $uploadedTickers = [];
            foreach ($ratioFiles as $fn) {
                if (preg_match("/FinancialStatement-[\d]+-[IVX]+-([A-Z0-9]+)\.xlsx/i", $fn, $m)) {
                    $uploadedTickers[strtoupper($m[1])] = true;
                }
            }

            if (!empty($uploadedTickers)) {
                DB::table('emiten_financials')
                    ->whereIn('kode', array_keys($uploadedTickers))
                    ->update(['data_source' => 'excel']);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('emiten_financials', 'data_source')) {
            Schema::table('emiten_financials', function (Blueprint $table) {
                $table->dropColumn('data_source');
            });
        }
    }
};
