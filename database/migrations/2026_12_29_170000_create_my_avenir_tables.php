<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** My Avenir. Setiap baris punya pemiliknya sendiri (user_id), dan akun yang dihapus membawa semua isinya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agen', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete(); // satu akun satu agent
            $table->string('status', 10)->default('aktif'); // aktif, jeda
            $table->timestamps();
        });

        Schema::create('agen_misi', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('kode', 10);
            $table->string('tujuan', 300);
            $table->json('pemicu'); // [{jenis, nilai}]
            $table->string('status', 12)->default('usulan'); // usulan, berjalan, jeda, dihentikan
            $table->timestamp('dikonfirmasi_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('agen_tesis', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('kode', 10);
            $table->unsignedInteger('versi')->default(0); // versi yang berlaku
            $table->timestamps();
            $table->unique(['user_id', 'kode']);
        });

        // Cuma bertambah. Versi lama tidak pernah ditimpa.
        Schema::create('agen_tesis_versi', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tesis_id')->constrained('agen_tesis')->cascadeOnDelete();
            $table->unsignedInteger('versi');
            $table->json('isi'); // ringkas, asumsi, risiko, batal
            $table->string('alasan', 300);
            $table->unsignedBigInteger('kejadian_id')->nullable(); // kejadian yang membuatnya direvisi
            $table->timestamp('created_at');
            $table->unique(['tesis_id', 'versi']);
        });

        // Catatan kerja agent, juga cuma bertambah. Kunci mencegah kejadian yang sama dicatat dua kali.
        Schema::create('agen_kejadian', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('misi_id')->nullable()->constrained('agen_misi')->nullOnDelete();
            $table->string('jenis', 30);
            $table->string('judul', 200);
            $table->json('rincian')->nullable();
            $table->boolean('alert')->default(false);
            $table->char('kunci', 64)->nullable();
            $table->timestamp('dibaca_at')->nullable();
            $table->timestamp('created_at');
            $table->unique(['user_id', 'kunci']);
            $table->index(['user_id', 'id']);
        });

        Schema::create('agen_pesan', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('misi_id')->nullable()->constrained('agen_misi')->nullOnDelete();
            $table->string('peran', 10); // pengguna, agen
            $table->text('isi');
            $table->json('lampiran')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['agen_pesan', 'agen_kejadian', 'agen_tesis_versi', 'agen_tesis', 'agen_misi', 'agen'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
