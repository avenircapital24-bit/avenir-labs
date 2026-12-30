<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\User;

/** Training Studio di dashboard admin. Izin di dalamnya tetap diuji StudioTest, di sini cuma pintu menunya. */
class MenuStudioTest extends CmsTestCase
{
    private function terbuka(): bool
    {
        return str_contains($this->withoutVite()->get('/admin/dashboard')->assertOk()->getContent(), '"studio":true');
    }

    public function test_menunya_cuma_ada_untuk_admin_selama_my_avenir_terbuka(): void
    {
        config(['my_avenir.aktif' => true]);
        $this->actingAs($this->admin);
        $this->assertTrue($this->terbuka());
        $this->getJson('/api/my-avenir/studio')->assertOk()->assertJsonPath('keadaan.kasus', []);
        $this->actingAs($this->tim);
        $this->assertFalse($this->terbuka());
        $this->getJson('/api/my-avenir/studio')->assertNotFound();
        config(['my_avenir.aktif' => false]);
        $this->actingAs($this->admin);
        $this->assertFalse($this->terbuka());
        $this->getJson('/api/my-avenir/studio')->assertNotFound();
    }

    /** Isinya diminta waktu menunya dibuka, jadi membuka dashboard saja tidak tercatat sebagai melihat kasus */
    public function test_data_dashboard_tidak_membuka_studio(): void
    {
        config(['my_avenir.aktif' => true]);
        $lain = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin)->postJson('/api/my-avenir/studio/peran', ['id' => $lain->id, 'peran' => 'reviewer'])->assertOk();
        $this->actingAs($lain)->withoutVite()->get('/admin/dashboard')->assertOk();
        $this->getJson('/admin/cms/data')->assertOk()->assertDontSee('kunci_versi');
        $this->assertDatabaseMissing('studio_catatan', ['aksi' => 'daftar.lihat']);
        $this->getJson('/api/my-avenir/studio')->assertOk();
        $this->assertDatabaseHas('studio_catatan', ['user_id' => $lain->id, 'aksi' => 'daftar.lihat']);
    }
}
