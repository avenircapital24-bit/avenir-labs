<?php

use App\Services\Makro\Simpanan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Angka makro global sampai 24 Desember 2026, dibaca di penerbitnya. Hanya menambah yang belum ada. */
return new class extends Migration
{
    public function up(): void
    {
        // Tes lain menghitung isi tabel dari nol, jadi di sana tabelnya dibiarkan kosong.
        if (! app()->runningUnitTests() && Schema::hasTable('macro_series')) {
            Simpanan::sisipkanInternasional();
        }
    }

    public function down(): void
    {
        // Tidak ada yang dihapus: baris ini data rilis resmi dan bisa diubah lewat Admin, Data Makro.
    }
};
