<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sebab permintaan AI yang gagal, dalam kalimat tetap. Baris lama tetap kosong. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ai_usage_logs', 'sebab')) {
            Schema::table('ai_usage_logs', fn (Blueprint $t) => $t->string('sebab', 120)->nullable());
        }
        if (! Schema::hasIndex('ai_usage_logs', 'ai_usage_logs_created_at_index')) {
            Schema::table('ai_usage_logs', fn (Blueprint $t) => $t->index('created_at'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('ai_usage_logs', 'ai_usage_logs_created_at_index')) {
            Schema::table('ai_usage_logs', fn (Blueprint $t) => $t->dropIndex('ai_usage_logs_created_at_index'));
        }
        if (Schema::hasColumn('ai_usage_logs', 'sebab')) {
            Schema::table('ai_usage_logs', fn (Blueprint $t) => $t->dropColumn('sebab'));
        }
    }
};
