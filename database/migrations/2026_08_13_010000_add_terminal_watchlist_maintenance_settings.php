<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Tambah key maintenance untuk Avenir Terminal dan Watchlist.
     */
    public function up(): void
    {
        $keys = [
            'maint_terminal',
            'maint_watchlist',
        ];

        foreach ($keys as $key) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                ['value' => '0', 'type' => 'boolean', 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('settings')->whereIn('key', ['maint_terminal', 'maint_watchlist'])->delete();
    }
};
