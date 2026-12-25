<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Honor mitra menurut Pedoman Penilaian dan Honorarium Mitra Riset v1.1 (4 November 2026), ditambah aturan artikel dan honor pembaca dari pemilik (25 Desember 2026).
 * - honor_aturan  : ambang dan tarif per jenis tulisan. Tiap perubahan jadi baris baru, supaya tulisan lama tetap memakai aturan waktu diterima.
 * - honor_nilai   : nilai satu laporan riset atau artikel. Honor mutu dikunci waktu disetujui, honor pembaca dan totalnya beberapa hari setelah tayang.
 * - honor_batch   : satu pencairan untuk satu mitra di satu bulan. Uangnya ditransfer orang, di sini cuma dicatat.
 * - honor_kode    : kode pendek tiap mitra buat link yang dia bagikan. Catatan tayangan cuma ditambah tanda ya atau tidak, tanpa data pembaca baru.
 * - honor_catatan : siapa mengubah apa dan alasannya. Cuma ditambah, tidak pernah diubah.
 *
 * Tidak memakai foreign key ke users, research, dan articles: catatan honor harus tetap ada walaupun akun atau tulisannya dihapus.
 * Tabel pool lama (pool_config, pool_approvals, partner_payouts) tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('honor_aturan', function (Blueprint $table) {
            $table->id();
            $table->char('jenis', 1); // r = riset, a = artikel
            $table->unsignedSmallInteger('ambang');
            $table->json('tarif'); // [{min, honor}], dari nilai tertinggi
            $table->unsignedInteger('khusus')->nullable();
            $table->unsignedInteger('pembaca_maks')->default(0); // honor pembaca buat peringkat 1, 0 berarti honornya cuma dari mutu
            $table->unsignedInteger('minimal')->default(0); // total paling rendah buat tulisan yang diterima
            $table->unsignedSmallInteger('hari')->default(14); // pembaca dihitung selama ini sejak tayang
            $table->unsignedSmallInteger('jendela')->default(90); // dibandingkan dengan tulisan mitra sejenis dalam rentang ini
            $table->unsignedSmallInteger('patokan')->default(1); // pembanding paling kecil, supaya tulisan teratas yang pembacanya sedikit tidak dapat penuh
            $table->boolean('usulan')->default(false);
            $table->dateTime('berlaku_mulai')->nullable(); // kosong berarti belum berlaku, menunggu mitra diberi tahu
            $table->string('alasan', 500)->nullable();
            $table->char('oleh', 36)->nullable();
            $table->timestamps();
            $table->index(['jenis', 'berlaku_mulai']);
        });

        Schema::create('honor_batch', function (Blueprint $table) {
            $table->id();
            $table->char('jenis', 1);
            $table->char('user_id', 36);
            $table->string('nama_mitra');
            $table->char('periode', 7); // 2026-12
            $table->unsignedSmallInteger('ambang');
            $table->unsignedSmallInteger('jumlah');
            $table->unsignedBigInteger('total');
            $table->date('target_transfer');
            $table->string('status', 10)->default('siap'); // siap, dibayar
            $table->char('ditutup_oleh', 36)->nullable();
            $table->date('tanggal_transfer')->nullable();
            $table->string('bukti_path')->nullable();
            $table->string('bukti_ref', 200)->nullable();
            $table->char('dibayar_oleh', 36)->nullable();
            $table->timestamps();
            $table->unique(['jenis', 'user_id', 'periode']);
        });

        Schema::create('honor_nilai', function (Blueprint $table) {
            $table->id();
            $table->char('jenis', 1);
            $table->unsignedBigInteger('tulisan_id');
            $table->char('user_id', 36);
            $table->string('nama_mitra');
            $table->string('judul');
            $table->dateTime('diterima_at');
            $table->foreignId('aturan_id')->constrained('honor_aturan');
            $table->boolean('khusus')->default(false);
            $table->string('khusus_catatan', 500)->nullable();
            foreach (['akurasi', 'analisis', 'originalitas', 'penyajian', 'kualitas'] as $k) {
                $table->unsignedTinyInteger($k)->nullable();
            }
            $table->json('gate')->nullable();
            $table->text('kekuatan')->nullable();
            $table->text('perbaikan')->nullable();
            $table->text('catatan')->nullable();
            $table->unsignedTinyInteger('putaran')->default(0);
            $table->boolean('perbaikan_final')->default(false);
            $table->string('status', 10)->default('baru'); // baru, dinilai, revisi, disetujui, ditolak
            $table->char('dinilai_oleh', 36)->nullable();
            $table->dateTime('dinilai_at')->nullable();
            $table->char('disetujui_oleh', 36)->nullable();
            $table->dateTime('disetujui_at')->nullable();
            $table->string('versi_path')->nullable();
            $table->char('versi_sha', 64)->nullable();
            $table->dateTime('terbit_at')->nullable();
            $table->string('url', 500)->nullable();
            $table->unsignedInteger('honor_mutu')->nullable();
            $table->unsignedInteger('pembaca')->nullable();
            $table->unsignedInteger('pembaca_link')->nullable();
            $table->unsignedInteger('pembaca_koreksi')->nullable();
            $table->unsignedInteger('pembaca_teratas')->nullable();
            $table->unsignedSmallInteger('peringkat')->nullable();
            $table->unsignedSmallInteger('peserta')->nullable();
            $table->unsignedTinyInteger('skor_pembaca')->nullable();
            $table->unsignedInteger('honor_pembaca')->nullable();
            $table->json('tanda')->nullable(); // hal janggal di pembacanya, buat dilihat editor
            $table->unsignedInteger('honor')->nullable();
            $table->dateTime('final_at')->nullable()->index();
            $table->foreignId('batch_id')->nullable()->constrained('honor_batch');
            $table->timestamps();
            $table->unique(['jenis', 'tulisan_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('honor_catatan', function (Blueprint $table) {
            $table->id();
            $table->string('objek', 10); // nilai, batch, aturan
            $table->unsignedBigInteger('objek_id');
            $table->string('aksi', 30);
            $table->text('alasan')->nullable();
            $table->json('sebelum')->nullable();
            $table->json('sesudah')->nullable();
            $table->char('oleh', 36)->nullable();
            $table->string('nama_oleh')->nullable();
            $table->dateTime('created_at');
            $table->index(['objek', 'objek_id']);
        });

        Schema::create('honor_kode', function (Blueprint $table) {
            $table->char('user_id', 36)->primary();
            $table->string('kode', 12)->unique();
            $table->timestamps();
        });
        foreach (['article_view_logs', 'research_view_logs'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->boolean('lewat_link')->default(false));
        }

        $pita = fn (array $t) => json_encode(collect($t)->map(fn ($honor, $min) => ['min' => $min, 'honor' => $honor])->values());
        $simpan = fn (array $o) => DB::table('honor_aturan')->insert($o + ['created_at' => now(), 'updated_at' => now()]);
        $simpan(['jenis' => 'r', 'ambang' => 3, 'tarif' => $pita([90 => 150000, 80 => 140000, 70 => 130000, 60 => 115000]), 'khusus' => 100000, 'berlaku_mulai' => '2026-11-04 00:00:00', 'alasan' => 'Pedoman v1.1, 4 November 2026']);
        // Pilihan pemilik, 25 Desember 2026: honor mutu ditambah honor pembaca. Pembagian per nilai, patokan, hari, dan jendelanya masih usulan.
        // Belum berlaku sampai admin mengisi tanggal mulainya, karena mitra harus diberi tahu sebelum pekerjaannya dimulai. Sebelum itu riset memakai v1.1, dan artikel belum punya aturan honor.
        $baru = ['usulan' => true, 'berlaku_mulai' => null];
        $simpan($baru + ['jenis' => 'r', 'ambang' => 3, 'tarif' => $pita([90 => 100000, 80 => 90000, 70 => 80000, 60 => 70000]), 'khusus' => 100000, 'pembaca_maks' => 50000, 'patokan' => 25, 'alasan' => 'Hybrid mutu dan pembaca dari pemilik, 25 Desember 2026']);
        $simpan($baru + ['jenis' => 'a', 'ambang' => 10, 'tarif' => $pita([90 => 25000, 80 => 20000, 70 => 15000, 60 => 10000, 0 => 5000]), 'pembaca_maks' => 25000, 'minimal' => 10000, 'patokan' => 15, 'alasan' => 'Artikel mulai 10 tulisan, Rp10.000 sampai Rp50.000, dari pemilik, 25 Desember 2026']);
    }

    public function down(): void
    {
        foreach (['article_view_logs', 'research_view_logs'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->dropColumn('lewat_link'));
        }
        foreach (['honor_kode', 'honor_catatan', 'honor_nilai', 'honor_batch', 'honor_aturan'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
