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

            $uploads = DB::table('financial_ratio_uploads')->get();
            $quarterMap = [
                'I' => 'Q1',
                'II' => 'Q2',
                'III' => 'Q3',
                'IV' => 'Q4',
                'TAHUNAN' => 'Q4',
            ];

            $exactExcelKeys = [];
            foreach ($uploads as $u) {
                $fn = $u->filename;
                if (preg_match("/FinancialStatement-(\d{4})-([A-Z]+)-([A-Z0-9]+)\.xlsx/i", $fn, $m)) {
                    $yr = (int)$m[1];
                    $qStr = strtoupper($m[2]);
                    $tk = strtoupper($m[3]);
                    $q = $quarterMap[$qStr] ?? $qStr;
                    $exactExcelKeys["{$tk}_{$yr}_{$q}"] = true;
                    if ($q === 'Q4') {
                        $exactExcelKeys["{$tk}_{$yr}_FY"] = true;
                    }
                }
            }

            $rows = DB::table('emiten_financials')->get(['id', 'kode', 'year', 'quarter', 'period']);
            $excelIds = [];

            foreach ($rows as $r) {
                $q = $r->quarter ?: $r->period;
                $key = "{$r->kode}_{$r->year}_{$q}";
                if (isset($exactExcelKeys[$key]) && $r->year >= 2022) {
                    $excelIds[] = $r->id;
                }
            }

            if (!empty($excelIds)) {
                DB::table('emiten_financials')->whereIn('id', $excelIds)->update(['data_source' => 'excel']);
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
