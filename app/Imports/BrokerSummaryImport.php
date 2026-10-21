<?php

namespace App\Imports;

use App\Models\BrokerSummary;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class BrokerSummaryImport implements ToModel, WithHeadingRow, WithBatchInserts, WithChunkReading
{
    public function __construct(public ?string $defaultDate = null, public string $defaultMarket = 'RG')
    {
    }

    private function parseNum(mixed $val): float
    {
        if (is_numeric($val)) {
            return (float)$val;
        }
        if (empty($val)) {
            return 0.0;
        }

        $str = strtoupper(trim((string)$val));
        $str = str_replace(',', '.', $str);

        if (preg_match('/^([0-9.]+)\s*B$/', $str, $m)) {
            return (float)$m[1] * 1000000000;
        }
        if (preg_match('/^([0-9.]+)\s*M$/', $str, $m)) {
            return (float)$m[1] * 1000000;
        }
        if (preg_match('/^([0-9.]+)\s*K$/', $str, $m)) {
            return (float)$m[1] * 1000;
        }

        $clean = preg_replace('/[^0-9.]/', '', $str);
        return is_numeric($clean) ? (float)$clean : 0.0;
    }

    public function model(array $row)
    {
        $kode = $row['kode_saham'] ?? $row['stock_code'] ?? $row['kode'] ?? $row['ticker'] ?? $row['emiten'] ?? null;
        $dateRaw = $row['tanggal'] ?? $row['date'] ?? $row['tanggal_perdagangan'] ?? $row['last_trading_date'] ?? $this->defaultDate;

        $tradingDate = null;
        if ($dateRaw) {
            try {
                if (is_numeric($dateRaw)) {
                    $tradingDate = Carbon::instance(Date::excelToDateTimeObject($dateRaw))->format('Y-m-d');
                } else {
                    $tradingDate = Carbon::parse($dateRaw)->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $tradingDate = $this->defaultDate ? Carbon::parse($this->defaultDate)->format('Y-m-d') : Carbon::today()->format('Y-m-d');
            }
        } else {
            $tradingDate = Carbon::today()->format('Y-m-d');
        }

        $buyBroker = $row['buy'] ?? $row['by'] ?? $row['buyer'] ?? $row['broker_buy'] ?? null;
        $sellBroker = $row['sell'] ?? $row['sl'] ?? $row['seller'] ?? $row['broker_sell'] ?? null;
        $market = strtoupper(trim((string)($row['market'] ?? $row['pasar'] ?? $row['jenis_pasar'] ?? $this->defaultMarket)));

        // Side-by-side Stockbit format (Buy broker on left, Sell broker on right)
        if ($buyBroker || $sellBroker) {
            if ($buyBroker) {
                $bCode = strtoupper(trim((string)$buyBroker));
                $bVal = $this->parseNum($row['b_val'] ?? $row['bval'] ?? $row['buy_val'] ?? $row['buy_value'] ?? 0);
                $bLot = $this->parseNum($row['b_lot'] ?? $row['blot'] ?? $row['buy_lot'] ?? 0);
                $bFreq = (int)$this->parseNum($row['b_freq'] ?? $row['bfreq'] ?? $row['buy_freq'] ?? 0);
                $bAvg = $this->parseNum($row['b_avg'] ?? $row['bavg'] ?? $row['buy_avg'] ?? 0);

                if ($bCode && ($bVal > 0 || $bLot > 0)) {
                    BrokerSummary::updateOrCreate(
                        [
                            'kode' => $kode ? strtoupper(trim((string)$kode)) : 'ACES',
                            'date' => $tradingDate,
                            'broker_code' => $bCode,
                            'market' => $market,
                        ],
                        [
                            'buy_value' => $bVal,
                            'buy_lot' => $bLot,
                            'buy_freq' => $bFreq,
                            'buy_avg' => $bAvg > 0 ? $bAvg : null,
                        ]
                    );
                }
            }

            if ($sellBroker) {
                $sCode = strtoupper(trim((string)$sellBroker));
                $sVal = $this->parseNum($row['s_val'] ?? $row['sval'] ?? $row['sell_val'] ?? $row['sell_value'] ?? 0);
                $sLot = $this->parseNum($row['s_lot'] ?? $row['slot'] ?? $row['sell_lot'] ?? 0);
                $sFreq = (int)$this->parseNum($row['s_freq'] ?? $row['sfreq'] ?? $row['sell_freq'] ?? 0);
                $sAvg = $this->parseNum($row['s_avg'] ?? $row['savg'] ?? $row['sell_avg'] ?? 0);

                if ($sCode && ($sVal > 0 || $sLot > 0)) {
                    BrokerSummary::updateOrCreate(
                        [
                            'kode' => $kode ? strtoupper(trim((string)$kode)) : 'ACES',
                            'date' => $tradingDate,
                            'broker_code' => $sCode,
                            'market' => $market,
                        ],
                        [
                            'sell_value' => $sVal,
                            'sell_lot' => $sLot,
                            'sell_freq' => $sFreq,
                            'sell_avg' => $sAvg > 0 ? $sAvg : null,
                        ]
                    );
                }
            }

            return null;
        }

        // Standard Single-broker Row format
        $brokerCode = $row['broker_code'] ?? $row['broker'] ?? $row['kode_broker'] ?? null;
        if (empty($brokerCode)) {
            return null;
        }

        $buyVal = $this->parseNum($row['buy_value'] ?? $row['b_val'] ?? $row['bval'] ?? 0);
        $buyLot = $this->parseNum($row['buy_lot'] ?? $row['b_lot'] ?? $row['blot'] ?? 0);
        $buyFreq = (int)$this->parseNum($row['buy_freq'] ?? $row['b_freq'] ?? $row['bfreq'] ?? 0);
        $buyAvg = $this->parseNum($row['buy_avg'] ?? $row['b_avg'] ?? $row['bavg'] ?? 0);

        $sellVal = $this->parseNum($row['sell_value'] ?? $row['s_val'] ?? $row['sval'] ?? 0);
        $sellLot = $this->parseNum($row['sell_lot'] ?? $row['s_lot'] ?? $row['slot'] ?? 0);
        $sellFreq = (int)$this->parseNum($row['sell_freq'] ?? $row['s_freq'] ?? $row['sfreq'] ?? 0);
        $sellAvg = $this->parseNum($row['sell_avg'] ?? $row['s_avg'] ?? $row['savg'] ?? 0);

        return BrokerSummary::updateOrCreate(
            [
                'kode' => $kode ? strtoupper(trim((string)$kode)) : 'ACES',
                'date' => $tradingDate,
                'broker_code' => strtoupper(trim((string)$brokerCode)),
                'market' => $market,
            ],
            [
                'buy_value' => $buyVal,
                'buy_lot' => $buyLot,
                'buy_freq' => $buyFreq,
                'buy_avg' => $buyAvg > 0 ? $buyAvg : null,
                'sell_value' => $sellVal,
                'sell_lot' => $sellLot,
                'sell_freq' => $sellFreq,
                'sell_avg' => $sellAvg > 0 ? $sellAvg : null,
            ]
        );
    }

    public function batchSize(): int
    {
        return 500;
    }

    public function chunkSize(): int
    {
        return 500;
    }
}
