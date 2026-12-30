<?php

namespace Tests\Feature\MyAvenir;

use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Admin\Cms\CmsTestCase;

/** Di Live My Avenir cuma untuk akun admin. Untuk yang lain alamatnya harus terlihat tidak ada, dengan cara apa pun dicoba. */
class AksesLiveTest extends CmsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** @return list<array{string, string}> semua rute My Avenir, dan cara akses yang salah */
    private function alamat(): array
    {
        $u = (string) Str::ulid();
        $x = collect(app('router')->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'my-avenir') && ! str_contains($r->uri(), '{x?}'))
            ->flatMap(fn ($r) => array_map(fn ($c) => [$c, '/'.strtr($r->uri(), ['{kode}' => 'SIDO', '{id}' => str_contains($r->uri(), 'kejadian') ? '1' : $u])], $r->methods()));
        $this->assertCount(24, $x, 'Ada alamat baru, pastikan aksesnya ikut diuji'); // 17 alamat, 7 di antaranya GET yang juga menjawab HEAD

        return [...$x->all(), ['POST', '/my-avenir'], ['OPTIONS', '/my-avenir'], ['GET', '/my-avenir/studio'], ['GET', '/api/my-avenir'], ['GET', '/api/my-avenir/pesan'], ['OPTIONS', '/api/my-avenir/pesan'], ['PUT', '/api/my-avenir/keadaan'], ['GET', '/api/my-avenir/studio'], ['GET', '/api/my-avenir/data/DEMO'], ['PATCH', '/api/my-avenir/asal/saja']];
    }

    public function test_semua_selain_admin_mendapat_404_di_semua_alamat(): void
    {
        $orang = ['tamu' => null, 'tim' => $this->tim, 'mitra' => $this->mitra('Mitra Uji')];
        foreach (['editor', 'subscriber', 'user'] as $r) {
            $orang[$r] = $this->akun("Uji $r", $r);
        }
        foreach ($orang as $nama => $u) {
            foreach ($this->alamat() as [$cara, $ke]) {
                $u ? $this->actingAs($u) : app('auth')->forgetGuards();
                foreach ([[], ['Accept' => 'application/json'], ['X-Inertia' => 'true']] as $h) {
                    $r = $this->call($cara, $ke, server: $this->transformHeadersToServerVars($h));
                    $this->assertSame(404, $r->status(), "$nama $cara $ke");
                    foreach (['X-RateLimit-Limit', 'X-Robots-Tag', 'Allow'] as $x) {
                        $this->assertFalse($r->headers->has($x), "$nama $cara $ke $x");
                    }
                    $this->assertStringNotContainsStringIgnoringCase('my avenir', $r->getContent());
                }
            }
        }
        $this->assertSame([0, 0], [DB::table('agen')->count(), DB::table('agen_pesan')->count()]);
        $this->actingAs($this->admin)->get('/my-avenir')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->getJson('/api/my-avenir/keadaan')->assertOk();
        $this->getJson('/api/my-avenir/data/DEMO')->assertNotFound();
        $this->get('/my-avenir/studio')->assertNotFound();
    }

    /** Token diperiksa sebelum halamannya, dan jawabannya 419. Di tes biasa pemeriksaan itu dilewati, jadi di sini dipaksa jalan. */
    public function test_tanpa_token_juga_404_kecuali_admin(): void
    {
        $this->app['env'] = 'uji-token';
        $kirim = fn (string $ke) => $this->post($ke, [], ['Accept' => 'application/json'])->status();
        $this->assertSame(419, $kirim('/logout'));
        $this->assertSame(404, $kirim('/api/my-avenir/pesan'));
        $this->actingAs($this->tim);
        $this->assertSame(404, $kirim('/api/my-avenir/pesan'));
        $this->actingAs($this->admin);
        $this->assertSame(419, $kirim('/api/my-avenir/pesan'));
    }

    public function test_menunya_cuma_dikirim_ke_admin_dan_namanya_tidak_ada_di_halaman_umum(): void
    {
        $props = fn (?User $u) => ($u ? $this->actingAs($u) : $this)->get('/katalog')->assertOk();
        foreach ([null, $this->tim, $this->akun('Uji', 'subscriber')] as $u) {
            $isi = $props($u)->getContent();
            $this->assertStringNotContainsStringIgnoringCase('my-avenir', $isi);
            $this->assertStringNotContainsStringIgnoringCase('my avenir', $isi);
            $this->assertStringNotContainsString('menuTambahan', $isi);
        }
        $this->assertSame([['label' => 'My Avenir', 'href' => '/my-avenir', 'key' => 'my-avenir', 'rel' => 'nofollow']], $props($this->admin)->viewData('page')['props']['auth']['menuTambahan']);
        config(['my_avenir.aktif' => false]);
        $this->assertArrayNotHasKey('menuTambahan', $props($this->admin)->viewData('page')['props']['auth']);
        $this->get('/my-avenir')->assertNotFound();

        foreach (['/sitemap.xml', '/sitemap-pages.xml', '/sitemap-static.xml', '/feed'] as $ke) {
            $this->assertStringNotContainsStringIgnoringCase('my-avenir', (string) $this->get($ke)->getContent(), $ke);
        }
        $this->assertStringNotContainsStringIgnoringCase('my-avenir', file_get_contents(public_path('robots.txt')));
        $this->assertStringNotContainsStringIgnoringCase('my avenir', file_get_contents(resource_path('js/Components/V2/Navbar.vue')) === false ? '' : preg_replace('#//.*#', '', file_get_contents(resource_path('js/Components/V2/Navbar.vue'))));
    }

    public function test_tidak_ada_jadwal_atau_pekerja(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();
        $this->assertSame([], array_filter(app(Schedule::class)->events(), fn ($e) => str_contains((string) $e->command.$e->description, 'avenir:') && str_contains((string) $e->command, 'my-')));
    }
}
