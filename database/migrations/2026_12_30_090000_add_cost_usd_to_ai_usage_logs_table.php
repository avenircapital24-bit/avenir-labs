<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Biaya satu pertanyaan ke AI My Avenir. Baris lama dan fitur lain tetap kosong. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ai_usage_logs', 'cost_usd')) {
            Schema::table('ai_usage_logs', fn (Blueprint $t) => $t->decimal('cost_usd', 10, 6)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ai_usage_logs', 'cost_usd')) {
            Schema::table('ai_usage_logs', fn (Blueprint $t) => $t->dropColumn('cost_usd'));
        }
    }
};
