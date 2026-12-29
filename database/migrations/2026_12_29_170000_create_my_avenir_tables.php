<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * My Avenir. Setiap baris punya pemiliknya sendiri (user_id), dan akun yang dihapus membawa semua isinya.
 *
 * MySQL dan MariaDB tidak membatalkan perubahan tabel, jadi migrasi yang berhenti di tengah meninggalkan sebagian tabel.
 * Karena itu tabel, indeks, dan kunci asing dicek satu per satu: yang sudah ada dilewati bersama isinya, yang kurang ditambahkan.
 * created_at tunggal memakai useCurrent: tanpa nilai bawaan, MariaDB dengan explicit_defaults_for_timestamp=OFF menolak tabelnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->tabel('agen', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id');
            $table->string('status', 10)->default('aktif'); // aktif, jeda
            $table->timestamps();
        }, unik: [['user_id']]); // satu akun satu agent

        $this->tabel('agen_misi', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUuid('user_id');
            $table->string('kode', 10);
            $table->string('tujuan', 300);
            $table->json('pemicu'); // [{jenis, nilai}]
            $table->string('status', 12)->default('usulan'); // usulan, berjalan, jeda, dihentikan
            $table->timestamp('dikonfirmasi_at')->nullable();
            $table->timestamps();
        }, indeks: [['user_id', 'status']]);

        $this->tabel('agen_tesis', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUuid('user_id');
            $table->string('kode', 10);
            $table->unsignedInteger('versi')->default(0); // versi yang berlaku
            $table->timestamps();
        }, unik: [['user_id', 'kode']]);

        // Cuma bertambah. Versi lama tidak pernah ditimpa.
        $this->tabel('agen_tesis_versi', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tesis_id');
            $table->unsignedInteger('versi');
            $table->json('isi'); // ringkas, asumsi, risiko, batal
            $table->string('alasan', 300);
            $table->unsignedBigInteger('kejadian_id')->nullable(); // kejadian yang membuatnya direvisi
            $table->timestamp('created_at')->useCurrent();
        }, unik: [['tesis_id', 'versi']]);

        // Catatan kerja agent, juga cuma bertambah. Kunci mencegah kejadian yang sama dicatat dua kali.
        $this->tabel('agen_kejadian', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id');
            $table->foreignUlid('misi_id')->nullable();
            $table->string('jenis', 30);
            $table->string('judul', 200);
            $table->json('rincian')->nullable();
            $table->boolean('alert')->default(false);
            $table->char('kunci', 64)->nullable();
            $table->timestamp('dibaca_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        }, unik: [['user_id', 'kunci']], indeks: [['user_id', 'id']]);

        $this->tabel('agen_pesan', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id');
            $table->foreignUlid('misi_id')->nullable();
            $table->string('peran', 10); // pengguna, agen
            $table->text('isi');
            $table->json('lampiran')->nullable();
            $table->timestamp('created_at')->useCurrent();
        }, indeks: [['user_id', 'id']]);
    }

    public function down(): void
    {
        foreach (['agen_pesan', 'agen_kejadian', 'agen_tesis_versi', 'agen_tesis', 'agen_misi', 'agen'] as $t) {
            Schema::dropIfExists($t);
        }
    }

    private function tabel(string $nama, Closure $kolom, array $unik = [], array $indeks = []): void
    {
        if (! Schema::hasTable($nama)) {
            Schema::create($nama, $kolom);
        }
        foreach ($unik as $k) {
            Schema::hasIndex($nama, $k, 'unique') || Schema::table($nama, fn (Blueprint $t) => $t->unique($k));
        }
        foreach ($indeks as $k) {
            Schema::hasIndex($nama, $k) || Schema::table($nama, fn (Blueprint $t) => $t->index($k));
        }

        // Kunci asing dibaca dari nama kolomnya
        $punya = array_merge(...array_column(Schema::getForeignKeys($nama), 'columns') ?: [[]]);
        foreach (['user_id' => 'users', 'tesis_id' => 'agen_tesis', 'misi_id' => 'agen_misi'] as $k => $induk) {
            if (Schema::hasColumn($nama, $k) && ! in_array($k, $punya, true)) {
                Schema::table($nama, function (Blueprint $t) use ($k, $induk) {
                    $asing = $t->foreign($k)->references('id')->on($induk);
                    $k === 'misi_id' ? $asing->nullOnDelete() : $asing->cascadeOnDelete();
                });
            }
        }
    }
};
