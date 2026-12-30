<?php

namespace Tests\Feature\MyAvenir;

use App\Models\Article;
use App\Models\Research;
use App\Models\User;
use App\Services\MyAvenir\DataRiset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Admin\Cms\CmsTestCase;

/** Riset dan artikel Avenir di My Avenir: cuma yang terbit, sesuai hak akses, dan isinya tidak ikut terkirim. */
class RisetAvenirTest extends CmsTestCase
{
    private const API = '/api/my-avenir';

    private string $semula;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 21:30:00');
        config(['my_avenir.aktif' => true]);
        Queue::fake();
        Storage::fake('public');
        foreach (['SIDO' => 'Industri Jamu Uji', 'KLBF' => 'Farmasi Uji'] as $k => $n) {
            DB::table('master_stocks')->insert(['code' => $k, 'name' => $n, 'sector' => 'Healthcare']);
        }
        $this->tulisRiset('Riset premium uji', '2026-12-20', ['is_premium' => true]);
        $this->tulisRiset('Riset draft uji', null, ['status' => 'draft']);
        $this->tulisRiset('Riset emiten lain', '2026-12-28', ['ticker' => 'KLBF']);
        $this->tulisArtikel('Artikel gratis uji', '2026-12-22');
        $this->tulisArtikel('Artikel belum terbit', null, ['status' => 'draft']);
        $this->semula = $this->isiSitus();
    }

    protected function tearDown(): void
    {
        $this->assertSame($this->semula, $this->isiSitus(), 'My Avenir cuma boleh membaca riset dan artikel');
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function isiSitus(): string
    {
        return md5(json_encode(array_map(fn ($t) => DB::table($t)->get(), ['research', 'articles', 'research_view_logs'])));
    }

    private function tulisRiset(string $judul, ?string $terbit, array $o = []): void
    {
        DB::table((new Research)->getTable())->insert($o + ['title' => $judul, 'slug' => str($judul)->slug(), 'ticker' => 'SIDO', 'subtitle' => '<p>Ringkasan  &amp; '.$judul.'</p>', 'content' => 'ISI RAHASIA', 'recommendation' => 'BUY', 'target_price' => 'Rp 987', 'pdf_path' => 'rahasia.pdf',
            'status' => 'published', 'author_id' => $this->tim->id, 'first_published_at' => $terbit, 'created_at' => $terbit ?? now(), 'updated_at' => $terbit ?? now()]);
    }

    private function tulisArtikel(string $judul, ?string $terbit, array $o = []): void
    {
        DB::table((new Article)->getTable())->insert($o + ['title' => $judul, 'slug' => str($judul)->slug(), 'primary_ticker' => 'SIDO', 'excerpt' => 'Kutipan '.$judul, 'content' => 'ISI RAHASIA', 'status' => 'published', 'user_id' => $this->tim->id, 'published_at' => $terbit, 'created_at' => $terbit ?? now(), 'updated_at' => $terbit ?? now()]);
    }

    private function kirim(User $u, string $ke, array $isi = [], string $cara = 'post'): TestResponse
    {
        return $this->actingAs($u)->{$cara.'Json'}(self::API.$ke, $isi);
    }

    private function tanya(string $isi): array
    {
        return last($this->kirim($this->admin, '/pesan', ['isi' => $isi, 'kode' => 'SIDO'])->assertOk()->json('pesan'));
    }

    public function test_cuma_yang_terbit_dan_isinya_tidak_ikut(): void
    {
        $r = $this->kirim($this->admin, '/riset/SIDO', cara: 'get')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([['Artikel', 'Artikel gratis uji', '22 Des 2026', false], ['Riset', 'Riset premium uji', '20 Des 2026', true]], array_map(fn ($x) => [$x['jenis'], $x['judul'], $x['tanggal'], $x['premium']], $r->json('isi')));
        $this->assertSame('Ringkasan & Riset premium uji', $r->json('isi.1.ringkas'));
        $this->assertSame('/katalog/riset-premium-uji', $r->json('isi.1.alamat'));
        $this->assertSame(['Riset dan artikel Avenir', 'terbaru 22 Des 2026'], [$r->json('sumber'), $r->json('per')]);
        foreach (['RAHASIA', 'rahasia.pdf', 'BUY', '987', 'draft', '@'] as $x) {
            $this->assertStringNotContainsString($x, $r->getContent());
        }
        foreach ([$this->tim, $this->akun('Uji mitra', 'mitra'), $this->akun('Uji user', 'user')] as $u) {
            $this->kirim($u, '/riset/SIDO', cara: 'get')->assertNotFound();
        }
        $this->kirim($this->admin, '/riset/ZZZZ', cara: 'get')->assertNotFound();
    }

    /** Halamannya cuma untuk admin, tapi pembacanya tetap memeriksa hak akses sendiri */
    public function test_ringkasan_premium_tidak_ikut_kalau_tidak_berhak(): void
    {
        foreach (['user', 'mitra', 'subscriber'] as $peran) {
            $x = collect(app(DataRiset::class)->untuk($this->akun("Uji $peran", $peran), 'SIDO')['isi'])->keyBy('jenis');
            $this->assertSame([true, null], [$x['Riset']['terkunci'], $x['Riset']['ringkas']], $peran);
            $this->assertSame([false, 'Kutipan Artikel gratis uji'], [$x['Artikel']['terkunci'], $x['Artikel']['ringkas']], $peran);
        }
    }

    public function test_agent_menyebut_judul_dan_tanggalnya(): void
    {
        $x = $this->tanya('Ada riset SIDO?');
        $this->assertSame('Avenir sudah menerbitkan 1 artikel dan 1 riset soal SIDO. Yang terbaru "Artikel gratis uji" (22 Des 2026), dari '.$this->tim->name.'. Daftarnya ada di bagian Riset.', $x['isi']);
        $this->assertSame('riset', $x['lampiran']['panel']);
        $this->assertStringContainsString('Berita dari luar Avenir belum tersambung', $this->tanya('ada berita apa hari ini')['isi']);
        DB::table('articles')->delete();
        DB::table('research')->delete();
        $this->semula = $this->isiSitus();
        $this->assertStringContainsString('SIDO. Belum ada riset atau artikel', $this->tanya('riset sido')['isi']);
    }

    public function test_misi_riset_baru_cuma_untuk_yang_terbit_sesudahnya(): void
    {
        $x = $this->tanya('Pantau SIDO, kabari kalau ada riset baru atau harga di bawah 100');
        $this->assertSame(['Ada riset atau artikel Avenir yang baru', 'Harga penutupan di bawah 100'], $x['lampiran']['pemicu']);
        $id = $x['lampiran']['misi_id'];
        $this->kirim($this->admin, "/misi/$id", ['status' => 'berjalan'])->assertOk();
        $alert = fn () => collect($this->kirim($this->admin, "/misi/$id/periksa")->assertOk()->json('kejadian'))->where('alert', true)->pluck('judul')->values()->all();
        $this->assertSame([], $alert());

        $this->tulisArtikel('Artikel lama ditemukan lagi', '2026-11-01');
        $this->tulisArtikel('Artikel besok', '2026-12-30');
        $this->semula = $this->isiSitus();
        Carbon::setTestNow('2026-12-30 09:00:00');
        $this->assertSame(['Artikel baru soal SIDO, "Artikel besok"'], $alert());
        $this->assertSame(['Artikel baru soal SIDO, "Artikel besok"'], $alert(), 'Tidak dikabari dua kali');

        $this->tulisRiset('Riset lusa', '2026-12-30 10:00:00');
        $this->semula = $this->isiSitus();
        $this->assertSame('2 tulisan baru, yang terakhir: SIDO, "Riset lusa"', $alert()[0]);
    }
}
