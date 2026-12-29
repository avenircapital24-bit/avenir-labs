<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\McpSseController;
use Tests\TestCase;

/**
 * run_safe_select_query hanya untuk audit integritas data pasar/emiten.
 * Tabel kredensial, data pribadi, dan skema sistem harus ditolak; tabel data tetap boleh.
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

    public function test_menolak_tabel_sensitif_dan_skema_sistem(): void
    {
        $terlarang = [
            'SELECT * FROM users',
            'SELECT u.email FROM users u',
            'select * from `sessions`',
            'SELECT * FROM payment_submissions WHERE id = 1',
            'SELECT * FROM picks_oauth_tokens',
            'WITH x AS (SELECT * FROM password_reset_tokens) SELECT * FROM x',
            'SELECT * FROM db_avenir_live.settings',
            'SELECT * FROM avenir_team_emails',
            'SELECT * FROM partner_payouts',
            'SELECT * FROM information_schema.tables',
            'SELECT * FROM mysql.user',
            'SELECT * FROM studio_answer_keys',
            'SELECT key_text FROM studio_question_bank',
        ];
        foreach ($terlarang as $q) {
            $r = $this->jalankan($q);
            $this->assertSame('error', $r['status'] ?? null, $q);
            $this->assertStringContainsString('tidak diizinkan', $r['message'] ?? '', $q);
        }
    }

    public function test_mengizinkan_query_data(): void
    {
        $r = $this->jalankan('SELECT 1 AS satu');
        $this->assertSame('success', $r['status'] ?? null, json_encode($r));

        // Tabel data emiten/pasar tidak terblokir daftar tolak (boleh gagal karena tabel
        // kosong di DB tes, tapi tak pernah dengan pesan "tidak diizinkan").
        foreach (['SELECT code FROM master_stocks', 'SELECT kode FROM emiten_financials', 'SELECT kode FROM stock_prices'] as $q) {
            $r = $this->jalankan($q);
            if (($r['status'] ?? null) === 'error') {
                $this->assertStringNotContainsString('tidak diizinkan', $r['message'] ?? '', $q);
            }
        }
    }
}
