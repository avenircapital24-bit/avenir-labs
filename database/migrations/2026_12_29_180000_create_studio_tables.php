<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Training Studio My Avenir, internal saja. Kecuali kasus dan peran, semua tabelnya cuma bertambah.
 * Akun yang dihapus tidak membawa catatannya, supaya riwayat ujinya tetap utuh.
 * Seperti migrasi My Avenir, bagian yang sudah ada dilewati, jadi aman dilanjutkan sesudah berhenti di tengah.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Satu orang satu peran di Studio, terpisah dari peran situs
        $this->tabel('studio_peran', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id');
            $table->string('peran', 10); // analis, reviewer
            $table->timestamps();
        }, unik: [['user_id']], asing: ['user_id' => ['users', true]]);

        $this->tabel('studio_kasus', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('nomor', 12);
            $table->string('jenis', 10); // latihan, ujian
            $table->string('kategori', 20);
            $table->string('status', 12)->default('draf'); // draf, diajukan, disetujui
            $table->unsignedInteger('soal_versi')->default(0);
            $table->unsignedInteger('kunci_versi')->default(0);
            $table->foreignUuid('pembuat_id')->nullable();
            $table->timestamps();
        }, unik: [['nomor']], asing: ['pembuat_id' => ['users', false]]);

        // Versi soal, rubrik, dan nilai. Kunci jawaban sengaja tidak di sini.
        $this->tabel('studio_versi', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 10); // soal, rubrik, nilai
            $table->string('induk', 26); // id kasus, id hasil, atau "rubrik"
            $table->unsignedInteger('versi');
            $table->json('isi');
            $table->char('sidik', 64);
            $table->foreignUuid('oleh')->nullable();
            $table->timestamp('created_at')->useCurrent();
        }, unik: [['jenis', 'induk', 'versi']], asing: ['oleh' => ['users', false]]);

        // Tabel tersendiri supaya mesin uji tidak pernah perlu menyentuhnya
        $this->tabel('studio_kunci', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('kasus_id');
            $table->unsignedInteger('versi');
            $table->json('isi');
            $table->foreignUuid('oleh')->nullable();
            $table->timestamp('created_at')->useCurrent();
        }, unik: [['kasus_id', 'versi']], asing: ['kasus_id' => ['studio_kasus', true], 'oleh' => ['users', false]]);

        $this->tabel('studio_hasil', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('kasus_id');
            $table->string('putaran', 26); // satu kali uji ulang memakai satu nomor putaran
            $table->unsignedInteger('soal_versi');
            $table->unsignedInteger('kunci_versi');
            $table->unsignedInteger('rubrik_versi');
            $table->string('agen_versi', 40);
            $table->char('data_sidik', 64);
            $table->json('jawaban');
            $table->json('periksa'); // hasil pemeriksa otomatis
            $table->foreignUuid('oleh')->nullable();
            $table->timestamp('created_at')->useCurrent();
        }, indeks: [['kasus_id', 'id'], ['putaran']], asing: ['kasus_id' => ['studio_kasus', true], 'oleh' => ['users', false]]);

        // Putusan untuk satu versi kasus atau satu versi nilai. Satu versi cuma bisa diputus sekali.
        $this->tabel('studio_putusan', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 10); // kasus, nilai
            $table->string('induk', 26);
            $table->string('versi', 24); // kasus: "soal.kunci", nilai: versi nilainya
            $table->boolean('setuju');
            $table->string('catatan', 500)->nullable();
            $table->foreignUuid('oleh')->nullable();
            $table->timestamp('created_at')->useCurrent();
        }, unik: [['jenis', 'induk', 'versi']], asing: ['oleh' => ['users', false]]);

        // Siapa membuka atau mengubah apa, termasuk yang ditolak
        $this->tabel('studio_catatan', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->nullable();
            $table->string('peran', 10)->nullable();
            $table->string('aksi', 40);
            $table->string('sasaran', 60)->nullable();
            $table->boolean('boleh');
            $table->timestamp('created_at')->useCurrent();
        }, indeks: [['user_id', 'aksi']], asing: ['user_id' => ['users', false]]);
    }

    public function down(): void
    {
        foreach (['studio_catatan', 'studio_putusan', 'studio_hasil', 'studio_kunci', 'studio_versi', 'studio_kasus', 'studio_peran'] as $t) {
            Schema::dropIfExists($t);
        }
    }

    /** @param  array<string, array{string, bool}>  $asing  kolom => [tabel induk, ikut terhapus] */
    private function tabel(string $nama, Closure $kolom, array $unik = [], array $indeks = [], array $asing = []): void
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
        $punya = array_merge(...array_column(Schema::getForeignKeys($nama), 'columns') ?: [[]]);
        foreach (array_diff_key($asing, array_flip($punya)) as $k => [$induk, $ikut]) {
            Schema::table($nama, function (Blueprint $t) use ($k, $induk, $ikut) {
                $f = $t->foreign($k)->references('id')->on($induk);
                $ikut ? $f->cascadeOnDelete() : $f->nullOnDelete();
            });
        }
    }
};
