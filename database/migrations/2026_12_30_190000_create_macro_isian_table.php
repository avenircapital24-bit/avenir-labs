<?php

use App\Services\Makro\Simpanan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Riwayat isian Data Makro dari CMS dan MCP: siapa, kapan, sumber, tautan, dan angka yang digantikan. macro_series sendiri tidak diubah. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('macro_isian')) {
            Schema::create('macro_isian', function (Blueprint $t) {
                $t->id();
                $t->char('batch', 26)->index();
                $t->string('jalur', 8); // cms | mcp
                $t->string('series_key', 64);
                $t->date('as_of_date');
                $t->string('periode', 48)->nullable();
                $t->decimal('nilai', 18, 4)->nullable();
                $t->decimal('nilai_lama', 18, 4)->nullable();
                $t->string('sumber', 120);
                $t->string('tautan', 500)->nullable();
                $t->string('oleh', 80);
                $t->char('user_id', 36)->nullable();
                $t->string('ip', 45)->nullable();
                $t->json('sebelum')->nullable(); // catatan Rekam satu kiriman, di baris pertamanya. Dipakai membatalkan isian MCP.
                $t->dateTime('dibatalkan_at')->nullable();
                $t->timestamps();
                $t->index(['series_key', 'as_of_date']);
            });
        }
        // Tes lain menghitung isi tabel dari nol, jadi di sana tabelnya dibiarkan kosong.
        if (! app()->runningUnitTests() && Schema::hasTable('macro_series')) {
            Simpanan::sisipkanPasar();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('macro_isian');
    }
};
