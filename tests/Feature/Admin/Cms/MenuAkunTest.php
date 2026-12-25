<?php

namespace Tests\Feature\Admin\Cms;

use App\Exports\UsersExport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class MenuAkunTest extends CmsTestCase
{
    public function test_cuma_admin_yang_bisa_mencari_akun_dan_menjalankan_tindakannya(): void
    {
        $u = $this->akun('Sasaran', 'subscriber');
        $isi = ['account.active' => ['id' => $u->id, 'aktif' => false], 'account.role' => ['id' => $u->id, 'peran' => 'admin'], 'member.delete' => ['ids' => [$u->id]]];
        $this->getJson('/admin/cms/menu/member')->assertUnauthorized();
        foreach ([$this->tim, $this->akun('Pembaca', 'subscriber'), $this->mitra('Mitra')] as $siapa) {
            $this->actingAs($siapa)->getJson('/admin/cms/menu/member')->assertForbidden();
            foreach ($isi as $nama => $x) {
                $this->lakukan($nama, $x, $siapa)->assertForbidden();
            }
            $this->lakukan('account.active.undo', ['ref' => 1], $siapa)->assertForbidden();
        }
        $u->refresh();
        $this->assertSame(['subscriber'], $u->getRoleNames()->all());
        $this->assertNotNull($u->email_verified_at);
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/member')->assertOk();
    }

    public function test_pencarian_memakai_saringan_yang_sama_dengan_halaman_lama(): void
    {
        $gratis = $this->akun('Gita Gratis', 'user', ['phone_number' => '0812999']);
        $aktif = $this->akun('Aldi Aktif', 'subscriber', ['is_subscriber' => true, 'subscription_package_id' => $this->paket(), 'subscription_ends_at' => now()->addDays(9)]);
        $this->mitra('Mira Mitra');
        $gratis->forceFill(['email_verified_at' => null])->save();

        $nama = fn (string $q) => collect($this->actingAs($this->admin)->getJson('/admin/cms/menu/member?'.$q)->assertOk()->json('rows'))->pluck('nama')->sort()->values()->all();
        $this->assertSame(['Gita Gratis'], $nama('q=0812999'));
        $this->assertSame(['Gita Gratis'], $nama('q='.urlencode($gratis->email)));
        $this->assertSame(['Mira Mitra'], $nama('peran=mitra'));
        $this->assertSame(['Aldi Aktif'], $nama('st=aktif'));
        $this->assertSame(['Gita Gratis'], $nama('ak=belum'));
        $this->assertSame([], $nama('q=nggak-ada-orangnya'));
        $baris = $this->getJson('/admin/cms/menu/member?q=Mira')->json('rows.0');
        $this->assertSame(['mitra'], $baris['peran']);
        $this->assertSame('Research Partner', $baris['jabatan']);
        $this->getJson('/admin/cms/menu/member?q[]=x')->assertStatus(422);
        $this->getJson('/admin/cms/menu/member?ak=entah')->assertStatus(422);
    }

    public function test_lanjutan_daftar_dan_akun_tanpa_profil(): void
    {
        $baris = [];
        for ($i = 0; $i < 405; $i++) {
            $w = now()->subDays(3)->subMinutes($i > 390 ? $i : 0); // sebagian besar daftar di detik yang sama, seperti hasil impor
            $baris[] = ['id' => (string) Str::uuid(), 'name' => "Massal $i", 'email' => "massal$i@lokal.test", 'password' => 'x', 'created_at' => $w, 'updated_at' => $w];
        }
        DB::table('users')->insert($baris);
        $ids = [];
        $batas = '';
        for ($n = 0; $batas !== null && $n < 5; $n++) {
            $r = $this->actingAs($this->admin)->getJson('/admin/cms/menu/member?q=Massal'.($batas ? '&sebelum='.urlencode($batas) : ''))->assertOk();
            $ids = [...$ids, ...collect($r->json('rows'))->pluck('id')];
            $batas = $r->json('batas');
        }
        $this->assertSame(3, $n);
        $this->assertCount(405, array_unique($ids));
        foreach (['2026-12-25 10:00:00', "2026-12-25 10:00:00|a' or 1", 'x|y'] as $x) {
            $this->getJson('/admin/cms/menu/member?sebelum='.urlencode($x))->assertStatus(422);
        }
    }

    public function test_aktivasi_bisa_dibatalkan_dan_dua_kali_tekan_tidak_membaliknya(): void
    {
        $u = $this->akun('Sasaran', 'user');
        $this->bolakBalik('account.active', ['id' => $u->id, 'aktif' => false], 'users', ['id' => $u->id], ['email_verified_at' => null]);
        $satu = $this->lakukan('account.active', ['id' => $u->id, 'aktif' => false], null, 'kunci-aktif')->assertOk();
        $this->lakukan('account.active', ['id' => $u->id, 'aktif' => false], null, 'kunci-aktif')->assertOk()->assertJson(['ref' => $satu->json('ref')]);
        $this->lakukan('account.active', ['id' => $u->id, 'aktif' => false])->assertStatus(409);
        $this->assertNull($u->refresh()->email_verified_at);
        $this->lakukan('account.active', ['id' => (string) Str::uuid(), 'aktif' => true])->assertStatus(409);
    }

    public function test_peran_diganti_dan_admin_tidak_bisa_mengunci_dirinya_sendiri(): void
    {
        $u = $this->akun('Sasaran', 'user');
        $u->assignRole('subscriber');
        $isi = ['id' => $u->id, 'peran' => 'editor'];
        $r = $this->lakukan('account.role', $isi, null, 'kunci-peran')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('account.role', $isi, null, 'kunci-peran')->assertOk()->assertJson(['ref' => $r->json('ref')]);
        $this->assertSame(['editor'], User::find($u->id)->getRoleNames()->all());
        $this->lakukan('account.role.undo', ['ref' => $r->json('ref')])->assertStatus(409);
        $this->lakukan('account.role', ['id' => $u->id, 'peran' => 'raja'])->assertStatus(422);
        $this->lakukan('account.role', ['id' => $this->admin->id, 'peran' => 'user'])->assertStatus(409);
        $this->assertTrue(User::find($this->admin->id)->hasRole('admin'));
    }

    public function test_hapus_akun_menolak_admin_dan_diri_sendiri_tanpa_menghapus_yang_lain(): void
    {
        [$a, $b] = [$this->akun('Satu', 'user'), $this->akun('Dua', 'subscriber')];
        $adminLain = $this->akun('Admin Lain', 'admin');
        $this->lakukan('member.delete', ['ids' => [$a->id, $adminLain->id]])->assertStatus(409);
        $this->lakukan('member.delete', ['ids' => [$a->id, $this->admin->id]])->assertStatus(409);
        $this->lakukan('member.delete', ['ids' => [$a->id, (string) Str::uuid()]])->assertStatus(409);
        $this->lakukan('member.delete', ['ids' => []])->assertStatus(422);
        foreach ([$a, $adminLain, $this->admin] as $u) {
            $this->assertDatabaseHas('users', ['id' => $u->id]);
        }
        $r = $this->lakukan('member.delete', ['ids' => [$a->id, $b->id]], null, 'kunci-hapus')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('member.delete', ['ids' => [$a->id, $b->id]], null, 'kunci-hapus')->assertOk()->assertJson(['ref' => $r->json('ref')]);
        foreach ([$a, $b] as $u) {
            $this->assertDatabaseMissing('users', ['id' => $u->id]);
            $this->assertDatabaseMissing('model_has_roles', ['model_id' => $u->id]);
        }
    }

    public function test_jabatan_cuma_berubah_kalau_dikirim(): void
    {
        $u = $this->akun('Sasaran', 'user', ['position' => 'Analis']);
        $this->lakukan('account.update', ['id' => $u->id, 'hp' => '081', 'aktif' => true])->assertOk();
        $this->assertDatabaseHas('user_profiles', ['user_id' => $u->id, 'position' => 'Analis', 'phone_number' => '081']);
        $this->bolakBalik('account.update', ['id' => $u->id, 'hp' => '082', 'aktif' => true, 'jabatan' => 'Kepala Riset'], 'user_profiles', ['user_id' => $u->id], ['position' => 'Kepala Riset']);
    }

    public function test_ekspor_ikut_saringan_paket_dan_masa_habis(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(9));
        $this->paket();
        $this->paket('plat_bulan', ['name' => 'Platinum']);
        $this->akun('Dekat', 'subscriber', ['is_subscriber' => true, 'subscription_package_id' => 'pro_bulan', 'subscription_ends_at' => now()->addDays(3)]);
        $this->akun('Jauh', 'subscriber', ['is_subscriber' => true, 'subscription_package_id' => 'pro_bulan', 'subscription_ends_at' => now()->addDays(40)]);
        $this->akun('Platinum', 'subscriber', ['is_subscriber' => true, 'subscription_package_id' => 'plat_bulan', 'subscription_ends_at' => now()->addDays(3)]);
        foreach (['package=pro_bulan' => ['Dekat', 'Jauh'], 'package=pro_bulan&expires_in=7' => ['Dekat'], 'expires_in=7' => ['Dekat', 'Platinum']] as $q => $harap) {
            Excel::fake(); // nama filenya memuat detik unduhan, jadi dicocokkan polanya
            Excel::matchByRegex();
            $this->actingAs($this->admin)->get('/admin/users/export?tab=subscriber_active&'.$q)->assertOk();
            Excel::assertDownloaded('/^Data_User_Subscriber_[\d_-]+\.xlsx$/', fn (UsersExport $e) => $e->collection()->pluck('name')->sort()->values()->all() === $harap);
        }
        $this->actingAs($this->tim)->get('/admin/users/export')->assertForbidden();
    }

    public function test_data_dasbor_membawa_akun_gratis_dengan_peran_dan_jabatannya(): void
    {
        $u = $this->akun('Gita Gratis', 'editor', ['position' => 'Editor']);
        $g = $this->akun('Gratis Saja', 'user', ['position' => 'Dosen']);
        $r = $this->actingAs($this->admin)->getJson('/admin/cms/data')->assertOk()->assertJsonPath('akunPenuh', false);
        $lain = collect($r->json('akunLain'))->keyBy('id');
        $this->assertFalse($lain->has($u->id));
        $this->assertSame('Dosen', $lain[$g->id]['jabatan']);
        $this->assertArrayNotHasKey('peran', $lain[$g->id]);
        $this->assertContains('tim_internal', $r->json('peranAda'));
    }

    public function test_isi_unduhan_akun_ditulis_sebagai_teks(): void
    {
        $this->paket();
        $this->akun('=RUSAK(', 'subscriber', ['is_subscriber' => true, 'subscription_package_id' => 'pro_bulan', 'subscription_ends_at' => now()->addDays(3)]);
        $f = $this->actingAs($this->admin)->get('/admin/users/export?tab=subscriber_active')->assertOk()->baseResponse->getFile()->getPathname();
        $l = \PhpOffice\PhpSpreadsheet\IOFactory::load($f)->getActiveSheet();
        $ada = false;
        foreach ($l->getRowIterator() as $baris) {
            foreach ($baris->getCellIterator() as $sel) {
                $this->assertContains($sel->getDataType(), ['s', 'inlineStr', 'null'], $sel->getCoordinate());
                $ada = $ada || $sel->getValue() === '=RUSAK(';
            }
        }
        $this->assertTrue($ada);
    }
}
