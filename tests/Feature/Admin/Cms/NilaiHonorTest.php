<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\Article;
use App\Models\Research;
use App\Models\User;
use App\Services\Cms\DasborData;
use App\Services\Honor\AturanHonor;
use App\Services\Honor\HonorMitra;
use App\Services\Honor\RekapHonor;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Honor mitra menurut pedoman v1.1 dan aturan hybrid. Semua nama, tulisan, dan angkanya karangan. */
class NilaiHonorTest extends CmsTestCase
{
    private const AMAN = ['data' => true, 'orisinal' => true, 'sumber' => true, 'material' => true, 'konflik' => true, 'mandiri' => true];

    private User $m;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath($this->folder = sys_get_temp_dir().'/honor-uji-'.getmypid());
        $this->travelTo('2026-12-01 09:00:00');
        $this->m = $this->mitra('Mitra Satu');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->folder);
        parent::tearDown();
    }

    /** Hybrid mulai berlaku sekarang */
    private function hybrid(): void
    {
        $this->lakukan('honor.mulai', ['tanggal' => now()->toDateString()])->assertOk();
    }

    private function pdf(string $isi = 'laporan'): string
    {
        $nama = 'uji-honor-'.uniqid().'.pdf';
        is_dir($d = storage_path('app/private/reports')) || mkdir($d, 0755, true);
        file_put_contents("$d/$nama", $isi);

        return 'reports/'.$nama;
    }

    private function naskah(string $jenis = 'r', array $o = [], ?User $penulis = null): string
    {
        $u = ($penulis ?? $this->m)->id;

        return $jenis === 'r'
            ? 'r'.$this->riset($o + ['author_id' => $u, 'status' => 'pending_approval', 'pdf_path' => $this->pdf(), 'created_at' => now(), 'updated_at' => now()])
            : 'a'.$this->artikel($o + ['user_id' => $u, 'status' => 'pending_approval', 'published_at' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function isi(string $id, int|array $skor, array $o = []): array
    {
        [$a, $b, $c, $d] = is_array($skor) ? $skor : [$skor, $skor, $skor, $skor];

        return $o + ['id' => $id, 'akurasi' => $a, 'analisis' => $b, 'originalitas' => $c, 'penyajian' => $d, 'gate' => self::AMAN, 'kekuatan' => 'Datanya lengkap.', 'perbaikan' => 'Ringkas pembukanya.', 'perbaikan_final' => true];
    }

    /** Disetujui lalu terbit saat itu juga */
    private function terima(string $jenis, int|array $skor, array $o = [], ?User $penulis = null): string
    {
        $id = $this->naskah($jenis, $o, $penulis);
        $this->lakukan('nilai.setuju', $this->isi($id, $skor))->assertOk();
        $this->lakukan('article.publish', ['id' => $id])->assertOk();

        return $id;
    }

    private function nilai(string $id): ?object
    {
        return DB::table('honor_nilai')->where('jenis', $id[0])->where('tulisan_id', substr($id, 1))->first();
    }

    private function dibaca(string $id, int $n, $kapan = null, array $o = [], string $jaringan = '10'): void
    {
        for ($i = 1; $i <= $n; $i++) {
            DB::table($id[0] === 'r' ? 'research_view_logs' : 'article_view_logs')->insert($o + [$id[0] === 'r' ? 'research_id' : 'article_id' => substr($id, 1), 'ip_address' => "$jaringan.".intdiv($i, 250).'.'.($i % 250).'.9', 'created_at' => $kapan ?? now()]);
        }
    }

    private function malam(string $kapan): void
    {
        $this->travelTo($kapan);
        $this->artisan('honor:harian')->assertSuccessful();
    }

    /* ---------- Rumus ---------- */

    public function test_bobot_dan_pembulatan_nilai(): void
    {
        $this->assertSame(100, array_sum(AturanHonor::BOBOT));
        $k = fn (...$s) => AturanHonor::kualitas(array_combine(array_keys(AturanHonor::BOBOT), $s));
        $this->assertSame(85, $k(90, 85, 80, 85)); // 27 + 25,5 + 20 + 12,75 = 85,25
        $this->assertSame(85, $k(85, 85, 83, 85)); // 84,5
        $this->assertSame(84, $k(85, 84, 83, 85)); // 84,2
        $this->assertSame(0, $k(0, 0, 0, 0));
        $this->assertSame(100, $k(100, 100, 100, 100));
    }

    public function test_honor_mutu_di_tiap_batas_nilai(): void
    {
        $this->hybrid();
        $lama = DB::table('honor_aturan')->where('jenis', 'r')->orderBy('id')->first();
        [$r, $a] = [AturanHonor::pada('r', now()), AturanHonor::pada('a', now())];
        foreach ([[100, 150000, 100000, 25000], [90, 150000, 100000, 25000], [89, 140000, 90000, 20000], [80, 140000, 90000, 20000], [79, 130000, 80000, 15000], [70, 130000, 80000, 15000], [69, 115000, 70000, 10000], [60, 115000, 70000, 10000]] as [$n, $v11, $riset, $artikel]) {
            $this->assertSame([$v11, $riset, $artikel], [AturanHonor::mutu($lama, $n), AturanHonor::mutu($r, $n), AturanHonor::mutu($a, $n)], "nilai $n");
        }
        $this->assertSame(5000, AturanHonor::mutu($a, 59));
        $this->assertFalse(AturanHonor::lolos('r', 59));
        $this->assertTrue(AturanHonor::lolos('a', 0));
        $this->assertSame(100000, AturanHonor::mutu($r, 95, true));
    }

    public function test_honor_pembaca_menurut_peringkat(): void
    {
        $this->hybrid();
        [$r, $a] = [AturanHonor::pada('r', now()), AturanHonor::pada('a', now())];
        $s = fn ($rank, $n, $baca = 9) => AturanHonor::skorPembaca($r, $baca, $rank, $n);
        $this->assertSame([100, 98, 96, 94, 92, 90, 86, 48, 1], array_map(fn ($k) => $s($k, 100), [1, 2, 3, 4, 5, 6, 10, 50, 100]));
        $this->assertSame([90, 60, 30], [$s(6, 8), $s(7, 8), $s(8, 8)]);
        $this->assertSame([100, 98, 96, 94, 92], array_map(fn ($k) => $s($k, 5), [1, 2, 3, 4, 5]));
        $this->assertSame([90, 100], [$s(6, 6), $s(1, 1)]);
        // Peringkat 1 selalu 100, berapa pun pembacanya. Tanpa pembaca selalu nol, walaupun peringkatnya 1.
        $this->assertSame([100, 100, 0, 0], [$s(1, 40, 2), $s(1, 40, 900000), $s(1, 1, 0), $s(7, 10, 0)]);
        $this->assertSame([50000, 49000, 500], [AturanHonor::pembaca($r, 100), AturanHonor::pembaca($r, 98), AturanHonor::pembaca($r, 1)]);
        $this->assertSame([25000, 24500, 250, 0], [AturanHonor::pembaca($a, 100), AturanHonor::pembaca($a, 98), AturanHonor::pembaca($a, 1), AturanHonor::pembaca($a, 0)]);
        // Batas total: riset maksimal Rp150.000, artikel Rp10.000 sampai Rp50.000
        $this->assertSame(150000, AturanHonor::total($r, 100000, 50000));
        $this->assertSame(70000, AturanHonor::total($r, 70000, 0));
        $this->assertSame([50000, 10000, 10250], [AturanHonor::total($a, 25000, 25000), AturanHonor::total($a, 5000, 0), AturanHonor::total($a, 10000, 250)]);
    }

    /** Contoh di pedoman v1.2 halaman 7, persis */
    public function test_contoh_hitungan_pedoman_halaman_tujuh(): void
    {
        $this->hybrid();
        $k = fn (...$s) => AturanHonor::kualitas(array_combine(array_keys(AturanHonor::BOBOT), $s));
        $this->assertSame([85, 82], [$k(88, 86, 80, 85), $k(84, 82, 80, 81)]); // 84,95 dan 81,95
        foreach ([['r', 85, 2, 139000], ['a', 82, 3, 44000], ['r', 92, 1, 150000], ['r', 72, 0, 80000], ['a', 75, 50, 27000], ['a', 55, 0, 10000]] as [$j, $nilai, $peringkat, $honor]) {
            $this->assertSame($honor, $this->hitung($j, $nilai, $peringkat, 100), "$j $nilai peringkat $peringkat");
        }
    }

    /** Peringkat 0 berarti tanpa pembaca */
    private function hitung(string $jenis, int $nilai, int $peringkat, int $peserta): int
    {
        $a = AturanHonor::pada($jenis, now());

        return AturanHonor::total($a, AturanHonor::mutu($a, $nilai), AturanHonor::pembaca($a, AturanHonor::skorPembaca($a, $peringkat ? 9 : 0, max(1, $peringkat), $peserta)));
    }

    /** Simulasi pedoman v1.2 halaman 11, persis: riset dan artikel satu mitra selama empat bulan */
    public function test_simulasi_pedoman_halaman_sebelas(): void
    {
        $this->hybrid();
        $data = [
            '2027-01' => ['r' => [[85, 10, 100], [72, 0, 100]], 'a' => [[82, 20, 100], [75, 55, 100], [55, 0, 100], [88, 1, 100]]],
            '2027-02' => ['r' => [[92, 60, 104]], 'a' => [[78, 70, 120], [91, 3, 120], [64, 96, 120]]],
            '2027-03' => ['r' => [[85, 1, 98]], 'a' => [[84, 40, 125], [72, 65, 125], [80, 12, 125], [69, 110, 125]]],
            '2027-04' => ['r' => [[78, 45, 110], [66, 80, 110]], 'a' => [[86, 30, 130], [77, 52, 130]]],
        ];
        $harap = ['2027-01' => [[2, 213000, null], [4, 120250, null]], '2027-02' => [[0, 0, 333500], [7, 209250, null]], '2027-03' => [[1, 140000, null], [0, 0, 326500]], '2027-04' => [[0, 0, 332000], [2, 67500, null]]];
        foreach ($data as $p => $jenis) {
            $this->travelTo("$p-15 09:00:00");
            foreach ($jenis as $j => $l) {
                foreach ($l as [$nilai, $peringkat, $peserta]) {
                    $id = $j === 'r' ? $this->riset(['author_id' => $this->m->id]) : $this->artikel(['user_id' => $this->m->id]);
                    DB::table('honor_nilai')->insert(['jenis' => $j, 'tulisan_id' => $id, 'user_id' => $this->m->id, 'nama_mitra' => 'Mitra Satu', 'judul' => 'Uji', 'diterima_at' => now(), 'aturan_id' => AturanHonor::pada($j, now())->id, 'kualitas' => $nilai, 'status' => 'disetujui', 'terbit_at' => now()->subDays(14), 'honor' => $this->hitung($j, $nilai, $peringkat, $peserta), 'final_at' => now()]);
                }
            }
            $this->malam(now()->addMonthNoOverflow()->startOfMonth()->toDateString().' 00:20:00');
            $s = app(RekapHonor::class)->saldo(app(RekapHonor::class)->tulisan($this->m->id));
            foreach (['r', 'a'] as $i => $j) {
                $cair = DB::table('honor_batch')->where(['jenis' => $j, 'periode' => $p])->value('total');
                $this->assertSame($harap[$p][$i], [$s[$j]['n'], $s[$j]['saldo'], $cair === null ? null : (int) $cair], "$j $p");
            }
        }
        $this->assertSame([3, 11, 3], DB::table('honor_batch')->orderBy('periode')->pluck('jumlah')->map(fn ($x) => (int) $x)->all());
    }

    public function test_penugasan_sebelum_tanggal_mulai_tetap_memakai_aturan_lama(): void
    {
        $this->hybrid();
        $id = $this->naskah();
        $v = ['id' => $id, 'lama' => true, 'alasan' => 'Ditugaskan bulan lalu'];
        $this->lakukan('nilai.penugasan', ['alasan' => ''] + $v)->assertStatus(422);
        $this->lakukan('nilai.penugasan', ['id' => $this->naskah('a')] + $v)->assertStatus(409);
        $this->lakukan('nilai.penugasan', $v)->assertOk();
        $this->lakukan('nilai.penugasan', ['lama' => false] + $v)->assertOk();
        $this->lakukan('nilai.penugasan', $v)->assertOk();
        $this->assertDatabaseHas('honor_catatan', ['aksi' => 'penugasan.lama', 'alasan' => 'Ditugaskan bulan lalu']);
        $this->lakukan('nilai.setuju', $this->isi($id, 85))->assertOk();
        $this->lakukan('article.publish', ['id' => $id])->assertOk();
        $this->assertSame(140000, (int) $this->nilai($id)->honor); // langsung terkunci, tanpa menunggu pembaca
        $this->lakukan('nilai.penugasan', ['lama' => false] + $v)->assertStatus(409);
    }

    public function test_brief_khusus_ikut_ambang_tapi_tidak_ikut_peringkat(): void
    {
        $this->hybrid();
        $brief = $this->naskah();
        $this->lakukan('nilai.khusus', ['id' => $brief, 'pasang' => true, 'catatan' => 'Brief', 'tanggal' => '2026-11-20'])->assertOk();
        $this->lakukan('nilai.setuju', $this->isi($brief, 95))->assertOk();
        $this->lakukan('article.publish', ['id' => $brief])->assertOk();
        $this->dibaca($brief, 90);
        [$a, $b] = [$this->terima('r', 90), $this->terima('r', 90)];
        $this->dibaca($a, 5);
        $this->malam('2027-01-01 00:20:00');
        $this->assertSame([1, 2, 100], [(int) $this->nilai($a)->peringkat, (int) $this->nilai($a)->peserta, (int) $this->nilai($a)->skor_pembaca]);
        $this->assertDatabaseHas('honor_batch', ['jumlah' => 3, 'total' => 100000 + 150000 + 100000]);
        $x = AturanHonor::pada('r', now());
        $l = DB::table('honor_nilai')->get();
        $x->khusus_dihitung = 0;
        $this->assertSame(2, AturanHonor::hitungan($x, $l));
    }

    /* ---------- Tanggal mulai aturan ---------- */

    public function test_hybrid_belum_berlaku_sampai_tanggal_mulainya_diisi(): void
    {
        $r = $this->naskah();
        $a = $this->naskah('a');
        $this->lakukan('nilai.setuju', $this->isi($r, 92))->assertOk();
        $this->assertSame(150000, (int) $this->nilai($r)->honor_mutu);
        // Artikel sebelum aturannya berlaku: tidak bisa dinilai, tidak ada angkanya, dan terbitnya tidak tertahan
        $this->lakukan('nilai.simpan', $this->isi($a, 92))->assertStatus(409);
        $this->assertNull($this->actingAs($this->admin)->getJson('/admin/cms/data')->assertOk()->json("nilai.$a.aturan"));
        $this->lakukan('article.publish', ['id' => $a])->assertOk();

        $this->lakukan('honor.mulai', ['tanggal' => '2026-11-30'])->assertStatus(409);
        $this->lakukan('honor.mulai', ['tanggal' => '2026-12-10'], $this->tim)->assertForbidden();
        $this->lakukan('honor.mulai', ['tanggal' => '2026-12-10'])->assertOk();
        $this->lakukan('honor.mulai', ['tanggal' => null])->assertOk(); // ditunda lagi
        $this->assertSame(2, DB::table('honor_aturan')->whereNull('berlaku_mulai')->count());
        $this->lakukan('honor.mulai', ['tanggal' => '2026-12-10'])->assertOk();

        $this->travelTo('2026-12-09 23:59:00');
        $lama = $this->naskah();
        $this->travelTo('2026-12-10 08:00:00');
        [$baru, $artikel] = [$this->naskah(), $this->naskah('a')];
        foreach ([$lama => 150000, $baru => 100000, $artikel => 25000] as $id => $honor) {
            $this->lakukan('nilai.setuju', $this->isi($id, 92))->assertOk();
            $this->assertSame($honor, (int) $this->nilai($id)->honor_mutu);
        }
        $this->lakukan('honor.mulai', ['tanggal' => '2026-12-20'])->assertStatus(409); // sudah berlaku
        $this->lakukan('nilai.simpan', $this->isi($a, 92))->assertStatus(409); // artikel lama tetap di luar aturan
        $this->assertSame(6, DB::table('honor_catatan')->where('aksi', 'mulai')->count());
    }

    public function test_perubahan_aturan_cuma_berlaku_ke_depan(): void
    {
        $this->hybrid();
        $id = $this->naskah();
        $this->lakukan('nilai.simpan', $this->isi($id, 92))->assertOk();
        $v = ['jenis' => 'r', 'ambang' => 4, 'tarif' => [90000, 80000, 70000, 60000], 'khusus' => 100000, 'pembaca_maks' => 60000, 'minimal' => 0, 'skor_peringkat' => [100, 98, 96, 94, 92, 90], 'mulai' => now()->toDateString(), 'alasan' => 'Uji'];
        $this->lakukan('honor.aturan', ['tarif' => [90000, 95000, 70000, 60000]] + $v)->assertStatus(409);
        $this->lakukan('honor.aturan', ['pembaca_maks' => 60001] + $v)->assertStatus(409); // total di atas Rp150.000
        $this->lakukan('honor.aturan', ['skor_peringkat' => [99, 98, 96, 94, 92, 90]] + $v)->assertStatus(409);
        $this->lakukan('honor.aturan', ['alasan' => ''] + $v)->assertStatus(422);
        $this->lakukan('honor.aturan', $v, $this->tim)->assertForbidden();
        $this->travel(1)->minutes();
        $this->lakukan('honor.aturan', $v)->assertOk();
        $this->lakukan('nilai.setuju', $this->isi($id, 92))->assertOk();
        $this->assertSame(100000, (int) $this->nilai($id)->honor_mutu);
        $this->travel(1)->minutes();
        $baru = $this->naskah();
        $this->lakukan('nilai.setuju', $this->isi($baru, 92))->assertOk();
        $this->assertSame(90000, (int) $this->nilai($baru)->honor_mutu);
        $a = ['jenis' => 'a', 'tarif' => [25000, 20000, 15000, 10000, 5000], 'pembaca_maks' => 25000, 'minimal' => 9999] + $v;
        $this->lakukan('honor.aturan', $a)->assertStatus(409); // artikel paling rendah Rp10.000
    }

    /* ---------- Penilaian ---------- */

    public function test_menyetujui_mengunci_nilai_dan_versi(): void
    {
        $id = $this->naskah('r', ['pdf_path' => $this->pdf('versi pertama')]);
        $this->lakukan('nilai.setuju', ['kekuatan' => ''] + $this->isi($id, 85))->assertStatus(409);
        $this->lakukan('nilai.setuju', ['akurasi' => null] + $this->isi($id, 85))->assertStatus(409);
        $this->lakukan('nilai.simpan', $this->isi($id, [90, 85, 80, 101]))->assertStatus(422);
        foreach (array_keys(self::AMAN) as $g) {
            $this->lakukan('nilai.setuju', ['gate' => [$g => false] + self::AMAN] + $this->isi($id, 100))->assertStatus(409);
        }
        $this->assertNotSame('disetujui', $this->nilai($id)?->status);

        $this->lakukan('nilai.setuju', $this->isi($id, [90, 85, 80, 85]), $this->tim)->assertOk();
        $n = $this->nilai($id);
        $this->assertSame(['disetujui', 85, 140000, $this->tim->id, hash('sha256', 'versi pertama')], [$n->status, (int) $n->kualitas, (int) $n->honor_mutu, $n->disetujui_oleh, $n->versi_sha]);
        $this->assertSame('versi pertama', file_get_contents(storage_path('app/private/'.$n->versi_path)));
        $this->assertNull($n->honor);
        $this->lakukan('nilai.simpan', $this->isi($id, 95))->assertStatus(409);

        // Penulisnya tidak bisa lagi mengganti atau menghapus, editor bisa
        $row = Research::find((int) substr($id, 1));
        $this->actingAs($this->m);
        try {
            $row->update(['title' => 'Diganti']);
            $this->fail('Versinya harusnya terkunci.');
        } catch (ValidationException) {
        }
        $this->actingAs($this->admin);
        $row->refresh()->update(['title' => 'Judul dari editor']);
        $this->assertDatabaseHas('research', ['id' => $row->id, 'title' => 'Judul dari editor']);
    }

    public function test_skor_yang_diubah_wajib_alasan_dan_dua_editor_tidak_saling_menimpa(): void
    {
        $id = $this->naskah();
        $this->lakukan('nilai.simpan', $this->isi($id, 70))->assertOk();
        $rev = HonorMitra::rev($this->nilai($id));
        $this->lakukan('nilai.simpan', $this->isi($id, 80, ['rev' => $rev]))->assertStatus(409);
        $this->travel(5)->seconds();
        $this->lakukan('nilai.simpan', $this->isi($id, 80, ['rev' => $rev, 'alasan' => 'Salah baca tabel']), $this->tim)->assertOk();
        $this->assertDatabaseHas('honor_catatan', ['aksi' => 'simpan', 'alasan' => 'Salah baca tabel', 'oleh' => $this->tim->id]);
        $this->lakukan('nilai.simpan', $this->isi($id, 80, ['rev' => $rev]))->assertStatus(409);
    }

    public function test_batas_lolos_riset_dan_perbaikan_final(): void
    {
        [$a, $b] = [$this->naskah(), $this->naskah()];
        $this->lakukan('nilai.setuju', $this->isi($a, 59))->assertStatus(409);
        $this->lakukan('nilai.setuju', ['perbaikan_final' => false] + $this->isi($b, 69))->assertStatus(409);
        $this->lakukan('nilai.setuju', $this->isi($b, 69))->assertOk();
        $this->assertSame(115000, (int) $this->nilai($b)->honor_mutu);
        $this->lakukan('nilai.tolak', $this->isi($a, 59))->assertStatus(422);
        $this->lakukan('nilai.tolak', $this->isi($a, 59, ['alasan_tolak' => 'Belum cukup']))->assertOk();
        $this->assertDatabaseHas('research', ['id' => substr($a, 1), 'status' => 'rejected']);
        $this->lakukan('nilai.setuju', $this->isi($a, 80))->assertStatus(409);
        $this->lakukan('nilai.buka', ['id' => $this->nilai($a)->id, 'alasan' => 'Keliru tolak'], $this->tim)->assertForbidden();
        $this->lakukan('nilai.buka', ['id' => $this->nilai($a)->id, 'alasan' => 'Keliru tolak'])->assertOk();
    }

    public function test_revisi_paling_banyak_dua_putaran(): void
    {
        $id = $this->naskah();
        foreach ([1, 2] as $k) {
            $this->lakukan('nilai.revisi', $this->isi($id, 65))->assertOk();
            $this->assertSame([$k, 'revisi'], [(int) $this->nilai($id)->putaran, $this->nilai($id)->status]);
            $this->assertDatabaseHas('research', ['id' => substr($id, 1), 'status' => 'rejected']);
            DB::table('research')->where('id', substr($id, 1))->update(['status' => 'pending_approval']);
        }
        $this->lakukan('nilai.revisi', $this->isi($id, 65))->assertStatus(409);
        $this->assertDatabaseHas('research', ['id' => substr($id, 1), 'status' => 'pending_approval']);
        $this->lakukan('nilai.setuju', $this->isi($id, 65))->assertOk();
    }

    public function test_hak_akses_dan_penilai_bukan_penulisnya(): void
    {
        $id = $this->naskah();
        $this->tim->update(['name' => 'Tim']);
        DB::table('partners')->insert(['user_id' => $this->tim->id, 'certification' => 'x', 'specializations' => '[]', 'bank_name' => '-', 'bank_account_number' => '-', 'bank_account_name' => '-', 'is_verified' => true, 'created_at' => now(), 'updated_at' => now()]);
        $sendiri = $this->naskah('r', [], $this->tim);
        $this->lakukan('nilai.setuju', $this->isi($sendiri, 95), $this->tim)->assertStatus(409);
        $this->lakukan('nilai.setuju', $this->isi($sendiri, 95))->assertOk();
        foreach (['mitra' => $this->m, 'editor' => $this->akun('Editor', 'editor'), 'pembaca' => $this->akun('Pembaca', 'subscriber')] as $siapa => $u) {
            $this->assertContains($this->lakukan('nilai.setuju', $this->isi($id, 95), $u)->status(), [302, 403], $siapa);
            $this->assertContains($this->actingAs($u)->get('/admin/cms/honor/rekap/2026-12')->status(), [302, 403], $siapa);
        }
        foreach (['nilai.koreksi', 'honor.tutup', 'honor.bayar', 'honor.batalbayar', 'honor.aturan', 'honor.mulai'] as $n) {
            $this->lakukan($n, [], $this->tim)->assertForbidden();
        }
        $this->lakukan('nilai.simpan', $this->isi('r'.$this->riset(), 90))->assertStatus(409); // bukan tulisan mitra
        $this->lakukan('nilai.simpan', $this->isi('r999999', 90))->assertStatus(409);
        $this->lakukan('nilai.simpan', $this->isi("r1' or 1", 90))->assertStatus(409);
    }

    public function test_tulisan_mitra_belum_bisa_terbit_sebelum_nilainya_disetujui(): void
    {
        $this->hybrid();
        foreach (['r', 'a'] as $j) {
            $id = $this->naskah($j);
            foreach (['article.publish', 'article.approve'] as $aksi) {
                $this->lakukan($aksi, ['id' => $id, 'tanggal' => now()->toDateString()])->assertStatus(409);
            }
            $this->lakukan('nilai.simpan', $this->isi($id, 90))->assertOk();
            $this->lakukan('article.publish', ['id' => $id])->assertStatus(409);
            $this->lakukan('nilai.setuju', $this->isi($id, 90))->assertOk();
            $this->lakukan('article.publish', ['id' => $id])->assertOk();
            $this->assertNotNull($this->nilai($id)->terbit_at);
        }
        // Yang dulu sudah pernah tayang dan tulisan tim tidak ikut tertahan
        $this->lakukan('article.publish', ['id' => $this->naskah('a', ['first_published_at' => now()->subMonth()])])->assertOk();
        $this->lakukan('article.publish', ['id' => 'a'.$this->artikel(['status' => 'pending_approval'])])->assertOk();
    }

    public function test_brief_khusus_harus_disepakati_dari_awal(): void
    {
        $this->hybrid();
        $id = $this->naskah();
        $v = ['id' => $id, 'pasang' => true, 'catatan' => 'Brief dari editor'];
        $this->lakukan('nilai.khusus', $v + ['tanggal' => '2026-12-02'])->assertStatus(409);
        $this->lakukan('nilai.khusus', $v)->assertStatus(409);
        $this->lakukan('nilai.khusus', $v + ['tanggal' => '2026-11-20'])->assertOk();
        $this->lakukan('nilai.setuju', $this->isi($id, 95))->assertOk();
        $this->lakukan('article.publish', ['id' => $id])->assertOk();
        $this->assertSame([100000, 100000], [(int) $this->nilai($id)->honor_mutu, (int) $this->nilai($id)->honor]);
        $b = $this->naskah();
        $this->lakukan('nilai.simpan', $this->isi($b, 95))->assertOk();
        $this->lakukan('nilai.khusus', ['id' => $b, 'tanggal' => '2026-11-20'] + $v)->assertStatus(409);
    }

    /* ---------- Pembaca ---------- */

    public function test_pembaca_dihitung_unik_dan_orang_dalam_tidak_ikut(): void
    {
        $this->hybrid();
        $id = $this->terima('r', 90);
        $lain = $this->mitra('Mitra Lain');
        foreach ([$this->m, $lain, $this->admin, $this->tim] as $u) {
            $this->dibaca($id, 1, null, ['user_id' => $u->id]);
        }
        $orang = $this->akun('Pembaca', 'user');
        $this->dibaca($id, 3, null, ['user_id' => $orang->id]); // tiga kali tetap satu orang
        $this->dibaca($id, 4);
        $this->dibaca($id, 4, now()->addDays(2)); // tamu yang sama
        DB::table('research_view_logs')->insert(array_map(fn ($ip) => ['research_id' => substr($id, 1), 'ip_address' => $ip, 'created_at' => now()], ['2001:db8:1:2::1', '2001:db8:1:2:abcd::9', '2001:db8:1:3::1'])); // dua jaringan
        $this->dibaca($id, 5, now()->addDays(14), [], '20'); // lewat 14 hari
        $this->bukaBanyak($id, '66.249.1.1', 9, 1); // perayap: 10 tulisan dalam 9 menit, tidak dihitung

        $this->malam('2026-12-15 08:59:00');
        $this->assertNull($this->nilai($id)->honor);
        $this->malam('2026-12-15 09:00:00');
        $n = $this->nilai($id);
        $this->assertSame([7, 100, 50000, 150000], [(int) $n->pembaca, (int) $n->skor_pembaca, (int) $n->honor_pembaca, (int) $n->honor]);
        // Sudah terkunci, pembaca berikutnya tidak mengubah apa pun
        $this->dibaca($id, 30, '2026-12-10 08:00:00', [], '30');
        $this->malam('2026-12-16 00:20:00');
        $this->assertSame(150000, (int) $this->nilai($id)->honor);
    }

    public function test_dibandingkan_dengan_tulisan_sejenis_yang_sudah_empat_belas_hari(): void
    {
        $this->hybrid();
        $lain = $this->mitra('Mitra Lain');
        $atas = $this->terima('r', 90, [], $lain);
        $artikel = $this->terima('a', 90, [], $lain);
        $tim = 'r'.$this->riset(['created_at' => now()]);
        $this->dibaca($atas, 80);
        $this->dibaca($artikel, 200);
        $this->dibaca($tim, 300);
        $this->travelTo('2026-12-03 09:00:00');
        [$id, $kosong] = [$this->terima('r', 90), $this->terima('r', 90)];
        $this->dibaca($id, 40);
        $this->travelTo('2026-12-10 09:00:00');
        $muda = $this->terima('r', 90, [], $lain);
        $this->dibaca($muda, 160);
        $this->malam('2026-12-17 09:00:00');
        $n = $this->nilai($id);
        $this->assertSame([40, 98, 49000, 2, 3], [(int) $n->pembaca, (int) $n->skor_pembaca, (int) $n->honor_pembaca, (int) $n->peringkat, (int) $n->peserta]);
        $this->assertSame([0, 100000], [(int) $this->nilai($kosong)->honor_pembaca, (int) $this->nilai($kosong)->honor]);
        $this->assertSame(150000, (int) $this->nilai($atas)->honor);
        // Hasilnya sama walaupun jadwalnya terlambat berhari-hari
        DB::table('honor_nilai')->where('id', $n->id)->update(['final_at' => null, 'honor' => null]);
        $this->malam('2026-12-29 09:00:00');
        $this->assertSame([49000, '2026-12-17 09:00:00'], [(int) $this->nilai($id)->honor_pembaca, substr($this->nilai($id)->final_at, 0, 19)]);
    }

    public function test_pembaca_sama_banyak_berbagi_peringkat_yang_lebih_baik(): void
    {
        $this->hybrid();
        $l = [];
        foreach ([9, 5, 5, 0] as $n) {
            $this->dibaca($l[] = $this->terima('a', 90), $n);
        }
        $this->malam('2026-12-15 09:00:00');
        $this->assertSame([[1, 25000], [2, 24500], [2, 24500], [4, 0]], array_map(fn ($id) => [(int) $this->nilai($id)->peringkat, (int) $this->nilai($id)->honor_pembaca], $l));
        $this->assertSame([4], array_values(array_unique(array_map(fn ($id) => (int) $this->nilai($id)->peserta, $l)))); // yang tanpa pembaca tetap ikut dihitung sebagai peserta
    }

    /** Satu tamu membuka tulisan ini dan $lain artikel lain, berjarak $menit menit */
    private function bukaBanyak(string $id, string $ip, int $lain, int $menit): void
    {
        $riset = $id[0] === 'r';
        DB::table($riset ? 'research_view_logs' : 'article_view_logs')->insert([$riset ? 'research_id' : 'article_id' => substr($id, 1), 'ip_address' => $ip, 'created_at' => now()]);
        for ($i = 1; $i <= $lain; $i++) {
            DB::table('article_view_logs')->insert(['article_id' => $this->artikel(), 'ip_address' => $ip, 'created_at' => now()->addMinutes($i * $menit)]);
        }
    }

    public function test_tamu_yang_rajin_membaca_tetap_dihitung_dan_cuma_ditandai(): void
    {
        $this->hybrid();
        $id = $this->terima('r', 90);
        $this->bukaBanyak($id, '36.70.1.1', 5, 1); // 6 tulisan, belum banyak
        $this->bukaBanyak($id, '36.71.1.1', 11, 60); // 12 tulisan berselang sejam: pembaca rajin
        $this->bukaBanyak($id, '66.249.1.1', 11, 1); // 12 tulisan dalam 11 menit: mesin
        DB::table('research_view_logs')->insert(array_map(fn ($i) => ['research_id' => substr($id, 1), 'ip_address' => '36.72.1.1', 'created_at' => now()->addSeconds($i)], range(1, 30))); // memuat ulang tulisan yang sama
        $this->malam('2026-12-15 09:00:00');
        $n = $this->nilai($id);
        $this->assertSame(3, (int) $n->pembaca);
        $this->assertSame(['1 dari 3 pembaca tamu yang membuka 10 tulisan atau lebih selama masa hitung'], json_decode($n->tanda, true));
    }

    public function test_batas_mesin_bisa_diatur(): void
    {
        $this->hybrid();
        $id = $this->terima('r', 90);
        DB::table('honor_aturan')->where('jenis', 'r')->where('pembaca_maks', '>', 0)->update(['mesin_tulisan' => 4, 'mesin_menit' => 5]);
        $this->bukaBanyak($id, '36.70.1.1', 3, 1);
        $this->bukaBanyak($id, '36.71.1.1', 2, 1);
        $this->malam('2026-12-15 09:00:00');
        $this->assertSame(1, (int) $this->nilai($id)->pembaca);
    }

    public function test_jalur_terbit_lama_ikut_dijaga(): void
    {
        $this->hybrid();
        DB::table('honor_aturan')->update(['created_at' => now()->subDay()]); // sistem nilai sudah dipasang sehari sebelumnya
        foreach (['a' => 'admin.articles.approve', 'r' => 'admin.katalog-riset.approve'] as $j => $rute) {
            $id = $this->naskah($j);
            $row = $j === 'a' ? Article::find(substr($id, 1)) : Research::find(substr($id, 1));
            $this->actingAs($this->admin)->from('/admin')->post(route($rute, $row))->assertRedirect()->assertSessionHas('error');
            $this->assertNotSame('published', $row->fresh()->status);
            try {
                $row->update(['status' => 'published']);
                $this->fail('Terbit tanpa nilai');
            } catch (ValidationException) {
                $this->assertNotSame('published', $row->fresh()->status);
            }
            // Kalau tetap tayang karena database diubah langsung, admin melihatnya sebagai terbit tanpa nilai
            DB::table($row->getTable())->where('id', $row->id)->update(['status' => 'published', 'created_at' => now()] + ($j === 'a' ? ['published_at' => now()] : []));
            $rekap = app(RekapHonor::class)->untukReview(app(DasborData::class));
            $this->assertTrue($rekap['nilai'][$id]['tanpaNilai'] ?? false, $j);
        }
        $ok = $this->terima('a', 80);
        $this->assertSame('published', DB::table('articles')->where('id', substr($ok, 1))->value('status'));
    }

    public function test_pola_janggal_ditandai_tanpa_memotong_honor(): void
    {
        $this->hybrid();
        $id = $this->terima('a', 90);
        for ($i = 1; $i <= 12; $i++) {
            DB::table('article_view_logs')->insert(['article_id' => substr($id, 1), 'ip_address' => "114.10.20.$i", 'created_at' => '2026-12-02 20:00:00']);
        }
        $this->dibaca('a'.$this->artikel(['user_id' => $this->mitra('Mitra Lain')->id, 'published_at' => now(), 'created_at' => now()]), 3);
        $this->malam('2026-12-15 09:00:00');
        $this->assertCount(2, json_decode($this->nilai($id)->tanda));
        $this->assertSame(12, (int) $this->nilai($id)->pembaca);
        $v = ['id' => $this->nilai($id)->id, 'pembaca' => 1, 'alasan' => 'Dibuka dari satu kantor'];
        $this->lakukan('nilai.koreksi', ['alasan' => ''] + $v)->assertStatus(422);
        $this->lakukan('nilai.koreksi', $v)->assertOk();
        $this->assertSame([1, 49500], [(int) $this->nilai($id)->pembaca, (int) $this->nilai($id)->honor]);
        $this->assertDatabaseHas('honor_catatan', ['aksi' => 'koreksi', 'alasan' => 'Dibuka dari satu kantor']);
    }

    public function test_link_mitra_dihitung_tanpa_menambah_honor(): void
    {
        $this->hybrid();
        $id = $this->terima('a', 90);
        $kode = HonorMitra::kode($this->m->id);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{7}$/', $kode);
        $this->assertSame($kode, HonorMitra::kode($this->m->id));
        $lain = HonorMitra::kode($this->mitra('Mitra Lain')->id);
        $slug = DB::table('articles')->where('id', substr($id, 1))->value('slug');
        auth()->logout();
        foreach (['1.1.1.1' => "?m=$kode", '2.2.2.2' => '', '3.3.3.3' => "?m=$lain", '4.4.4.4' => '?m[]=x', '5.5.5.5' => "?m=' or 1=1"] as $ip => $q) {
            $r = $this->withServerVariables(['REMOTE_ADDR' => $ip])->get("/artikel/$slug$q")->assertOk();
            $this->assertStringNotContainsString("$slug?m=", (string) preg_replace('/"url":"[^"]*"/', '', (string) preg_replace('/&quot;url&quot;:&quot;.*?&quot;/', '', $r->getContent())), 'Link kanonisnya harus bersih');
        }
        $this->assertSame([1], DB::table('article_view_logs')->where('lewat_link', true)->pluck('ip_address')->map(fn ($ip) => $ip === '1.1.1.1' ? 1 : $ip)->all());
        $this->malam('2026-12-15 09:00:00');
        $n = $this->nilai($id);
        $this->assertSame([5, 1, 100], [(int) $n->pembaca, (int) $n->pembaca_link, (int) $n->skor_pembaca]);
    }

    /* ---------- Saldo dan batch ---------- */

    /** Simulasi pedoman halaman 5, persis: Rp270.000 menunggu, Rp420.000 dibayar, Rp140.000 menunggu, Rp420.000 dibayar */
    public function test_simulasi_pedoman_halaman_lima(): void
    {
        $saldo = fn () => app(RekapHonor::class)->saldo(app(RekapHonor::class)->tulisan($this->m->id))['r'];
        $total = fn ($p) => DB::table('honor_batch')->where('periode', $p)->value('total');
        $bulan = [['2026-12', [85, 75], 270000, null], ['2027-01', [92], 0, 420000], ['2027-02', [82], 140000, null], ['2027-03', [76, 95], 0, 420000]];
        foreach ($bulan as [$p, $skor, $sisa, $batch]) {
            $this->travelTo("$p-10 09:00:00");
            foreach ($skor as $s) {
                $this->terima('r', $s);
            }
            $this->malam(now()->addMonthNoOverflow()->startOfMonth()->toDateString().' 00:20:00');
            $this->assertSame($batch, ($t = $total($p)) === null ? null : (int) $t, $p);
            $this->assertSame($sisa, $saldo()['saldo'], $p);
        }
        $this->assertSame(2, DB::table('honor_batch')->count());
        $this->assertSame([3, 3], DB::table('honor_batch')->pluck('jumlah')->map(fn ($x) => (int) $x)->all());
        $this->assertSame(['2027-02-09', '2027-04-09'], DB::table('honor_batch')->orderBy('id')->pluck('target_transfer')->map(fn ($x) => substr($x, 0, 10))->all());
    }

    public function test_artikel_baru_cair_mulai_sepuluh_dan_riset_dihitung_terpisah(): void
    {
        $this->hybrid();
        for ($i = 0; $i < 9; $i++) {
            $this->terima('a', 70);
        }
        $this->terima('r', 90);
        $this->terima('r', 90);
        $this->malam('2027-01-01 00:20:00');
        $this->assertDatabaseCount('honor_batch', 0); // 9 artikel dan 2 riset, dua-duanya belum cukup
        $this->travelTo('2027-01-05 09:00:00');
        $this->terima('a', 40);
        $this->terima('a', 95);
        $this->malam('2027-02-01 00:20:00');
        $this->assertDatabaseHas('honor_batch', ['jenis' => 'a', 'periode' => '2027-01', 'jumlah' => 11, 'total' => 9 * 15000 + 10000 + 25000]);
        $this->assertDatabaseCount('honor_batch', 1);
        $s = app(RekapHonor::class)->saldo(app(RekapHonor::class)->tulisan($this->m->id));
        $this->assertSame([0, 10, 2, 1], [$s['a']['n'], $s['a']['kurang'], $s['r']['n'], $s['r']['kurang']]);
        $this->artisan('honor:harian');
        $this->assertDatabaseCount('honor_batch', 1);
    }

    public function test_bulan_yang_terlewat_ditutup_satu_per_satu(): void
    {
        for ($b = 0; $b < 2; $b++) {
            for ($i = 0; $i < 3; $i++) {
                $this->terima('r', 90);
            }
            $this->travelTo('2027-01-10 09:00:00');
        }
        $this->malam('2027-03-05 00:20:00');
        $this->assertSame(['2026-12' => 450000, '2027-01' => 450000], DB::table('honor_batch')->orderBy('periode')->pluck('total', 'periode')->map(fn ($x) => (int) $x)->all());
    }

    public function test_menandai_batch_sudah_ditransfer(): void
    {
        Storage::fake('local');
        for ($i = 0; $i < 3; $i++) {
            $this->terima('r', 90);
        }
        $this->lakukan('honor.tutup')->assertOk();
        $this->assertDatabaseCount('honor_batch', 0); // bulannya belum selesai
        $this->travelTo('2027-01-04 09:00:00');
        $this->lakukan('honor.tutup')->assertOk()->assertJsonPath('batch', 1);
        $b = DB::table('honor_batch')->value('id');
        $this->lakukan('nilai.koreksi', ['id' => DB::table('honor_nilai')->value('id'), 'akurasi' => 10, 'alasan' => 'x'])->assertStatus(409);
        $v = ['id' => $b, 'tanggal' => '2027-01-04'];
        $this->lakukan('honor.bayar', $v)->assertStatus(409); // tanpa bukti
        $this->lakukan('honor.bayar', ['tanggal' => '2027-01-05', 'ref' => 'x'] + $v)->assertStatus(409);
        $this->lakukan('honor.bayar', $v + ['bukti' => UploadedFile::fake()->create('a.exe', 5)])->assertStatus(422);
        $this->lakukan('honor.bayar', $v + ['bukti' => UploadedFile::fake()->create('bukti.pdf', 20, 'application/pdf')])->assertOk();
        $this->lakukan('honor.bayar', $v + ['ref' => 'dua kali'])->assertStatus(409);
        $this->actingAs($this->admin)->get("/admin/cms/honor/bukti/$b")->assertOk();
        $this->actingAs($this->tim)->get("/admin/cms/honor/bukti/$b")->assertForbidden();
        $k = app(RekapHonor::class)->kartu($this->m->id);
        $this->assertSame([0, 450000], [$k['saldo'], $k['dibayar']]);
        $this->lakukan('honor.batalbayar', ['id' => $b, 'alasan' => 'Salah pilih mitra'])->assertOk();
        $this->assertDatabaseHas('honor_batch', ['id' => $b, 'status' => 'siap', 'total' => 450000]);
        $this->actingAs($this->admin)->get('/admin/cms/honor/rekap/2026-12')->assertOk()->assertSee('Mitra Satu')->assertDontSee('Bank Uji');
    }

    public function test_tulisan_yang_diturunkan_tidak_ikut_dibayar(): void
    {
        $l = [$this->terima('r', 90), $this->terima('r', 90), $this->terima('r', 90)];
        DB::table('research')->where('id', substr($l[0], 1))->update(['status' => 'draft']);
        $this->malam('2027-01-01 00:20:00');
        $this->assertDatabaseCount('honor_batch', 0);
        DB::table('research')->where('id', substr($l[0], 1))->update(['status' => 'published']);
        $this->malam('2027-02-01 00:20:00');
        $this->assertDatabaseCount('honor_batch', 1);
    }

    /* ---------- Data kosong, akun dihapus, dan halaman ---------- */

    public function test_halaman_tetap_terbuka_dengan_data_kosong_dan_akun_yang_dihapus(): void
    {
        $data = fn () => $this->actingAs($this->admin)->getJson('/admin/cms/menu/honor')->assertOk();
        $this->assertSame([], $data()->json('batch'));
        for ($i = 0; $i < 3; $i++) {
            $this->terima('r', 90);
        }
        $this->naskah('r', ['created_at' => null, 'date' => 'kapan-kapan']);
        DB::table('research')->insert(['author_id' => $this->m->id, 'title' => 'Tanpa slug', 'status' => 'published', 'format_type' => 'pdf']);
        $this->malam('2027-01-01 00:20:00');
        $this->assertCount(1, $data()->json('batch'));
        $id = $this->m->id;
        $this->assertDatabaseHas('honor_batch', ['user_id' => $id, 'status' => 'siap']);
        $this->lakukan('mitra.revoke', ['id' => DB::table('partners')->where('user_id', $id)->value('id')])->assertOk();
        $this->lakukan('mitra.delete', ['ids' => [DB::table('partners')->where('user_id', $id)->value('id')]])->assertStatus(409); // honornya belum dibayar
        DB::statement(DB::getDriverName() === 'mysql' ? 'set foreign_key_checks=0' : 'pragma defer_foreign_keys=on');
        DB::table('users')->where('id', $id)->delete();
        DB::table('research')->where('author_id', $id)->delete();
        DB::table('partners')->where('user_id', $id)->delete();
        DB::statement(DB::getDriverName() === 'mysql' ? 'set foreign_key_checks=1' : 'select 1');
        $r = $data();
        $this->assertSame(['Mitra Satu', 300000 + 150000], [$r->json('batch.0.nama'), $r->json('batch.0.total')]);
        $this->actingAs($this->admin)->getJson('/admin/cms/data')->assertOk();
        $this->actingAs($this->admin)->get('/admin/cms/honor/rekap/2026-12')->assertOk()->assertSee('Mitra Satu');
        $this->actingAs($this->tim)->getJson('/admin/cms/menu/honor')->assertForbidden();
    }

    public function test_mitra_cuma_melihat_miliknya_sendiri(): void
    {
        $this->hybrid();
        $lain = $this->mitra('Mitra Rahasia');
        $punya = $this->terima('r', 90);
        $this->terima('r', 95, ['title' => 'Laporan Orang Lain'], $lain);
        $draf = $this->naskah();
        $this->lakukan('nilai.simpan', $this->isi($draf, 61, ['catatan' => 'Catatan dalam', 'kekuatan' => 'Belum diputuskan']))->assertOk();
        $r = $this->actingAs($this->m)->get('/mitra/honor')->assertOk()->assertSee('Datanya lengkap.')->assertDontSee('Mitra Rahasia')->assertDontSee('Laporan Orang Lain')->assertDontSee('Catatan dalam')->assertDontSee('Belum diputuskan')->assertDontSee($lain->id);
        $r->assertSee('?m='.HonorMitra::kode($this->m->id), false);
        $this->assertSame($punya, app(RekapHonor::class)->untukMitra($this->m->id)['tulisan'][0]['id'] ?? null);
        config(['cms.honor_pedoman' => false]);
        $this->actingAs($this->m)->get('/mitra/honor')->assertRedirect('/mitra/dashboard');
    }

    public function test_pool_lama_tidak_bisa_disetujui_dan_catatannya_tetap_ada(): void
    {
        DB::table('pool_approvals')->insert(['period_year' => 2026, 'period_month' => 11, 'total' => 1000000, 'rows' => json_encode([['kunci' => $this->m->id, 'nama' => 'Mitra Satu', 'persen' => .25, 'v' => 9]]), 'approved_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->lakukan('pool.approve', ['th' => 2026, 'bl' => 12])->assertStatus(409);
        $this->assertCount(1, $this->actingAs($this->admin)->getJson('/admin/cms/menu/honor')->assertOk()->json('lama'));
        $this->assertSame([['periode' => '2026-11', 'honor' => 250000]], app(RekapHonor::class)->untukMitra($this->m->id)['lama']);
    }

    /* ---------- Temuan audit putaran 26 ---------- */

    public function test_turun_sebentar_tidak_mengulang_hitungan(): void
    {
        $this->hybrid();
        $lain = $this->terima('a', 85, [], $this->mitra('Mitra Lain'));
        $id = $this->terima('a', 85);
        $this->dibaca($lain, 5);
        $this->dibaca($id, 40);
        $tayang = $this->nilai($id)->terbit_at;
        $this->travelTo('2026-12-11 10:00:00');
        $a = Article::find(substr($id, 1));
        $a->update(['status' => 'draft']);
        $this->assertSame($tayang, $this->nilai($id)->terbit_at);
        $this->travelTo('2026-12-11 10:05:00');
        $a->update(['status' => 'published']);
        $this->malam('2026-12-16 00:20:00');
        $n = $this->nilai($id);
        $this->assertSame([$tayang, 40, 100, 45000], [$n->terbit_at, (int) $n->pembaca, (int) $n->skor_pembaca, (int) $n->honor]);
        $this->assertSame('2026-12-15 09:00:00', $n->final_at);
    }

    public function test_yang_sedang_diturunkan_tidak_cair_sampai_tayang_lagi(): void
    {
        $l = array_map(fn () => $this->terima('r', 85), range(1, 3));
        $r = Research::find(substr($l[0], 1));
        $r->update(['status' => 'draft']);
        $this->malam('2027-01-01 00:20:00');
        $this->assertDatabaseCount('honor_batch', 0);
        $r->update(['status' => 'published']);
        $this->malam('2027-02-01 00:20:00');
        $this->assertDatabaseHas('honor_batch', ['jumlah' => 3, 'total' => 420000]);
    }

    public function test_terbit_langsung_di_database_memakai_jam_terbitnya(): void
    {
        $this->hybrid();
        $a = $this->naskah('a');
        $r = $this->naskah('r');
        foreach ([$a, $r] as $id) {
            $this->lakukan('nilai.setuju', $this->isi($id, 85))->assertOk();
        }
        $this->travelTo('2026-12-02 01:00:00');
        DB::table('articles')->where('id', substr($a, 1))->update(['status' => 'published', 'published_at' => now(), 'updated_at' => now()]);
        DB::table('research')->where('id', substr($r, 1))->update(['status' => 'published', 'updated_at' => now()]);
        $this->dibaca($a, 30, now()->addHours(3));
        $this->dibaca($r, 30, now()->addHours(3));
        DB::table('research')->where('id', substr($r, 1))->update(['updated_at' => now()->addHours(9)]); // disunting lagi sebelum ketahuan
        $this->malam('2026-12-03 00:20:00');
        $this->assertSame('2026-12-02 01:00:00', $this->nilai($a)->terbit_at);
        $this->assertSame('2026-12-02 04:00:00', $this->nilai($r)->terbit_at); // riset tidak menyimpan jam terbit, jadi dari pembaca pertamanya
        $this->malam('2026-12-18 00:20:00');
        $this->assertSame([30, 45000], [(int) $this->nilai($a)->pembaca, (int) $this->nilai($a)->honor]);
        $this->assertSame([30, 140000], [(int) $this->nilai($r)->pembaca, (int) $this->nilai($r)->honor]);
    }

    public function test_mesin_yang_menyebut_namanya_tidak_dihitung(): void
    {
        foreach (['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'curl/8.4.0', 'python-requests/2.31', 'Mozilla/5.0 (X11) HeadlessChrome/120', 'WhatsApp/2.23.20.0', 'facebookexternalhit/1.1', 'Mozilla/5.0 (compatible; bingbot/2.0)', 'Mozilla/5.0 AppleWebKit (compatible; GPTBot/1.0)', '', null] as $m) {
            $this->assertTrue(HonorMitra::mesin($m), (string) $m);
        }
        foreach (['Mozilla/5.0 (Linux; Android 13; CUBOT X70) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605 Mobile Instagram 300', 'Mozilla/5.0 (Linux; Android 14; SM-S911B) [FB_IAB/FB4A;FBAV/440]', 'Mozilla/5.0 (Windows NT 10.0) Firefox/121.0'] as $o) {
            $this->assertFalse(HonorMitra::mesin($o), $o);
        }
        $this->hybrid();
        $id = $this->terima('a', 85);
        $slug = DB::table('articles')->where('id', substr($id, 1))->value('slug');
        auth()->logout();
        foreach (['36.1.1.1' => 'Mozilla/5.0 (Windows NT 10.0) Firefox/121.0', '66.249.1.1' => 'Mozilla/5.0 (compatible; Googlebot/2.1)', '45.1.1.1' => 'curl/8.4.0'] as $ip => $ua) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders(['User-Agent' => $ua])->get('/artikel/'.$slug)->assertOk();
        }
        $this->assertSame(3, DB::table('article_view_logs')->where('article_id', substr($id, 1))->count()); // statistik situs tidak berubah
        $this->malam('2026-12-16 00:20:00');
        $this->assertSame(1, (int) $this->nilai($id)->pembaca);
    }

    public function test_perayap_yang_berganti_alamat_ipv6_ketahuan(): void
    {
        $this->hybrid();
        $id = $this->terima('a', 85);
        $lain = array_map(fn () => $this->artikel(), range(1, 11));
        foreach ([(int) substr($id, 1), ...$lain] as $i => $no) {
            DB::table('article_view_logs')->insert(['article_id' => $no, 'ip_address' => "2404:8000:1:1::$i", 'created_at' => now()->addSeconds($i * 5)]);
        }
        DB::table('article_view_logs')->insert(['article_id' => substr($id, 1), 'ip_address' => '2404:8000:1:2::1', 'created_at' => now()]);
        $this->malam('2026-12-16 00:20:00');
        $this->assertSame(1, (int) $this->nilai($id)->pembaca);
    }

    public function test_aturannya_mengikuti_tanggal_dikirim_bukan_tanggal_draf(): void
    {
        $a = $this->naskah('a', ['status' => 'draft']);
        $r = $this->naskah('r', ['status' => 'draft']);
        $dulu = $this->naskah('r', ['status' => 'draft']);
        Research::find(substr($dulu, 1))->update(['status' => 'pending_approval']); // dikirim sebelum tanggal mulai
        $this->travelTo('2026-12-10 09:00:00');
        $this->hybrid();
        $this->travelTo('2026-12-12 09:00:00');
        Article::find(substr($a, 1))->update(['status' => 'pending_approval']);
        Research::find(substr($r, 1))->update(['status' => 'pending_approval']);
        Research::find(substr($r, 1))->update(['status' => 'rejected']);
        $this->travelTo('2026-12-14 09:00:00');
        Research::find(substr($r, 1))->update(['status' => 'pending_approval']); // kirim ulang tidak menggeser tanggalnya
        foreach ([[$a, 85, 20000], [$r, 60, 70000], [$dulu, 60, 115000]] as [$id, $skor, $mutu]) {
            $this->lakukan('nilai.setuju', $this->isi($id, $skor, ['perbaikan_final' => true]))->assertOk();
            $this->assertSame($mutu, (int) $this->nilai($id)->honor_mutu, $id);
        }
        $this->assertSame('2026-12-12 09:00:00', $this->nilai($r)->diterima_at);
        $draf = $this->naskah('a', ['status' => 'draft', 'created_at' => '2026-11-20 09:00:00']);
        $this->lakukan('article.publish', ['id' => $draf])->assertStatus(409); // draf lama yang langsung diterbitkan juga menunggu nilai
    }

    public function test_artikel_tanpa_aturan_kelihatan_admin_dan_bisa_diikutkan(): void
    {
        DB::table('honor_aturan')->update(['created_at' => now()->subDay()]);
        $id = $this->naskah('a');
        $this->lakukan('article.publish', ['id' => $id])->assertOk();
        $data = fn () => app(RekapHonor::class)->untukReview(app(DasborData::class))['nilai'][$id];
        $this->assertTrue($data()['tanpaNilai']);
        $this->assertNull($data()['aturan']);
        $this->lakukan('nilai.ikutkan', ['id' => $id, 'alasan' => 'Dijanjikan'])->assertStatus(409); // aturannya belum mulai
        $this->travelTo('2026-12-05 09:00:00');
        $this->hybrid();
        $this->lakukan('nilai.ikutkan', ['id' => $id, 'alasan' => 'Dijanjikan'], $this->tim)->assertForbidden();
        $this->lakukan('nilai.ikutkan', ['id' => $id, 'alasan' => 'Dijanjikan'])->assertOk();
        $this->lakukan('nilai.setuju', $this->isi($id, 85))->assertOk();
        $this->assertSame(['2026-12-01 09:00:00', 20000], [$this->nilai($id)->terbit_at, (int) $this->nilai($id)->honor_mutu]);
    }

    public function test_ambang_baru_tidak_menahan_tulisan_lama(): void
    {
        foreach (range(1, 3) as $_) {
            $this->terima('r', 85);
        }
        $this->lakukan('honor.aturan', ['jenis' => 'r', 'ambang' => 5, 'tarif' => [100000, 90000, 80000, 70000], 'khusus' => 100000, 'pembaca_maks' => 50000, 'minimal' => 0, 'skor_peringkat' => [100, 98, 96, 94, 92, 90], 'alasan' => 'x'])->assertOk();
        $this->lakukan('honor.mulai', ['tanggal' => '2026-12-20'])->assertOk();
        $this->malam('2027-01-01 00:20:00');
        $this->assertDatabaseHas('honor_batch', ['jumlah' => 3, 'ambang' => 3]);
    }

    public function test_rekap_tidak_dobel_dan_koreksi_pembaca_bisa_dicabut(): void
    {
        DB::table('partners')->insert(['user_id' => $this->m->id, 'certification' => 'X', 'specializations' => '[]', 'is_verified' => false, 'created_at' => now(), 'updated_at' => now()]);
        foreach (range(1, 3) as $_) {
            $this->terima('r', 85);
        }
        $this->malam('2027-01-01 00:20:00');
        $this->assertCount(3, app(RekapHonor::class)->bulan('2026-12'));

        $this->hybrid();
        $id = $this->terima('a', 85);
        $this->dibaca($id, 4);
        $this->malam('2027-01-16 00:20:00');
        $no = $this->nilai($id)->id;
        $this->lakukan('nilai.koreksi', ['id' => $no, 'pembaca' => 0, 'alasan' => 'Salah'])->assertOk();
        $this->assertSame(0, (int) $this->nilai($id)->pembaca);
        $this->lakukan('nilai.koreksi', ['id' => $no, 'pembaca_sistem' => true, 'alasan' => 'Ternyata wajar'])->assertOk();
        $this->assertSame([null, 4], [$this->nilai($id)->pembaca_koreksi, (int) $this->nilai($id)->pembaca]);
    }

    public function test_orang_tim_yang_punya_baris_mitra_tetap_bisa_menerbitkan(): void
    {
        $this->hybrid();
        DB::table('honor_aturan')->update(['created_at' => now()->subDay()]);
        $this->m->assignRole('tim_internal');
        $id = $this->naskah('a');
        $this->lakukan('article.publish', ['id' => $id])->assertOk();
        $this->assertArrayNotHasKey('tanpaNilai', app(RekapHonor::class)->untukReview(app(DasborData::class))['nilai'][$id]);
        $this->assertDatabaseMissing('honor_nilai', ['tulisan_id' => substr($id, 1)]);
    }

    public function test_penerbitan_yang_langsung_diurungkan_belum_dihitung_tayang(): void
    {
        $this->hybrid();
        $id = $this->naskah('a');
        $this->lakukan('nilai.setuju', $this->isi($id, 85))->assertOk();
        $ref = $this->lakukan('article.publish', ['id' => $id])->assertOk()->json('ref');
        $this->travel(2)->minutes();
        $this->lakukan('article.publish.undo', ['ref' => $ref])->assertOk();
        $this->assertNull($this->nilai($id)->terbit_at);
        $this->travelTo('2026-12-08 09:00:00');
        $this->lakukan('article.publish', ['id' => $id])->assertOk();
        $this->assertSame('2026-12-08 09:00:00', $this->nilai($id)->terbit_at);
    }
}
