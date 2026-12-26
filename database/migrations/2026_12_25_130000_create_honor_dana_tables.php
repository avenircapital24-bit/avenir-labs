<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dana pembaca bulanan (pedoman v1.3), pengganti honor pembaca menurut peringkat.
 * - honor_setelan    : satu baris, berlaku buat semua mitra. Bulan mulainya kosong sampai admin mengisinya.
 * - honor_dana       : satu baris per bulan. Nominal kosong berarti bulan itu tidak ada honor pembaca. Setelah ditutup, angkanya tidak berubah lagi.
 * - honor_dana_bagi  : bagian satu tulisan di satu bulan. Honornya kosong selama bulannya masih jalan, dan barisnya cuma ada kalau admin mengoreksi jumlah pembacanya.
 *
 * Seperti tabel honor yang lain, tidak memakai foreign key ke users, research, dan articles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('honor_setelan', function (Blueprint $table) {
            $table->id();
            $table->char('mulai', 7)->nullable(); // 2027-01, selalu dihitung dari tanggal 1
            $table->unsignedTinyInteger('porsi_riset')->default(50); // persen dana buat riset, sisanya buat artikel
            $table->unsignedTinyInteger('batas_tulisan')->default(20); // paling banyak persen dana jenisnya buat satu tulisan
            $table->unsignedTinyInteger('persen_usulan')->default(10); // usulan dana = persen ini dari pendapatan langganan bulan sebelumnya
            // Tamu dianggap mesin kalau membuka sebanyak ini tulisan berbeda dalam menit sekian
            $table->unsignedSmallInteger('mesin_tulisan')->default(10);
            $table->unsignedSmallInteger('mesin_menit')->default(10);
            $table->timestamps();
        });
        DB::table('honor_setelan')->insert(['created_at' => now(), 'updated_at' => now()]);

        Schema::create('honor_dana', function (Blueprint $table) {
            $table->id();
            $table->char('periode', 7)->unique();
            $table->unsignedBigInteger('nominal')->nullable();
            $table->unsignedTinyInteger('porsi_riset')->nullable(); // setelan yang dipakai waktu ditutup
            $table->unsignedTinyInteger('batas_tulisan')->nullable();
            foreach (['r', 'a'] as $j) {
                $table->unsignedBigInteger("masuk_$j")->default(0); // sisa dari bulan sebelumnya
                $table->unsignedBigInteger("dibagi_$j")->default(0);
                $table->unsignedBigInteger("sisa_$j")->default(0); // pindah ke bulan berikutnya
                $table->unsignedInteger("pembaca_$j")->default(0);
            }
            $table->dateTime('ditutup_at')->nullable();
            $table->char('oleh', 36)->nullable();
            $table->timestamps();
        });

        Schema::create('honor_dana_bagi', function (Blueprint $table) {
            $table->id();
            $table->char('periode', 7);
            $table->char('jenis', 1);
            $table->unsignedBigInteger('tulisan_id');
            $table->char('user_id', 36);
            $table->string('nama_mitra');
            $table->string('judul');
            $table->unsignedInteger('pembaca')->nullable(); // hitungan sistem, dikunci waktu bulannya ditutup
            $table->unsignedInteger('pembaca_link')->nullable();
            $table->unsignedInteger('koreksi')->nullable(); // dipakai menggantikan hitungan sistem
            $table->json('tanda')->nullable();
            $table->unsignedBigInteger('honor')->nullable();
            $table->foreignId('batch_id')->nullable()->constrained('honor_batch');
            $table->timestamps();
            $table->unique(['periode', 'jenis', 'tulisan_id']);
            $table->index(['user_id', 'jenis']);
        });

        Schema::table('honor_batch', function (Blueprint $table) {
            $table->unsignedBigInteger('dana')->default(0); // bagian dari total yang berasal dari dana pembaca
        });

        // Aturan v1.2 yang belum berlaku jadi v1.3: cuma honor mutu, dan artikel di bawah 60 tetap Rp10.000. Tanggal mulainya sekarang ikut bulan mulai dana pembaca.
        foreach (DB::table('honor_aturan')->where('pembaca_maks', '>', 0)->where(fn ($q) => $q->whereNull('berlaku_mulai')->orWhere('berlaku_mulai', '>', now()))->get() as $a) {
            $tarif = array_map(fn ($p) => ['min' => $p['min'], 'honor' => max((int) $a->minimal, (int) $p['honor'])], json_decode($a->tarif, true));
            DB::table('honor_aturan')->where('id', $a->id)->update(['pembaca_maks' => 0, 'skor_peringkat' => null, 'tarif' => json_encode($tarif), 'berlaku_mulai' => null, 'alasan' => 'Pedoman v1.3, 25 Desember 2026', 'updated_at' => now()]);
            DB::table('honor_catatan')->insert(['objek' => 'aturan', 'objek_id' => $a->id, 'aksi' => 'aturan', 'alasan' => 'Honor pembaca menurut peringkat diganti dana pembaca bulanan', 'sebelum' => json_encode($a), 'sesudah' => json_encode(DB::table('honor_aturan')->find($a->id)), 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('honor_batch', fn (Blueprint $table) => $table->dropColumn('dana'));
        foreach (['honor_dana_bagi', 'honor_dana', 'honor_setelan'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
