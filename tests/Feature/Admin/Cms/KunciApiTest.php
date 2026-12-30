<?php

namespace Tests\Feature\Admin\Cms;

use App\Services\KunciApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Web Settings, Kunci API. Semua kunci di sini buatan. */
class KunciApiTest extends CmsTestCase
{
    private const KUNCI = 'KunciBuatanUntukTes0123456789WXYZ';

    private function menu(array $q = [])
    {
        return $this->getJson('/admin/cms/menu/kunciapi'.($q ? '?'.http_build_query($q) : ''));
    }

    private function jawab(mixed $x): void
    {
        Cache::flush();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*' => $x]);
    }

    public function test_cuma_admin(): void
    {
        $this->getJson('/admin/cms/menu/kunciapi')->assertUnauthorized();
        foreach ([$this->tim, $this->akun('Member', 'subscriber')] as $u) {
            $this->actingAs($u)->getJson('/admin/cms/menu/kunciapi')->assertForbidden();
            $this->actingAs($u)->getJson('/admin/cms/menu/kunciapi?tes=fmp')->assertForbidden();
            $this->lakukan('kunciapi.simpan', ['id' => 'fmp', 'isi' => self::KUNCI], $u)->assertForbidden();
            $this->lakukan('kunciapi.hapus', ['id' => 'fmp'], $u)->assertForbidden();
        }
        $this->assertDatabaseMissing('settings', ['key' => KunciApi::setelan('fmp')]);
    }

    public function test_disimpan_terenkripsi_dan_tidak_pernah_keluar_lagi(): void
    {
        config(['services.fmp.key' => 'kunci-dari-env-ABCD']);
        $this->actingAs($this->admin);
        $x = collect($this->menu()->assertOk()->json('rows'))->firstWhere('id', 'fmp');
        $this->assertSame(['env', 'ABCD'], [$x['dari'], $x['akhir']]);

        $r = $this->lakukan('kunciapi.simpan', ['id' => 'fmp', 'isi' => " Bearer \"".self::KUNCI."\"\n"])->assertOk()->assertJson(['urung' => false])->assertJsonPath('baris.dari', 'cms')->assertJsonPath('baris.akhir', 'WXYZ');
        $this->assertSame(self::KUNCI, KunciApi::nilai('fmp'));
        $isi = DB::table('settings')->where('key', KunciApi::setelan('fmp'))->value('value');
        $this->assertStringNotContainsString(self::KUNCI, $isi);
        $this->assertSame(self::KUNCI, Crypt::decryptString($isi));

        foreach ([$r->getContent(), $this->menu()->getContent(), $this->getJson('/admin/cms/menu/makro')->getContent(), $this->get('/admin/settings?lama=1')->getContent(), json_encode(DB::table('cms_actions')->get()), json_encode(DB::table('activity_logs')->get())] as $i => $s) {
            $this->assertStringNotContainsString(self::KUNCI, $s, "jawaban $i");
            $this->assertStringNotContainsString($isi, $s, "jawaban $i");
        }
        $this->assertDatabaseHas('activity_logs', ['action' => 'cms.kunciapi.simpan', 'user_id' => $this->admin->id]);

        $this->lakukan('kunciapi.hapus', ['id' => 'fmp'])->assertOk()->assertJsonPath('baris.dari', 'env');
        $this->assertSame('kunci-dari-env-ABCD', KunciApi::nilai('fmp'));
        $this->lakukan('kunciapi.hapus', ['id' => 'fmp'])->assertStatus(409);
    }

    public function test_isian_yang_salah_ditolak(): void
    {
        foreach ([['id' => 'fmp', 'isi' => ''], ['id' => 'fmp', 'isi' => 'pendek'], ['id' => 'fmp', 'isi' => ['x']], ['id' => 'fmp', 'isi' => str_repeat('a', 600)], ['id' => 'midtrans', 'isi' => self::KUNCI], ['isi' => self::KUNCI]] as $v) {
            $this->lakukan('kunciapi.simpan', $v)->assertStatus(409);
        }
        $this->assertSame(0, DB::table('settings')->where('key', 'like', 'cms_api_key_%')->count());
    }

    public function test_kunci_yang_nggak_bisa_dibuka_kembali_ke_env(): void
    {
        config(['services.fmp.key' => 'kunci-dari-env-ABCD']);
        DB::table('settings')->insert(['key' => KunciApi::setelan('fmp'), 'value' => 'bukan-hasil-enkripsi', 'type' => 'text']);
        $this->assertSame('kunci-dari-env-ABCD', KunciApi::nilai('fmp'));
        $x = collect($this->actingAs($this->admin)->menu()->json('rows'))->firstWhere('id', 'fmp');
        $this->assertSame([true, 'env'], [$x['rusak'], $x['dari']]);
    }

