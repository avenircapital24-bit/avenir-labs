<?php

namespace Tests\Feature;

use App\Models\Research;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Tab Riset & Artikel di Terminal: draft tidak pernah ikut terkirim. */
class TerminalKontenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Migrasi asli, supaya kolom yang dibaca memang ada di basis data
        $this->artisan('migrate', ['--path' => array_map(static fn (string $n) => "database/migrations/{$n}.php", [
            '0001_01_01_000000_create_users_table',
            '2026_05_26_071241_create_research_table',
            '2026_05_26_083312_create_articles_table',
            '2026_05_30_134010_create_partners_table',
            '2026_06_15_144917_create_news_table',
            '2026_06_04_135007_add_slug_to_research_table',
            '2026_06_08_034006_add_user_id_to_articles_table',
            '2026_06_09_000000_add_author_id_to_research_table',
            '2026_06_15_145322_update_research_table_for_redesign',
            '2026_08_27_110000_add_status_and_rejection_reason_to_research_table',
            '2026_12_24_100000_add_cms_columns_to_content_tables',
        ])])->assertSuccessful();
    }

    public function test_hanya_yang_sudah_tayang_dan_sesuai_emiten(): void
    {
        $riset = (new Research)->getTable();
        foreach ([['Tayang', 'aadi', 'published'], ['Draft', 'AADI', 'draft'], ['Emiten lain', 'BBCA', 'published']] as [$judul, $kode, $status]) {
            DB::table($riset)->insert(['title' => $judul, 'slug' => str($judul)->slug(), 'ticker' => $kode, 'status' => $status, 'first_published_at' => '2026-12-20 08:00:00'] + $this->wajib($riset));
            DB::table('articles')->insert(['title' => $judul, 'slug' => str($judul)->slug(), 'primary_ticker' => $kode, 'status' => $status, 'published_at' => '2026-12-20 08:00:00'] + $this->wajib('articles'));
        }

        $this->withoutMiddleware();
        $r = $this->getJson('/api/terminal/content/AADI.JK')->assertOk()->assertJsonPath('symbol', 'AADI')->json();
        $this->assertSame(['Tayang'], array_column($r['researches'], 'title'));
        $this->assertSame(['Tayang'], array_column($r['articles'], 'title'));
        $this->assertSame(2, $r['counts']['total']);
    }

    /** Kolom wajib lain diisi seadanya */
    private function wajib(string $tabel): array
    {
        $o = [];
        foreach (Schema::getColumns($tabel) as $k) {
            if (! $k['nullable'] && $k['default'] === null && ! $k['auto_increment']) {
                $o[$k['name']] = str_contains($k['type'], 'int') ? 0 : 'x';
            }
        }

        return $o;
    }

    public function test_tamu_tidak_bisa_membaca(): void
    {
        $this->getJson('/api/terminal/content/AADI')->assertUnauthorized();
    }
}
