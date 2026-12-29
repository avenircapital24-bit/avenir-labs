<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\MarketSnapshot;
use App\Models\ForeignFlowDaily;
use App\Models\StockPrice;
use App\Services\Harga\TulisHargaEod;

/**
 * Re-populate TOP_MOVERS, stock_prices.foreign_net, dan foreign_flow_daily
 * dari market_breadth_stock_detail.csv yang sudah ada di storage/app/python_bridge/mb_*
 *
 * Gunakan command ini untuk backfill data tanpa perlu upload ulang.
 */
class RebuildForeignFlowCommand extends Command
{
    protected $signature   = 'deskbrief:rebuild-foreign-flow
                                {--date= : Tanggal spesifik (Y-m-d). Jika kosong, proses semua yang ada.}
                                {--hari= : Hanya direktori sekian hari terakhir. Dipakai jadwal harian.}
                                {--dry-run : Hanya tampilkan apa yang akan diproses tanpa menyimpan.}';
    protected $description = 'Rebuild foreign flow data (TOP_MOVERS, stock_prices, foreign_flow_daily) dari CSV yang ada di python_bridge';

    public function handle(): int
    {
        $bridgeDir  = storage_path('app/python_bridge');
        $targetDate = $this->option('date');
        $dryRun     = $this->option('dry-run');
        $sejak      = $this->option('hari') !== null ? TulisHargaEod::sejak((int) $this->option('hari')) : null;

        // Scan semua direktori mb_*
        $dirs = glob($bridgeDir . '/mb_*', GLOB_ONLYDIR);

        if (empty($dirs)) {
            $this->warn("Tidak ada direktori mb_* di {$bridgeDir}. Mencoba rebuild TOP_MOVERS langsung dari tabel stock_prices DB...");
            return $this->rebuildFromDatabase($targetDate, $dryRun);
        }

        sort($dirs);

        $processed = 0;
        $skipped   = 0;

        foreach ($dirs as $dir) {
            $basename = basename($dir);
            $date     = str_replace('mb_', '', $basename);

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }

            if ($targetDate && $date !== $targetDate) {
                continue;
            }

            if (!$targetDate && $sejak && $date < $sejak) {
                continue;
            }

            $csvPath = $dir . '/market_breadth_stock_detail.csv';
            if (!file_exists($csvPath)) {
                $this->warn("  [SKIP] {$date}: CSV tidak ditemukan di {$dir}");
                $skipped++;
                continue;
            }

            $this->info("Processing {$date}...");
            $result = $this->processCsv($date, $csvPath, $dryRun);
            $this->line("  ✓ net_buy={$result['net_buy']}, net_sell={$result['net_sell']}, flow_emiten={$result['flow_upserts']}, harga dipertahankan={$result['dipertahankan']}");
            $processed++;
        }

        $this->newLine();
        $this->info("Selesai. Diproses: {$processed} tanggal, Dilewati: {$skipped}");

        if ($dryRun) {
            $this->warn('[DRY RUN] Tidak ada data yang disimpan.');
        }

