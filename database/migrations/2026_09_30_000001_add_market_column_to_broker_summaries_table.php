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
        if (Schema::hasTable('broker_summaries')) {
            Schema::table('broker_summaries', function (Blueprint $table) {
                if (!Schema::hasColumn('broker_summaries', 'market')) {
                    $table->string('market', 10)->default('RG')->after('broker_code')->index();
                }
            });

            // Drop existing unique index if present and create updated unique index with market column
            try {
                Schema::table('broker_summaries', function (Blueprint $table) {
                    $table->dropUnique('broker_summaries_kode_date_broker_code_unique');
                });
            } catch (\Throwable $e) {
                // Ignore if constraint name varies
            }

            try {
                Schema::table('broker_summaries', function (Blueprint $table) {
                    $table->unique(['kode', 'date', 'broker_code', 'market'], 'broker_summaries_unique_composite');
                });
            } catch (\Throwable $e) {
                // Index might already exist
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('broker_summaries')) {
            try {
                Schema::table('broker_summaries', function (Blueprint $table) {
                    $table->dropUnique('broker_summaries_unique_composite');
                });
            } catch (\Throwable $e) {}

            Schema::table('broker_summaries', function (Blueprint $table) {
                if (Schema::hasColumn('broker_summaries', 'market')) {
                    $table->dropColumn('market');
                }
                $table->unique(['kode', 'date', 'broker_code'], 'broker_summaries_kode_date_broker_code_unique');
            });
        }
    }
};
