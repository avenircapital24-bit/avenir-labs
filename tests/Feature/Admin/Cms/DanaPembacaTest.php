<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\User;
use App\Services\Honor\AturanHonor;
use App\Services\Honor\DanaPembaca;
use App\Services\Honor\HonorMitra;
use App\Services\Honor\RekapHonor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Dana pembaca bulanan menurut pedoman v1.3. Semua nama, tulisan, dan angkanya karangan. */
class DanaPembacaTest extends CmsTestCase
{
    private User $m;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->m = $this->mitra('Mitra Satu');
    }

    /** Dana mulai Januari 2027, lalu pindah ke tengah bulan itu */
    private function mulai(?int $nominal = null): void
    {
        $this->lakukan('honor.mulai', ['bulan' => '2027-01'])->assertOk();
        $this->travelTo('2027-01-10 09:00:00');
        $nominal === null || $this->isi($nominal);
    }

    private function isi(?int $nominal, ?string $periode = null, ?string $alasan = null)
    {
        return $this->lakukan('dana.isi', ['periode' => $periode ?? now()->format('Y-m'), 'nominal' => $nominal, 'alasan' => $alasan])->assertOk();
    }

    /** Tulisan lama yang sudah tayang sebelum dananya mulai */
    private function lama(string $j = 'a', ?User $u = null, array $o = []): string
    {
        $u = ($u ?? $this->m)->id;
        $dulu = ['status' => 'published', 'created_at' => '2026-10-05 09:00:00'];

        return $j === 'r' ? 'r'.$this->riset($o + $dulu + ['author_id' => $u]) : 'a'.$this->artikel($o + $dulu + ['user_id' => $u, 'published_at' => '2026-10-05 09:00:00']);
    }

    private function log(string $id, array $o): void
    {
        DB::table($id[0] === 'r' ? 'research_view_logs' : 'article_view_logs')->insert($o + [$id[0] === 'r' ? 'research_id' : 'article_id' => substr($id, 1), 'created_at' => now()]);
    }

    /** $n tamu berbeda, tersebar jam dan jaringannya supaya tidak ditandai janggal */
    private function dibaca(string $id, int $n, ?string $kapan = null, ?string $awal = null): void
    {
        $awal ??= ($id[0] === 'r' ? 20 : 120) + (int) substr($id, 1) % 90; // tiap tulisan punya tamunya sendiri, supaya tidak dianggap mesin
        for ($i = 1; $i <= $n; $i++) {
            $this->log($id, ['ip_address' => "$awal.".intdiv($i, 250).'.'.($i % 250).'.9', 'created_at' => $kapan ?? now()->addMinutes($i * 20)]);
        }
    }

    private function malam(string $kapan): void
    {
        $this->travelTo($kapan);
        $this->artisan('honor:harian')->assertSuccessful();
    }

    private function bagian(string $id, string $periode = '2027-01'): ?int
    {
        $x = DB::table('honor_dana_bagi')->where(['periode' => $periode, 'jenis' => $id[0], 'tulisan_id' => substr($id, 1)])->value('honor');

        return $x === null ? null : (int) $x;
    }

    private function pembaca(string $id): ?int
    {
        Cache::flush();

        return collect($this->app->make(DanaPembaca::class)->hitung(now()->format('Y-m'))['tulisan'])->firstWhere('id', $id)['pembaca'] ?? null;
    }

    private function bulan(string $p): object
    {
        return DB::table('honor_dana')->where('periode', $p)->first();
    }

    private function saldo(?User $u = null): array
    {
        $r = app()->make(RekapHonor::class);

        return $r->saldo($r->tulisan(($u ?? $this->m)->id));
    }

    /* ---------- Rumus ---------- */

    public function test_pembagian_dibulatkan_ke_bawah_dan_dibatasi(): void
    {
        $this->assertSame([[1 => 100000, 2 => 80000], 320000], AturanHonor::bagi(500000, 20, [1 => 84, 2 => 16])); // yang pertama kena batas 20%
        $this->assertSame([[1 => 100000], 400000], AturanHonor::bagi(500000, 20, [1 => 7])); // cuma satu tulisan
        $this->assertSame([[1 => 14, 2 => 14, 3 => 14, 4 => 14, 5 => 14, 6 => 14, 7 => 14], 2], AturanHonor::bagi(100, 20, array_fill(1, 7, 3))); // sama banyak dapat sama besar
        $this->assertSame([[1 => 0, 2 => 0], 500000], AturanHonor::bagi(500000, 20, [1 => 0, 2 => 0])); // tanpa pembaca
        $this->assertSame([[], 500000], AturanHonor::bagi(500000, 20, []));
        $this->assertSame([[1 => 0], 0], AturanHonor::bagi(0, 20, [1 => 9]));
        $this->assertSame([[1 => 50, 2 => 50], 0], AturanHonor::bagi(100, 100, [1 => 1, 2 => 1]));
        mt_srand(27);
        for ($i = 0; $i < 400; $i++) {
            $dana = mt_rand(0, 30_000_000);
            $batas = mt_rand(1, 100);
            $baca = array_map(fn () => mt_rand(0, 3) ? mt_rand(0, 4000) : 0, range(1, mt_rand(1, 60)));
            [$bagi, $sisa] = AturanHonor::bagi($dana, $batas, $baca);
            $this->assertSame($dana, array_sum($bagi) + $sisa);
            $this->assertGreaterThanOrEqual(0, $sisa);
            $this->assertLessThanOrEqual(intdiv($dana * $batas, 100), max($bagi));
            foreach ($baca as $k => $n) {
                $n || $this->assertSame(0, $bagi[$k]);
            }
        }
    }

    /* ---------- Bulan mulai dan nominal ---------- */

    public function test_belum_ada_dana_sampai_bulan_mulainya_diisi(): void
    {
        $id = $this->lama();
        $this->dibaca($id, 5);
        $this->lakukan('dana.isi', ['periode' => '2027-01', 'nominal' => 500000])->assertStatus(409);
        $this->lakukan('dana.koreksi', ['id' => $id, 'pembaca' => 1, 'alasan' => 'x'])->assertStatus(409);
        $this->malam('2027-01-01 00:20:00');
        $this->assertDatabaseCount('honor_dana', 0);
        $halaman = fn () => $this->actingAs($this->admin)->getJson('/admin/cms/menu/honor')->assertOk()->json('dana');
        $this->assertSame([false, null], [$halaman()['jalan'], $halaman()['kini']]);
        $this->lakukan('honor.mulai', ['bulan' => '2027-02'])->assertOk();
        $this->isi(500000, '2027-02'); // boleh disiapkan sebelum bulannya mulai
        $this->lakukan('dana.isi', ['periode' => '2027-01', 'nominal' => 500000])->assertStatus(409);
        $this->malam('2027-02-01 00:20:00');
        $this->assertDatabaseMissing('honor_dana', ['periode' => '2027-01']); // Desember dan Januari tidak pernah dihitung
        $this->assertTrue($halaman()['jalan']);
        $this->lakukan('honor.mulai', ['bulan' => '2027-03'])->assertStatus(409);
        $this->lakukan('honor.mulai', ['bulan' => null])->assertStatus(409);
    }

    public function test_nominal_dan_setelan_dijaga(): void
    {
        $this->mulai(400000);
        $v = ['periode' => '2027-01', 'nominal' => 500000];
        $this->lakukan('dana.isi', $v)->assertStatus(409); // mengubah yang sudah diisi wajib alasan
        $this->lakukan('dana.isi', ['alasan' => 'Naik'] + $v)->assertOk();
        $this->lakukan('dana.isi', ['alasan' => 'Naik'] + $v, $this->tim)->assertForbidden();
        $this->lakukan('dana.isi', ['nominal' => -1, 'alasan' => 'x'] + $v)->assertStatus(422);
        $this->lakukan('dana.isi', ['nominal' => DanaPembaca::MAKS + 1, 'alasan' => 'x'] + $v)->assertStatus(422);
        $this->lakukan('dana.isi', ['periode' => '2026-12'] + $v)->assertStatus(409);
        $this->lakukan('dana.isi', ['periode' => '2028-02'] + $v)->assertStatus(409);
        $s = ['porsi_riset' => 60, 'batas_tulisan' => 25, 'persen_usulan' => 12, 'mesin_tulisan' => 10, 'mesin_menit' => 10, 'alasan' => 'Uji'];
        $this->lakukan('dana.setelan', $s, $this->tim)->assertForbidden();
        $this->lakukan('dana.setelan', ['batas_tulisan' => 0] + $s)->assertStatus(422);
        $this->lakukan('dana.setelan', ['porsi_riset' => 101] + $s)->assertStatus(422);
        $this->lakukan('dana.setelan', ['alasan' => ''] + $s)->assertStatus(422);
        $this->lakukan('dana.setelan', $s)->assertOk();
        $this->assertDatabaseHas('honor_setelan', ['porsi_riset' => 60, 'batas_tulisan' => 25, 'persen_usulan' => 12, 'mulai' => '2027-01']);
        $this->assertSame(['dana.isi', 'dana.isi', 'dana.setelan'], DB::table('honor_catatan')->where('aksi', 'like', 'dana.%')->orderBy('id')->pluck('aksi')->all());
    }

    public function test_usulan_dari_langganan_yang_benar_benar_dibayar_bulan_lalu(): void
    {
        $u = $this->akun('Pelanggan', 'user');
        foreach ([['verified', '2026-12-01 00:00:00', 1000000], ['verified', '2026-12-31 23:59:59', 505], ['verified', '2027-01-01 00:00:00', 7000000], ['verified', '2026-11-30 23:59:59', 7000000], ['pending', null, 7000000], ['rejected', '2026-12-05 09:00:00', 7000000]] as [$st, $kapan, $n]) {
            $this->transfer($u, ['status' => $st, 'verified_at' => $kapan, 'nominal' => $n, 'submitted_at' => $kapan ?? '2026-12-05 09:00:00']);
        }
        $this->transfer($u, ['status' => 'verified', 'verified_at' => '2026-12-05 09:00:00', 'nominal' => 9000000, 'paket' => 'trial']);
        $this->assertSame(['bulan' => '2026-12', 'masuk' => 1000505, 'persen' => 10, 'nominal' => 100050], DanaPembaca::usulan('2027-01'));
    }

    /* ---------- Tutup bulan ---------- */

    public function test_satu_bulan_penuh_lalu_sisanya_pindah(): void
    {
        $lain = $this->mitra('Mitra Lain');
        [$r1, $r2, $a1] = [$this->lama('r'), $this->lama('r', $lain), $this->lama('a')];
        $this->mulai(1000001);
        $this->dibaca($r1, 90);
        $this->dibaca($r2, 10);
        $this->dibaca($a1, 3);
        $this->malam('2027-01-31 00:20:00');
        $this->assertNull($this->bagian($r1)); // bulannya masih jalan
        $this->malam('2027-02-01 00:20:00');
        $this->assertSame([100000, 50000, 100000], [$this->bagian($r1), $this->bagian($r2), $this->bagian($a1)]); // riset 90% dan satu-satunya artikel kena batas 20%
        $b = $this->bulan('2027-01');
        $this->assertSame([0, 150000, 350000, 100, 0, 100000, 400001, 3], array_map(fn ($k) => (int) $b->$k, ['masuk_r', 'dibagi_r', 'sisa_r', 'pembaca_r', 'masuk_a', 'dibagi_a', 'sisa_a', 'pembaca_a']));
        $this->assertSame([100000, 100000], [$this->saldo()['r']['saldo'], $this->saldo()['a']['saldo']]);

        // Februari: sisa ditambah dana baru, dan orang yang sama dihitung lagi di bulan yang baru
        $this->travelTo('2027-02-10 09:00:00');
        $this->isi(200000);
        $this->dibaca($r1, 10);
        $this->malam('2027-03-01 00:20:00');
        $this->assertSame(90000, $this->bagian($r1, '2027-02')); // 20% dari 350.000 + 100.000
        $f = $this->bulan('2027-02');
        $this->assertSame([350000, 360000, 400001, 500001], [(int) $f->masuk_r, (int) $f->sisa_r, (int) $f->masuk_a, (int) $f->sisa_a]);
    }

    public function test_ditutup_dua_kali_hasilnya_tetap(): void
    {
        $ids = array_map(fn () => $this->lama('a'), range(1, 10));
        $this->mulai(1000000);
        foreach ($ids as $i => $id) {
            $this->dibaca($id, $i + 1);
        }
        $this->malam('2027-02-01 00:20:00');
        $foto = fn () => [DB::table('honor_dana')->get()->toArray(), DB::table('honor_dana_bagi')->get()->toArray(), DB::table('honor_batch')->get()->toArray(), DB::table('honor_catatan')->count()];
        $awal = $foto();
        $this->assertDatabaseCount('honor_batch', 1);
        $this->dibaca($ids[0], 50, '2027-01-15 10:00:00', '99'); // tayangan yang baru tercatat setelah ditutup
        $this->assertSame(0, app(DanaPembaca::class)->tutup());
        $this->artisan('honor:harian');
        $this->lakukan('honor.tutup')->assertOk()->assertJsonPath('batch', 0);
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/honor')->assertOk();
        $this->assertEquals($awal, $foto());
        $this->lakukan('dana.isi', ['periode' => '2027-01', 'nominal' => 9000000, 'alasan' => 'x'])->assertStatus(409); // sudah selesai
    }

    public function test_bulan_yang_terlewat_ditutup_berurutan_dan_setelan_baru_tidak_mengubahnya(): void
    {
        $id = $this->lama('r');
        $this->mulai(1000000);
        $this->dibaca($id, 2);
        $this->isi(400000, '2027-02');
        $this->dibaca($id, 2, '2027-02-05 09:00:00');
        // Jadwal malamnya mati sampai Maret, lalu admin mengubah setelan lebih dulu
        $this->travelTo('2027-03-03 09:00:00');
        $this->lakukan('dana.setelan', ['porsi_riset' => 100, 'batas_tulisan' => 100, 'persen_usulan' => 10, 'mesin_tulisan' => 10, 'mesin_menit' => 10, 'alasan' => 'Uji'])->assertOk();
        $this->assertSame([100000, 120000], [$this->bagian($id), $this->bagian($id, '2027-02')]); // 20% dari 500.000, lalu 20% dari 400.000 + 200.000
        $this->assertSame([50, 20], [(int) $this->bulan('2027-02')->porsi_riset, (int) $this->bulan('2027-02')->batas_tulisan]);
        $this->dibaca($id, 1);
        $this->isi(10000);
        $this->malam('2027-04-01 00:20:00');
        $this->assertSame(490000, $this->bagian($id, '2027-03')); // setelan baru: semuanya, 480.000 + 10.000
    }

    public function test_bulan_tanpa_nominal_tidak_membagi_apa_pun(): void
    {
        $id = $this->lama('r');
        $this->mulai(1000000);
        $this->dibaca($id, 4);
        $this->travelTo('2027-02-10 09:00:00');
        $this->dibaca($id, 4);
        $this->assertTrue($this->actingAs($this->admin)->getJson('/admin/cms/data')->assertOk()->json('dana.kosong'));
        $this->assertNull(app(RekapHonor::class)->untukMitra($this->m->id)['tulisan'][0]['kini']['honor']);
        $this->malam('2027-03-01 00:20:00');
        $f = $this->bulan('2027-02');
        $this->assertSame([null, 400000, 0, 400000, 4], [$f->nominal, (int) $f->masuk_r, (int) $f->dibagi_r, (int) $f->sisa_r, (int) $f->pembaca_r]);
        $this->assertSame(0, $this->bagian($id, '2027-02'));
        $this->travelTo('2027-03-10 09:00:00');
        $this->isi(0); // nol berarti cuma sisanya yang dibagi
        $this->dibaca($id, 4);
        $this->malam('2027-04-01 00:20:00');
        $this->assertSame(80000, $this->bagian($id, '2027-03'));
    }

    public function test_tanpa_pembaca_semuanya_pindah(): void
    {
        $this->lama('r');
        $this->mulai(1000000);
        $this->malam('2027-02-01 00:20:00');
        $this->assertDatabaseCount('honor_dana_bagi', 0);
        $this->assertSame([500000, 500000], [(int) $this->bulan('2027-01')->sisa_r, (int) $this->bulan('2027-01')->sisa_a]);
        $this->assertDatabaseCount('honor_batch', 0);
    }

    public function test_batas_bulan_tepat_tengah_malam(): void
    {
        $id = $this->lama();
        $this->mulai(1000000);
        foreach (['2026-12-31 23:59:59', '2027-01-01 00:00:00', '2027-01-31 23:59:59', '2027-02-01 00:00:00'] as $i => $kapan) {
            $this->log($id, ['ip_address' => "10.$i.1.1", 'created_at' => $kapan]);
        }
        $this->malam('2027-02-01 00:20:00');
        $this->assertSame(2, (int) DB::table('honor_dana_bagi')->value('pembaca'));
    }

    /* ---------- Siapa yang ikut dan siapa yang dihitung ---------- */

    public function test_pembaca_unik_dan_orang_dalam_tidak_ikut(): void
    {
        $id = $this->lama('r');
        $this->mulai(1000000);
        foreach ([$this->m, $this->mitra('Mitra Lain'), $this->mitra('Sudah Dicabut', false), $this->admin, $this->tim] as $u) {
            $this->log($id, ['user_id' => $u->id, 'ip_address' => '1.1.1.1']);
        }
        $orang = $this->akun('Pembaca', 'user');
        foreach (range(1, 3) as $i) {
            $this->log($id, ['user_id' => $orang->id, 'ip_address' => "2.2.2.$i", 'created_at' => now()->addDays($i)]); // satu orang, tiga kali
        }
        $this->dibaca($id, 4);
        $this->dibaca($id, 4, now()->addDays(2)->toDateTimeString()); // tamu yang sama
        foreach (['2001:db8:1:2::1', '2001:db8:1:2:abcd::9', '2001:db8:1:3::1'] as $ip) {
            $this->log($id, ['ip_address' => $ip]); // dua jaringan
        }
        $this->log($id, ['ip_address' => '7.7.7.7', 'mesin' => true]);
        $this->log($id, ['ip_address' => null]);
        $this->assertSame(7, $this->pembaca($id));
    }

    /** Satu tamu membuka tulisan ini dan $lain artikel lain, berjarak $menit menit */
    private function bukaBanyak(string $id, string $ip, int $lain, int $menit): void
    {
        $this->log($id, ['ip_address' => $ip]);
        for ($i = 1; $i <= $lain; $i++) {
            $this->log('a'.$this->artikel(), ['ip_address' => $ip, 'created_at' => now()->addMinutes($i * $menit)]);
        }
    }

    public function test_mesin_disaring_dan_pembaca_rajin_cuma_ditandai(): void
    {
        $id = $this->lama('r');
        $this->mulai(1000000);
        $this->bukaBanyak($id, '36.70.1.1', 5, 1); // 6 tulisan, belum banyak
        $this->bukaBanyak($id, '36.71.1.1', 11, 60); // 12 tulisan berselang sejam: pembaca rajin
        $this->bukaBanyak($id, '66.249.1.1', 11, 1); // 12 tulisan dalam 11 menit: mesin
        foreach (range(0, 11) as $i) { // perayap yang berganti alamat IPv6 di jaringan yang sama
            $this->log($i ? 'a'.$this->artikel() : $id, ['ip_address' => "2404:8000:1:1::$i", 'created_at' => now()->addSeconds($i * 5)]);
        }
        $this->assertSame(3 - 1, $this->pembaca($id));
        $x = collect(app(DanaPembaca::class)->hitung('2027-01')['tulisan'])->firstWhere('id', $id);
        $this->assertSame(['1 dari 2 pembaca itu tamu yang membuka 10 tulisan atau lebih bulan ini'], $x['tanda']);
        $this->lakukan('dana.setelan', ['porsi_riset' => 50, 'batas_tulisan' => 20, 'persen_usulan' => 10, 'mesin_tulisan' => 4, 'mesin_menit' => 5, 'alasan' => 'Uji'])->assertOk();
        $this->assertSame(1, $this->pembaca($id)); // tinggal yang pelan
    }

    public function test_pola_janggal_ditandai_dan_admin_bisa_mengoreksi(): void
    {
        [$id, $lain] = [$this->lama(), $this->lama('a', $this->mitra('Mitra Lain'))];
        $this->mulai(1000000);
        foreach (range(1, 12) as $i) {
            $this->log($id, ['ip_address' => "114.10.20.$i"]);
        }
        $this->dibaca($lain, 12);
        $t = fn () => $this->actingAs($this->admin)->getJson('/admin/cms/data')->assertOk()->json("nilai.$id.kini");
        $this->assertCount(2, $t()['tanda']);
        $v = ['id' => $id, 'pembaca' => 1, 'alasan' => 'Dibuka dari satu kantor'];
        $this->lakukan('dana.koreksi', ['alasan' => ''] + $v)->assertStatus(422);
        $this->lakukan('dana.koreksi', $v, $this->tim)->assertForbidden();
        $this->lakukan('dana.koreksi', ['id' => 'a999999'] + $v)->assertStatus(409);
        $this->lakukan('dana.koreksi', $v)->assertOk();
        $this->assertSame([1, 12, true], [$t()['pembaca'], $t()['sistem'], $t()['dikoreksi']]);
        $this->lakukan('dana.koreksi', ['pembaca' => null] + $v)->assertOk();
        $this->assertSame([12, false], [$t()['pembaca'], $t()['dikoreksi']]);
        $this->lakukan('dana.koreksi', ['pembaca' => 0] + $v)->assertOk();
        $this->malam('2027-02-01 00:20:00');
        $x = DB::table('honor_dana_bagi')->where('tulisan_id', substr($id, 1))->first();
        $this->assertSame([12, 0, 0], [(int) $x->pembaca, (int) $x->koreksi, (int) $x->honor]);
        $this->assertSame(100000, $this->bagian($lain));
        $this->assertDatabaseHas('honor_catatan', ['aksi' => 'dana.koreksi', 'alasan' => 'Dibuka dari satu kantor']);
        $this->m->assignRole('admin');
        $this->lakukan('dana.koreksi', $v, $this->m)->assertStatus(409); // penulisnya sendiri
    }

    public function test_tulisan_yang_ikut_dana(): void
    {
        $nilai = fn (string $id, array $o) => DB::table('honor_nilai')->insert($o + ['jenis' => $id[0], 'tulisan_id' => substr($id, 1), 'user_id' => $this->m->id, 'nama_mitra' => 'Mitra Satu', 'judul' => 'Uji', 'diterima_at' => '2026-10-01 09:00:00', 'aturan_id' => 1]);
        $tim = $this->mitra('Orang Tim');
        $tim->assignRole('tim_internal');
        $l = ['lama' => $this->lama('r'), 'ditolak' => $this->lama('r'), 'brief' => $this->lama('r'), 'tim' => $this->lama('r', $tim), 'timdinilai' => $this->lama('r', $tim), 'turun' => $this->lama('r', null, ['status' => 'draft']), 'bukanmitra' => 'r'.$this->riset(['status' => 'published']), 'pelamar' => $this->lama('r', $this->mitra('Baru Melamar', false))];
        $nilai($l['ditolak'], ['status' => 'ditolak']);
        $nilai($l['brief'], ['status' => 'disetujui', 'khusus' => true, 'terbit_at' => '2026-10-05 09:00:00']);
        $nilai($l['timdinilai'], ['status' => 'disetujui', 'user_id' => $tim->id, 'terbit_at' => '2026-10-05 09:00:00']);
        $this->mulai(1000000);
        $baru = ['status' => 'published', 'created_at' => '2027-01-05 09:00:00', 'first_published_at' => '2027-01-05 09:00:00'];
        $l += ['barutanpanilai' => $this->lama('r', null, $baru), 'baru' => $this->lama('r', null, $baru)];
        $nilai($l['baru'], ['status' => 'disetujui', 'terbit_at' => '2027-01-05 09:00:00']);
        foreach ($l as $id) {
            $this->dibaca($id, 2);
            $this->log($id, ['ip_address' => '9.9.9.'.substr($id, 1), 'created_at' => '2027-01-02 09:00:00']); // sebelum yang baru tayang
        }
        $ikut = collect(app(DanaPembaca::class)->hitung('2027-01')['tulisan'])->pluck('pembaca', 'id');
        $this->assertEquals([$l['lama'] => 3, $l['timdinilai'] => 3, $l['baru'] => 2], $ikut->all());
    }

    public function test_mitra_yang_dicabut_dihitung_sampai_hari_dicabut(): void
    {
        $id = $this->lama();
        $this->mulai(1000000);
        $p = DB::table('partners')->where('user_id', $this->m->id)->value('id');
        $this->log($id, ['ip_address' => '10.1.1.1']);
        $this->travelTo('2027-01-12 09:00:00');
        $this->lakukan('mitra.revoke', ['id' => $p])->assertOk();
        $this->travelTo('2027-01-13 09:00:00');
        $this->log($id, ['ip_address' => '10.2.1.1']);
        $this->assertSame(1, $this->pembaca($id));
        $this->travelTo('2027-01-14 09:00:00');
        $this->lakukan('mitra.approve', ['id' => $p])->assertOk();
        $this->travelTo('2027-01-15 09:00:00');
        $this->log($id, ['ip_address' => '10.3.1.1']);
        $this->assertSame(2, $this->pembaca($id)); // yang membaca selama dicabut tetap tidak dihitung
        $this->lakukan('mitra.revoke', ['id' => $p])->assertOk();
        $this->malam('2027-02-01 00:20:00');
        $this->assertSame(100000, $this->bagian($id)); // yang sudah didapat sebelum dicabut tetap dibayar
    }

    public function test_link_mitra_dihitung_tanpa_menambah_honor(): void
    {
        $this->mulai(1000000);
        $id = $this->lama();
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
        $x = collect(app(DanaPembaca::class)->hitung('2027-01')['tulisan'])->firstWhere('id', $id);
        $this->assertSame([5, 1, 100000], [$x['pembaca'], $x['link'], $x['honor']]);
    }

    /* ---------- Saldo dan pencairan ---------- */

    public function test_bagian_dana_menunggu_ambang_dan_jenisnya_tidak_dicampur(): void
    {
        $r = [$this->lama('r'), $this->lama('r'), $this->lama('r')];
        $a = array_map(fn () => $this->lama('a'), range(1, 9));
        $this->mulai(1000000);
        foreach ([$r[0], $r[1], ...$a] as $id) {
            $this->dibaca($id, 1);
        }
        $this->malam('2027-02-01 00:20:00');
        $this->assertDatabaseCount('honor_batch', 0); // 2 riset dan 9 artikel yang dibaca
        $s = $this->saldo();
        $this->assertSame([2, 3, 200000, 1], [$s['r']['n'], $s['r']['ambang'], $s['r']['saldo'], $s['r']['kurang']]);
        $this->assertSame([9, 10, 9 * 55555, 1], [$s['a']['n'], $s['a']['ambang'], $s['a']['saldo'], $s['a']['kurang']]);

        // Bulan berikutnya riset yang sama dan satu riset lain dibaca: jadi tiga riset, tiap riset dihitung sekali
        $this->travelTo('2027-02-10 09:00:00');
        $this->isi(0);
        $this->dibaca($r[0], 3);
        $this->dibaca($r[2], 1);
        $this->malam('2027-03-01 00:20:00');
        $total = 200000 + 60000 + 60000; // 20% dari sisa 300.000 buat masing-masing
        $this->assertDatabaseHas('honor_batch', ['jenis' => 'r', 'periode' => '2027-02', 'jumlah' => 3, 'total' => $total, 'dana' => $total]);
        $this->assertDatabaseCount('honor_batch', 1);
        $this->assertSame([0, 0, $total, 9], [$this->saldo()['r']['n'], $this->saldo()['r']['saldo'], $this->saldo()['r']['siap'], $this->saldo()['a']['n']]);
        $b = DB::table('honor_batch')->value('id');
        $this->assertSame(4, DB::table('honor_dana_bagi')->where('batch_id', $b)->count());
        $this->actingAs($this->admin)->get('/admin/cms/honor/rekap/2027-02')->assertOk()->assertSee('Mitra Satu')->assertSee(number_format($total, 0, ',', '.'));
        $rekap = app(RekapHonor::class)->bulan('2027-02');
        $this->assertSame([3, $total], [$rekap->count(), $rekap->sum('honor')]);
        $this->lakukan('honor.bayar', ['id' => $b, 'tanggal' => '2027-03-01', 'ref' => 'uji'])->assertOk();
        $k = app()->make(RekapHonor::class)->kartu($this->m->id);
        $this->assertSame([9 * 55555, $total], [$k['saldo'], $k['dibayar']]);
    }

    public function test_honor_mutu_dan_dana_satu_tulisan_dihitung_sekali(): void
    {
        $l = [$this->lama('r'), $this->lama('r'), $this->lama('r')];
        $this->mulai(1000000);
        foreach ($l as $i => $id) {
            DB::table('honor_nilai')->insert(['jenis' => 'r', 'tulisan_id' => substr($id, 1), 'user_id' => $this->m->id, 'nama_mitra' => 'Mitra Satu', 'judul' => 'Uji', 'diterima_at' => now(), 'aturan_id' => 2, 'kualitas' => 85, 'status' => 'disetujui', 'honor_mutu' => 90000, 'honor' => 90000, 'terbit_at' => '2027-01-03 09:00:00', 'final_at' => $i < 2 ? '2027-01-03 09:00:00' : '2027-02-02 09:00:00']);
        }
        $this->dibaca($l[0], 1);
        $this->malam('2027-02-01 00:20:00');
        $this->assertDatabaseCount('honor_batch', 0); // dua riset, walaupun salah satunya punya dua macam honor
        $this->malam('2027-03-01 00:20:00');
        $this->assertDatabaseHas('honor_batch', ['jumlah' => 3, 'total' => 3 * 90000 + 100000, 'dana' => 100000]);
    }

    public function test_tulisan_yang_diturunkan_menahan_bagiannya(): void
    {
        $l = [$this->lama('r'), $this->lama('r'), $this->lama('r')];
        $this->mulai(1000000);
        foreach ($l as $id) {
            $this->dibaca($id, 1);
        }
        $this->travelTo('2027-02-01 00:10:00');
        app(DanaPembaca::class)->tutup();
        DB::table('research')->where('id', substr($l[0], 1))->update(['status' => 'draft']);
        $this->malam('2027-02-01 00:20:00');
        $this->assertDatabaseCount('honor_batch', 0);
        $this->assertSame([2, 200000, 100000], [$this->saldo()['r']['n'], $this->saldo()['r']['saldo'], $this->saldo()['r']['tahan']]);
        DB::table('research')->where('id', substr($l[0], 1))->update(['status' => 'published']);
        $this->malam('2027-03-01 00:20:00');
        $this->assertDatabaseHas('honor_batch', ['jumlah' => 3, 'total' => 300000]);
        $p = DB::table('partners')->where('user_id', $this->m->id)->value('id');
        $this->lakukan('mitra.revoke', ['id' => $p])->assertOk();
        $this->lakukan('mitra.delete', ['ids' => [$p]])->assertStatus(409); // bagiannya belum dibayar
    }

    public function test_bagian_tulisan_yang_dihapus_tidak_menahan_apa_pun(): void
    {
        [$a, $b, $c] = [$this->lama('r'), $this->lama('r'), $this->lama('r')];
        $this->mulai(1000000);
        foreach ([$a, $b, $c] as $id) {
            $this->dibaca($id, 1);
        }
        $this->travelTo('2027-02-01 00:10:00');
        app(DanaPembaca::class)->tutup();
        $keadaan = fn () => collect(app()->make(RekapHonor::class)->untukMitra($this->m->id)['tulisan'])->mapWithKeys(fn ($t) => [$t['id'] => $t['dana'][0]['k'] ?? null])->sortKeys()->all();
        $hapus = fn () => $this->lakukan('mitra.delete', ['ids' => [DB::table('partners')->where('user_id', $this->m->id)->value('id')]]);
        DB::table('research')->where('id', substr($a, 1))->update(['status' => 'draft']);
        DB::table('research')->where('id', substr($b, 1))->delete();
        $this->assertEquals([$a => 'tahan', $b => 'hangus', $c => 'saldo'], $keadaan());
        $s = $this->saldo()['r'];
        $this->assertSame([100000, 100000, 1], [$s['saldo'], $s['tahan'], $s['n']]);
        $this->lakukan('mitra.revoke', ['id' => DB::table('partners')->where('user_id', $this->m->id)->value('id')])->assertOk();
        DB::table('research')->where('id', substr($c, 1))->delete();
        $hapus()->assertStatus(409); // satu masih bisa tayang lagi
        DB::table('research')->where('id', substr($a, 1))->delete();
        $hapus()->assertOk();
    }

    public function test_nominal_yang_disiapkan_ikut_bulan_mulainya(): void
    {
        $this->lakukan('honor.mulai', ['bulan' => '2027-01'])->assertOk();
        $this->isi(500000, '2027-01');
        $this->isi(700000, '2027-03');
        $this->lakukan('honor.mulai', ['bulan' => null])->assertOk();
        $this->assertDatabaseCount('honor_dana', 2);
        $this->lakukan('honor.mulai', ['bulan' => '2027-03'])->assertOk();
        $this->assertSame(['2027-03'], DB::table('honor_dana')->pluck('periode')->all());
        $this->assertDatabaseHas('honor_catatan', ['aksi' => 'dana.batal', 'objek_id' => 202701]);
    }

    /* ---------- Yang dilihat mitra ---------- */

    public function test_mitra_cuma_melihat_bagiannya_sendiri_dan_perkiraannya_ditandai(): void
    {
        $lain = $this->mitra('Mitra Rahasia');
        [$punya, $orang] = [$this->lama('r'), $this->lama('r', $lain, ['title' => 'Laporan Orang Lain'])];
        $this->mulai(7654321);
        $this->dibaca($punya, 1);
        $this->dibaca($orang, 9);
        $this->actingAs($this->m)->get('/mitra/honor')->assertOk()->assertDontSee('Mitra Rahasia')->assertDontSee('Laporan Orang Lain')->assertDontSee('7654321')->assertDontSee('3827160');
        $d = app(RekapHonor::class)->untukMitra($this->m->id);
        $this->assertSame([382716, 1, true], [$d['dana']['kira'], $d['dana']['pembaca'], $d['dana']['ada']]);
        $this->assertSame(['pembaca' => 1, 'link' => 0, 'honor' => 382716], $d['tulisan'][0]['kini']);
        $this->assertSame([], $d['tulisan'][0]['dana']);
        $this->assertSame(0, $d['saldo']['r']['saldo']); // perkiraan tidak pernah ikut saldo
        $this->malam('2027-02-01 00:20:00');
        $d = app()->make(RekapHonor::class)->untukMitra($this->m->id);
        $this->assertSame([382716, 382716], [$d['tulisan'][0]['dana'][0]['honor'], $d['saldo']['r']['saldo']]);
    }
}
