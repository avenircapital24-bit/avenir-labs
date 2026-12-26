<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('chart_drawings', 'indicators')) {
            return;
        }

        Schema::table('chart_drawings', function (Blueprint $table) {
            $table->json('indicators')->nullable()->after('drawings');
        });
    }

    public function down(): void
    {
        Schema::table('chart_drawings', function (Blueprint $table) {
            $table->dropColumn('indicators');
        });
    }
};
