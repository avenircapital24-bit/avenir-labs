<?php

namespace Tests\Feature\Admin\Cms;

use App\Services\Cms\DasborData;
use Illuminate\Support\Facades\DB;

class MenuLogTest extends CmsTestCase
{
    private function catat(string $aksi, array $o = []): int
    {
        return DB::table('activity_logs')->insertGetId($o + ['user_id' => $this->admin->id, 'action' => $aksi, 'description' => "Uji $aksi", 'ip_address' => '10.1.1.1', 'user_agent' => 'Peramban', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_izin(): void
    {
        $this->getJson('/admin/cms/menu/log')->assertUnauthorized();
        $this->actingAs($this->tim)->getJson('/admin/cms/menu/log')->assertForbidden();
        $this->actingAs($this->akun('Member', 'subscriber'))->getJson('/admin/cms/menu/log')->assertForbidden();
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/log')->assertOk()->assertJsonStructure(['batas', 'rows', 'semua', 'jenis']);
    }

    public function test_pencarian_dan_saringan(): void
    {
        DB::table('activity_logs')->delete();
        $m = $this->akun('Orang Member', 'subscriber');
        $a = $this->catat('cms.article.approve');
        $b = $this->catat('Login Normal', ['user_id' => $m->id, 'ip_address' => '10.9.9.9', 'created_at' => now()->subDays(40)]);
        $c = $this->catat('hal-aneh', ['user_id' => null, 'description' => null, 'ip_address' => null, 'user_agent' => null, 'created_at' => null]);
        $id = fn (string $q) => collect($this->actingAs($this->admin)->getJson('/admin/cms/menu/log?'.$q)->assertOk()->json('rows'))->pluck('id')->map(fn ($x) => (int) $x)->all();

        $this->assertSame([$c, $b, $a], $id(''));
        $this->assertSame([$a], $id('jenis=Konten'));
        $this->assertSame([$b], $id('jenis=Masuk'));
        $this->assertSame([$c], $id('jenis='.DasborData::LOG_LAIN));
        $this->assertSame([$a], $id('oleh=tim'));
        $this->assertSame([$b], $id('oleh=member'));
        $this->assertSame([$c], $id('oleh=sistem'));
        $this->assertSame([$a], $id('kapan=30'));
        $this->assertSame([$b], $id('q=10.9.9'));
        $this->assertSame([$b], $id('q=orang member'));
        $this->assertSame([], $id('q=orang member&jenis=Konten'));
        $this->assertSame([$c, $b, $a], $id('q[]=x&jenis[]=y'));
        $this->assertSame([$b, $a], $id('sebelum='.$c));
        $this->getJson('/admin/cms/menu/log')->assertJsonPath('rows.0.siapa', 'Sistem')->assertJsonPath('rows.0.apa', 'hal-aneh')->assertJsonPath('rows.0.day', null);
    }

    public function test_yang_lebih_lama_diambil_tanpa_ada_yang_terlewat(): void
    {
        DB::table('activity_logs')->delete();
        for ($i = 0; $i < 310; $i++) {
            $this->catat("uji.$i");
        }
        $r = $this->actingAs($this->admin)->getJson('/admin/cms/menu/log')->assertJsonCount(300, 'rows')->assertJsonPath('semua', 310);
        $s = $this->getJson('/admin/cms/menu/log?sebelum='.$r->json('batas'))->assertJsonCount(10, 'rows')->assertJsonPath('batas', null);
        $this->assertCount(310, collect($r->json('rows'))->concat($s->json('rows'))->pluck('id')->unique());
    }

    /** Pembatalan tidak berubah: tindakannya tercatat, dibatalkan, dan pembatalannya ikut tercatat */
    public function test_pembatalan_tetap_jalan_dan_tercatat(): void
    {
        $this->bolakBalik('setting.update', ['site_name' => 'Nama Uji'], 'settings', ['key' => 'site_name'], ['value' => 'Nama Uji']);
        $aksi = collect($this->actingAs($this->admin)->getJson('/admin/cms/menu/log?jenis=Sistem')->json('rows'))->pluck('aksi');
        $this->assertEqualsCanonicalizing(['cms.setting.update', 'cms.setting.update.undo'], $aksi->all());
    }
}
