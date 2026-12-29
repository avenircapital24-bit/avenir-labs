<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\McpSseController;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * run_safe_select_query hanya untuk audit integritas data pasar/emiten.
 * Hanya tabel pasar/emiten yang boleh dibaca (daftar BOLEH), ditentukan dari rencana
 * EXPLAIN FORMAT=JSON (tahan kutip/alias, menutup view & skema sistem). Tabel kredensial,
 * data pribadi, dan tabel lain ditolak.
 */
class McpSafeSelectQueryTest extends TestCase
{
    private function jalankan(string $query): array
    {
        $ctrl = (new \ReflectionClass(McpSseController::class))->newInstanceWithoutConstructor();
        $m = new \ReflectionMethod(McpSseController::class, 'toolRunSafeSelectQuery');
        $m->setAccessible(true);

        return $m->invoke($ctrl, ['query' => $query]);
    }

    /** Penjagaan dasar yang tak bergantung jenis database. */
    public function test_menolak_non_select_dan_multi_statement(): void
    {
        $this->assertSame('error', $this->jalankan('UPDATE master_stocks SET sector = 1')['status']);
        $this->assertSame('error', $this->jalankan('DELETE FROM master_stocks')['status']);
        $this->assertSame('error', $this->jalankan('SELECT 1; SELECT 2')['status']);
        $this->assertSame('error', $this->jalankan('')['status']);
    }

    /** Daftar BOLEH lewat EXPLAIN FORMAT=JSON — khusus MySQL. */
    public function test_daftar_boleh_tabel_pasar(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Daftar BOLEH memakai EXPLAIN FORMAT=JSON (khusus MySQL).');
        }

        // Tabel sensitif / view / skema sistem: ditolak (tabel ada -> "tidak diizinkan";
        // kalau tak ada di DB tes -> tetap error "tidak dapat dianalisis").
        foreach ([
            'SELECT * FROM users',
            'SELECT * FROM users u',
            'SELECT u.email FROM users AS u JOIN master_stocks m ON 1=1',
            'WITH x AS (SELECT * FROM users) SELECT * FROM x',
            'SELECT * FROM `mysql`.user',
            'SELECT * FROM information_schema.tables',
            'SELECT * FROM ownership_manual_inputs',
        ] as $q) {
            $this->assertSame('error', $this->jalankan($q)['status'] ?? null, $q);
        }

        // Tabel pasar/emiten (termasuk ber-alias & JOIN): tak pernah ditolak daftar BOLEH.
        foreach ([
            'SELECT 1 AS satu',
            'SELECT code FROM master_stocks',
            'SELECT code FROM master_stocks AS m',
            'SELECT m.code FROM master_stocks m JOIN stock_prices s ON s.kode = m.code',
        ] as $q) {
            $r = $this->jalankan($q);
            if (($r['status'] ?? null) === 'error') {
                $this->assertStringNotContainsString('tidak diizinkan', $r['message'] ?? '', $q);
            }
        }
    }
}
