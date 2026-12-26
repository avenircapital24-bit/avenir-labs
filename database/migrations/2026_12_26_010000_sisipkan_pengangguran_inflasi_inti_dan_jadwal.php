<?php

use App\Services\Makro\Simpanan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Pengangguran, inflasi inti, harga harian WTI, dan jadwal rilis BPS berikutnya, yang ikut hilang waktu Dashboard Makro diseragamkan. Hanya menambah yang belum ada. */
return new class extends Migration
{
    public function up(): void
    {
        // Tes lain menghitung isi tabel dari nol, jadi di sana tabelnya dibiarkan kosong.
        if (! app()->runningUnitTests() && Schema::hasTable('macro_series') && Schema::hasTable('macro_calendar')) {
            Simpanan::sisipkanPelengkap();
        }
    }

    public function down(): void
    {
        // Tidak ada yang dihapus: baris ini data rilis resmi dan bisa diubah lewat Admin, Data Makro.
    }
};
