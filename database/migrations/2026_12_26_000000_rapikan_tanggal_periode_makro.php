<?php

use App\Services\Makro\Simpanan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** Angka bulanan dan kuartalan yang tersimpan di tanggal rilis dipindah ke akhir periodenya. Nilainya tidak berubah, tanggal semulanya ditulis di catatan. */
return new class extends Migration
{
    public function up(): void
    {
        // Tes lain menghitung isi tabel dari nol, jadi di sana tabelnya dibiarkan kosong.
        if (! app()->runningUnitTests() && Schema::hasTable('macro_series')) {
            Simpanan::rapikanTanggal();
            Simpanan::sisipkanIndeks();
        }
    }

    public function down(): void
    {
        // Tidak ada yang dihapus: tanggal semula ada di catatan tiap baris yang dipindah.
    }
};
