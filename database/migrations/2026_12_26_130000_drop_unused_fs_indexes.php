<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dua indeks yang tidak dipakai kueri mana pun, padahal ikut membesar bersama tiap laporan yang masuk.
 * Urutan baris sudah dilayani uniq_fs_sheet_row, dan fakta selalu dicari lewat source_line_id.
 */
return new class extends Migration
{
    private const INDEKS = [
        'fs_source_lines' => ['idx_fs_sheet_order', ['filing_sheet_id', 'source_order']],
        'fs_fact_values' => ['idx_fs_fact_period', ['period_key', 'period_basis']],
    ];

    public function up(): void
    {
        foreach (self::INDEKS as $tabel => [$nama]) {
            if (Schema::hasTable($tabel) && Schema::hasIndex($tabel, $nama)) {
                Schema::table($tabel, fn (Blueprint $t) => $t->dropIndex($nama));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEKS as $tabel => [$nama, $kolom]) {
            if (Schema::hasTable($tabel) && !Schema::hasIndex($tabel, $nama)) {
                Schema::table($tabel, fn (Blueprint $t) => $t->index($kolom, $nama));
            }
        }
    }
};