        return self::SUCCESS;
    }

    private function processCsv(string $date, string $csvPath, bool $dryRun): array
    {
        $stocks       = [];
        $priceUpserts = [];
        $flowUpserts  = [];

        if (($handle = fopen($csvPath, 'r')) === false) {
            $this->error("  Tidak bisa membuka file: {$csvPath}");
            return ['net_buy' => 0, 'net_sell' => 0, 'flow_upserts' => 0, 'dipertahankan' => 0];
        }

        $header = fgetcsv($handle);

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) !== count($header)) continue;
            $data = array_combine($header, $row);

            $symbol = trim($data['symbol']);
            if (empty($symbol) || !isset($data['return_pct'])) continue;

            // Kolom yang tidak ada atau kosong di CSV tetap null, bukan 0, supaya tidak menimpa angka yang sudah tersimpan
            $angka = fn(string $k) => isset($data[$k]) && is_numeric($data[$k]) ? (float)$data[$k] : null;

            $pct   = (float)$data['return_pct'] * 100;
            $fBuy  = (float)($data['foreign_buy']  ?? 0);
            $fSell = (float)($data['foreign_sell'] ?? 0);
            $fNet  = isset($data['foreign_net']) && $data['foreign_net'] !== ''
                     ? (float)$data['foreign_net']
                     : ($fBuy - $fSell);

            $rawOpen = isset($data['open']) && is_numeric($data['open']) ? (float)$data['open'] : (isset($data['open_price']) && is_numeric($data['open_price']) ? (float)$data['open_price'] : 0);
            $rawHigh = isset($data['high']) && is_numeric($data['high']) ? (float)$data['high'] : 0;
            $rawLow  = isset($data['low']) && is_numeric($data['low']) ? (float)$data['low'] : 0;
            ['open' => $openVal, 'high' => $highVal, 'low' => $lowVal] = \App\Imports\StockSummaryImport::normalizeOhlc($rawOpen, $rawHigh, $rawLow);

            $priceUpserts[$symbol] = [
                'kode'          => $symbol,
                'date'          => $date,
                'open'          => $openVal,
                'high'          => $highVal,
                'low'           => $lowVal,
                'close'         => (float)($data['close']    ?? 0),
                'last_price'    => $angka('previous'),
                'volume'        => $angka('volume'),
                'value'         => $angka('trading_value'),
                'frequency'     => $angka('frequency'),
                'listed_shares' => $angka('listed_shares'),
                'foreign_buy'   => $angka('foreign_buy'),
                'foreign_sell'  => $angka('foreign_sell'),
                'foreign_net'   => $angka('foreign_net') ?? ($angka('foreign_buy') !== null && $angka('foreign_sell') !== null ? $fNet : null),
                'source'        => 'ringkasan_saham',
                'price_type'    => 'close',
            ];

            if ($fBuy > 0 || $fSell > 0) {
                $flowUpserts[$symbol] = [
                    'date'         => $date,
                    'kode'         => $symbol,
                    'foreign_buy'  => (int)$fBuy,
                    'foreign_sell' => (int)$fSell,
                    'source'       => 'ringkasan_saham',
                ];
            }

            if ($pct > -100 && $pct < 500) {
                $stocks[] = [
                    'symbol'        => $data['symbol'],
                    'price_pct'     => round($pct, 2),
                    'last_close'    => (float)($data['close'] ?? 0),
                    'change_abs'    => (float)($data['close'] ?? 0) - (float)($data['previous'] ?? 0),
                    'flow_confirmed'=> true,
                    'trading_value' => (float)($data['trading_value'] ?? 0),
                    'volume'        => (float)($data['volume']        ?? 0),
                    'frequency'     => (float)($data['frequency']     ?? 0),
                    'foreign_net'   => $fNet,
                    'foreign_buy'   => $fBuy,
                    'foreign_sell'  => $fSell,
                ];
            }
        }
        fclose($handle);

        $dipertahankan = 0;
        if (!$dryRun) {
            // Harga yang sudah disesuaikan dan angka yang tidak ada di CSV tidak ditimpa
            $dipertahankan = count(app(TulisHargaEod::class)->simpan($date, $priceUpserts, $flowUpserts)['dipertahankan']);
        }

        // Build TOP_MOVERS payload
        usort($stocks, fn($a, $b) => $b['price_pct'] <=> $a['price_pct']);
        $gainers = array_values(array_slice(array_filter($stocks, fn($s) => $s['price_pct'] > 0), 0, 20));

        usort($stocks, fn($a, $b) => $a['price_pct'] <=> $b['price_pct']);
        $losers = array_values(array_slice(array_filter($stocks, fn($s) => $s['price_pct'] < 0), 0, 20));

        usort($stocks, fn($a, $b) => $b['volume'] <=> $a['volume']);
        $volumes = array_values(array_slice($stocks, 0, 20));

        usort($stocks, fn($a, $b) => $b['trading_value'] <=> $a['trading_value']);
        $values = array_values(array_slice($stocks, 0, 20));

        usort($stocks, fn($a, $b) => $b['frequency'] <=> $a['frequency']);
        $frequencies = array_values(array_slice($stocks, 0, 20));

        usort($stocks, fn($a, $b) => (($b['foreign_net'] ?? 0) * ($b['last_close'] ?? 0)) <=> (($a['foreign_net'] ?? 0) * ($a['last_close'] ?? 0)));
        $netBuy = array_values(array_slice(array_filter($stocks, fn($s) => ($s['foreign_net'] ?? 0) > 0), 0, 20));
        $netBuy = array_map(function($s) {
            $s['foreign_net'] = ($s['foreign_net'] ?? 0) * ($s['last_close'] ?? 0);
            return $s;
        }, $netBuy);

        usort($stocks, fn($a, $b) => (($a['foreign_net'] ?? 0) * ($a['last_close'] ?? 0)) <=> (($b['foreign_net'] ?? 0) * ($b['last_close'] ?? 0)));
        $netSell = array_values(array_slice(array_filter($stocks, fn($s) => ($s['foreign_net'] ?? 0) < 0), 0, 20));
        $netSell = array_map(function($s) {
            $s['foreign_net'] = ($s['foreign_net'] ?? 0) * ($s['last_close'] ?? 0);
            return $s;
        }, $netSell);

        if (!$dryRun) {
            MarketSnapshot::updateOrCreate(
                ['date' => $date, 'symbol_or_metric' => 'TOP_MOVERS'],
                ['value' => 0, 'sparkline_json' => [
                    'gainers'     => $gainers,
                    'losers'      => $losers,
                    'volumes'     => $volumes,
                    'values'      => $values,
                    'frequencies' => $frequencies,
                    'net_buy'     => $netBuy,
                    'net_sell'    => $netSell,
                    'date'        => $date,
                    'universe'    => count($stocks),
                ], 'source' => 'ringkasan_saham']
            );
        }

        return [
            'net_buy'      => count($netBuy),
            'net_sell'     => count($netSell),
            'flow_upserts' => count($flowUpserts),
            'dipertahankan' => $dipertahankan,
        ];
    }

    private function rebuildFromDatabase(?string $targetDate, bool $dryRun): int
    {
        if (!$dryRun) {
            \Illuminate\Support\Facades\Artisan::call('python:clear-cache');
        }

        $query = StockPrice::query();
        if ($targetDate) {
            $query->whereDate('date', $targetDate);
        }
        $dates = $query->distinct()->orderBy('date')->pluck('date')->map(fn($d) => substr((string)$d, 0, 10))->unique();

        if ($dates->isEmpty()) {
            $this->error("Tidak ada data di tabel stock_prices.");
            return self::FAILURE;
        }

        $this->info("Rebuilding TOP_MOVERS dari tabel stock_prices DB (" . count($dates) . " tanggal)...");

        $processed = 0;
        foreach ($dates as $date) {
            $prices = StockPrice::whereDate('date', $date)->get();
            if ($prices->isEmpty()) continue;

            $stocks = $prices->map(function($sp) {
                $pct = ($sp->last_price && $sp->last_price > 0) ? round((($sp->close - $sp->last_price) / $sp->last_price) * 100, 2) : 0;
                $fBuy = (float)($sp->foreign_buy ?? 0);
                $fSell = (float)($sp->foreign_sell ?? 0);
                $fNet = $sp->foreign_net !== null ? (float)$sp->foreign_net : ($fBuy - $fSell);

                return [
                    'symbol'         => $sp->kode,
                    'price_pct'      => $pct,
                    'last_close'     => (float)$sp->close,
                    'change_abs'     => $sp->last_price ? (float)($sp->close - $sp->last_price) : 0,
                    'trading_value'  => (float)($sp->value ?? 0),
                    'volume'         => (float)($sp->volume ?? 0),
                    'frequency'      => (float)($sp->frequency ?? 0),
                    'foreign_net'    => $fNet,
                    'foreign_buy'    => $fBuy,
                    'foreign_sell'   => $fSell,
                ];
            })->toArray();

            $gainers = $stocks;
            usort($gainers, fn($a, $b) => $b['price_pct'] <=> $a['price_pct']);
            $gainers = array_values(array_slice(array_filter($gainers, fn($s) => $s['price_pct'] > 0), 0, 20));

            $losers = $stocks;
            usort($losers, fn($a, $b) => $a['price_pct'] <=> $b['price_pct']);
            $losers = array_values(array_slice(array_filter($losers, fn($s) => $s['price_pct'] < 0), 0, 20));

            $volumes = $stocks;
            usort($volumes, fn($a, $b) => $b['volume'] <=> $a['volume']);
            $volumes = array_values(array_slice($volumes, 0, 20));

            $values = $stocks;
            usort($values, fn($a, $b) => $b['trading_value'] <=> $a['trading_value']);
            $values = array_values(array_slice($values, 0, 20));

            $frequencies = $stocks;
            usort($frequencies, fn($a, $b) => $b['frequency'] <=> $a['frequency']);
            $frequencies = array_values(array_slice($frequencies, 0, 20));

            $netBuy = $stocks;
            usort($netBuy, fn($a, $b) => (($b['foreign_net'] ?? 0) * ($b['last_close'] ?? 0)) <=> (($a['foreign_net'] ?? 0) * ($a['last_close'] ?? 0)));
            $netBuy = array_values(array_slice(array_filter($netBuy, fn($s) => ($s['foreign_net'] ?? 0) > 0), 0, 20));
            $netBuy = array_map(function($s) {
                $s['foreign_net'] = ($s['foreign_net'] ?? 0) * ($s['last_close'] ?? 0);
                return $s;
            }, $netBuy);

            $netSell = $stocks;
            usort($netSell, fn($a, $b) => (($a['foreign_net'] ?? 0) * ($a['last_close'] ?? 0)) <=> (($b['foreign_net'] ?? 0) * ($b['last_close'] ?? 0)));
            $netSell = array_values(array_slice(array_filter($netSell, fn($s) => ($s['foreign_net'] ?? 0) < 0), 0, 20));
            $netSell = array_map(function($s) {
                $s['foreign_net'] = ($s['foreign_net'] ?? 0) * ($s['last_close'] ?? 0);
                return $s;
            }, $netSell);

            if (!$dryRun) {
                MarketSnapshot::updateOrCreate(
                    ['date' => $date, 'symbol_or_metric' => 'TOP_MOVERS'],
                    ['value' => 0, 'sparkline_json' => [
                        'gainers'     => $gainers,
                        'losers'      => $losers,
                        'volumes'     => $volumes,
                        'values'      => $values,
                        'frequencies' => $frequencies,
                        'net_buy'     => $netBuy,
                        'net_sell'    => $netSell,
                        'date'        => $date,
                        'universe'    => count($stocks),
                    ], 'source' => 'ringkasan_saham']
                );
            }

            $this->line("  ✓ {$date}: net_buy=" . count($netBuy) . ", net_sell=" . count($netSell));
            $processed++;
        }

        $this->newLine();
        $this->info("Selesai (DB Fallback). Diproses: {$processed} tanggal.");
        return self::SUCCESS;
    }
}
