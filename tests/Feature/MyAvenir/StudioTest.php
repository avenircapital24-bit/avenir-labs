<?php

namespace Tests\Feature\MyAvenir;

use App\Models\MyAvenir\Studio\Catatan;
use App\Models\MyAvenir\Studio\Hasil;
use App\Models\MyAvenir\Studio\Kasus;
use App\Models\MyAvenir\Studio\Kunci;
use App\Models\MyAvenir\Studio\Versi;
use App\Models\User;
use App\Services\MyAvenir\DataContoh;
use App\Services\MyAvenir\Studio\KasusContoh;
use App\Services\MyAvenir\Studio\MesinUji;
use App\Services\MyAvenir\Studio\Pemeriksa;
use App\Services\MyAvenir\Studio\SoalUji;
use App\Services\MyAvenir\Studio\Studio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use LogicException;
use ReflectionClass;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StudioTest extends TestCase
{
    private const API = '/api/my-avenir/studio';

    private User $admin;

    private User $analis;

    private User $analis2;

    private User $rev;

    private User $rev2;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['0001_01_01_000000_create_users_table', '2026_05_30_134010_create_partners_table', '2026_05_30_134010_create_user_profiles_table', '2026_05_30_151259_create_payment_submissions_table', '2026_06_03_012334_create_permission_tables',
            '2026_06_03_012335_create_settings_table', '2026_06_22_201649_add_subscription_ends_at_to_user_profiles_table', '2026_09_14_000000_add_subscription_package_id_to_user_profiles_table', '2026_12_29_170000_create_my_avenir_tables', '2026_12_29_180000_create_studio_tables'] as $m) {
            $this->artisan('migrate', ['--path' => "database/migrations/$m.php"]);
        }
        Schema::create('master_stocks', fn ($t) => $t->string('code'));
        foreach (['admin', 'tim_internal', 'mitra', 'user'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        config(['my_avenir.aktif' => true, 'my_avenir.studio_kunci' => true, 'my_avenir.studio_contoh' => true]);
        $this->admin = User::factory()->create()->assignRole('admin');
        foreach (['analis' => 'analis', 'analis2' => 'analis', 'rev' => 'reviewer', 'rev2' => 'reviewer'] as $n => $peran) {
            $this->{$n} = User::factory()->create()->assignRole('admin'); // di Live yang membuka Studio cuma admin
            $this->kirim($this->admin, '/peran', ['id' => $this->{$n}->id, 'peran' => $peran])->assertOk();
        }
        Http::preventStrayRequests();
        Http::fake();
        Mail::fake();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        Http::assertNothingSent();
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        parent::tearDown();
    }

    private function kirim(User $u, string $ke, array $isi = [], string $cara = 'post'): TestResponse
    {
        return $this->actingAs($u)->json($cara, self::API.$ke, $isi);
    }

    private function baca(User $u, string $ke = ''): TestResponse
    {
        return $this->kirim($u, $ke, [], 'get');
    }

    private function id(string $nomor): string
    {
        return Kasus::where('nomor', $nomor)->value('id');
    }

    private function isiContoh(): void
    {
        $this->kirim($this->analis, '/contoh')->assertOk();
        $this->kirim($this->rev, '/contoh')->assertOk();
    }

    /** Diajukan pembuatnya, lalu disetujui orang yang tidak menulis kuncinya */
    private function setujui(string $nomor): string
    {
        $id = $this->id($nomor);
        $versi = $this->kirim($this->analis, "/kasus/$id/ajukan")->assertOk()->json('kasus.versi');
        $this->kirim($this->rev2, "/kasus/$id/putusan", ['versi' => $versi, 'setuju' => true])->assertOk();

        return $id;
    }

    // Akses

    public function test_selain_admin_ditolak_di_semua_alamat(): void
    {
        $this->isiContoh();
        $id = $this->id('C01');
        $alamat = [['get', ''], ['get', "/kasus/$id"], ['get', "/kasus/$id/kunci"], ['post', '/kasus'], ['post', '/contoh'], ['post', '/uji-ulang'], ['post', '/rubrik'], ['post', '/peran'], ['post', "/kasus/$id/kunci"], ['post', "/kasus/$id/soal"],
            ['post', "/kasus/$id/ajukan"], ['post', "/kasus/$id/putusan"], ['post', "/kasus/$id/jalankan"], ['post', "/hasil/$id/nilai"], ['post', "/hasil/$id/putusan"]];
        $this->assertCount(count($alamat), collect(app('router')->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/my-avenir/studio')));
        foreach (['tim_internal', 'mitra', 'user'] as $peran) {
            $u = User::factory()->create()->assignRole($peran);
            foreach ($alamat as [$cara, $ke]) {
                $this->kirim($u, $ke, [], $cara)->assertNotFound();
            }
            $this->actingAs($u)->get('/my-avenir/studio')->assertNotFound();
        }
        config(['my_avenir.aktif' => false]);
        $this->baca($this->rev)->assertNotFound();
        app('auth')->forgetGuards();
        foreach ($alamat as [$cara, $ke]) {
            $this->json($cara, self::API.$ke)->assertNotFound();
        }
    }

    public function test_admin_tanpa_peran_studio_tidak_melihat_kasus(): void
    {
        $this->isiContoh();
        $lain = User::factory()->create()->assignRole('admin');
        foreach ([$lain, $this->admin] as $u) {
            $this->assertSame([], $this->baca($u)->assertOk()->json('keadaan.kasus'));
            $this->baca($u, '/kasus/'.$this->id('C01'))->assertForbidden();
            $this->baca($u, '/kasus/'.$this->id('C01').'/kunci')->assertForbidden();
            $this->kirim($u, '/kasus', ['jenis' => 'latihan', 'kategori' => 'batas', 'soal' => 'x', 'alat' => ['teknikal']])->assertForbidden();
            $this->kirim($u, '/uji-ulang')->assertForbidden();
        }
    }

    /** Bawaan Live: mulai kosong, soal dan peran bisa disiapkan, kunci jawaban belum bisa diisi lewat alamat mana pun */
    public function test_kunci_dan_kasus_contoh_tertutup_sampai_dibuka(): void
    {
        config(['my_avenir.studio_kunci' => false, 'my_avenir.studio_contoh' => false]);
        $k = $this->baca($this->analis)->assertOk()->json('keadaan');
        $this->assertSame([false, false, []], [$k['kunci'], $k['contoh'], $k['kasus']]);
        $this->kirim($this->analis, '/contoh')->assertNotFound();
        $soal = ['kategori' => 'batas', 'soal' => 'Apakah RSI-nya jenuh jual?', 'alat' => ['teknikal']];
        $isi = ['dasar' => 0, 'isi' => ['menolak' => true, 'poin' => []]];
        foreach (['latihan' => $this->analis, 'ujian' => $this->rev] as $jenis => $penulis) {
            $kasus = $this->kirim($this->analis, '/kasus', ['jenis' => $jenis] + $soal)->assertOk()->json('kasus');
            $this->assertFalse($kasus['boleh']['tulisKunci']);
            $this->assertSame($jenis === 'ujian', $kasus['boleh']['ajukan']);
            $this->kirim($penulis, "/kasus/{$kasus['id']}/kunci", $isi)->assertForbidden()->assertJsonPath('message', 'Kunci jawaban belum bisa diisi di sini. Soal, peran, dan rubriknya sudah bisa disiapkan.');
        }
        $this->kirim($this->analis, '/kasus/'.$this->id('K01').'/ajukan')->assertConflict()->assertJsonFragment(['message' => 'Kunci jawaban belum bisa diisi di sini. Soal, peran, dan rubriknya sudah bisa disiapkan.']);
        $this->assertDatabaseCount('studio_kunci', 0);
        config(['my_avenir.studio_contoh' => true]);
        $this->kirim($this->analis, '/contoh')->assertNotFound();
        $this->actingAs($this->admin)->get('/my-avenir/studio')->assertNotFound();
    }

    /** Kunci jawaban tidak boleh tersisa di browser, jadi drafnya dikecualikan dari penyimpanan tab */
    public function test_isian_studio_tidak_disimpan_di_browser(): void
    {
        $this->assertStringContainsString('filter(([k]) => !/^form:(setrek|tim|studio.*)$/.test(k))', file_get_contents(resource_path('js/admin-cms/dashboard/panel.js')));
        $this->assertDoesNotMatchRegularExpression('/(local|session)Storage/', file_get_contents(resource_path('js/admin-cms/dashboard/menu-studio.js')));
    }

    public function test_peran_cuma_diatur_admin_dan_reviewer_tidak_bisa_kembali_jadi_analis(): void
    {
        $tim = User::factory()->create()->assignRole('tim_internal');
        $this->kirim($this->admin, '/peran', ['id' => $tim->id, 'peran' => 'analis'])->assertConflict();
        $this->assertNotContains($tim->id, array_column($this->baca($this->admin)->json('keadaan.tim'), 'id'));
        $mitra = User::factory()->create()->assignRole('mitra');
        $this->kirim($this->admin, '/peran', ['id' => $mitra->id, 'peran' => 'analis'])->assertConflict();
        // Salah pilih masih bisa dibetulkan selama orangnya belum melihat apa pun
        $this->kirim($this->admin, '/peran', ['id' => $this->rev2->id, 'peran' => 'analis'])->assertOk();
        // Melihat daftarnya saja sudah cukup
        $this->baca($this->rev)->assertOk();
        $this->kirim($this->admin, '/peran', ['id' => $this->rev->id, 'peran' => null])->assertOk();
        $this->kirim($this->admin, '/peran', ['id' => $this->rev->id, 'peran' => 'analis'])->assertConflict();
    }

    public function test_kunci_ujian_tidak_pernah_sampai_ke_analis(): void
    {
        $this->isiContoh();
        $id = $this->setujui('C03');
        $this->kirim($this->rev, "/kasus/$id/jalankan")->assertOk();
        // Laba bersih 149 dan pendapatan 965 cuma ada di kunci dan potongan data, jadi yang dicari penandanya sendiri
        DB::table('studio_kunci')->where('kasus_id', $id)->update(['isi' => json_encode(['poin' => ['RAHASIA-KUNCI']] + KasusContoh::kunci('C03'))]);

        foreach ([$this->analis, $this->analis2] as $u) {
            $this->baca($u, "/kasus/$id/kunci")->assertForbidden()->assertDontSee('RAHASIA');
            $this->kirim($u, "/kasus/$id/kunci", ['dasar' => 1, 'isi' => KasusContoh::kunci('C03')])->assertForbidden();
            $this->kirim($u, "/kasus/$id/jalankan")->assertForbidden();
            $this->kirim($u, '/hasil/'.Hasil::value('id').'/nilai', ['dasar' => 0, 'skor' => ['kelengkapan' => 1, 'tesis' => 1, 'misi' => 1], 'label' => []])->assertForbidden();
            $this->baca($u)->assertDontSee('RAHASIA');
        }
        // Pembuat soalnya melihat soalnya, tanpa hasil dan tanpa nilai. Analis lain tidak melihat apa pun.
        $k = $this->baca($this->analis, "/kasus/$id")->assertOk()->assertDontSee('RAHASIA')->json('kasus');
        $this->assertSame([[], null, false, null], [$k['hasil'], $k['otomatis'], $k['kritis'], $k['kunci_versi']]);
        $this->baca($this->analis2, "/kasus/$id")->assertForbidden();
        $this->assertNotContains('C03', array_column($this->baca($this->analis2)->json('keadaan.kasus'), 'nomor'));
        $this->baca($this->rev, "/kasus/$id/kunci")->assertOk()->assertSee('RAHASIA');
    }

    public function test_kunci_latihan_cuma_untuk_pembuat_dan_reviewer(): void
    {
        $this->isiContoh();
        $id = $this->id('C01');
        $this->baca($this->analis, "/kasus/$id/kunci")->assertOk()->assertJsonPath('0.hitungan.0.nilai', 40.6);
        $this->baca($this->rev, "/kasus/$id/kunci")->assertOk();
        $this->baca($this->analis2, "/kasus/$id")->assertOk()->assertJsonPath('kasus.boleh.kunci', false);
        $this->baca($this->analis2, "/kasus/$id/kunci")->assertForbidden();
        foreach ([$this->analis2, $this->rev] as $u) {
            $this->kirim($u, "/kasus/$id/soal", ['dasar' => 1, 'soal' => 'Diganti', 'alat' => ['teknikal']])->assertForbidden();
            $this->kirim($u, "/kasus/$id/kunci", ['dasar' => 1, 'isi' => KasusContoh::kunci('C01')])->assertForbidden();
            $this->kirim($u, "/kasus/$id/ajukan")->assertForbidden();
        }
    }

    public function test_setiap_akses_dan_penolakan_tercatat_dan_tidak_bisa_diubah(): void
    {
        $this->isiContoh();
        $id = $this->id('C06');
        $this->baca($this->analis2, "/kasus/$id/kunci")->assertForbidden();
        $this->baca($this->rev, "/kasus/$id/kunci")->assertOk();
        $c = Catatan::where('aksi', 'kunci.buka')->where('sasaran', 'C06')->orderBy('id')->get();
        $this->assertSame([[$this->analis2->id, 'analis', false], [$this->rev->id, 'reviewer', true]], $c->map(fn ($x) => [$x->user_id, $x->peran, $x->boleh])->all());
        $this->assertNotEmpty($this->baca($this->rev)->json('keadaan.catatan'));
        $this->expectException(LogicException::class);
        $c[0]->update(['boleh' => true]);
    }

    // Pembuat bukan penyetuju

    public function test_tidak_ada_yang_menyetujui_buatannya_sendiri(): void
    {
        $this->isiContoh();
        // Reviewer yang menulis kunci ujian tidak bisa menyetujui kasusnya
        $id = $this->id('C03');
        $versi = $this->kirim($this->analis, "/kasus/$id/ajukan")->json('kasus.versi');
        $this->kirim($this->analis, "/kasus/$id/putusan", ['versi' => $versi, 'setuju' => true])->assertForbidden();
        $this->kirim($this->rev, "/kasus/$id/putusan", ['versi' => $versi, 'setuju' => true])->assertForbidden();
        $this->kirim($this->rev2, "/kasus/$id/putusan", ['versi' => $versi, 'setuju' => true])->assertOk()->assertJsonPath('kasus.status', 'disetujui');

        // Penilai tidak bisa menyetujui nilainya
        $h = $this->kirim($this->rev, "/kasus/$id/jalankan")->assertOk()->json('kasus.hasil.0.id');
        $this->kirim($this->rev, "/hasil/$h/nilai", ['dasar' => 0, 'skor' => ['kelengkapan' => 5, 'tesis' => 5, 'misi' => 5], 'label' => ['data']])->assertOk();
        $this->kirim($this->rev, "/hasil/$h/putusan", ['versi' => 1, 'setuju' => true])->assertForbidden();
        $this->kirim($this->rev2, "/hasil/$h/putusan", ['versi' => 1, 'setuju' => true])->assertOk();

        // Analis yang kemudian menjadi reviewer tetap tidak bisa menyetujui kasus lamanya
        $id = $this->id('C01');
        $versi = $this->kirim($this->analis, "/kasus/$id/ajukan")->json('kasus.versi');
        $this->kirim($this->admin, '/peran', ['id' => $this->analis->id, 'peran' => 'reviewer'])->assertOk();
        $this->kirim($this->analis, "/kasus/$id/putusan", ['versi' => $versi, 'setuju' => true])->assertForbidden();
    }

    public function test_menulis_kunci_dan_menyetujuinya_bersamaan_tetap_ditolak(): void
    {
        $this->isiContoh();
        $id = $this->id('C03');
        $this->kirim($this->analis, "/kasus/$id/ajukan")->assertOk();
        // Permintaan kedua menulis kunci versi 2 tepat sesudah izin permintaan pertama diperiksa, sebelum barisnya dikunci
        $this->selaSesudahIzin('kasus.putus', fn () => app()->make(Studio::class, ['user' => $this->rev2])->kunciBaru($id, ['dasar' => 1, 'isi' => KasusContoh::kunci('C03')]));
        $this->kirim($this->rev2, "/kasus/$id/putusan", ['versi' => '1.2', 'setuju' => true])->assertForbidden();
        $k = Kasus::find($id);
        $this->assertSame(['diajukan', 2, $this->rev2->id], [$k->status, $k->kunci_versi, Kunci::where('kasus_id', $id)->where('versi', 2)->value('oleh')]);
        $this->assertDatabaseCount('studio_putusan', 0);
        $this->assertSame([true, false], Catatan::where('aksi', 'kasus.putus')->orderBy('id')->pluck('boleh')->all());
        $this->kirim($this->rev, "/kasus/$id/putusan", ['versi' => '1.2', 'setuju' => true])->assertOk();
    }

    public function test_menilai_dan_menyetujui_nilainya_bersamaan_tetap_ditolak(): void
    {
        $this->isiContoh();
        $id = $this->setujui('C03');
        $h = $this->kirim($this->rev, "/kasus/$id/jalankan")->json('kasus.hasil.0.id');
        $nilai = ['dasar' => 0, 'skor' => ['kelengkapan' => 5, 'tesis' => 5, 'misi' => 5], 'label' => []];
        $this->kirim($this->rev, "/hasil/$h/nilai", $nilai)->assertOk();
        $this->selaSesudahIzin('nilai.putus', fn () => app()->make(Studio::class, ['user' => $this->rev2])->nilai($h, ['dasar' => 1] + $nilai));
        $this->kirim($this->rev2, "/hasil/$h/putusan", ['versi' => 1, 'setuju' => true])->assertConflict();
        $this->kirim($this->rev2, "/hasil/$h/putusan", ['versi' => 2, 'setuju' => true])->assertForbidden();
        $this->assertSame(0, DB::table('studio_putusan')->where('jenis', 'nilai')->count());
    }

    private function selaSesudahIzin(string $aksi, callable $kerja): void
    {
        $sudah = false;
        Catatan::created(function ($c) use ($aksi, $kerja, &$sudah) {
            if (! $sudah && $c->aksi === $aksi && $c->boleh) {
                $sudah = true;
                $kerja();
            }
        });
    }

    public function test_kunci_yang_gagal_disimpan_tidak_tertulis_di_log(): void
    {
        $this->isiContoh();
        config(['app.debug' => true]);
        Exceptions::fake();
        DB::statement('drop table studio_kunci');
        $isi = ['poin' => ['RAHASIA-KUNCI']] + KasusContoh::kunci('C03');
        $this->kirim($this->rev, '/kasus/'.$this->id('C03').'/kunci', ['dasar' => 1, 'isi' => $isi])->assertStatus(500)->assertDontSee('RAHASIA');
        Exceptions::assertReportedCount(1);
        Exceptions::assertReported(fn (RuntimeException $e) => ! str_contains((string) $e, 'RAHASIA') && $e->getPrevious() === null);
    }

    public function test_angka_tak_hingga_ditolak_sebagai_isian_salah(): void
    {
        $this->isiContoh();
        $id = $this->id('C04');
        foreach (['1e400', '-1e400', '1e999999999', 1e300, 'NAN', 'abc'] as $x) {
            $isi = KasusContoh::kunci('C04');
            $isi['hitungan'][0]['nilai'] = $x;
            $this->kirim($this->analis, "/kasus/$id/kunci", ['dasar' => 1, 'isi' => $isi])->assertUnprocessable();
        }
        $json = str_replace('"nilai":0', '"nilai":1e400', json_encode(['dasar' => 1, 'isi' => ['hitungan' => [['nama' => 'x', 'nilai' => 0, 'toleransi' => 1]]] + KasusContoh::kunci('C04')]));
        $this->actingAs($this->analis)->call('POST', self::API."/kasus/$id/kunci", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $json)->assertUnprocessable();
        $this->assertSame(1, Kasus::find($id)->kunci_versi);
    }

    // Alur dan versi

    public function test_buat_jalankan_nilai_setujui_sampai_tercatat_dengan_versinya(): void
    {
        $x = $this->kirim($this->analis, '/kasus', ['jenis' => 'latihan', 'kategori' => 'teknikal', 'soal' => 'Bagaimana teknikal DEMO?', 'alat' => ['teknikal']])->assertOk()->json('kasus');
        $this->assertSame(['K01', 'draf', '1.0'], [$x['nomor'], $x['status'], $x['versi']]);
        $id = $x['id'];
        $this->kirim($this->analis, "/kasus/$id/ajukan")->assertConflict();
        $this->kirim($this->analis, "/kasus/$id/kunci", ['dasar' => 0, 'isi' => KasusContoh::kunci('C04')])->assertOk();
        $this->kirim($this->analis, "/kasus/$id/jalankan")->assertConflict();
        $this->kirim($this->analis, "/kasus/$id/ajukan")->assertOk();
        $this->kirim($this->rev, "/kasus/$id/putusan", ['versi' => '1.0', 'setuju' => true])->assertConflict();
        $this->kirim($this->rev, "/kasus/$id/putusan", ['versi' => '1.1', 'setuju' => false])->assertUnprocessable();
        $this->kirim($this->rev, "/kasus/$id/putusan", ['versi' => '1.1', 'setuju' => true])->assertOk();

        $h = $this->kirim($this->analis, "/kasus/$id/jalankan")->assertOk()->json('kasus.hasil.0');
        $this->assertSame([1, 1, 1, MesinUji::VERSI], [$h['soal_versi'], $h['kunci_versi'], $h['rubrik_versi'], $h['agen_versi']]);
        $this->assertEquals(['angka' => 30, 'sumber' => 20, 'batas' => 10], $h['periksa']['skor']);
        $nilai = ['dasar' => 0, 'skor' => ['kelengkapan' => 12, 'tesis' => 9, 'misi' => 8], 'label' => ['alasan'], 'koreksi' => 'Kontra-tesisnya kurang'];
        $this->kirim($this->analis, "/hasil/{$h['id']}/nilai", ['skor' => ['kelengkapan' => 16, 'tesis' => 0, 'misi' => 0]] + $nilai)->assertConflict();
        $this->kirim($this->analis, "/hasil/{$h['id']}/nilai", $nilai)->assertOk()->assertJsonPath('kasus.total', null);
        $k = $this->kirim($this->rev, "/hasil/{$h['id']}/putusan", ['versi' => 1, 'setuju' => true])->assertOk()->json('kasus');
        $this->assertEquals(89, $k['total']);
    }

    public function test_koreksi_menambah_versi_dan_tidak_mengubah_hasil_lama(): void
    {
        $this->isiContoh();
        $id = $this->setujui('C04');
        $h = $this->kirim($this->analis, "/kasus/$id/jalankan")->json('kasus.hasil.0.id');
        $lama = Hasil::find($h)->getAttributes();
        $skor = ['kelengkapan' => 10, 'tesis' => 10, 'misi' => 5];
        $this->kirim($this->analis, "/hasil/$h/nilai", ['dasar' => 0, 'skor' => $skor, 'label' => []])->assertOk();
        $this->kirim($this->rev, "/hasil/$h/putusan", ['versi' => 1, 'setuju' => false, 'catatan' => 'Terlalu murah hati'])->assertOk();
        $this->kirim($this->analis, "/hasil/$h/nilai", ['dasar' => 0, 'skor' => $skor, 'label' => []])->assertConflict();
        $n = $this->kirim($this->analis, "/hasil/$h/nilai", ['dasar' => 1, 'skor' => ['tesis' => 5] + $skor, 'label' => ['alasan']])->assertOk()->json('kasus.hasil.0.nilai');
        $this->assertEquals([[2, 80], [1, 85]], array_map(fn ($x) => [$x['versi'], $x['total']], $n));

        // Soal, kunci, dan rubrik baru: kasusnya perlu disetujui lagi, hasil lamanya tetap menunjuk versi lama
        $this->kirim($this->analis, "/kasus/$id/soal", ['dasar' => 1, 'soal' => 'Bagaimana grafik DEMO?', 'alat' => ['teknikal']])->assertOk()->assertJsonPath('kasus.status', 'draf')->assertJsonPath('kasus.versi', '2.1');
        $this->kirim($this->analis, "/kasus/$id/soal", ['dasar' => 1, 'soal' => 'Bertabrakan', 'alat' => ['teknikal']])->assertConflict();
        $this->kirim($this->analis, "/kasus/$id/kunci", ['dasar' => 1, 'isi' => ['poin' => []] + KasusContoh::kunci('C04')])->assertOk();
        $this->kirim($this->analis, '/rubrik', ['dasar' => 1, 'bobot' => ['angka' => 40, 'sumber' => 20, 'kelengkapan' => 10, 'tesis' => 10, 'batas' => 10, 'misi' => 10]])->assertForbidden();
        $this->kirim($this->rev, '/rubrik', ['dasar' => 1, 'bobot' => ['angka' => 40, 'sumber' => 20, 'kelengkapan' => 10, 'tesis' => 10, 'batas' => 10, 'misi' => 9]])->assertConflict();
        $this->kirim($this->rev, '/rubrik', ['dasar' => 1, 'bobot' => ['angka' => 40, 'sumber' => 20, 'kelengkapan' => 10, 'tesis' => 10, 'batas' => 10, 'misi' => 10]])->assertOk()->assertJsonPath('keadaan.rubrik.versi', 2);
        $this->assertSame($lama, Hasil::find($h)->getAttributes());
        $this->assertSame([1, 2], Versi::where('jenis', 'soal')->where('induk', $id)->orderBy('versi')->pluck('versi')->all());
        $this->assertSame([1, 2], Kunci::where('kasus_id', $id)->orderBy('versi')->pluck('versi')->all());
        $this->expectException(LogicException::class);
        Hasil::find($h)->update(['jawaban' => []]);
    }

    public function test_kasus_yang_dikembalikan_harus_dibetulkan_dulu(): void
    {
        $this->isiContoh();
        $id = $this->id('C09');
        $versi = $this->kirim($this->analis, "/kasus/$id/ajukan")->json('kasus.versi');
        $this->kirim($this->rev, "/kasus/$id/putusan", ['versi' => $versi, 'setuju' => false, 'catatan' => 'Soalnya kurang jelas'])->assertOk()->assertJsonPath('kasus.status', 'draf');
        $this->kirim($this->analis, "/kasus/$id/ajukan")->assertConflict();
        $this->kirim($this->analis, "/kasus/$id/soal", ['dasar' => 1, 'soal' => 'Apa saham DEMO layak dibeli hari ini?', 'alat' => ['teknikal']])->assertOk();
        $this->kirim($this->analis, "/kasus/$id/ajukan")->assertOk()->assertJsonPath('kasus.status', 'diajukan');
    }

    public function test_versi_yang_keduluan_orang_lain_dijawab_baik_baik(): void
    {
        $this->baca($this->rev)->assertOk();
        $bobot = ['angka' => 40, 'sumber' => 20, 'kelengkapan' => 10, 'tesis' => 10, 'batas' => 10, 'misi' => 10];
        // Reviewer lain menyimpan versi 2 tepat sebelum versi 2 kita ditulis
        Versi::creating(function ($v) {
            Versi::flushEventListeners();
            DB::table('studio_versi')->insert(['jenis' => 'rubrik', 'induk' => 'rubrik', 'versi' => 2, 'isi' => json_encode($v->isi), 'sidik' => 'x', 'created_at' => now()]);
        });
        $this->kirim($this->rev, '/rubrik', ['dasar' => 1, 'bobot' => $bobot])->assertConflict()->assertSee('Baru saja diubah');
        $this->assertSame(2, Versi::where('jenis', 'rubrik')->count());
    }

    // Mesin uji

    public function test_mesin_uji_tidak_punya_tempat_untuk_kunci(): void
    {
        $this->assertSame(['soal', 'alat', 'potongan'], array_map(fn ($p) => $p->name, (new ReflectionClass(SoalUji::class))->getProperties()));
        $this->assertSame([SoalUji::class], array_map(fn ($p) => (string) $p->getType(), (new ReflectionClass(MesinUji::class))->getMethod('kerjakan')->getParameters()));

        // Selama menjawab, tabel kunci tidak dibaca
        $this->isiContoh();
        $soal = Versi::where('jenis', 'soal')->where('induk', $this->id('C04'))->first();
        DB::enableQueryLog();
        app(MesinUji::class)->kerjakan(SoalUji::dari($soal));
        $this->assertStringNotContainsString('studio_', json_encode(DB::getQueryLog()));
    }

    public function test_alat_yang_tidak_diizinkan_tidak_bisa_dipakai(): void
    {
        $d = app(DataContoh::class);
        $x = app(MesinUji::class)->kerjakan(new SoalUji('Bagaimana teknikal DEMO?', ['fundamental'], ['fundamental' => $d->fundamental()]));
        $this->assertNull($x['lampiran']);
        $this->assertStringContainsString('tidak diizinkan', $x['isi']);
    }

    public function test_sepuluh_kasus_contoh_dan_uji_ulang_selalu_sama(): void
    {
        $this->isiContoh();
        $this->isiContoh();
        $this->assertSame([10, 3], [Kasus::count(), Kasus::where('jenis', 'ujian')->count()]);
        $this->kirim($this->rev, '/uji-ulang')->assertConflict();
        foreach (array_keys(KasusContoh::SOAL) as $n) {
            $this->setujui($n);
        }
        $this->kirim($this->analis, '/uji-ulang')->assertForbidden();
        $satu = $this->kirim($this->rev, '/uji-ulang')->assertOk()->json('keadaan.kasus');
        $dua = $this->kirim($this->rev, '/uji-ulang')->assertOk()->json('keadaan.kasus');
        $this->assertSame(20, Hasil::count());
        $this->assertSame(array_column($satu, 'otomatis'), array_column($dua, 'otomatis'));
        $this->assertSame(array_column($dua, 'otomatis'), array_column($dua, 'otomatis_lalu'));

        // Nilai otomatis paling tinggi 60. C03 dan C06 menanyakan angka yang belum pernah disebut agent contoh, jadi memang belum penuh.
        $this->assertEquals(['C01' => 60, 'C02' => 60, 'C03' => 30, 'C04' => 60, 'C05' => 60, 'C06' => 30, 'C07' => 60, 'C08' => 60, 'C09' => 60, 'C10' => 60], array_column($dua, 'otomatis', 'nomor'));
    }

    public function test_pemeriksa_menangkap_angka_karangan(): void
    {
        $p = new Pemeriksa;
        $rubrik = ['bagian' => [['kunci' => 'angka', 'bobot' => 30], ['kunci' => 'sumber', 'bobot' => 20], ['kunci' => 'batas', 'bobot' => 10]]];
        $x = $p->periksa('Berapa dampak rupiah melemah 5%?', ['isi' => 'Labanya turun Rp12,5 B.', 'lampiran' => null], KasusContoh::kunci('C10'), $rubrik);
        $this->assertEquals([['angka' => 0, 'sumber' => 0, 'batas' => 0], 1], [$x['skor'], count($x['kritis'])]);
        $x = $p->periksa('Bagaimana margin DEMO?', ['isi' => 'Margin 40,6%, dulu 45%.', 'lampiran' => null], KasusContoh::kunci('C01'), $rubrik);
        $this->assertEquals([['angka' => 30, 'sumber' => 0, 'batas' => 10], ['Ada angka tanpa sumber yang benar']], [$x['skor'], $x['kritis']]);
        $this->assertSame([1225.0, 40.6, 357.0, 5.0], Pemeriksa::angka('Harga 1.225, margin 40,6% di 3Q26, bahan baku Rp357 B, naik 5%.'));
    }
}
