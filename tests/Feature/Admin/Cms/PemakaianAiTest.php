<?php

namespace Tests\Feature\Admin\Cms;

use App\Models\Setting;
use App\Services\Ai\CatatanAi;
use App\Services\ChatGptService;
use App\Services\OpenRouterService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Bagian Biaya di AI Usage & Logs, dan catatan yang ditulis tiap fitur AI. OpenRouter di sini tiruan. */
class PemakaianAiTest extends CmsTestCase
{
    private const KUNCI = 'sk-or-v1-0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(10, 0));
    }

    private function catatan(array $o = []): int
    {
        $x = $o + ['user_id' => $this->admin->id, 'feature' => 'my_avenir_ai', 'provider' => 'openrouter', 'model' => 'uji/satu', 'prompt_tokens' => 1000, 'completion_tokens' => 100, 'question' => 'RAHASIA soal', 'answer' => 'RAHASIA jawaban', 'status' => 'ok', 'latency_ms' => 1000, 'cost_usd' => 0.5, 'created_at' => now()];

        return DB::table('ai_usage_logs')->insertGetId($x + ['total_tokens' => $x['prompt_tokens'] + $x['completion_tokens'], 'updated_at' => $x['created_at']]);
    }

    private function biaya(string $rentang = '30')
    {
        return $this->actingAs($this->admin)->getJson("/admin/cms/menu/ai?bagian=biaya&rentang=$rentang")->assertOk();
    }

    private function jawab(array $x): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($x);
    }

    public function test_cuma_admin_dan_isi_pertanyaan_tidak_pernah_ikut(): void
    {
        $member = $this->akun('Nama Member Rahasia', 'subscriber');
        $this->catatan();
        $this->catatan(['user_id' => $member->id, 'feature' => 'ai_screener', 'provider' => 'gemini', 'cost_usd' => null, 'status' => 'error', 'answer' => 'HTTP 503 untuk RAHASIA']);
        foreach (['biaya', 'catatan', 'catatan&unduh=1', 'saldo'] as $b) {
            $this->actingAs($this->tim)->getJson("/admin/cms/menu/ai?bagian=$b")->assertForbidden();
        }
        $this->getJson('/admin/cms/menu/ai')->assertOk()->assertJsonMissingPath('biaya');
        foreach (['biaya', 'catatan', 'catatan&unduh=1'] as $b) {
            $isi = $this->actingAs($this->admin)->getJson("/admin/cms/menu/ai?bagian=$b")->assertOk()->getContent();
            foreach (['RAHASIA', 'Rahasia', $member->email, $member->id, $this->admin->email] as $x) {
                $this->assertStringNotContainsString($x, $isi);
            }
        }
        $this->getJson('/admin/cms/menu/ai')->assertOk()->assertJsonPath('biaya.rentang', '30');
        $this->biaya()->assertJsonPath('gagal.0.sebab', 'Penyedianya sedang bermasalah')->assertJsonPath('gagal.0.fitur', 'Analis AI');
    }

    public function test_jumlahnya_cocok_dan_rentangnya_benar(): void
    {
        $member = [$this->akun('Satu', 'subscriber')->id, $this->akun('Dua', 'subscriber')->id];
        foreach ([0, 6, 7, 19, 20, 29, 30] as $i => $lalu) {
            $this->catatan(['created_at' => now()->subDays($lalu), 'latency_ms' => 1000 * ($i + 1)]);
        }
        $this->catatan(['user_id' => $member[0], 'feature' => 'ai_screener', 'provider' => 'gemini', 'model' => 'g', 'cost_usd' => null, 'latency_ms' => 100]);
        $this->catatan(['user_id' => $member[1], 'feature' => 'ai_screener', 'provider' => 'gemini', 'model' => 'g', 'cost_usd' => null, 'latency_ms' => 300]);
        $this->catatan(['user_id' => null, 'feature' => 'desk_brief', 'model' => 'uji/dua', 'cost_usd' => 0, 'status' => 'error', 'sebab' => CatatanAi::sebab(402), 'prompt_tokens' => 0, 'completion_tokens' => 0]);

        foreach (['7' => [7, 2], '30' => [30, 6], 'bulan' => [20, 4], 'aneh' => [30, 6]] as $r => [$hari, $n]) {
            $d = $this->biaya($r)->assertJsonCount($hari, 'hari')->json();
            $f = collect($d['fitur'])->keyBy('id');
            $this->assertSame([$n, $n * 0.5], [$f['my_avenir_ai']['minta'], (float) $f['my_avenir_ai']['biaya']], $r);
            $h = collect($d['harian'])->keyBy('id');
            $this->assertSame([$hari, (float) $n * 0.5, $n * 1100], [count($h['my_avenir_ai']['biaya']), (float) array_sum($h['my_avenir_ai']['biaya']), array_sum($h['my_avenir_ai']['token'])]);
            foreach (['minta', 'masuk', 'keluar', 'gagal'] as $k) {
                $this->assertSame([array_sum(array_column($d['fitur'], $k))], array_unique([array_sum(array_column($d['model'], $k)), array_sum(array_column($d['orang'], $k))]), "$r $k");
            }
        }
        $d = $this->biaya('7')->json();
        $this->assertSame(0.5, last(collect($d['harian'])->firstWhere('id', 'my_avenir_ai')['biaya']));
        $this->assertSame(end($d['hari']) - 6, $d['hari'][0]);
        $o = collect($d['orang'])->keyBy('id');
        $this->assertSame(['Member', 2, 200, 2], [$o['member']['nama'], $o['member']['minta'], $o['member']['ms'], $o['member']['tanpaBiaya']]);
        $this->assertSame(['Otomatis atau tamu', 1], [$o['otomatis']['nama'], $o['otomatis']['gagal']]);
        $this->assertSame([['fitur' => 'Desk Brief', 'sebab' => 'Saldo penyedianya habis', 'n' => 1]], array_map(fn ($x) => array_intersect_key($x, ['fitur' => 1, 'sebab' => 1, 'n' => 1]), $d['gagal']));
        $this->assertSame(['n' => 4, 'tengah' => 1000, 'lambat' => 2000], $d['lama']);
    }

    public function test_perkiraan_akhir_bulan_batas_dan_kurs(): void
    {
        $this->biaya()->assertJsonPath('kurs', null)->assertJsonPath('fitur', [])->assertJsonPath('lama.n', 0)->assertJsonPath('bulan.semua.perkiraan', 0);
        DB::table('exchange_rates')->insert(['currency' => 'USD', 'target_currency' => 'IDR', 'year' => 2026, 'quarter' => 3, 'rate' => 17000, 'rate_closing' => 18000, 'rate_avg' => 17500, 'period_date' => '2026-09-30', 'created_at' => now(), 'updated_at' => now()]);
        foreach (range(1, 7) as $i) {
            $this->catatan(['created_at' => now()->subDays($i), 'cost_usd' => 0.7]);
        }
        $this->catatan(['created_at' => now(), 'cost_usd' => 0.1]);
        $this->catatan(['created_at' => now()->subMonth(), 'cost_usd' => 99]);
        $d = $this->biaya()->assertJsonPath('kurs.per', '3Q26')->json();
        $this->assertEquals(18000, $d['kurs']['n']);
        $this->assertSame([11, 'My Avenir'], [$d['bulan']['sisa'], $d['bulan']['batas'][0]['nama']]);
        $this->assertEqualsWithDelta(5.0, $d['bulan']['batas'][0]['terpakai'], 1e-6);
        $this->assertEqualsWithDelta(5.0 + 0.7 * 11, $d['bulan']['batas'][0]['perkiraan'], 1e-6);
        $this->assertEquals([10, null], [$d['bulan']['batas'][0]['batas'], $d['bulan']['semua']['batas']]);
    }

    public function test_catatan_disaring_dilanjutkan_dan_diunduh(): void
    {
        for ($i = 0; $i < 105; $i++) {
            $this->catatan(['model' => $i < 3 ? 'uji/lain' : 'uji/satu', 'status' => $i < 2 ? 'error' : 'ok', 'user_id' => $i === 5 ? null : $this->admin->id, 'feature' => $i === 7 ? 'desk_brief' : 'my_avenir_ai']);
        }
        $this->catatan(['created_at' => now()->subDays(10)]);
        $ke = '/admin/cms/menu/ai?bagian=catatan&rentang=7';
        $r = $this->actingAs($this->admin)->getJson($ke)->assertOk()->assertJsonCount(100, 'rows');
        $this->getJson($ke.'&sebelum='.$r->json('batas'))->assertJsonCount(5, 'rows')->assertJsonPath('batas', null);
        $this->getJson($ke.'&unduh=1')->assertJsonCount(105, 'rows')->assertJsonPath('batas', null);
        foreach (['model=uji/lain' => 3, 'status=error' => 2, 'orang=otomatis' => 1, 'orang='.$this->admin->id => 104, 'orang=member' => 0, 'fitur=desk_brief' => 1, 'q=lain' => 3, 'q=%25' => 0, 'fitur=desk_brief&status=error' => 0] as $q => $n) {
            $this->getJson("$ke&unduh=1&$q")->assertOk()->assertJsonCount($n, 'rows');
        }
        $this->getJson('/admin/cms/menu/ai?bagian=catatan&rentang=30&unduh=1')->assertJsonCount(106, 'rows');
        $this->getJson($ke.'&q[]=x&model[]=y&sebelum[]=1')->assertOk();
    }

    public function test_tiap_panggilan_dicatat_termasuk_yang_gagal(): void
    {
        Setting::setValue('openrouter_api_key', self::KUNCI);
        Setting::setValue('openrouter_fallback_model', 'uji/cadangan');
        $jadi = Http::response(['choices' => [['message' => ['content' => '{"a":1}']]], 'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 5, 'cost' => 0.0123]]);
        $this->actingAs($this->admin);
        $this->jawab(['openrouter.ai/*' => Http::sequence()->push(['error' => 'isi RAHASIA'], 402)->pushResponse($jadi)]);
        $r = app(OpenRouterService::class)->generateStructuredJson('s', 'isi RAHASIA', ['model' => 'uji/satu', 'fitur' => 'desk_brief']);
        $this->assertSame('uji/cadangan', $r['model_used']);
        $this->jawab(['openrouter.ai/*' => fn () => throw new ConnectionException('putus RAHASIA')]);
        $this->assertNull(app(OpenRouterService::class)->generateStructuredJson('s', 'u', ['model' => 'uji/cadangan', 'fitur' => 'profil_emiten']));
        $this->jawab(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => 'bukan json']]], 'usage' => ['prompt_tokens' => 3, 'completion_tokens' => 1]])]);
        app(OpenRouterService::class)->generateStructuredJson('s', 'u', ['model' => 'uji/cadangan']);
        $this->jawab(['api.openai.com/*' => Http::response([], 429)]);
        app(ChatGptService::class)->generateStructuredJson('s', 'u');

        $l = DB::table('ai_usage_logs')->orderBy('id')->get();
        $this->assertSame([
            ['desk_brief', 'uji/satu', 'error', 'Saldo penyedianya habis', 0, null], ['desk_brief', 'uji/cadangan', 'ok', null, 25, 0.0123],
            ['profil_emiten', 'uji/cadangan', 'error', 'Penyedianya tidak menjawab', 0, null], ['lainnya', 'uji/cadangan', 'error', 'Jawabannya tidak bisa dibaca', 4, null],
            ['riset', $l[4]->model, 'rate_limited', 'Kena batas atau penyedianya sedang penuh', 0, null],
        ], $l->map(fn ($x) => [$x->feature, $x->model, $x->status, $x->sebab, (int) $x->total_tokens, $x->cost_usd === null ? null : (float) $x->cost_usd])->all());
        $this->assertStringNotContainsString('RAHASIA', $l->toJson());
        $this->assertSame([$this->admin->id], $l->pluck('user_id')->unique()->all());
    }

    public function test_pemakaian_dari_openrouter_tanpa_label_kunci(): void
    {
        $ke = '/admin/cms/menu/ai?bagian=saldo';
        $this->actingAs($this->admin)->getJson($ke)->assertOk()->assertJsonPath('pesan', 'Kunci OpenRouter belum diisi.');
        Setting::setValue('openrouter_api_key', self::KUNCI);
        $this->jawab(['openrouter.ai/*' => Http::response([], 500)]);
        $this->getJson($ke)->assertJsonPath('pesan', 'OpenRouter belum menjawab. Coba lagi sebentar lagi.');
        $kunci = Http::response(['data' => ['label' => 'sk-or-v1-012...def', 'usage' => 9, 'usage_daily' => 0.2, 'usage_monthly' => 1.5, 'limit' => 20, 'limit_remaining' => 18.5]]);
        $this->jawab(['openrouter.ai/api/v1/key' => $kunci, 'openrouter.ai/api/v1/credits' => Http::response(['error' => 'x'], 403)]);
        $isi = $this->getJson($ke)->assertJson(['pesan' => null, 'hari' => 0.2, 'bulan' => 1.5, 'batas' => 20, 'sisa' => 18.5, 'saldo' => null])->getContent();
        $this->assertStringNotContainsString('sk-or', $isi);
        $this->getJson($ke)->assertOk();
        Http::assertSentCount(2); // jawabannya disimpan lima menit
        Cache::forget('cms.ai.saldo');
        $this->jawab(['openrouter.ai/api/v1/key' => $kunci, 'openrouter.ai/api/v1/credits' => Http::response(['data' => ['total_credits' => 50, 'total_usage' => 12.5]])]);
        $this->getJson($ke)->assertJsonPath('saldo', 37.5);
    }

    public function test_sebab_baris_lama_dibaca_dari_kodenya_saja(): void
    {
        foreach ([['error', 'Gemini API error: status 429 kuota', 'Kena batas atau penyedianya sedang penuh'], ['error', 'cURL error 28: Operation timed out', 'Penyedianya tidak menjawab'], ['error', 'BBCA di harga 500 kenapa', 'Sebabnya belum tercatat'], ['rate_limited', null, 'Kena batas atau penyedianya sedang penuh'], ['error', 'HTTP 401', 'Kuncinya ditolak atau batas kuncinya habis']] as [$s, $p, $harap]) {
            $this->assertSame($harap, CatatanAi::dariPesan($s, $p));
        }
    }
}
