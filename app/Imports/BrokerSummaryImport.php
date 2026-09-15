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
    public function __construct(public ?string $defaultDate = null)
    {
    }

    public function model(array $row)
    {
        $kode = $row['kode_saham'] ?? $row['stock_code'] ?? $row['kode'] ?? $row['ticker'] ?? $row['emiten'] ?? null;
        $brokerCode = $row['broker_code'] ?? $row['broker'] ?? $row['kode_broker'] ?? $row['by'] ?? $row['sl'] ?? null;
        $dateRaw = $row['tanggal'] ?? $row['date'] ?? $row['tanggal_perdagangan'] ?? $row['last_trading_date'] ?? $this->defaultDate;

        if (empty($kode) || empty($brokerCode)) {
            return null;
        }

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

        $buyVal = !empty($row['buy_value']) ? (float)$row['buy_value'] : (!empty($row['b_val']) ? (float)$row['b_val'] : (!empty($row['bval']) ? (float)$row['bval'] : 0));
        $buyLot = !empty($row['buy_lot']) ? (float)$row['buy_lot'] : (!empty($row['b_lot']) ? (float)$row['b_lot'] : (!empty($row['blot']) ? (float)$row['blot'] : 0));
        $buyFreq = !empty($row['buy_freq']) ? (int)$row['buy_freq'] : (!empty($row['b_freq']) ? (int)$row['b_freq'] : (!empty($row['bfreq']) ? (int)$row['bfreq'] : 0));
        $buyAvg = isset($row['buy_avg']) ? (float)$row['buy_avg'] : (isset($row['b_avg']) ? (float)$row['b_avg'] : (isset($row['bavg']) ? (float)$row['bavg'] : null));

        $sellVal = !empty($row['sell_value']) ? (float)$row['sell_value'] : (!empty($row['s_val']) ? (float)$row['s_val'] : (!empty($row['sval']) ? (float)$row['sval'] : 0));
        $sellLot = !empty($row['sell_lot']) ? (float)$row['sell_lot'] : (!empty($row['s_lot']) ? (float)$row['s_lot'] : (!empty($row['slot']) ? (float)$row['slot'] : 0));
        $sellFreq = !empty($row['sell_freq']) ? (int)$row['sell_freq'] : (!empty($row['s_freq']) ? (int)$row['s_freq'] : (!empty($row['sfreq']) ? (int)$row['sfreq'] : 0));
        $sellAvg = isset($row['sell_avg']) ? (float)$row['sell_avg'] : (isset($row['s_avg']) ? (float)$row['s_avg'] : (isset($row['savg']) ? (float)$row['savg'] : null));

        return BrokerSummary::updateOrCreate(
            [
                'kode' => strtoupper(trim((string)$kode)),
                'date' => $tradingDate,
                'broker_code' => strtoupper(trim((string)$brokerCode)),
            ],
            [
                'buy_value' => $buyVal,
                'buy_lot' => $buyLot,
                'buy_freq' => $buyFreq,
                'buy_avg' => $buyAvg,
                'sell_value' => $sellVal,
                'sell_lot' => $sellLot,
                'sell_freq' => $sellFreq,
                'sell_avg' => $sellAvg,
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
