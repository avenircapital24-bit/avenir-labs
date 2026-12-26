<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Antrean file xlsx laporan keuangan yang harus masuk ke tabel fs_*, diisi dan dikerjakan oleh `php artisan fs:isi`. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fs_fill_items')) {
            return;
        }
        Schema::create('fs_fill_items', function (Blueprint $table) {
            $table->id();
            $table->string('sumber', 16); // dokumen | unggahan | drive | r2
            $table->string('kunci', 191); // jalur file, id dokumen, atau alamat Drive
            $table->string('nama_file');
            $table->string('kode', 16)->nullable();
            $table->unsignedInteger('urutan')->default(0); // tahun x 4 + kuartal, yang terbaru dikerjakan dulu
            $table->string('status', 16)->default('menunggu'); // menunggu | selesai | gagal
            $table->unsignedTinyInteger('percobaan')->default(0);
            $table->string('pesan', 500)->nullable();
            $table->timestamps();

            $table->unique(['sumber', 'kunci'], 'uniq_fs_fill_item');
            $table->index(['status', 'urutan'], 'idx_fs_fill_status');
            $table->index(['kode', 'status'], 'idx_fs_fill_kode');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fs_fill_items');
    }
};
