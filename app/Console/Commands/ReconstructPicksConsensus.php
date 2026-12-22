<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Process\Process;

class ReconstructPicksConsensus extends Command
{
    protected $signature = 'picks:reconstruct-consensus {from} {to}';
    protected $description = 'Rekonstruksi konsensus historis Demo dari EOD, bukan arsip asli atau bukti order';

    public function handle(): int
    {
        $db = config('services.picks_mcp.demo_database');
        if (!$db || DB::connection()->getDatabaseName() !== $db || parse_url(config('app.url'), PHP_URL_HOST) !== 'demo.researchavenir.com') {
            $this->error('Command hanya untuk database Demo.');
            return self::FAILURE;
        }
        $d = Validator::make(['from' => $this->argument('from'), 'to' => $this->argument('to')], [
            'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from|before_or_equal:today',
        ])->validate();
        $warmup = DB::table('stock_prices')->where('price_type', 'close')->where('date', '<', $d['from'])->distinct()->orderByDesc('date')->limit(60)->pluck('date')->all();
        $days = DB::table('stock_prices')->where('price_type', 'close')->whereBetween('date', [min($warmup ?: [$d['from']]), $d['to']])->distinct()->orderBy('date')->pluck('date')->all();
        if (count($days) < 25 || count($days) > 600) {
            $this->error('Rentang harus memuat 25–600 sesi termasuk warm-up.');
            return self::FAILURE;
        }
        $indices = array_flip($days);
        $uni = ['days' => $days, 'e' => [], 'prevRefs' => []];
        $invalid = 0;
        $previous = null;
        $fields = ['c', 'o', 'h', 'l', 'v', 'val', 'f', 'bo', 'fn', 'lsByDate'];
        foreach (DB::table('stock_prices')->whereBetween('date', [$days[0], end($days)])->where('price_type', 'close')
            ->orderBy('kode')->orderBy('date')->orderBy('id')->cursor() as $p) {
            $i = $indices[$p->date];
            if (!isset($uni['e'][$p->kode])) {
                $uni['e'][$p->kode] = ['n' => $p->kode] + array_fill_keys($fields, array_fill(0, count($days), null));
            }
            $e = &$uni['e'][$p->kode];
            $key = $p->kode.'|'.$p->date;
            if ($previous === $key) {
                $this->error('Duplikat EOD '.$p->kode.' '.$p->date);
                return self::FAILURE;
            }
            $previous = $key;
            if ($p->low <= 0 || $p->open <= 0 || $p->close <= 0 || $p->high < max($p->open, $p->close) || $p->low > min($p->open, $p->close)) {
                $invalid++;
                unset($e);
                continue;
            }
            foreach (['c' => 'close', 'o' => 'open', 'h' => 'high', 'l' => 'low', 'f' => 'frequency', 'fn' => 'foreign_net', 'lsByDate' => 'listed_shares'] as $key => $column) {
                $e[$key][$i] = $p->$column === null ? null : (float) $p->$column;
            }
            $e['v'][$i] = (float) $p->volume / 1000;
            $e['val'][$i] = (float) $p->value / 1e6;
            if ($p->last_price > 0) $uni['prevRefs'][$p->date][$p->kode] = (float) $p->last_price;
            unset($e);
        }
        $dir = storage_path('app/picks-watchlist/reconstructed');
        File::ensureDirectoryExists($dir);
        $input = tempnam($dir, 'uni-');
        try {
            $uni['invalid_ohlc_rows'] = $invalid;
            File::put($input, json_encode($uni, JSON_THROW_ON_ERROR));
            unset($uni);
            $process = new Process(['node', '--max-old-space-size=2048', base_path('scripts/build_watchlist_trading.mjs'), $input, $dir, '--reconstruct', $d['from'], $d['to']]);
            $process->setTimeout(1800);
            $process->mustRun();
            $this->info($process->getOutput());
            $this->info('Bar OHLC tidak valid dikeluarkan: '.$invalid);
        } finally {
            File::delete($input);
        }
        return self::SUCCESS;
    }
}