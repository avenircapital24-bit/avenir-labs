<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/** Akun palsu dengan atau tanpa akses Desk Brief, tanpa menyentuh tabel pengguna. */
class DataMakroUser extends User
{
    public bool $boleh = true;

    public function hasAnyRole(...$roles): bool
    {
        return false;
    }

    public function hasAccessTo(string $feature): bool
    {
        return $this->boleh && $feature === 'desk_brief';
    }

    public function hasVerifiedEmail(): bool
    {
        return true;
    }
}

class DataMakroTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // Data bersama Inertia dan pencatat kunjungan membaca tabel yang tidak berkaitan dengan tes ini.
        $this->withoutMiddleware([\App\Http\Middleware\HandleInertiaRequests::class, \App\Http\Middleware\TrackWebsiteTraffic::class]);
    }

    private function akun(bool $boleh = true): DataMakroUser
    {
        $u = new DataMakroUser;
        $u->forceFill(['id' => 'uji', 'name' => 'Uji', 'email' => 'uji@contoh.test']);
        $u->boleh = $boleh;

        return $u;
    }

    public function test_dua_wilayah_memakai_halaman_baru_dan_versi_lama_tetap_bisa_dibuka(): void
    {
        foreach (['domestik', 'global'] as $wilayah) {
            $this->actingAs($this->akun())->withHeaders(['X-Inertia' => 'true'])->get('/dashboard-makro/'.$wilayah)
                ->assertOk()->assertJsonPath('component', 'V2/DataMakro')->assertJsonPath('props.wilayah', $wilayah);
            $this->actingAs($this->akun())->withHeaders(['X-Inertia' => 'true'])->get('/dashboard-makro/'.$wilayah.'?lama=1')
                ->assertOk()->assertJsonPath('component', 'DashboardMakro/Show');
        }
    }

    public function test_data_tiap_wilayah_memuat_bagian_yang_dipakai_halaman(): void
    {
        $perlu = [
            'domestik' => ['S', 'Q', 'P', 'E', 'per', 'silang', 'kejutan'],
            'global' => ['D', 'seri', 'Q', 'hitung', 'P', 'indeks', 'peta', 'aset', 'silang', 'resesi', 'rilis', 'kejutan'],
        ];
        foreach ($perlu as $wilayah => $kunci) {
            $res = $this->actingAs($this->akun())->getJson('/dashboard-makro/data/'.$wilayah)->assertOk()
                ->assertJsonStructure(['statis' => $kunci, 'live' => ['series', 'calendar']]);
            foreach ($kunci as $k) {
                $this->assertNotEmpty($res->json('statis')[$k], "{$wilayah}: {$k}");
            }
        }
        $this->actingAs($this->akun())->getJson('/dashboard-makro/data/lain')->assertNotFound();
    }

    /** Peta dan daftar indeks di Ringkasan global butuh letak, posisi label, dan bendera tiap indeks. */
    public function test_indeks_global_lengkap_untuk_peta_dan_benderanya(): void
    {
        $X = json_decode(file_get_contents(resource_path('data-makro/global.json')), true);
        preg_match_all('/^  ([a-z]{2}): \'/m', file_get_contents(resource_path('js/DataMakro/bendera.js')), $bendera);

        $this->assertNotEmpty($X['peta']['d']);
        $this->assertGreaterThanOrEqual(10, count(array_filter($X['indeks'], fn ($r) => $r[7] !== null)));
        foreach ($X['indeks'] as $r) {
            $this->assertCount(13, $r, $r[1]);
            $this->assertContains($r[2], $bendera[1], 'Bendera '.$r[1]);
            if ($r[7] !== null) {
                $this->assertNotSame('', $r[9], $r[1]);
                $this->assertContains($r[12], ['start', 'middle', 'end'], $r[1]);
            }
        }
    }

    public function test_data_hanya_untuk_akun_dengan_akses(): void
    {
        // Halaman membaca alamat tujuan ini untuk membedakan sesi yang berakhir dan paket yang belum mencakup fitur.
        $this->getJson('/dashboard-makro/data/domestik')->assertRedirect(route('login'));
        $this->actingAs($this->akun(false))->getJson('/dashboard-makro/data/domestik')->assertRedirect(route('langganan'));
    }
}
