<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\Setting;
use App\Services\Ai\DaftarModel;
use App\Services\Ai\FiturAi;
use App\Services\OpenRouterService;
use App\Services\Proyeksi\Setelan;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/** Web Settings, Model AI: kunci OpenRouter, model tiap fitur, dan saklarnya */
class ModelAiTest extends CmsTestCase
{
    private const KUNCI = 'sk-or-v1-0123456789abcdef0123456789abcdef';

    private const HAIKU = 'anthropic/claude-haiku-5.5';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['services.openrouter.api_key' => null]);
    }

    private function menu(array $q = [])
    {
        return $this->actingAs($this->admin)->getJson('/admin/cms/menu/modelai'.($q ? '?'.http_build_query($q) : ''));
    }

    private function jawab(array $x): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($x);
    }

    private function model(string $id, string $nama, float $masuk, float $keluar, array $bisa, array $o = []): array
    {
        return $o + ['id' => $id, 'name' => $nama, 'context_length' => 1000000, 'architecture' => ['output_modalities' => ['text']], 'pricing' => ['prompt' => (string) ($masuk / 1e6), 'completion' => (string) ($keluar / 1e6)], 'supported_parameters' => $bisa];
    }

    private function daftar(): void
    {
        $penuh = ['tools', 'tool_choice', 'max_tokens', 'response_format', 'reasoning'];
        $aman = fn (string $id, float $m, float $k, array $bisa) => ['model_id' => $id, 'provider_name' => 'Uji', 'pricing' => ['prompt' => (string) ($m / 1e6), 'completion' => (string) ($k / 1e6)], 'supported_parameters' => $bisa];
        $this->jawab(['openrouter.ai/api/v1/models' => Http::response(['data' => [
            $this->model(self::HAIKU, 'Anthropic: Claude Haiku 5.5', 0.1, 0.5, $penuh), $this->model('uji/mahal', 'Uji: Mahal', 2, 10, $penuh), $this->model('uji/simpan-data', 'Uji: Simpan Data', 0.1, 0.4, $penuh),
            $this->model('uji/tanpa-alat', 'Uji: Tanpa Alat', 0.1, 0.4, ['max_tokens', 'response_format']), $this->model('uji/penyedia-mahal', 'Uji: Penyedia Mahal', 0.1, 0.4, $penuh), $this->model('uji/kurang', 'Uji: Kurang', 0.1, 0.4, $penuh),
            $this->model('uji/wajib-nalar', 'Uji: Wajib Nalar', 0.1, 0.4, $penuh, ['reasoning' => ['mandatory' => true]]), $this->model('openrouter/auto', 'Auto', -1e6, -1e6, $penuh), $this->model(self::HAIKU.':batch', 'Haiku (batch)', 0.05, 0.25, $penuh),
            $this->model('uji/gambar', 'Gambar', 1, 1, $penuh, ['architecture' => ['output_modalities' => ['image']]]),
        ]]), 'openrouter.ai/api/v1/endpoints/zdr' => Http::response(['data' => [
            $aman(self::HAIKU, 0.11, 0.55, $penuh), $aman('uji/mahal', 2, 10, $penuh), $aman('uji/tanpa-alat', 0.1, 0.4, ['max_tokens']), $aman('uji/penyedia-mahal', 0.5, 0.4, $penuh),
            $aman('uji/kurang', 0.1, 0.4, ['tools', 'max_tokens', 'reasoning']), $aman('uji/wajib-nalar', 0.1, 0.4, $penuh),
        ]])]);
        $this->menu(['segar' => 1])->assertOk()->assertJsonPath('gagalMuat', false);
    }

    public function test_cuma_admin(): void
    {
        $this->actingAs($this->tim)->getJson('/admin/cms/menu/modelai')->assertForbidden();
        foreach (['ai.kunci' => ['isi' => self::KUNCI], 'ai.kuncihapus' => [], 'ai.model' => ['fitur' => 'desk_brief', 'model' => self::HAIKU], 'ai.saklar' => ['fitur' => 'desk_brief', 'nyala' => true]] as $n => $v) {
            $this->lakukan($n, $v, $this->tim)->assertForbidden();
        }
        $this->assertSame(0, DB::table('settings')->whereIn('key', ['openrouter_api_key', 'ai_fitur'])->count());
    }

    public function test_kunci_disimpan_tanpa_pernah_keluar_lagi(): void
    {
        $this->menu()->assertOk()->assertJsonPath('kunci', false)->assertJsonPath('kunciHapus', false);
        foreach (['', 'abc', 'sk-ant-0123456789012345678901234', 'sk-or-pendek', self::KUNCI.' dan lainnya!', 'sk-or-v1-<b>0123456789012345678901</b>', ['x']] as $salah) {
            $this->lakukan('ai.kunci', ['isi' => $salah])->assertStatus(409);
        }
        $this->assertDatabaseMissing('settings', ['key' => 'openrouter_api_key']);

        // Kunci kosong yang telanjur ada di cache tidak menghalangi, dan yang ikut tertempel dibuang
        $this->assertNull(Setting::getValue('openrouter_api_key'));
        $r = $this->lakukan('ai.kunci', ['isi' => ' Bearer "'.self::KUNCI."\"\n"])->assertOk()->assertJson(['urung' => false]);
        $this->assertDatabaseHas('settings', ['key' => 'openrouter_api_key', 'value' => self::KUNCI]);
        $this->lakukan('ai.kunci.undo', ['ref' => $r->json('ref')])->assertStatus(409);

        $isi = $r->getContent().$this->menu()->assertJsonPath('kunci', true)->assertJsonPath('kunciHapus', true)->getContent().$this->getJson('/admin/cms/menu/setting')->getContent().$this->getJson('/admin/cms/menu/ai')->getContent().$this->getJson('/admin/cms/data')->getContent()
            .json_encode(DB::table('cms_actions')->get()).json_encode(DB::table('activity_logs')->get());
        $this->assertStringNotContainsString('0123456789abcdef', $isi);
        $this->assertStringNotContainsString('sk-or', $isi);

        $this->lakukan('ai.kuncihapus')->assertOk()->assertJson(['kunci' => false]);
        $this->assertDatabaseMissing('settings', ['key' => 'openrouter_api_key']);
        $this->assertFalse(app(OpenRouterService::class)->isConfigured());
        $this->lakukan('ai.kuncihapus')->assertStatus(409);
    }

    public function test_halaman_setelan_lama_tidak_mengirim_kunci_dan_kosong_berarti_tetap(): void
    {
        $this->withoutVite();
        Setting::setValue('openrouter_api_key', self::KUNCI);
        Setting::setValue('chatgpt_api_key', 'kunci-layanan-lain');
        $lama = fn () => $this->actingAs($this->admin)->get('/admin/settings?lama=1')->assertOk();
        $this->assertStringNotContainsString('0123456789abcdef', $lama()->getContent());
        $this->assertStringNotContainsString('kunci-layanan-lain', $lama()->getContent());
        $this->assertTrue($lama()->viewData('page')['props']['settings']['openrouter_api_key_terisi']);

        $isi = ['site_name' => 'Situs Uji', 'openrouter_default_model' => 'uji/satu'];
        foreach ([[], ['openrouter_api_key' => ''], ['openrouter_api_key' => null]] as $x) {
            $this->post('/admin/settings', $x + $isi)->assertRedirect()->assertSessionHasNoErrors();
            $this->assertDatabaseHas('settings', ['key' => 'openrouter_api_key', 'value' => self::KUNCI]);
        }
        $this->from('/admin/settings')->post('/admin/settings', ['openrouter_api_key' => 'sk-salah-0123456789', 'site_name' => 'Tidak jadi'] + $isi)->assertSessionHasErrors('openrouter_api_key');
        $this->assertArrayNotHasKey('openrouter_api_key', session()->getOldInput());
        $this->assertDatabaseHas('settings', ['key' => 'site_name', 'value' => 'Situs Uji']);
        $this->post('/admin/settings', ['openrouter_api_key' => ' '.self::KUNCI.'xyz '] + $isi)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('settings', ['key' => 'openrouter_api_key', 'value' => self::KUNCI.'xyz']);
        Setting::where('key', 'openrouter_api_key')->delete();
        $this->assertFalse($lama()->viewData('page')['props']['settings']['openrouter_api_key_terisi']);
    }

    public function test_galat_database_tidak_membawa_kunci_ke_log_atau_jawaban(): void
    {
        config(['app.debug' => true]);
        $log = [];
        Log::listen(function ($e) use (&$log) {
            $log[] = $e->message.json_encode($e->context, JSON_PARTIAL_OUTPUT_ON_ERROR).($e->context['exception'] ?? '');
        });
        DB::statement("create trigger tolak before insert on settings when new.key = 'openrouter_api_key' begin select raise(abort, 'database sibuk'); end");
        $isi = $this->lakukan('ai.kunci', ['isi' => self::KUNCI])->assertStatus(409)->getContent();
        $r = $this->from('/admin/settings')->post('/admin/settings', ['site_name' => 'Situs Uji', 'openrouter_api_key' => self::KUNCI])->assertSessionHasErrors('openrouter_api_key');
        $this->assertStringContainsString('belum tersimpan', $isi);
        $this->assertCount(2, array_filter($log, fn ($x) => str_contains($x, 'Setelan AI gagal disimpan')));
        $this->assertStringNotContainsString('0123456789abcdef', $isi.$r->getContent().implode('', $log).json_encode(session()->all()));
        $this->assertDatabaseMissing('settings', ['key' => 'openrouter_api_key']);
    }

    public function test_cek_sambungan_tanpa_memanggil_model(): void
    {
        $cek = fn () => $this->menu(['cek' => 1])->assertOk()->json('cek');
        $this->jawab(['*' => Http::response('x', 500)]);
        $this->assertSame(['ok' => false, 'pesan' => 'Kuncinya belum diisi.'], $cek());
        Http::assertNothingSent();

        Setting::setValue('openrouter_api_key', self::KUNCI);
        $d = ['label' => 'sk-or-v1-012...def', 'limit' => null, 'limit_remaining' => null, 'is_free_tier' => false, 'is_management_key' => false, 'effective_budget' => null];
        foreach ([[401, null, false, 'ditolak'], [402, null, false, 'saldo OpenRouter-nya habis'], [500, null, false, 'bermasalah'], [200, [], true, 'Tersambung.'], [200, ['limit' => 20, 'limit_remaining' => 12.5], true, 'US$12,50'], [200, ['limit' => 5, 'limit_remaining' => 0], false, 'batas pemakaiannya'],
            [200, ['effective_budget' => ['remaining_usd' => -0.1]], false, 'batas pemakaiannya'], [200, ['is_free_tier' => true], false, 'belum pernah diisi saldo'], [200, ['is_management_key' => true], false, 'kunci pengelola']] as [$kode, $ubah, $ok, $kata]) {
            $this->jawab(['openrouter.ai/api/v1/key' => Http::response($ubah === null ? ['error' => 'x'] : ['data' => $ubah + $d], $kode)]);
            $c = $cek();
            $this->assertSame($ok, $c['ok'], $kata);
            $this->assertStringContainsString($kata, $c['pesan']);
            $this->assertStringNotContainsString('sk-or', $c['pesan']);
            Http::assertSentCount(1);
            Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://openrouter.ai/api/v1/key' && $r->header('Authorization') === ['Bearer '.self::KUNCI]);
        }
        $this->jawab(['*' => fn () => throw new ConnectionException('putus')]);
        $this->assertStringContainsString('belum menjawab', $cek()['pesan']);
    }

    public function test_daftar_model_dari_openrouter_dengan_salinan_terakhir(): void
    {
        $this->menu()->assertJsonPath('hari', null)->assertJsonPath('basi', true)->assertJsonFragment(['id' => self::HAIKU, 'masuk' => 0.1]);
        $this->jawab(['*' => Http::response('x', 503)]);
        $this->menu(['segar' => 1])->assertOk()->assertJsonPath('gagalMuat', true)->assertJsonPath('hari', null);
        $this->travel(2)->minutes();
        $this->daftar();
        Http::assertNotSent(fn (Request $r) => $r->hasHeader('Authorization'));

        $m = collect($this->menu()->assertJsonPath('basi', false)->json('model'))->keyBy('id');
        $this->assertSame([self::HAIKU, 'uji/mahal', 'uji/simpan-data', 'uji/tanpa-alat', 'uji/penyedia-mahal', 'uji/kurang', 'uji/wajib-nalar'], $m->keys()->all());
        $this->assertSame(['id' => self::HAIKU, 'nama' => 'Claude Haiku 5.5', 'masuk' => 0.1, 'keluar' => 0.5, 'konteks' => 1000000, 'alat' => true, 'json' => true, 'nalar' => true, 'data' => true], $m[self::HAIKU]);
        $this->assertSame([self::HAIKU, 'uji/mahal'], $m->filter(fn ($x) => DaftarModel::cocok($x, config('ai_fitur.fitur.my_avenir.syarat')))->keys()->all());

        // Gagal dimuat ulang: salinan terakhir tetap ada
        $this->travel(2)->days();
        $this->jawab(['*' => Http::response(['data' => []])]);
        $this->menu(['segar' => 1])->assertJsonPath('gagalMuat', true)->assertJsonPath('basi', true)->assertJsonCount(7, 'model');
    }

    /** Di jawaban aslinya model_id sama dengan id. Dokumentasinya menyebut canonical_slug yang bertanggal, jadi dua-duanya harus cocok. */
    public function test_syarat_data_dikenali_lewat_id_atau_nama_bertanggal(): void
    {
        $p = ['tools', 'tool_choice', 'max_tokens', 'response_format'];
        $z = fn (string $id) => ['model_id' => $id, 'pricing' => ['prompt' => '0.0000001', 'completion' => '0.0000004'], 'supported_parameters' => $p];
        $this->jawab(['openrouter.ai/api/v1/models' => Http::response(['data' => [
            $this->model('uji/satu', 'Satu', 0.1, 0.4, $p, ['canonical_slug' => 'uji/satu-20261221']), $this->model('uji/dua', 'Dua', 0.1, 0.4, $p, ['canonical_slug' => 'uji/dua-20261221']),
            $this->model('uji/dua:free', 'Dua', 0, 0, $p, ['canonical_slug' => 'uji/dua-20261221']), $this->model('uji/tiga', 'Tiga', 0.1, 0.4, $p, ['canonical_slug' => 'uji/tiga-20261221']),
        ]]), 'openrouter.ai/api/v1/endpoints/zdr' => Http::response(['data' => [$z('uji/satu'), $z('uji/dua-20261221')]])]);
        $this->assertTrue(DaftarModel::segarkan());
        $this->assertSame(['uji/satu' => true, 'uji/dua' => true, 'uji/dua:free' => false, 'uji/tiga' => false], array_map(fn ($m) => $m['data'], DaftarModel::ambil()['model']));
    }

    public function test_berkas_daftar_yang_rusak_sebagian_tidak_menjatuhkan_panel(): void
    {
        $this->daftar();
        $d = json_decode(Storage::disk('local')->get('ai/daftar-model.json'), true);
        unset($d['model'][self::HAIKU]['masuk'], $d['model']['uji/kurang']['nama']);
        $d['model']['uji/wajib-nalar'] = 'rusak';
        foreach ([[json_encode($d), 4], [substr(json_encode($d), 0, 300), 5], ['{"waktu":[],"model":{"a/b":{}}}', 5], ['[]', 5]] as [$isi, $n]) {
            Storage::disk('local')->put('ai/daftar-model.json', $isi);
            $this->menu()->assertOk()->assertJsonCount($n, 'model')->assertJsonPath('basi', true);
            $this->assertSame([self::HAIKU, 0.1, 0.5], array_slice(array_values(FiturAi::myAvenir()), 0, 3));
        }
    }

    public function test_model_dipilih_per_fitur_dan_bisa_dibatalkan(): void
    {
        $this->daftar();
        foreach ([['my_avenir', 'uji/tanpa-alat'], ['my_avenir', 'uji/simpan-data'], ['desk_brief', 'uji/tidak-ada'], ['entah', self::HAIKU]] as [$f, $m]) {
            $this->assertContains($this->lakukan('ai.model', ['fitur' => $f, 'model' => $m])->status(), [409, 422]);
        }
        $this->assertSame(['id' => self::HAIKU, 'masuk' => 0.1, 'keluar' => 0.5, 'nalar' => true], FiturAi::myAvenir());
        $this->lakukan('ai.model', ['fitur' => 'desk_brief', 'model' => 'uji/tanpa-alat'])->assertOk();
        $r = $this->lakukan('ai.model', ['fitur' => 'my_avenir', 'model' => 'uji/mahal'])->assertOk()->assertJson(['urung' => true]);
        $this->assertSame(['id' => 'uji/mahal', 'masuk' => 2.0, 'keluar' => 10.0, 'nalar' => true], FiturAi::myAvenir());
        Storage::disk('local')->delete('ai/daftar-model.json'); // harga yang tercatat waktu dipilih tetap dipakai
        $this->assertSame(10.0, FiturAi::myAvenir()['keluar']);
        $this->lakukan('ai.model.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertSame([self::HAIKU, 'uji/tanpa-alat'], [FiturAi::id('my_avenir'), FiturAi::id('desk_brief')]);

        $this->travel(2)->minutes();
        $this->daftar();

        // Membatalkan model utama juga berlaku di layanannya, bukan cuma di layar
        $dipakai = fn () => (fn () => $this->defaultModel)->call(app(OpenRouterService::class));
        $awal = $dipakai();
        $satu = $this->lakukan('ai.model', ['fitur' => 'utama', 'model' => self::HAIKU])->assertOk();
        $dua = $this->lakukan('ai.model', ['fitur' => 'utama', 'model' => 'uji/mahal'])->assertOk();
        $this->assertSame('uji/mahal', $dipakai());
        $this->lakukan('ai.model.undo', ['ref' => $dua->json('ref')])->assertOk();
        $this->assertSame(self::HAIKU, $dipakai());
        $this->lakukan('ai.model.undo', ['ref' => $satu->json('ref')])->assertOk();
        $this->assertSame($awal, $dipakai());

        $this->assertSame(config('services.openrouter.default_model'), FiturAi::id('profil_emiten'));
        $this->lakukan('ai.model', ['fitur' => 'utama', 'model' => 'uji/mahal'])->assertOk();
        $this->assertSame('uji/mahal', FiturAi::id('profil_emiten'));
        $this->lakukan('ai.model', ['fitur' => 'proyeksi', 'model' => 'uji/simpan-data'])->assertOk();
        $this->assertSame(['uji/simpan-data', false, 0.4], [Setelan::ambil()['model'], Setelan::ambil()['aktif'], Setelan::model('uji/simpan-data')['keluar']]);
        $this->menu()->assertJsonPath('fitur.3.model', 'uji/simpan-data')->assertJsonPath('bawaan.utama', 'uji/mahal');
        $this->getJson('/admin/cms/menu/ai')->assertOk()->assertJsonFragment(['id' => 'uji/simpan-data', 'nama' => 'Simpan Data', 'masuk' => 0.1, 'keluar' => 0.4]);
    }

    public function test_mengisi_kunci_tidak_menyalakan_desk_brief(): void
    {
        $nyala = fn () => collect($this->menu()->json('fitur'))->pluck('nyala', 'id')->all();
        $this->lakukan('ai.kunci', ['isi' => self::KUNCI])->assertOk();
        $this->assertSame(['my_avenir' => true, 'desk_brief' => false, 'profil_emiten' => true, 'proyeksi' => false], $nyala());
        $r = $this->lakukan('ai.saklar', ['fitur' => 'desk_brief', 'nyala' => true])->assertOk();
        $this->lakukan('ai.saklar', ['fitur' => 'my_avenir', 'nyala' => false])->assertOk();
        $this->assertSame(['my_avenir' => false, 'desk_brief' => true, 'profil_emiten' => true, 'proyeksi' => false], $nyala());
        $this->lakukan('ai.saklar', ['fitur' => 'proyeksi', 'nyala' => true])->assertStatus(422);
        $this->lakukan('ai.saklar.undo', ['ref' => $r->json('ref')])->assertOk();
        $this->assertFalse(FiturAi::nyala('desk_brief'));
    }

    public function test_migrasi_mencatat_desk_brief_yang_sudah_jalan(): void
    {
        $m = require database_path('migrations/2026_12_30_110000_catat_saklar_desk_brief_ai.php');
        $m->up();
        $this->assertFalse(FiturAi::nyala('desk_brief')); // belum ada kunci: mati
        DB::table('settings')->insert(['key' => 'openrouter_api_key', 'value' => self::KUNCI, 'type' => 'text']);
        $m->up();
        $m->up();
        $this->assertTrue(FiturAi::nyala('desk_brief'));
        $m->down();
        $this->assertFalse(FiturAi::nyala('desk_brief'));
    }
}
