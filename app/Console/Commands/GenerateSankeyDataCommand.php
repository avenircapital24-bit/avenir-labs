<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateSankeyDataCommand extends Command
{
    protected $signature = 'sankey:generate {--force : Overwrite existing entries in public/js/sankey_data.json}';
    protected $description = 'Generate public/js/sankey_data.json (TTM 4 kuartal terakhir) dari tabel emiten_financials untuk semua emiten';

    public function handle(): int
    {
        $outPath = public_path('js/sankey_data.json');
        $dir = dirname($outPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $existing = [];
        if (file_exists($outPath)) {
            $decoded = json_decode((string) file_get_contents($outPath), true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        $symbols = DB::table('emiten_financials')
            ->select('kode')
            ->distinct()
            ->pluck('kode');

        $generated = 0;
        foreach ($symbols as $sym) {
            $sym = strtoupper(trim((string) $sym));
            if ($sym === '') {
                continue;
            }
            if (!$this->option('force') && isset($existing[$sym])) {
                continue;
            }

            $quarters = DB::table('emiten_financials')
                ->where('kode', $sym)
                ->where(function ($q) {
                    $q->whereIn('period', ['Q1', 'Q2', 'Q3', 'Q4', '1', '2', '3', '4'])
                      ->orWhereIn('quarter', ['Q1', 'Q2', 'Q3', 'Q4', '1', '2', '3', '4', 1, 2, 3, 4]);
                })
                ->orderByDesc('year')
                ->orderByDesc('quarter')
                ->orderByDesc('period')
                ->limit(4)
                ->get();

            if ($quarters->isEmpty()) {
                continue;
            }

            // Konversi ke Rp miliar (asumsi data di DB dalam Rupiah penuh jika > 1e9, atau sudah miliar)
            $rev = (float) $quarters->sum('revenue');
            if ($rev <= 0) {
                continue;
            }
            $div = $rev > 1_000_000_000 ? 1_000_000_000.0 : 1.0;

            $pendapatan = round($rev / $div, 1);
            $gross = round(((float) $quarters->sum('gross_profit')) / $div, 1);
            $op = round(((float) $quarters->sum('operating_profit')) / $div, 1);
            $net = round(((float) ($quarters->sum('net_profit_parent') ?: $quarters->sum('net_profit'))) / $div, 1);

            $cogs = max(0.0, round($pendapatan - $gross, 1));
            $opex = max(0.0, round($gross - $op, 1));
            $taxEtc = max(0.0, round($op - $net, 1));

            $oldest = $quarters->last();
            $newest = $quarters->first();
            $pStart = substr((string) $oldest->year, -2) . ' Q' . $oldest->quarter;
            $pEnd = substr((string) $newest->year, -2) . ' Q' . $newest->quarter;

            $nodes = [
                ['id' => 'Pendapatan', 'name' => 'Pendapatan', 'value' => $pendapatan, 'color' => 'green'],
            ];
            $links = [];

            if ($cogs > 0) {
                $nodes[] = ['id' => 'Beban pokok penjualan', 'name' => 'Beban pokok penjualan', 'value' => $cogs, 'color' => 'red'];
                $links[] = ['source' => 'Pendapatan', 'target' => 'Beban pokok penjualan', 'value' => $cogs];
            }

            $labaBruto = $gross > 0 ? $gross : $pendapatan;
            $nodes[] = ['id' => 'Laba bruto', 'name' => 'Laba bruto', 'value' => $labaBruto, 'color' => 'green'];
            $links[] = ['source' => 'Pendapatan', 'target' => 'Laba bruto', 'value' => $labaBruto];

            if ($opex > 0) {
                $nodes[] = ['id' => 'Beban usaha', 'name' => 'Beban usaha', 'value' => $opex, 'color' => 'red'];
                $links[] = ['source' => 'Laba bruto', 'target' => 'Beban usaha', 'value' => $opex];
            }

            $labaUsaha = $op > 0 ? $op : max(0.0, $labaBruto - $opex);
            $nodes[] = ['id' => 'Laba usaha', 'name' => 'Laba usaha', 'value' => $labaUsaha, 'color' => 'green'];
            $links[] = ['source' => 'Laba bruto', 'target' => 'Laba usaha', 'value' => $labaUsaha];

            if ($taxEtc > 0) {
                $nodes[] = ['id' => 'Beban bunga & pajak', 'name' => 'Beban bunga & pajak', 'value' => $taxEtc, 'color' => 'red'];
                $links[] = ['source' => 'Laba usaha', 'target' => 'Beban bunga & pajak', 'value' => $taxEtc];
            }

            $labaBersih = max(0.0, $net);
            $nodes[] = ['id' => 'Laba bersih', 'name' => 'Laba bersih', 'value' => $labaBersih, 'color' => 'green'];
            $links[] = ['source' => 'Laba usaha', 'target' => 'Laba bersih', 'value' => $labaBersih];

            $existing[$sym] = [
                'symbol' => $sym,
                'period' => "TTM ({$pStart}–{$pEnd}) · Rp miliar",
                'nodes' => $nodes,
                'links' => $links,
            ];
            $generated++;
        }

        file_put_contents($outPath, json_encode($existing, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->info("Generated {$generated} emiten into {$outPath} (total: " . count($existing) . ")");

        return self::SUCCESS;
    }
}
