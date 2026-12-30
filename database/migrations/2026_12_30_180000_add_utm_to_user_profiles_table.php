<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Asal iklan waktu mendaftar. Dipakai saat bukti bayar dikirim dari browser yang berbeda dengan browser iklannya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 150)->nullable()->index('up_utm_campaign_idx');
        });
    }

    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropIndex('up_utm_campaign_idx');
            $table->dropColumn(['utm_source', 'utm_medium', 'utm_campaign']);
        });
    }
};