    public function test_tombol_tes_menjelaskan_hasilnya_tanpa_membocorkan_kunci(): void
    {
        config(['services.fmp.key' => self::KUNCI, 'services.data_go_kr.key' => rawurlencode('kunci+buatan/untuk==tes')]);
        $this->actingAs($this->admin);
        $tes = fn (string $id) => $this->menu(['tes' => $id])->assertOk()->json('tes');

        $this->jawab(Http::response([['symbol' => '^GSPC', 'date' => '2026-12-24', 'price' => 7430.93]]));
        $this->assertSame(['ok' => true, 'pesan' => 'Tersambung.'], $tes('fmp'));
        Http::assertSentCount(1);
        // Ditekan berulang nggak memanggil layanannya lagi
        $this->assertFalse($tes('fmp')['ok']);
        Http::assertSentCount(1);

        foreach ([401 => 'ditolak', 402 => 'paket langganan', 429 => 'batas pemakaian', 500 => 'bermasalah'] as $kode => $kata) {
            $this->jawab(Http::response(['Error Message' => 'Invalid '.self::KUNCI], $kode));
            $t = $tes('fmp');
            $this->assertFalse($t['ok']);
            $this->assertStringContainsString($kata, $t['pesan']);
            $this->assertStringNotContainsString(self::KUNCI, $t['pesan']);
        }

        $this->jawab(Http::response('<OpenAPI_ServiceResponse><returnReasonCode>30</returnReasonCode></OpenAPI_ServiceResponse>'));
        $this->assertStringContainsString('ditolak', $tes('data_go_kr')['pesan']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'serviceKey='.rawurlencode('kunci+buatan/untuk==tes')));
        $this->menu(['tes' => 'midtrans'])->assertNotFound();
    }

    public function test_semua_layanan_bisa_disimpan_dites_dan_dipakai(): void
    {
        $this->actingAs($this->admin);
        $isi = ['fmp' => [['price' => 1]], 'data_go_kr' => null, 'fred' => ['observations' => []], 'bps' => ['status' => 'OK'], 'gemini' => ['models' => []], 'chatgpt' => ['data' => []]];
        foreach (array_keys(KunciApi::LAYANAN) as $id) {
            $kunci = 'KunciBuatan'.str_replace('_', '', $id).'0123456789';
            $this->lakukan('kunciapi.simpan', ['id' => $id, 'isi' => $kunci])->assertOk()->assertJsonPath('baris.dari', 'cms');
            $this->assertSame($kunci, KunciApi::nilai($id), $id);
            foreach (['ok' => 200, 'ditolak' => 401] as $harap => $kode) {
                if ($id === 'data_go_kr' && $kode === 200) {
                    continue;
                }
                $this->jawab(Http::response($kode === 200 ? $isi[$id] ?? [] : ['message' => 'salah '.$kunci], $kode));
                $r = $this->menu(['tes' => $id])->assertOk();
                $this->assertSame($kode === 200, $r->json('tes.ok'), "$id $harap ".$r->json('tes.pesan'));
                $this->assertStringNotContainsString($kunci, $r->getContent());
                Http::assertSent(fn (Request $q) => str_contains($q->url(), $kunci) || str_contains(json_encode($q->headers()), $kunci));
            }
        }
        foreach ([\App\Services\GeminiService::class, \App\Services\DataduniaAiService::class] as $k) {
            $this->assertTrue(app($k)->isConfigured(), $k);
        }
        // Yang tetap di .env nggak pernah ada di sini
        foreach (array_keys(KunciApi::LAYANAN) as $id) {
            $this->assertDoesNotMatchRegularExpression('/brevo|google_client|midtrans|xendit|mail|aws|db|app_key|mcp|telegram/', $id);
        }
    }

    public function test_kunci_openai_lama_tetap_dipakai_sampai_diganti(): void
    {
        config(['services.chatgpt.api_key' => 'dari-config-123']);
        $this->assertSame('dari-config-123', KunciApi::nilai('chatgpt'));
        \App\Models\Setting::setValue('chatgpt_api_key', 'setelan-lama-123');
        $this->assertSame('setelan-lama-123', KunciApi::nilai('chatgpt'));
        KunciApi::simpan('chatgpt', 'baru-dari-cms-123');
        $this->assertSame('baru-dari-cms-123', KunciApi::nilai('chatgpt'));
    }

    public function test_galat_koneksi_yang_memuat_alamat_disamarkan(): void
    {
        $k = 'kunci+buatan/untuk==tes';
        $pesan = KunciApi::samarkan("cURL error 28 for https://contoh.test/x?symbol=A&apikey={$k}&serviceKey=".rawurlencode($k).'&api_key=lain123', $k);
        foreach ([$k, rawurlencode($k), 'lain123'] as $x) {
            $this->assertStringNotContainsString($x, $pesan);
        }
        $this->assertStringContainsString('symbol=A', $pesan);

        config(['services.fmp.key' => self::KUNCI, 'services.makro.izin' => 'fmp']);
        $this->jawab(fn (Request $r) => throw new ConnectionException('cURL error 28 for '.$r->url()));
        $log = [];
        Log::listen(function ($m) use (&$log) { $log[] = $m->message.json_encode($m->context); });
        $this->actingAs($this->admin)->menu(['tes' => 'fmp'])->assertOk()->assertJsonPath('tes.ok', false);
        $hasil = \App\Services\Makro\SumberIndeks::tarik();
        $this->assertStringStartsWith('gagal', $hasil);
        $this->assertNotEmpty($log);
        $this->assertStringNotContainsString(self::KUNCI, implode("\n", $log).$hasil);
    }
}
