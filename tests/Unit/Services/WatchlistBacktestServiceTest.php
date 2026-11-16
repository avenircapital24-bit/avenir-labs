<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\WatchlistBacktestService;
use Tests\TestCase;

class WatchlistBacktestServiceTest extends TestCase
{
    private WatchlistBacktestService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new WatchlistBacktestService();
    }

    public function test_run_backtest_with_empty_payload_returns_safe_fallback(): void
    {
        $result = $this->service->runBacktest([], []);

        $this->assertArrayHasKey('utama', $result);
        $this->assertArrayHasKey('pendukung', $result);
        $this->assertArrayHasKey('chart', $result);
        $this->assertArrayHasKey('positions_summary', $result);

        $this->assertEquals(100.0, $result['utama']['nilai_akhir']);
        $this->assertEquals(0.0, $result['utama']['unggul_ihsg']);
        $this->assertNotEmpty($result['chart']['dates']);
    }

    public function test_run_backtest_with_valid_historical_data_generates_simulation(): void
    {
        $watchlistData = [
            'trade_date' => '2026-08-21',
            'days' => ['2026-08-18', '2026-08-19', '2026-08-20', '2026-08-21'],
        ];

        $history = [
            '2026-08-18' => [
                'consensus' => [
                    'active' => [
                        ['symbol' => 'INET', 'net_score' => 6, 'close' => 300],
                        ['symbol' => 'KIJA', 'net_score' => 5, 'close' => 150],
                    ],
                ],
            ],
            '2026-08-19' => [
                'consensus' => [
                    'active' => [
                        ['symbol' => 'INET', 'net_score' => 6, 'close' => 310],
                        ['symbol' => 'KIJA', 'net_score' => 5, 'close' => 155],
                    ],
                ],
            ],
            '2026-08-20' => [
                'consensus' => [
                    'active' => [
                        ['symbol' => 'INET', 'net_score' => 7, 'close' => 314],
                        ['symbol' => 'KETR', 'net_score' => 7, 'close' => 715],
                    ],
                ],
            ],
            '2026-08-21' => [
                'consensus' => [
                    'active' => [
                        ['symbol' => 'INET', 'net_score' => 6, 'close' => 320],
                        ['symbol' => 'KETR', 'net_score' => 7, 'close' => 730],
                    ],
                ],
            ],
        ];

        $result = $this->service->runBacktest($watchlistData, $history);

        $this->assertArrayHasKey('utama', $result);
        $this->assertGreaterThan(0, $result['utama']['nilai_akhir']);
        $this->assertCount(4, $result['chart']['dates']);
        $this->assertEquals(4, $result['chart']['session_count']);
        $this->assertNotEmpty($result['chart']['start_date']);
        $this->assertNotEmpty($result['chart']['end_date']);
        $this->assertCount(4, $result['chart']['consensus_equity']);
        $this->assertCount(4, $result['chart']['ihsg_equity']);
        $this->assertCount(4, $result['chart']['lq45_equity']);
        $this->assertCount(4, $result['chart']['buyhold_equity']);
    }
}

