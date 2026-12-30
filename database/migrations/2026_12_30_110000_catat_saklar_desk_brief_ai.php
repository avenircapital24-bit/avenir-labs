<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Narasi AI Desk Brief sekarang punya saklar yang mati dari awal, karena briefnya langsung terbit.
 * Situs yang kuncinya sudah terisi sebelum saklar ini ada tetap berjalan seperti biasa, jadi di sana dicatat menyala.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ada = filled(DB::table('settings')->where('key', 'openrouter_api_key')->value('value')) || filled(config('services.openrouter.api_key'));
        if ($ada) {
            DB::table('settings')->insertOrIgnore(['key' => 'ai_fitur', 'value' => json_encode(['desk_brief' => ['nyala' => true]]), 'type' => 'json', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'ai_fitur')->delete();
    }
};
