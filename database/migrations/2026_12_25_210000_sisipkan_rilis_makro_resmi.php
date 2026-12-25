<?php

use App\Services\Makro\Simpanan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Hanya menambah baris yang belum ada di macro_series. Angka yang sudah diisi di Admin tidak disentuh. */
return new class extends Migration
{
    public function up(): void
    {
        // Tes lain menghitung isi tabel dari nol, jadi di sana tabelnya dibiarkan kosong.
        if (! app()->runningUnitTests() && Schema::hasTable('macro_series')) {
            Simpanan::sisipkanRilis();
        }
    }

    public function down(): void
    {
        // Tidak ada yang dihapus: baris ini data rilis resmi dan bisa diubah lewat Admin, Data Makro.
    }
};
