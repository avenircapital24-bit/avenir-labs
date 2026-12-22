<?php

namespace App\Services\AvenirPicksAgent;

use App\Services\OrderDeskService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PicksAgentService
{
    public const ALLOWED_PORTFOLIOS = ['avenir-picks', 'avenir-picks-paper'];

    public function __construct(private OrderDeskService $orderDesk)
    {
    }

    public static function defaultHybridRules(): array
    {
        return [
            'version' => 'hybrid-1.0',
            'universe' => ['minAvgValue20' => 5_000_000_000, 'minClose' => 100],
            'breakout' => ['lookback' => 55, 'valueMult' => 2.5, 'valueAvg' => 20, 'minClosePos' => 70, 'aboveMA' => 50],
            'consensus' => ['minScore' => 4, 'minScoreWeakMarket' => 6],
            'slots' => 10,
            'slotsWeakMarket' => 2,
            'positionPctNav' => 10,
            'maxPositionPctNav' => 12,
            'marketFilter' => ['index' => 'IHSG', 'fast' => 20, 'slow' => 50],
            'stop' => ['atr' => 14, 'initialAtr' => 1.5, 'tp1Atr' => 1.5, 'trailAtr' => 3, 'breakevenPct' => 0.4],
            'skipJumpPct' => 35,
            'skipJumpLookback' => 30,
            'fees' => ['buyPct' => 0.15, 'sellPct' => 0.25],
            'lot' => 100,
            'forecastFilter' => ['enabled' => false, 'dropBias' => 'Bearish'],
        ];
    }

    public function getActiveRules(): array
    {
        $row = DB::table('agent_rules')->where('is_active', true)->orderByDesc('active_from')->first();
        if ($row) {
            return json_decode($row->params, true) ?: self::defaultHybridRules();
        }

        $defaults = self::defaultHybridRules();
        DB::table('agent_rules')->insert([
            'version' => $defaults['version'],
            'params' => json_encode($defaults),
            'active_from' => now()->toDateString(),
            'is_active' => true,
            'approved_by' => 'system',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $defaults;
    }

    public function getOrInitPortfolio(string $portfolioId): object
    {
        $state = DB::table('agent_portfolio_states')->where('portfolio_id', $portfolioId)->first();
        if ($state) {
            return $state;
        }

        $rules = $this->getActiveRules();
        DB::table('agent_portfolio_states')->insert([
            'portfolio_id' => $portfolioId,
            'status' => 'ACTIVE',
            'rules_version' => $rules['version'],
            'cash' => 100_000_000,
            'nav' => 100_000_000,
            'peak_nav' => 100_000_000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('agent_portfolio_states')->where('portfolio_id', $portfolioId)->first();
    }

    /**
     * Validasi kelengkapan & kewajaran data EOD sebelum sinyal dihitung (PRD Bagian 3 & 8).
     */
    public function dataCheck(string $tradeDate): array
    {
        $rows = DB::table('stock_prices')
            ->where('date', $tradeDate)
            ->where('volume', '>', 0)
            ->get(['kode', 'open', 'high', 'low', 'close', 'last_price', 'volume', 'value']);

        $activeCount = $rows->count();
        if ($activeCount < 100) {
            return [
                'ok' => false,
                'reason' => "Data stock_prices pada {$tradeDate} tidak lengkap (hanya {$activeCount} bar aktif).",
                'active_count' => $activeCount,
                'anomaly_pct' => 0.0,
            ];
        }

        $openEqPrevCount = $rows->filter(fn ($r) => $r->open !== null && $r->last_price !== null && (float)$r->open === (float)$r->last_price)->count();
        $anomalyPct = round(($openEqPrevCount / $activeCount) * 100, 2);

        if ($anomalyPct > 30.0) {
            return [
                'ok' => false,
                'reason' => "Anomali data: open == last_price pada {$anomalyPct}% saham (batas <= 30%).",
                'active_count' => $activeCount,
                'anomaly_pct' => $anomalyPct,
            ];
        }

        return [
            'ok' => true,
            'reason' => 'Data EOD valid.',
            'active_count' => $activeCount,
            'anomaly_pct' => $anomalyPct,
        ];
    }

    /**
     * Evaluasi Risk Guard sebelum usulan dikirim ke Order Desk (PRD Bagian 8).
     */
    public function evaluateRiskGuard(string $portfolioId, array $proposals, array $dataCheck): array
    {
        $state = $this->getOrInitPortfolio($portfolioId);

        if ($state->status === 'PAUSED') {
            return ['allowed' => false, 'reason' => 'Portofolio berstatus PAUSED.', 'proposals' => []];
        }

        if (!($dataCheck['ok'] ?? false)) {
            $this->raiseAlert('critical', 'DATA_CHECK_FAILED', $dataCheck['reason'] ?? 'Data check gagal', ['date' => now()->toDateString()]);
            return ['allowed' => false, 'reason' => $dataCheck['reason'] ?? 'Data basi/janggal.', 'proposals' => []];
        }

        $nav = (float)$state->nav;
        $peakNav = max($nav, (float)$state->peak_nav);
        $drawdownPct = $peakNav > 0 ? (($nav - $peakNav) / $peakNav) * 100 : 0.0;
        if ($drawdownPct <= -20.0) {
            $this->pausePortfolio($portfolioId, "Drawdown mencapai {$drawdownPct}% (<= -20% NAV).", 'risk-guard');
            return ['allowed' => false, 'reason' => 'Drawdown <= -20% NAV; portofolio otomatis PAUSED.', 'proposals' => []];
        }

        $rules = $this->getActiveRules();
        $maxWeightPct = (float)($rules['maxPositionPctNav'] ?? 12);
        $buyFee = 1 + ((float)($rules['fees']['buyPct'] ?? 0.15) / 100);

        $accepted = [];
        foreach (array_slice($proposals, 0, 20) as $p) {
            $lot = (int)($p['lots'] ?? 0);
            $refPrice = (float)($p['refPrice'] ?? 0);
            if ($lot < 1 || $refPrice <= 0) {
                continue;
            }
            $maxOrderValue = $nav * ($maxWeightPct / 100);
            $orderValue = $lot * 100 * $refPrice * $buyFee;
            if ($orderValue > $maxOrderValue) {
                $lot = (int)floor($maxOrderValue / ($refPrice * $buyFee) / 100);
                if ($lot < 1) {
                    continue;
                }
                $p['lots'] = $lot;
            }
            $accepted[] = $p;
        }

        return ['allowed' => true, 'reason' => 'OK', 'proposals' => $accepted];
    }

    public function pausePortfolio(string $portfolioId, string $reason, string $pausedBy = 'risk-guard'): void
    {
        $this->getOrInitPortfolio($portfolioId);
        DB::table('agent_portfolio_states')
            ->where('portfolio_id', $portfolioId)
            ->update([
                'status' => 'PAUSED',
                'paused_reason' => Str::limit($reason, 250, ''),
                'paused_by' => $pausedBy,
                'paused_at' => now(),
                'updated_at' => now(),
            ]);

        $this->raiseAlert('critical', 'PORTFOLIO_PAUSED', "Portofolio {$portfolioId} PAUSED: {$reason}", ['portfolio_id' => $portfolioId]);
    }

    public function reconcile(string $portfolioId, string $date, int $expectedQty, float $expectedCash): array
    {
        $state = $this->getOrInitPortfolio($portfolioId);
        $actualQty = (int)DB::table('agent_positions')
            ->where('portfolio_id', $portfolioId)
            ->where('status', 'OPEN')
            ->sum('qty');
        $actualCash = (float)$state->cash;

        $diffQty = abs($actualQty - $expectedQty);
        $diffCash = abs($actualCash - $expectedCash);
        $mismatch = $diffQty > 100 || $diffCash > 10_000;

        DB::table('agent_reconciliation')->insert([
            'date' => $date,
            'portfolio_id' => $portfolioId,
            'diff_qty' => $diffQty,
            'diff_cash' => $diffCash,
            'status' => $mismatch ? 'MISMATCH' : 'OK',
            'detail' => json_encode([
                'actual_qty' => $actualQty,
                'expected_qty' => $expectedQty,
                'actual_cash' => $actualCash,
                'expected_cash' => $expectedCash,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($mismatch) {
            $this->pausePortfolio($portfolioId, "Rekonsiliasi mismatch: diff_qty={$diffQty}, diff_cash={$diffCash}", 'reconciler');
        }

        return ['status' => $mismatch ? 'MISMATCH' : 'OK', 'diff_qty' => $diffQty, 'diff_cash' => $diffCash];
    }

    public function raiseAlert(string $level, string $code, string $message, array $context = []): void
    {
        DB::table('agent_alerts')->insert([
            'level' => $level,
            'code' => $code,
            'message' => $message,
            'context' => json_encode($context),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Hitung rencana harian dari data EOD lokal untuk portofolio agent.
     */
    public function nextTradingDate(string $tradeDate): string
    {
        $dt = Carbon::parse($tradeDate)->addDay();
        while ($dt->isWeekend()) {
            $dt->addDay();
        }
        return $dt->toDateString();
    }
}
