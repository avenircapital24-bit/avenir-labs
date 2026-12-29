<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\McpSseController;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * run_safe_select_query hanya untuk audit integritas data pasar/emiten. Hanya tabel pasar/
 * emiten yang boleh dibaca; nama tabel/view lain (dari katalog database) ditolak bila muncul
 * di query, termasuk lewat alias, kurung, koma, query jawab-indeks, view, dan skema sistem.
 * Jalan di sqlite maupun MySQL (tanpa EXPLAIN).
 */
class McpSafeSelectQueryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([
            'CREATE TABLE IF NOT EXISTS master_stocks (code VARCHAR(20))',
            'CREATE TABLE IF NOT EXISTS stock_prices (kode VARCHAR(20), close DOUBLE)',
            'CREATE TABLE IF NOT EXISTS emiten_financials (kode VARCHAR(20))',
            'CREATE TABLE IF NOT EXISTS fs_valuation_metrics (kode VARCHAR(20))',
            'CREATE TABLE IF NOT EXISTS macro_indicators (name VARCHAR(40))',
            'CREATE TABLE IF NOT EXISTS users (id INTEGER, email VARCHAR(190), password VARCHAR(190))',
            'CREATE TABLE IF NOT EXISTS legacy_profiles (id INTEGER, bank_account VARCHAR(40))',
            'CREATE TABLE IF NOT EXISTS fs_review_events (id INTEGER, reviewer_id INTEGER)',
            'CREATE VIEW IF NOT EXISTS v_users AS SELECT id, email FROM users',
        ] as $ddl) {
            DB::statement($ddl);
        }
    }

    private function jalankan(string $query): array
    {
        $ctrl = (new \ReflectionClass(McpSseController::class))->newInstanceWithoutConstructor();
        $m = new \ReflectionMethod(McpSseController::class, 'toolRunSafeSelectQuery');
        $m->setAccessible(true);

        return $m->invoke($ctrl, ['query' => $query]);
    }

    /** Penjagaan dasar: hanya SELECT/WITH, satu pernyataan. */
    public function test_menolak_non_select_dan_multi_statement(): void
    {
        $this->assertSame('error', $this->jalankan('UPDATE master_stocks SET code = 1')['status']);
        $this->assertSame('error', $this->jalankan('SELECT 1; SELECT 2')['status']);
        $this->assertSame('error', $this->jalankan('')['status']);
    }

    /** Semua contoh tembusan auditor ditolak (alias, kurung, koma, jawab-indeks, view, skema). */
    public function test_menolak_tabel_tak_diizinkan(): void
    {
        $tembus = [
            'SELECT * FROM users',
            'SELECT MIN(email) FROM users',
            'SELECT code FROM master_stocks WHERE code > (SELECT MIN(email) FROM users)',
            'SELECT * FROM (users fs_x)',
            'SELECT * FROM (`users` fs_x)',
            'SELECT a.code, b.email FROM master_stocks a, users b',
            "SELECT email FROM users fs_x WHERE 'x FROM brokers fs_x' <> 'y'",
            'SELECT * FROM legacy_profiles',
            'SELECT * FROM fs_review_events',
            'SELECT * FROM v_users',
            'SELECT * FROM `mysql`.user',
            'SELECT * FROM information_schema.tables',
        ];
        foreach ($tembus as $q) {
            $r = $this->jalankan($q);
            $this->assertSame('error', $r['status'] ?? null, $q);
            $this->assertStringContainsString('tidak diizinkan', $r['message'] ?? '', $q);
        }
    }

    /** Query sah atas tabel pasar/emiten lolos (termasuk alias, JOIN, WITH, turunan, koma). */
    public function test_mengizinkan_query_data(): void
    {
        $sah = [
            'SELECT 1 AS satu',
            'SELECT code FROM master_stocks',
            'SELECT code FROM master_stocks AS m',
            'SELECT m.code FROM master_stocks m JOIN stock_prices s ON s.kode = m.code',
            'WITH x AS (SELECT code FROM master_stocks) SELECT * FROM x',
            'SELECT * FROM (SELECT code FROM master_stocks GROUP BY code) x',
            'SELECT a.code FROM master_stocks a, stock_prices b',
            'SELECT kode FROM fs_valuation_metrics',
            'SELECT name FROM macro_indicators',
        ];
        foreach ($sah as $q) {
            $r = $this->jalankan($q);
            $this->assertSame('success', $r['status'] ?? null, $q . ' => ' . ($r['message'] ?? ''));
        }
    }
}
