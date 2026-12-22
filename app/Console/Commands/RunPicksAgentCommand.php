<?php

namespace App\Console\Commands;

use App\Services\AvenirPicksAgent\PicksAgentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunPicksAgentCommand extends Command
{
    protected $signature = 'picks:agent-run
                            {--portfolio=avenir-picks-paper : Target portofolio (avenir-picks-paper atau avenir-picks)}
                            {--date= : Tanggal EOD YYYY-MM-DD (default: tanggal terbaru di stock_prices)}
                            {--step=data-check : Tahap agent (data-check|reconcile)}';

    protected $description = 'Menjalankan pipeline Avenir Picks Agent sesuai jadwal EOD (data-check, reconcile).';

    public function handle(PicksAgentService $agent): int
    {
        $portfolioId = (string)$this->option('portfolio');
        if (!in_array($portfolioId, PicksAgentService::ALLOWED_PORTFOLIOS, true)) {
            $this->error("Portofolio tidak valid: {$portfolioId}");
            return self::FAILURE;
        }

        $date = $this->option('date') ?: (string)DB::table('stock_prices')->max('date');
        if ($date === '') {
            $this->warn('Belum ada data stock_prices.');
            return self::FAILURE;
        }

        $step = (string)$this->option('step');
        $rules = $agent->getActiveRules();
        $runId = DB::table('agent_runs')->insertGetId([
            'trade_date' => $date,
            'job' => $step,
            'status' => 'running',
            'started_at' => now(),
            'rules_version' => $rules['version'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($step === 'data-check') {
            $res = $agent->dataCheck($date);
            DB::table('agent_runs')->where('id', $runId)->update([
                'status' => $res['ok'] ? 'success' : 'blocked',
                'finished_at' => now(),
                'error' => $res['ok'] ? null : $res['reason'],
                'meta' => json_encode($res),
                'updated_at' => now(),
            ]);

            $this->info("data-check [{$date}]: " . ($res['ok'] ? 'OK' : 'FAILED') . " ({$res['reason']})");
            return $res['ok'] ? self::SUCCESS : self::FAILURE;
        }

        if ($step === 'reconcile') {
            $state = $agent->getOrInitPortfolio($portfolioId);
            $expectedQty = (int)DB::table('agent_positions')->where('portfolio_id', $portfolioId)->where('status', 'OPEN')->sum('qty');
            $res = $agent->reconcile($portfolioId, $date, $expectedQty, (float)$state->cash);

            DB::table('agent_runs')->where('id', $runId)->update([
                'status' => $res['status'] === 'OK' ? 'success' : 'failed',
                'finished_at' => now(),
                'meta' => json_encode($res),
                'updated_at' => now(),
            ]);

            $this->info("reconcile [{$portfolioId} @ {$date}]: {$res['status']}");
            return $res['status'] === 'OK' ? self::SUCCESS : self::FAILURE;
        }

        $this->error("Step tidak dikenal: {$step}");
        return self::FAILURE;
    }
}
