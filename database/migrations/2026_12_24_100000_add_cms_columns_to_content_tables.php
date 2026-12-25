<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom tambahan untuk editor admin baru. Semuanya boleh kosong, jadi baris lama tidak berubah.
 * - seo_manual   : nama kolom SEO yang ditulis tangan. Kolom lain dibuat otomatis dari tulisannya.
 * - primary_ticker : Emiten Utama artikel seperti yang ditulis di form (juga disambungkan ke tabel article_ticker).
 * - first_published_at : waktu pertama tayang, diisi begitu tulisannya ditarik. Alamat yang pernah tayang tidak ikut berganti.
 * - scheduled_at : waktu tayang riset yang dijadwalkan (tabel research tidak punya published_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['articles', 'research', 'news'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'seo_manual')) {
                Schema::table($table, fn (Blueprint $t) => $t->json('seo_manual')->nullable());
            }
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'first_published_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->dateTime('first_published_at')->nullable());
            }
        }

        if (! Schema::hasColumn('articles', 'primary_ticker')) {
            Schema::table('articles', fn (Blueprint $t) => $t->string('primary_ticker', 60)->nullable());
        }

        if (! Schema::hasColumn('research', 'scheduled_at')) {
            Schema::table('research', fn (Blueprint $t) => $t->dateTime('scheduled_at')->nullable());
        }

        if (! Schema::hasColumn('partners', 'revoked_at')) {
            Schema::table('partners', fn (Blueprint $t) => $t->timestamp('revoked_at')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['articles', 'research', 'news'] as $table) {
            if (Schema::hasColumn($table, 'seo_manual')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('seo_manual'));
            }
            if (Schema::hasColumn($table, 'first_published_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('first_published_at'));
            }
        }
        if (Schema::hasColumn('articles', 'primary_ticker')) {
            Schema::table('articles', fn (Blueprint $t) => $t->dropColumn('primary_ticker'));
        }
        if (Schema::hasColumn('research', 'scheduled_at')) {
            Schema::table('research', fn (Blueprint $t) => $t->dropColumn('scheduled_at'));
        }
        if (Schema::hasColumn('partners', 'revoked_at')) {
            Schema::table('partners', fn (Blueprint $t) => $t->dropColumn('revoked_at'));
        }
    }
};
