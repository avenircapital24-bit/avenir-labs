<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proyeksi harga dari agent AI dan penilaiannya.
 * Baris proyeksi yang sudah selesai tidak pernah diubah. Hasil penilaiannya disimpan di tabel terpisah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proyeksi_harga', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 20);
            $table->date('tanggal'); // sesi bursa terakhir yang datanya dipakai
            $table->string('status', 10); // jalan, selesai, ditolak (jawaban AI tidak lolos pemeriksaan), gagal (layanannya tidak menjawab)
            $table->unsignedTinyInteger('percobaan')->default(1);
            $table->json('masukan'); // angka hitungan yang dikirim, dan nomor tulisan yang dipakai
            $table->char('masukan_sha', 64);
            $table->json('hasil')->nullable();
            $table->string('gagal', 300)->nullable();
            $table->string('versi', 20);
            $table->string('model', 100);
            $table->string('model_dipakai', 100)->nullable();
            $table->unsignedInteger('token_masuk')->default(0);
            $table->unsignedInteger('token_keluar')->default(0);
            $table->decimal('biaya_usd', 12, 6)->default(0); // selama berjalan berisi biaya paling tinggi yang mungkin
            $table->char('oleh', 36)->nullable(); // kosong: jadwal harian
            $table->timestamps();
            $table->unique(['kode', 'tanggal']); // satu emiten, satu proyeksi per sesi
            $table->index('created_at');
        });

        Schema::create('proyeksi_harga_nilai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proyeksi_id')->constrained('proyeksi_harga')->cascadeOnDelete();
            $table->unsignedSmallInteger('horizon');
            $table->date('tanggal');
            $table->decimal('harga', 15, 2)->nullable();
            $table->boolean('arah_benar')->nullable();
            $table->boolean('dalam_kisaran')->nullable();
            $table->decimal('meleset_persen', 8, 3)->nullable();
            $table->decimal('patokan_persen', 8, 3)->nullable(); // meleset kalau menebak harganya tetap
            $table->string('dilewati', 100)->nullable();
            $table->timestamps();
            $table->unique(['proyeksi_id', 'horizon']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proyeksi_harga_nilai');
        Schema::dropIfExists('proyeksi_harga');
    }
};
