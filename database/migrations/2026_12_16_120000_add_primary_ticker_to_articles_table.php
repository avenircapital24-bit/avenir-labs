<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            if (!Schema::hasColumn('articles', 'primary_ticker')) {
                $table->string('primary_ticker', 20)->nullable()->index()->after('category');
            }
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            if (Schema::hasColumn('articles', 'primary_ticker')) {
                $table->dropIndex(['primary_ticker']);
                $table->dropColumn('primary_ticker');
            }
        });
    }
};
