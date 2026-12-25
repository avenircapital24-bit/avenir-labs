<?php

use App\Services\Makro\Simpanan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Tanggal rilis 2027 yang bukan dari kalender BPS ditandai perkiraan. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('macro_calendar')) {
            Simpanan::tandaiPerkiraan();
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: tandanya tetap benar dan bisa diganti lewat Admin, Data Makro.
    }
};
