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
            if (!Schema::hasColumn('master_stocks', 'eps')) {
                $table->decimal('eps', 15, 4)->nullable()->after('sub_industry');
            }
            if (!Schema::hasColumn('master_stocks', 'book_value')) {
                $table->decimal('book_value', 15, 4)->nullable()->after('eps');
            }
            if (!Schema::hasColumn('master_stocks', 'roe')) {
                $table->decimal('roe', 10, 4)->nullable()->after('book_value');
            }
            if (!Schema::hasColumn('master_stocks', 'fs_date')) {
                $table->string('fs_date', 50)->nullable()->after('roe');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('master_stocks', function (Blueprint $table) {
            $cols = [];
            foreach (['eps', 'book_value', 'roe'] as $col) {
                if (Schema::hasColumn('master_stocks', $col)) {
                    $cols[] = $col;
                }
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
