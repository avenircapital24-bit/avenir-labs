<?php

namespace Tests\Feature\Admin\Cms;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class MenuProfilEmitenTest extends CmsTestCase
{
    private function emiten(string $kode = 'BBRI', array $o = []): int
    {
        return DB::table('tickers')->insertGetId($o + ['symbol' => $kode, 'company_name' => 'PT '.$kode, 'sector' => 'Financials', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function dok(int $ticker, string $judul = 'Laporan'): int
    {
        return DB::table('disclosures')->insertGetId(['ticker_id' => $ticker, 'title' => $judul, 'category' => 'Laporan', 'date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function jawabanAi(?array $isi, int $status = 200): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['openrouter.ai/*' => Http::response($isi === null ? ['error' => 'x'] : ['choices' => [['message' => ['content' => json_encode($isi)]]]], $status)]);
    }

    public function test_cuma_buat_admin(): void
    {
        $id = $this->emiten();
        $this->getJson("/admin/cms/menu/emitenisi?id=$id")->assertUnauthorized();
        foreach ([$this->tim, $this->akun('Pembaca', 'subscriber'), $this->mitra('Mitra')] as $u) {
            $this->actingAs($u)->getJson("/admin/cms/menu/emitenisi?id=$id")->assertForbidden();
            foreach (['emiten.lengkap', 'emiten.lengkap.undo', 'emiten.kait', 'emiten.ai'] as $a) {
                $this->lakukan($a, ['id' => $id, 'kode' => 'BBRI', 'nama' => 'x', 'ref' => 1], $u)->assertForbidden();
            }
        }
        $this->assertDatabaseHas('tickers', ['id' => $id, 'company_name' => 'PT BBRI']);
        Http::assertNothingSent();
    }

    public function test_form_kosong_dan_isi_yang_rusak_tetap_terbuka(): void
    {
        $this->actingAs($this->admin)->getJson('/admin/cms/menu/emitenisi')->assertOk()->assertJsonStructure(['maks']);
        $id = $this->emiten('RSAK', ['sector' => null, 'company_profile' => '{rusak', 'main_risks' => 'null', 'financial_ratios' => '"teks"', 'key_risks' => null, 'created_at' => null, 'updated_at' => null]);
        $r = $this->getJson("/admin/cms/menu/emitenisi?id=$id")->assertOk()->assertJsonPath('risikoUtama', [])->assertJsonPath('sektor', '')->assertJsonPath('marketCap', '')->assertJsonPath('day', null);
        $this->assertEqualsCanonicalizing(['company_profile', 'financial_ratios'], $r->json('rusak'));
        $this->getJson('/admin/cms/menu/emitenisi?id=99999')->assertNotFound();
        $this->getJson('/admin/cms/menu/emitenisi?cari=sandi')->assertNotFound();
    }

    public function test_semua_kolom_tersimpan_dan_bisa_dibatalkan(): void
    {
        $id = $this->emiten('BBRI', ['company_profile' => json_encode(['industry' => 'Bank', 'phone' => '1'])]);
        $isi = ['id' => $id, 'kode' => 'bbri', 'nama' => 'Bank Rakyat', 'status' => 'active', 'sektor' => 'Financials', 'sub' => 'Banks', 'harga' => 4820, 'target' => 5600, 'listing' => '2003-11-10', 'papan' => 'Utama', 'website' => 'bri.co.id', 'rek' => 'BUY', 'profil' => 'Ringkas', 'marketCap' => 'Rp730 T', 'phone' => '021', 'tags' => 'Bank, BUMN, Bank',
            'sorotan' => [['title' => 'Laba', 'value' => '15 T', 'change' => '+1%', 'type' => 'up', 'liar' => 'x'], ['type' => 'up']], 'rasio' => [['name' => 'PER', 'value' => '12x']], 'risikoUtama' => ['Kredit', ' ', 'Bunga'], 'segmen' => []];
        $this->bolakBalik('emiten.lengkap', $isi, 'tickers', ['id' => $id], ['company_name' => 'Bank Rakyat', 'symbol' => 'BBRI', 'sub_sektor' => 'Banks', 'papan_pencatatan' => 'Utama', 'target_price' => 5600]);
        $r = $this->lakukan('emiten.lengkap', $isi, null, 'kunci-lengkap')->assertOk();
        $this->lakukan('emiten.lengkap', $isi, null, 'kunci-lengkap')->assertOk()->assertJson(['ref' => $r->json('ref')]);
        $this->getJson("/admin/cms/menu/emitenisi?id=$id")->assertOk()->assertJsonPath('risikoUtama', ['Kredit', 'Bunga'])->assertJsonPath('tags', 'Bank, BUMN')->assertJsonPath('listing', '2003-11-10')->assertJsonCount(1, 'sorotan')->assertJsonMissingPath('sorotan.0.liar')->assertJsonPath('marketCap', 'Rp730 T');
        $this->assertSame('Bank', json_decode(DB::table('tickers')->where('id', $id)->value('company_profile'), true)['industry']);
    }

    public function test_emiten_baru_dan_isian_yang_ditolak(): void
    {
        $id = $this->emiten('TLKM.JK');
        $this->bolakBalik('emiten.lengkap', ['kode' => 'ASII', 'nama' => 'Astra'], 'tickers', ['symbol' => 'ASII'], ['company_name' => 'Astra', 'status' => 'Draft']);
        $this->lakukan('emiten.lengkap', ['kode' => 'TLKM', 'nama' => 'Kembar'])->assertStatus(409);
        $this->lakukan('emiten.lengkap', ['kode' => 'A1', 'nama' => 'x'])->assertStatus(409);
        $this->lakukan('emiten.lengkap', ['kode' => 'ASII'])->assertStatus(422);
        $this->lakukan('emiten.lengkap', ['kode' => 'ASII', 'nama' => 'x', 'harga' => -1])->assertStatus(422);
        $this->lakukan('emiten.lengkap', ['kode' => 'ASII', 'nama' => 'x', 'website' => ' javascript:alert(1)'])->assertStatus(409);
        $this->lakukan('emiten.lengkap', ['id' => 99999, 'kode' => 'ASII', 'nama' => 'x'])->assertStatus(409);
        $this->lakukan('emiten.lengkap', ['id' => $id, 'kode' => 'TLKM.JK', 'nama' => 'Telkom'])->assertOk();
        $this->assertDatabaseHas('tickers', ['id' => $id, 'symbol' => 'TLKM.JK', 'company_name' => 'Telkom']);
        $this->assertDatabaseMissing('tickers', ['symbol' => 'ASII']);
    }

    public function test_kaitan_artikel_dan_dokumen(): void
    {
        [$x, $y] = [$this->emiten(), $this->emiten('TLKM')];
        [$a, $b] = [$this->artikel(['title' => 'Kredit mikro']), $this->artikel()];
        [$punya, $lain] = [$this->dok($x), $this->dok($y, 'Milik TLKM')];
        $isi = ['id' => $x, 'artikel' => [$a, $b], 'dok' => [$punya, $lain]];
        $r = $this->lakukan('emiten.kait', $isi, null, 'kunci-kait')->assertOk()->assertJson(['urung' => false]);
        $this->lakukan('emiten.kait', $isi, null, 'kunci-kait')->assertOk()->assertJson(['ref' => $r->json('ref')]);
        $this->getJson("/admin/cms/menu/emitenisi?id=$x")->assertJsonCount(2, 'artikel')->assertJsonCount(2, 'dok');
        $this->lakukan('emiten.kait', ['id' => $x, 'artikel' => [$b], 'dok' => [$punya, $lain]])->assertOk();
        $this->assertSame([$b], DB::table('article_ticker')->where('ticker_id', $x)->pluck('article_id')->map(fn ($i) => (int) $i)->all());
        $this->lakukan('emiten.kait', ['id' => $x, 'artikel' => [], 'dok' => [$punya]])->assertStatus(409);
        $this->lakukan('emiten.kait', ['id' => $x, 'artikel' => [99999], 'dok' => [$punya, $lain]])->assertStatus(409);
        $this->lakukan('emiten.kait', ['id' => $x, 'artikel' => []])->assertStatus(422);
        $this->assertDatabaseHas('disclosures', ['id' => $lain, 'ticker_id' => $x]);
        $this->getJson('/admin/cms/menu/emitenisi?cari=artikel&q=mikro')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $a);
        $this->getJson('/admin/cms/menu/emitenisi?cari=dok&q=TLKM')->assertOk()->assertJsonCount(1, 'rows');
    }

    public function test_ai_cuma_mengembalikan_isian_tanpa_menyimpan_dan_tanpa_kunci(): void
    {
        DB::table('settings')->insert(['key' => 'openrouter_api_key', 'value' => 'KUNCI-UJI', 'type' => 'string']);
        $id = $this->emiten();
        $this->jawabanAi(['company_name' => 'Hasil AI', 'company_profile' => ['phone' => '022']]);
        $r = $this->lakukan('emiten.ai', ['kode' => 'bbri', 'nama' => 'BRI', 'harga' => 4800], null, 'kunci-ai')->assertOk()->assertJsonPath('hasil.company_name', 'Hasil AI');
        $this->assertStringNotContainsString('KUNCI-UJI', $r->getContent());
        $this->assertDatabaseHas('tickers', ['id' => $id, 'company_name' => 'PT BBRI']);
        $this->lakukan('emiten.ai', ['kode' => 'bbri', 'nama' => 'BRI', 'harga' => 4800], null, 'kunci-ai');
        Http::assertSentCount(1); // kunci yang sama nggak memakai kuota lagi
    }

    public function test_ai_yang_gagal_tidak_mengembalikan_angka_contoh(): void
    {
        config(['services.openrouter.api_key' => null]);
        $this->jawabanAi(null, 401);
        $this->lakukan('emiten.ai', ['kode' => 'BBRI'])->assertStatus(409)->assertJson(['pesan' => 'Kunci AI-nya belum diisi. Isi dulu di Web Settings, bagian Model AI.']);
        Http::assertNothingSent();
        config(['services.openrouter.api_key' => 'KUNCI-UJI']);
        $r = $this->lakukan('emiten.ai', ['kode' => 'BBRI'])->assertStatus(409)->assertJsonMissingPath('hasil');
        $this->assertStringNotContainsString('021-1234567', $r->getContent());
        $this->jawabanAi([]);
        $this->lakukan('emiten.ai', ['kode' => 'BBRI'])->assertStatus(409);
    }

    public function test_file_ai_harus_pdf_dan_paling_banyak_tujuh(): void
    {
        config(['services.openrouter.api_key' => 'KUNCI-UJI']);
        $this->jawabanAi(['company_name' => 'x']);
        $kirim = fn (array $f) => $this->actingAs($this->admin)->post('/admin/cms/tindakan/emiten.ai', ['kunci' => uniqid('ai-uji-'), 'kode' => 'BBRI', 'pdf_files' => $f], ['Accept' => 'application/json']);
        $kirim([UploadedFile::fake()->create('a.txt', 5, 'text/plain')])->assertStatus(409)->assertJsonPath('pesan', 'a.txt harus PDF, paling besar 20 MB.');
        $kirim(array_map(fn ($i) => UploadedFile::fake()->create("$i.pdf", 1, 'application/pdf'), range(1, 8)))->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_pdf_yang_nggak_kebaca_menghentikan_ai(): void
    {
        config(['services.openrouter.api_key' => 'KUNCI-UJI']);
        $this->jawabanAi(['company_name' => 'Dari dokumen']);
        $kirim = fn (array $isi) => $this->actingAs($this->admin)->post('/admin/cms/tindakan/emiten.ai', ['kunci' => uniqid('ai-uji-'), 'kode' => 'BBRI'] + $isi, ['Accept' => 'application/json']);
        $baik = $this->pdf('Laba bersih 15 T');
        $kosong = $this->pdf('');
        $rusak = "%PDF-1.4\nbukan isi pdf";
        foreach (['hasil pindai.pdf' => $kosong, 'rusak.pdf' => $rusak] as $nama => $isi) {
            $kirim(['pdf_files' => [UploadedFile::fake()->createWithContent('baik.pdf', $baik), UploadedFile::fake()->createWithContent($nama, $isi)]])->assertStatus(409)
                ->assertJsonPath('pesan', "Teks di $nama nggak kebaca. Filenya rusak atau hasil pindai. Ganti atau lepas filenya, lalu coba lagi.");
            $r = $kirim(['pdf_base64' => ['data:application/pdf;base64,'.base64_encode($baik), 'data:application/pdf;base64,'.base64_encode($isi)]])->assertStatus(409);
            $this->assertStringContainsString('PDF nomor 2', $r->json('pesan'));
        }
        Http::assertNothingSent();
        $kirim(['pdf_files' => [UploadedFile::fake()->createWithContent('baik.pdf', $baik)]])->assertOk()->assertJsonPath('hasil.company_name', 'Dari dokumen');
        Http::assertSent(fn ($r) => str_contains($r->body(), 'Laba bersih 15 T'));
    }

    private function pdf(string $teks): string
    {
        $isi = $teks === '' ? '0 0 10 10 re f' : "BT /F1 12 Tf 20 100 Td ($teks) Tj ET";
        $o = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>', '<< /Length '.strlen($isi)." >>\nstream\n$isi\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $h = "%PDF-1.4\n";
        $letak = [];
        foreach ($o as $i => $x) {
            $letak[] = strlen($h);
            $h .= ($i + 1)." 0 obj\n$x\nendobj\n";
        }
        $x = strlen($h);

        return $h."xref\n0 6\n0000000000 65535 f \n".implode('', array_map(fn ($l) => sprintf("%010d 00000 n \n", $l), $letak))."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
    }
}
