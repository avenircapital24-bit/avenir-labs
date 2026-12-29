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

    public function test_grafik_technical_menyimpan_tebal_kunci_dan_indikator_baru(): void
    {
        $gambar = [
            ['type' => 'channel', 'color' => '#4d9fff', 'w' => 3, 'lock' => true, 'pts' => [
                ['t' => '2026-10-01', 'o' => 0, 'p' => 9500], ['t' => '2026-11-02', 'o' => 0, 'p' => 9900], ['t' => '2026-10-15', 'o' => 0, 'p' => 9300],
            ]],
        ];
        $indikator = ['v' => 1, 'items' => [
            ['id' => 'ichi', 'params' => ['t' => 9, 'k' => 26, 'b' => 52, 'g' => 26], 'on' => true],
            ['id' => 'psar', 'params' => ['st' => 0.02, 'mx' => 0.2], 'on' => true, 'color' => '#ff9f43', 'w' => 2],
            ['id' => 'vwap', 'params' => ['a' => 4], 'on' => false],
            ['id' => 'obv', 'params' => [], 'on' => true],
        ]];

        $this->actingAs($this->userA)->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => $gambar, 'indicators' => $indikator])->assertOk();
        $this->actingAs($this->userA)->getJson('/api/terminal/chart-drawings/BBCA')->assertOk()->assertJson(['drawings' => $gambar, 'indicators' => $indikator]);

        foreach ([['w' => 9], ['w' => 'tebal'], ['lock' => 'ya']] as $salah) {
            $this->actingAs($this->userA)->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => [$salah + $gambar[0]]])->assertStatus(422);
        }
        $this->actingAs($this->userA)
            ->putJson('/api/terminal/chart-drawings/BBCA', ['drawings' => [], 'indicators' => ['v' => 1, 'items' => [['id' => 'vwap', 'params' => ['a' => 5], 'on' => true]]]])
            ->assertStatus(422);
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
            // Unknown indicator id (non-target legacy indicator)
            ['v' => 1, 'items' => [['id' => 'hamma', 'params' => ['n' => 20], 'on' => true]]],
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
}
