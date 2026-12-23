<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Tabel kosong (instalasi baru, tes SQLite) tidak punya baris yang perlu diperbaiki.
        if (!DB::table('stock_prices')->exists()) {
            return;
        }

        DB::statement("
            UPDATE stock_prices 
            SET open = CASE WHEN open > 0 THEN open WHEN last_price > 0 THEN last_price ELSE close END,
                high = CASE WHEN high > 0 THEN GREATEST(high, close, CASE WHEN open > 0 THEN open WHEN last_price > 0 THEN last_price ELSE close END) ELSE GREATEST(close, CASE WHEN open > 0 THEN open WHEN last_price > 0 THEN last_price ELSE close END) END,
                low = CASE WHEN low > 0 AND low <= LEAST(close, CASE WHEN open > 0 THEN open WHEN last_price > 0 THEN last_price ELSE close END) THEN low ELSE LEAST(close, CASE WHEN open > 0 THEN open WHEN last_price > 0 THEN last_price ELSE close END) END
            WHERE open <= 0 OR high <= 0 OR low <= 0 OR high < open OR high < close OR low > open OR low > close
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No reverse operation needed for data sanitization
    }
};
