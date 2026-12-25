<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Usulan nilai dari AI. Disimpan terpisah dari nilai editor, jadi keduanya bisa dibandingkan dan AI tidak pernah menimpa apa pun. Isi naskahnya tidak ikut disimpan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('honor_usulan_ai', function (Blueprint $table) {
            $table->id();
            $table->char('jenis', 1);
            $table->unsignedBigInteger('tulisan_id');
            $table->char('naskah_sha', 64); // sidik jari teks yang dibaca, supaya naskah yang sama tidak dinilai dan dibayar dua kali
            $table->string('status', 10); // jalan, selesai, gagal
            $table->json('hasil')->nullable();
            $table->string('gagal', 300)->nullable();
            $table->string('penyedia', 40)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('versi_prompt', 20);
            $table->unsignedInteger('token')->default(0);
            $table->char('oleh', 36)->nullable();
            $table->timestamps();
            $table->index(['jenis', 'tulisan_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('honor_usulan_ai');
    }
};
