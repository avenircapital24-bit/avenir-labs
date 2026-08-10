<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\MasterStock;
use App\Models\EmitenFinancial;
use App\Models\StockPrice;

class BuildTerminalDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'terminal:build-data';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Rebuild dataset Avenir Terminal dari tabel database emiten_financials dan stock_prices';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Memulai generasi dataset Avenir Terminal dari Database...');

        $enginePath = public_path('js/avenir-terminal-engine.js');
        if (!file_exists($enginePath)) {
            $this->error('File avenir-terminal-engine.js tidak ditemukan di public/js/');
            return 1;
        }

        $engineContent = file_get_contents($enginePath);

        // 1. Ambil data master saham (universe)
        $masterStocks = MasterStock::whereNotNull('code')
            ->orderBy('code')
            ->get();

        $tickers = $masterStocks->pluck('code')->toArray();
        $this->info('Jumlah master emiten: ' . count($tickers));

        // 2. Query data keuangan dari emiten_financials
        $financialsRaw = EmitenFinancial::whereIn('kode', $tickers)
            ->where('period_type', 'Quarterly')
            ->orderBy('year', 'asc')
            ->orderBy('quarter', 'asc')
            ->get()
            ->groupBy('kode');

        $qrealData = [];

        foreach ($masterStocks as $stock) {
            $code = $stock->code;
            $items = $financialsRaw->get($code, collect());

            // Tentukan 8 kuartal terakhir yang tersedia
            $recent = $items->take(-8)->values();
            if ($recent->count() === 0) {
                continue;
            }

            $labels = [];
            $periods = [];
            $rev = [];
            $op = [];
            $ni = [];
            $po = [];
            $as = [];
            $lb = [];
            $eq = [];
            $cfo = [];
            $cfi = [];
            $cff = [];
            $epsArr = [];
            $bvpsArr = [];

            foreach ($recent as $f) {
                $yShort = substr((string)$f->year, -2);
                $qStr = $f->quarter ?: 'Q1';
                $labels[] = "{$yShort} {$qStr}";

                $m = '03';
                if ($qStr === 'Q2') $m = '06';
                elseif ($qStr === 'Q3') $m = '09';
                elseif ($qStr === 'Q4') $m = '12';
                $lastDay = ($m === '03' || $m === '12') ? '31' : '30';
                $periods[] = "{$f->year}-{$m}-{$lastDay}";

                // Konversi angka IDR Full ke Miliar IDR
                $rev[] = $f->revenue ? round((float)$f->revenue / 1e9, 2) : 0;
                $op[] = $f->operating_profit ? round((float)$f->operating_profit / 1e9, 2) : 0;
                $ni[] = $f->net_profit ? round((float)$f->net_profit / 1e9, 2) : 0;
                $po[] = $f->net_profit_parent ? round((float)$f->net_profit_parent / 1e9, 2) : round((float)$f->net_profit / 1e9, 2);

                $as[] = $f->total_assets ? round((float)$f->total_assets / 1e9, 2) : 0;
                $lb[] = $f->total_liabilities ? round((float)$f->total_liabilities / 1e9, 2) : 0;
                $eq[] = $f->total_equity ? round((float)$f->total_equity / 1e9, 2) : 0;

                $cfo[] = $f->operating_cash_flow ? round((float)$f->operating_cash_flow / 1e9, 2) : 0;
                $cfi[] = $f->investing_cash_flow ? round((float)$f->investing_cash_flow / 1e9, 2) : 0;
                $cff[] = $f->financing_cash_flow ? round((float)$f->financing_cash_flow / 1e9, 2) : 0;

                $epsArr[] = $f->eps ? (float)$f->eps : 0;
                $bvpsArr[] = $f->bvps ? (float)$f->bvps : 0;
            }

            // Hitung Akumulasi TTM (4 Kuartal Terakhir) sesuai spesifikasi Client
            $revTtm = [];
            $opTtm = [];
            $niTtm = [];
            $cfoTtm = [];
            $cfiTtm = [];
            $cffTtm = [];

            $nRev = count($rev);
            for ($i = 0; $i < $nRev; $i++) {
                if ($i < 3) {
                    $revTtm[] = round(array_sum(array_slice($rev, 0, $i + 1)), 2);
                    $opTtm[] = round(array_sum(array_slice($op, 0, $i + 1)), 2);
                    $niTtm[] = round(array_sum(array_slice($ni, 0, $i + 1)), 2);
                    $cfoTtm[] = round(array_sum(array_slice($cfo, 0, $i + 1)), 2);
                    $cfiTtm[] = round(array_sum(array_slice($cfi, 0, $i + 1)), 2);
                    $cffTtm[] = round(array_sum(array_slice($cff, 0, $i + 1)), 2);
                } else {
                    $revTtm[] = round(array_sum(array_slice($rev, $i - 3, 4)), 2);
                    $opTtm[] = round(array_sum(array_slice($op, $i - 3, 4)), 2);
                    $niTtm[] = round(array_sum(array_slice($ni, $i - 3, 4)), 2);
                    $cfoTtm[] = round(array_sum(array_slice($cfo, $i - 3, 4)), 2);
                    $cfiTtm[] = round(array_sum(array_slice($cfi, $i - 3, 4)), 2);
                    $cffTtm[] = round(array_sum(array_slice($cff, $i - 3, 4)), 2);
                }
            }

            $qrealData[$code] = [
                'labels' => $labels,
                'periods' => $periods,
                'rev' => $rev,
                'op' => $op,
                'ni' => $ni,
                'po' => $po,
                'as' => $as,
                'lb' => $lb,
                'eq' => $eq,
                'cfo' => $cfo,
                'cfi' => $cfi,
                'cff' => $cff,
                'rev_ttm' => $revTtm,
                'op_ttm' => $opTtm,
                'ni_ttm' => $niTtm,
                'cfo_ttm' => $cfoTtm,
                'cfi_ttm' => $cfiTtm,
                'cff_ttm' => $cffTtm,
                'eps' => $epsArr,
                'bvps' => $bvpsArr,
                'priceHistFull' => true,
            ];
        }

        // 3. Update dataset QREAL di avenir-terminal-engine.js
        $qrealJson = json_encode($qrealData, JSON_UNESCAPED_SLASHES);
        
        // Match start of QREAL
        $startPos = strpos($engineContent, 'const QREAL=');
        if ($startPos === false) {
            $startPos = strpos($engineContent, 'const QREAL =');
        }

        if ($startPos !== false) {
            $endPos = strpos($engineContent, ';', $startPos);
            if ($endPos !== false) {
                $oldQreal = substr($engineContent, $startPos, $endPos - $startPos + 1);
                $newQreal = "const QREAL={$qrealJson};";
                $engineContent = str_replace($oldQreal, $newQreal, $engineContent);
            }
        }

        // 4. Update data harga harian (_dates) dari stock_prices
        $dates = StockPrice::select('date')
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->pluck('date')
            ->toArray();

        if (count($dates) > 0) {
            $maxDate = end($dates);
            $this->info("Tanggal EOD terbaru di stock_prices: {$maxDate} (Total tanggal: " . count($dates) . ")");

            // Update array _dates di _RD
            $datesJson = json_encode($dates, JSON_UNESCAPED_SLASHES);
            $rdPos = strpos($engineContent, '"_dates":[');
            if ($rdPos !== false) {
                $rdEndPos = strpos($engineContent, ']', $rdPos);
                if ($rdEndPos !== false) {
                    $oldDates = substr($engineContent, $rdPos, $rdEndPos - $rdPos + 1);
                    $newDates = '"_dates":' . $datesJson;
                    $engineContent = str_replace($oldDates, $newDates, $engineContent);
                }
            }
        }

        // Simpan pembaruan ke file JS
        file_put_contents($enginePath, $engineContent);
        $this->info('Berhasil menyinkronkan data emiten_financials & stock_prices ke public/js/avenir-terminal-engine.js!');

        return 0;
    }
}
