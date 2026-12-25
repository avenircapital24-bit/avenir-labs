<?php

namespace Tests\Feature\Admin\Cms;

use Illuminate\Support\Facades\DB;

class MenuAiTest extends CmsTestCase
{
    private function pakai(array $o = []): int
    {
        return DB::table('ai_usage_logs')->insertGetId($o + ['user_id' => $this->admin->id, 'feature' => 'ai_screener', 'provider' => 'gemini', 'model' => 'model-uji', 'prompt_tokens' => 10, 'completion_tokens' => 5, 'total_tokens' => 15, 'question' => 'Pertanyaan uji', 'answer' => 'Jawaban uji', 'status' => 'ok', 'latency_ms' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function audit(array $o = []): int
    {
        return DB::table('ai_logs')->insertGetId($o + ['feature' => 'generator', 'input_hash' => 'abc', 'output' => 'Keluaran rahasia audit', 'model' => 'm', 'sources' => '[{"a":1}]', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_izin_dan_log_audit_cuma_buat_admin(): void
    {
        $this->pakai();
        $id = $this->audit();
        $this->getJson('/admin/cms/menu/ai')->assertUnauthorized();
        $this->actingAs($this->akun('Member', 'subscriber'))->getJson('/admin/cms/menu/ai')->assertForbidden();

        $this->actingAs($this->tim)->getJson('/admin/cms/menu/ai')->assertOk()->assertJsonMissingPath('audit')->assertJsonPath('n.semua', 1);
        $this->getJson('/admin/cms/menu/ai?bagian=audit')->assertForbidden();
        $this->getJson("/admin/cms/menu/ai?bagian=audit&id=$id")->assertForbidden();

        $r = $this->actingAs($this->admin)->getJson('/admin/cms/menu/ai')->assertOk()->assertJsonPath('audit.semua', 1);
        $this->assertStringNotContainsString('rahasia audit', $r->getContent());
        $this->getJson("/admin/cms/menu/ai?bagian=audit&id=$id")->assertOk()->assertJsonPath('isi', 'Keluaran rahasia audit');
    }

    public function test_tabel_kosong_dan_baris_yang_aneh(): void
    {
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/ai')->assertOk()->assertJsonPath('n.latensi', 0)->assertJsonPath('rows', [])->assertJsonPath('model', []);

        $id = $this->pakai(['user_id' => null, 'answer' => null, 'screener_query' => null, 'status' => 'aneh', 'created_at' => null, 'updated_at' => null]);
        $a = $this->audit(['sources' => '{rusak', 'created_at' => null, 'updated_at' => null]);
        $b = $this->audit(['sources' => null]);
        $this->getJson('/admin/cms/menu/ai')->assertOk()->assertJsonPath('rows.0.nama', 'Tamu')->assertJsonPath('rows.0.day', null);
        $this->getJson("/admin/cms/menu/ai?id=$id")->assertOk()->assertJsonPath('isi', '');
        $this->getJson("/admin/cms/menu/ai?bagian=audit&id=$a")->assertOk()->assertJsonPath('sumber', '{rusak');
        $this->getJson("/admin/cms/menu/ai?bagian=audit&id=$b")->assertOk()->assertJsonPath('sumber', '');
        $this->getJson('/admin/cms/menu/ai?id=99999')->assertNotFound();
    }

    public function test_pencarian_saringan_dan_lanjutannya(): void
    {
        for ($i = 0; $i < 105; $i++) {
            $this->pakai(['status' => $i < 3 ? 'error' : 'ok', 'question' => "Soal $i", 'provider' => $i === 7 ? 'openai' : 'gemini']);
        }
        $r = $this->actingAs($this->tim)->getJson('/admin/cms/menu/ai')->assertOk()->assertJsonCount(100, 'rows')->assertJsonPath('n.semua', 105)->assertJsonPath('n.gagal', 3);
        $this->getJson('/admin/cms/menu/ai?sebelum='.$r->json('batas'))->assertOk()->assertJsonCount(5, 'rows')->assertJsonPath('batas', null)->assertJsonMissingPath('n');
        $this->getJson('/admin/cms/menu/ai?status=error')->assertJsonCount(3, 'rows');
        $this->getJson('/admin/cms/menu/ai?provider=openai')->assertJsonCount(1, 'rows');
        $this->getJson('/admin/cms/menu/ai?q=Soal 7')->assertJsonPath('rows.0.soal', 'Soal 79');
        $this->getJson('/admin/cms/menu/ai?q[]=x&status[]=y')->assertOk();
    }

    public function test_batas_harian_ikut_yang_dipakai_penjaganya(): void
    {
        config(['services.gemini.daily_limit' => 7, 'services.datadunia.daily_limit' => 33, 'services.datadunia.api_key' => 'kunci-uji-saja']);
        $r = $this->actingAs($this->admin)->getJson('/admin/cms/menu/ai')->assertOk()->assertJsonPath('batasHari', 33);
        $this->assertStringNotContainsString('kunci-uji-saja', $r->getContent());
    }
}
