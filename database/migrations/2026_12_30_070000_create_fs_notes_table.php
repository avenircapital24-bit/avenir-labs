<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan laporan keuangan dari xlsx yang sama dengan fs_filings: pendapatan menurut jenis, sumber, dan pihak, beban pokok, pendapatan dan beban bunga.
 * Satu baris per laporan, juga kalau catatannya kosong, supaya kelihatan filenya sudah diperiksa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fs_notes')) {
            return;
        }
        Schema::create('fs_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filing_id')->unique()->constrained('fs_filings')->cascadeOnDelete();
            // {jenis: {lembar, berjalan: [[baris, label, nama, angka]], pembanding: [...]}}. Semua angka di tabel ini seperti tertulis di file, dikali fs_filings.raw_scale.
            $table->json('isi');
            $table->json('daftar_lembar');
            $table->string('hasil', 32); // cocok | jumlahnya beda | lembar kosong | tidak ada lembarnya | pendapatan tidak ada
            $table->string('lembar_rincian', 16)->nullable();
            $table->unsignedSmallInteger('jumlah_jenis')->default(0);
            $table->json('rincian'); // [{nama, nilai}] pendapatan per jenis yang dipakai
            $table->decimal('total', 30, 2)->nullable();
            $table->decimal('pendapatan', 30, 2)->nullable();
            $table->timestamp('dibaca_pada')->nullable();
            $table->index('hasil');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fs_notes');
    }
};
