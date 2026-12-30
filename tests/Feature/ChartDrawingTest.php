<?php

namespace Tests\Feature;

use App\Models\ChartDrawing;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChartDrawingTest extends TestCase
{
    protected User $userA;
    protected User $userB;
    protected User $regularUser;
    protected User $unverifiedUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => 'database/migrations/0001_01_01_000000_create_users_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_partners_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_134010_create_user_profiles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_05_30_151259_create_payment_submissions_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_03_012334_create_permission_tables.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_03_012335_create_settings_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_06_22_201649_add_subscription_ends_at_to_user_profiles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_09_14_000000_add_subscription_package_id_to_user_profiles_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_12_15_000001_create_chart_drawings_table.php']);
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_12_24_000001_add_indicators_to_chart_drawings_table.php']);

        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('user', 'web');

        $this->userA = User::factory()->create([
            'email' => 'chart.a@test.id',
            'name' => 'Chart User A',
        ]);
        $this->userA->assignRole('admin');

        $this->userB = User::factory()->create([
            'email' => 'chart.b@test.id',
            'name' => 'Chart User B',
        ]);
        $this->userB->assignRole('admin');

        $this->regularUser = User::factory()->create([
            'email' => 'chart.regular@test.id',
            'name' => 'Regular Non Premium',
        ]);
        $this->regularUser->assignRole('user');

        $this->unverifiedUser = User::factory()->unverified()->create([
            'email' => 'chart.unverified@test.id',
            'name' => 'Unverified User',
        ]);
        $this->unverifiedUser->assignRole('user');
    }

    public function test_guest_gets_401_json_on_show_and_update(): void
    {
        $this->getJson('/api/terminal/chart-drawings/BBCA')
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);

        $this->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => []])
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_unverified_and_non_premium_users_get_403_json(): void
    {
        $this->actingAs($this->unverifiedUser)
            ->getJson('/api/terminal/chart-drawings/BBCA')
            ->assertStatus(403);

        $this->actingAs($this->unverifiedUser)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => []])
            ->assertStatus(403);

        $this->actingAs($this->regularUser)
            ->getJson('/api/terminal/chart-drawings/BBCA')
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->actingAs($this->regularUser)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => []])
            ->assertStatus(403)
            ->assertJson(['success' => false]);
    }

    public function test_get_empty_returns_empty_drawings(): void
    {
        $this->actingAs($this->userA)
            ->getJson('/api/terminal/chart-drawings/bbca')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'symbol' => 'BBCA',
                'drawings' => [],
            ]);
    }

    public function test_save_switch_symbol_and_return_to_initial_symbol_persists_separately(): void
    {
        $bbcaDrawings = [
            [
                'type' => 'trend',
                'color' => '#e0a940',
                'pts' => [
                    ['t' => '2026-10-01', 'o' => 0, 'p' => 9500],
                    ['t' => '2026-11-15', 'o' => 0.25, 'p' => 10200],
                ],
            ],
            [
                'type' => 'hline',
                'color' => '#22c98d',
                'pts' => [
                    ['t' => '2026-11-10', 'o' => 0, 'p' => 9800],
                ],
            ],
            [
                'type' => 'text',
                'color' => '#e8eaed',
                'text' => 'Support kuat',
                'pts' => [
                    ['t' => '2026-11-12', 'o' => 0, 'p' => 9750],
                ],
            ],
        ];

        $adroDrawings = [
            [
                'type' => 'arrow',
                'color' => '#4d9fff',
                'pts' => [
                    ['t' => '2026-10-05', 'o' => 0, 'p' => 2400],
                    ['t' => '2026-10-20', 'o' => 0, 'p' => 2700],
                ],
            ],
        ];

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/bbca', ['drawings' => $bbcaDrawings])
            ->assertOk()
            ->assertJson(['success' => true, 'symbol' => 'BBCA', 'count' => 3]);

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/adro', ['drawings' => $adroDrawings])
            ->assertOk()
            ->assertJson(['success' => true, 'symbol' => 'ADRO', 'count' => 1]);

        $this->actingAs($this->userA)
            ->getJson('/api/terminal/chart-drawings/ADRO')
            ->assertOk()
            ->assertJsonCount(1, 'drawings')
            ->assertJson(['drawings' => $adroDrawings]);

        $this->actingAs($this->userA)
            ->getJson('/api/terminal/chart-drawings/BBCA')
            ->assertOk()
            ->assertJsonCount(3, 'drawings')
            ->assertJson(['drawings' => $bbcaDrawings]);
    }

    public function test_account_isolation_between_user_a_and_user_b(): void
    {
        $drawingA = [
            [
                'type' => 'hline',
                'color' => '#e0a940',
                'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 9500]],
            ],
        ];
        $drawingB = [
            [
                'type' => 'vline',
                'color' => '#ff5c72',
                'pts' => [['t' => '2026-11-01', 'o' => 0, 'p' => 9900]],
            ],
        ];

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => $drawingA])
            ->assertOk();

        $this->actingAs($this->userB)
            ->getJson('/api/terminal/chart-drawings/BBCA')
            ->assertOk()
            ->assertJson(['success' => true, 'symbol' => 'BBCA', 'drawings' => []]);

        $this->actingAs($this->userB)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => $drawingB])
            ->assertOk();

        $this->actingAs($this->userA)
            ->getJson('/api/terminal/chart-drawings/BBCA')
            ->assertOk()
            ->assertJsonCount(1, 'drawings')
            ->assertJson(['drawings' => $drawingA]);
    }

    public function test_delete_partial_and_clear_all_deletes_row_without_affecting_other_symbols(): void
    {
        $initial = [
            ['type' => 'hline', 'color' => '#e0a940', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 9500]]],
            ['type' => 'hline', 'color' => '#22c98d', 'pts' => [['t' => '2026-10-02', 'o' => 0, 'p' => 9600]]],
            ['type' => 'hline', 'color' => '#4d9fff', 'pts' => [['t' => '2026-10-03', 'o' => 0, 'p' => 9700]]],
        ];

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => $initial])
            ->assertOk();

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/ADRO', ['drawings' => [$initial[0]]])
            ->assertOk();

        // Delete 2 items (partial delete)
        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => [$initial[2]]])
            ->assertOk()
            ->assertJson(['success' => true, 'symbol' => 'BBCA', 'count' => 1]);

        $this->actingAs($this->userA)
            ->getJson('/api/terminal/chart-drawings/BBCA')
            ->assertOk()
            ->assertJsonCount(1, 'drawings')
            ->assertJson(['drawings' => [$initial[2]]]);

        // Clear all for BBCA -> deletes DB row while keeping ADRO intact
        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => []])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'symbol' => 'BBCA',
                'count' => 0,
                'updated_at' => null,
            ]);

        $this->assertDatabaseMissing('chart_drawings', [
            'user_id' => $this->userA->id,
            'symbol' => 'BBCA',
        ]);

        $this->assertDatabaseHas('chart_drawings', [
            'user_id' => $this->userA->id,
            'symbol' => 'ADRO',
        ]);
    }

    public function test_validation_rejects_invalid_payloads_and_drops_blank_text(): void
    {
        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', [
                'drawings' => [
                    ['type' => 'foo', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 9500]]],
                ],
            ])
            ->assertStatus(422);

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', [
                'drawings' => [
                    ['type' => 'trend', 'pts' => [['t' => '21/12/2026', 'o' => 0, 'p' => 9500]]],
                ],
            ])
            ->assertStatus(422);

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', [
                'drawings' => [
                    ['type' => 'hline', 'color' => 'red', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 9500]]],
                ],
            ])
            ->assertStatus(422);

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BAD$SYM', ['drawings' => []])
            ->assertStatus(422);

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', [
                'drawings' => [
                    ['type' => 'text', 'text' => '   ', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 9500]]],
                    ['type' => 'hline', 'color' => '#e0a940', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 9500]]],
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'symbol' => 'BBCA', 'count' => 1]);

        $row = ChartDrawing::where('user_id', $this->userA->id)->where('symbol', 'BBCA')->first();
        $this->assertNotNull($row);
        $this->assertCount(1, $row->drawings);
        $this->assertSame('hline', $row->drawings[0]['type']);
    }

    public function test_drawings_in_indicator_panels_keep_their_panel_and_large_values(): void
    {
        $titik = [['t' => '2026-10-01', 'o' => 0, 'p' => -2450000000000.5]];
        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => [
                ['type' => 'hline', 'panel' => 'rsi#1', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 70]]],
                ['type' => 'hline', 'panel' => 'value', 'pts' => $titik],
                ['type' => 'hline', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 9500]]],
            ]])
            ->assertOk()
            ->assertJson(['count' => 3]);

        $gambar = $this->actingAs($this->userA)->getJson('/api/terminal/chart-drawings/BBCA')->assertOk()->json('drawings');
        $this->assertSame(['rsi#1', 'value', null], array_map(fn (array $g) => $g['panel'] ?? null, $gambar));
        $this->assertEqualsWithDelta(-2450000000000.5, $gambar[1]['pts'][0]['p'], 0.01);

        foreach (['RSI', 'rsi#0', '<b>', 'rsi#1#2', ['rsi']] as $salah) {
            $this->actingAs($this->userA)
                ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => [['type' => 'hline', 'panel' => $salah, 'pts' => $titik]]])
                ->assertStatus(422);
        }
    }

    public function test_indicators_persist_per_symbol_user_and_preserve_order_for_duplicates(): void
    {
        $indicators = [
            'v' => 1,
            'items' => [
                ['id' => 'ma', 'params' => ['n' => 20], 'on' => true],
                ['id' => 'ma', 'params' => ['n' => 50], 'on' => false],
                ['id' => 'bb', 'params' => ['n' => 20, 'k' => 2.5], 'on' => true],
                ['id' => 'macd', 'params' => ['f' => 12, 's' => 26, 'g' => 9], 'on' => true],
                ['id' => 'vol', 'params' => [], 'on' => true],
            ],
        ];

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/COCO', [
                'drawings' => [],
                'indicators' => $indicators,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'symbol' => 'COCO',
                'count' => 0,
                'indicators' => $indicators,
            ]);

        // Row must NOT be deleted when drawings are empty but indicators exist
        $this->assertDatabaseHas('chart_drawings', [
            'user_id' => $this->userA->id,
            'symbol' => 'COCO',
        ]);

        // User A reads back exact order and duplicate MA entries
        $this->actingAs($this->userA)
            ->getJson('/api/terminal/chart-drawings/COCO')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'symbol' => 'COCO',
                'drawings' => [],
                'indicators' => $indicators,
            ]);

        // User B is isolated
        $this->actingAs($this->userB)
            ->getJson('/api/terminal/chart-drawings/COCO')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'symbol' => 'COCO',
                'drawings' => [],
                'indicators' => null,
            ]);

        // Legacy PUT without 'indicators' key preserves saved indicators
        $line = [['type' => 'hline', 'color' => '#e0a940', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 100]]]];
        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/COCO', ['drawings' => $line])
            ->assertOk()
            ->assertJson(['count' => 1, 'indicators' => $indicators]);

        $this->actingAs($this->userA)
            ->getJson('/api/terminal/chart-drawings/COCO')
            ->assertOk()
            ->assertJson(['drawings' => $line, 'indicators' => $indicators]);
    }

    public function test_empty_indicators_items_persists_row_and_only_deletes_when_indicators_null(): void
    {
        $emptyInds = ['v' => 1, 'items' => []];

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', [
                'drawings' => [],
                'indicators' => $emptyInds,
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'count' => 0, 'indicators' => $emptyInds]);

        $this->assertDatabaseHas('chart_drawings', [
            'user_id' => $this->userA->id,
            'symbol' => 'BBCA',
        ]);

        $this->actingAs($this->userA)
            ->getJson('/api/terminal/chart-drawings/BBCA')
            ->assertOk()
            ->assertJson(['drawings' => [], 'indicators' => $emptyInds]);

        // Clearing indicators to null with empty drawings deletes the row
        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', [
                'drawings' => [],
                'indicators' => null,
            ])
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'symbol' => 'BBCA',
                'count' => 0,
                'updated_at' => null,
            ]);

        $this->assertDatabaseMissing('chart_drawings', [
            'user_id' => $this->userA->id,
            'symbol' => 'BBCA',
        ]);
    }

    public function test_indicators_validation_rejects_invalid_ids_bounds_types_and_macd_order(): void
    {
        $invalidPayloads = [
            // Unknown indicator id
            ['v' => 1, 'items' => [['id' => 'tidakada', 'params' => ['n' => 20], 'on' => true]]],
            // Wrong version
            ['v' => 2, 'items' => []],
            // Out of bounds integer param
            ['v' => 1, 'items' => [['id' => 'ma', 'params' => ['n' => 1], 'on' => true]]],
            ['v' => 1, 'items' => [['id' => 'ma', 'params' => ['n' => 501], 'on' => true]]],
            // Out of bounds float param
            ['v' => 1, 'items' => [['id' => 'bb', 'params' => ['n' => 20, 'k' => 9], 'on' => true]]],
            // Non-integer for integer param
            ['v' => 1, 'items' => [['id' => 'rsi', 'params' => ['n' => 14.5], 'on' => true]]],
            // Unknown param key
            ['v' => 1, 'items' => [['id' => 'ma', 'params' => ['n' => 20, 'foo' => 1], 'on' => true]]],
            // Missing required param key
            ['v' => 1, 'items' => [['id' => 'bb', 'params' => ['n' => 20], 'on' => true]]],
            // MACD s <= f
            ['v' => 1, 'items' => [['id' => 'macd', 'params' => ['f' => 26, 's' => 26, 'g' => 9], 'on' => true]]],
            ['v' => 1, 'items' => [['id' => 'macd', 'params' => ['f' => 30, 's' => 20, 'g' => 9], 'on' => true]]],
            // > 20 items
            ['v' => 1, 'items' => array_fill(0, 21, ['id' => 'vol', 'params' => [], 'on' => true])],
        ];

        foreach ($invalidPayloads as $payload) {
            $this->actingAs($this->userA)
                ->putJson('/api/terminal/chart-drawings/COCO', [
                    'drawings' => [],
                    'indicators' => $payload,
                ])
                ->assertStatus(422);
        }
    }

    public function test_account_indicators_follow_the_account_across_symbols(): void
    {
        $url = '/api/terminal/chart-indicators';
        $set = fn (int $n) => ['v' => 1, 'items' => [['id' => 'ma', 'params' => ['n' => $n], 'on' => $n !== 50]]];

        $this->getJson($url)->assertStatus(401);
        $this->putJson($url, ['indicators' => $set(20)])->assertStatus(401);
        $this->actingAs($this->userA)->getJson($url)->assertOk()->assertExactJson(['success' => true, 'indicators' => null]);

        $this->actingAs($this->userA)->putJson($url, ['indicators' => $set(20)])->assertOk()->assertJson(['indicators' => $set(20)]);
        $this->actingAs($this->userA)->putJson($url, ['indicators' => $set(50)])->assertOk();
        $this->actingAs($this->userA)->getJson($url)->assertOk()->assertExactJson(['success' => true, 'indicators' => $set(50)]);
        $this->assertSame(1, ChartDrawing::where('user_id', $this->userA->id)->count());
        $this->actingAs($this->userB)->getJson($url)->assertOk()->assertJson(['indicators' => null]);

        // Kosong yang disengaja tetap kosong, dan menyimpan gambar tidak mengubahnya
        $this->actingAs($this->userA)->putJson($url, ['indicators' => ['v' => 1, 'items' => []]])->assertOk();
        $this->actingAs($this->userA)->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => [
            ['type' => 'hline', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 100]]],
        ]])->assertOk();
        $this->actingAs($this->userA)->getJson($url)->assertExactJson(['success' => true, 'indicators' => ['v' => 1, 'items' => []]]);

        foreach ([[], ['indicators' => null], ['indicators' => ['v' => 1]], ['indicators' => ['v' => 2, 'items' => []]], ['indicators' => ['v' => 1, 'items' => [['id' => 'ma', 'params' => ['n' => 1], 'on' => true]]]]] as $salah) {
            $this->actingAs($this->userA)->putJson($url, $salah)->assertStatus(422);
        }
        $this->actingAs($this->userA)->getJson('/api/terminal/chart-drawings/'.rawurlencode('*'))->assertStatus(422);
    }

    public function test_account_without_a_set_starts_from_the_symbol_saved_last_and_old_rows_stay(): void
    {
        $url = '/api/terminal/chart-indicators';
        $set = fn (int $n) => ['v' => 1, 'items' => [['id' => 'ma', 'params' => ['n' => $n], 'on' => true]]];
        foreach ([['BBCA', 20, 3], ['ADRO', 50, 1], ['TLKM', 100, 2]] as [$sym, $n, $hari]) {
            ChartDrawing::create(['user_id' => $this->userA->id, 'symbol' => $sym, 'drawings' => [], 'indicators' => $set($n)]);
            ChartDrawing::where('symbol', $sym)->update(['updated_at' => now()->subDays($hari)]);
        }
        ChartDrawing::create(['user_id' => $this->userA->id, 'symbol' => 'BMRI', 'drawings' => [], 'indicators' => null]);
        $this->actingAs($this->userA)->getJson($url)->assertOk()->assertJson(['indicators' => $set(50)]);
        $this->assertSame(4, ChartDrawing::count());

        // Menggambar di emiten lain tidak mengganti set yang dipakai
        $garis = [['type' => 'hline', 'pts' => [['t' => '2026-10-01', 'o' => 0, 'p' => 100]]]];
        $this->actingAs($this->userA)->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => $garis])->assertOk();
        $this->actingAs($this->userA)->getJson($url)->assertJson(['indicators' => $set(50)]);

        $this->actingAs($this->userA)->putJson($url, ['indicators' => $set(9)])->assertOk();
        $this->actingAs($this->userA)->getJson($url)->assertJson(['indicators' => $set(9)]);
        foreach (['BBCA' => 20, 'ADRO' => 50, 'TLKM' => 100] as $sym => $n) {
            $this->assertEquals($set($n), ChartDrawing::where('symbol', $sym)->first()->indicators);
        }
    }

    public function test_alat_lanjutan_diterima_dan_jenis_asing_ditolak(): void
    {
        $titik = [['t' => '2026-10-01', 'o' => 0, 'p' => 100], ['t' => '2026-10-05', 'o' => 0.4, 'p' => 110], ['t' => '2026-10-05', 'o' => 0.4, 'p' => 95]];
        $jenis = ['long', 'short', 'avwap', 'frvp', 'daterange', 'highlighter', 'marker', 'markup', 'markdown', 'markleft', 'markright', 'rotrect', 'circle', 'path', 'polyline'];

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => array_map(fn ($t) => ['type' => $t, 'color' => '#4d9fff', 'pts' => $titik], $jenis)])
            ->assertOk();
        $this->assertSame($jenis, array_column(ChartDrawing::where('user_id', $this->userA->id)->where('symbol', 'BBCA')->firstOrFail()->drawings, 'type'));

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => [['type' => 'tidakada', 'pts' => $titik]]])
            ->assertStatus(422);
    }

    public function test_indikator_tambahan_disimpan_dan_isiannya_ditahan_di_batasnya(): void
    {
        $items = [
            ['id' => 'hma', 'params' => ['n' => 21], 'on' => true],
            ['id' => 'env', 'params' => ['n' => 20, 'k' => 7.5], 'on' => true],
            ['id' => 'gator', 'params' => [], 'on' => true],
            ['id' => 'uo', 'params' => ['a' => 7, 'b' => 14, 'd' => 28], 'on' => false],
            ['id' => 'vpvr', 'params' => ['n' => 24, 'k' => 30], 'on' => true],
        ];
        $this->actingAs($this->userA)->putJson('/api/terminal/chart-indicators', ['indicators' => ['v' => 1, 'items' => $items]])->assertOk();
        $isi = $this->actingAs($this->userA)->getJson('/api/terminal/chart-indicators')->assertOk()->json('indicators.items');
        $this->assertSame(['hma', 'env', 'gator', 'uo', 'vpvr'], array_column($isi, 'id'));
        $this->assertEquals(7.5, $isi[1]['params']['k']);

        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-indicators', ['indicators' => ['v' => 1, 'items' => [['id' => 'hma', 'params' => ['n' => 9999], 'on' => true]]]])
            ->assertStatus(422);
    }

    public function test_favorit_tersimpan_di_akun_dan_tidak_terbaca_sebagai_indikator_atau_gambar(): void
    {
        $url = '/api/terminal/chart-favorit';
        $this->getJson($url)->assertStatus(401);
        $this->actingAs($this->regularUser)->putJson($url, ['favorit' => ['alat' => [], 'jenis' => [], 'indikator' => []]])->assertStatus(403);
        $this->actingAs($this->userA)->getJson($url)->assertOk()->assertExactJson(['success' => true, 'favorit' => null]);

        $isi = ['alat' => ['long', 'fib'], 'jenis' => ['volcandle'], 'indikator' => ['rsi', 'hma']];
        $this->putJson($url, ['favorit' => ['alat' => ['long', 'fib', 'long']] + $isi])->assertOk()->assertJson(['favorit' => $isi]);
        $this->getJson($url)->assertExactJson(['success' => true, 'favorit' => $isi]);
        $this->getJson('/api/terminal/chart-indicators')->assertOk()->assertJson(['indicators' => null]);
        $this->getJson('/api/terminal/chart-drawings/BBCA')->assertOk()->assertJson(['drawings' => []]);
        $this->actingAs($this->userB)->getJson($url)->assertExactJson(['success' => true, 'favorit' => null]);

        $this->actingAs($this->userA)->putJson($url, ['favorit' => ['alat' => [], 'jenis' => [], 'indikator' => []]])->assertOk();
        $this->getJson($url)->assertExactJson(['success' => true, 'favorit' => ['alat' => [], 'jenis' => [], 'indikator' => []]]);
        foreach ([['alat' => []], ['alat' => ['<b>'], 'jenis' => [], 'indikator' => []], ['alat' => 'fib', 'jenis' => [], 'indikator' => []], ['alat' => array_fill(0, 101, 'fib'), 'jenis' => [], 'indikator' => []], ['alat' => [], 'jenis' => [], 'indikator' => [], 'lain' => []]] as $salah) {
            $this->putJson($url, ['favorit' => $salah])->assertStatus(422);
        }
    }
}
