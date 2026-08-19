<?php

namespace App\Imports;

use App\Models\StockPrice;
use App\Models\EodUpload;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\ImportFailed;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class StockSummaryImport implements ToModel, WithHeadingRow, WithBatchInserts, WithChunkReading, ShouldQueue, WithEvents
{
    public function __construct(public EodUpload $upload)
    {
    }

    public function model(array $row)
    {
        // Increment processed rows count
        $this->upload->increment('processed_rows');

        // Check required fields
        if (empty($row['stock_code']) || empty($row['last_trading_date'])) {
            return null;
        }

        try {
            $tradingDate = is_numeric($row['last_trading_date']) 
                ? Carbon::instance(Date::excelToDateTimeObject($row['last_trading_date']))
                : Carbon::parse($row['last_trading_date']);
        } catch (\Exception $e) {
            $tradingDate = $this->upload->trading_date;
        }

        $close = !empty($row['close']) ? (float)$row['close'] : (!empty($row['last_price']) ? (float)$row['last_price'] : 0);
        $prev  = !empty($row['previous_price']) ? (float)$row['previous_price'] : $close;

        $rawOpen = !empty($row['open_price']) ? (float)$row['open_price'] : 0;
        $rawHigh = !empty($row['high']) ? (float)$row['high'] : 0;
        $rawLow  = !empty($row['low']) ? (float)$row['low'] : 0;

        $open = $rawOpen > 0 ? $rawOpen : ($prev > 0 ? $prev : $close);
        $high = $rawHigh > 0 ? max($rawHigh, $close, $open) : max($close, $open);
        $low  = $rawLow > 0 ? min($rawLow, $close, $open) : min($close, $open);

        return StockPrice::updateOrCreate(
            [
                'kode' => $row['stock_code'],
                'date' => $tradingDate->format('Y-m-d'),
            ],
            [
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'close' => $close,
                'last_price' => $prev,
                'volume' => $row['volume'] ?? 0,
                'value' => $row['value'] ?? 0,
                'frequency' => $row['frequency'] ?? 0,
                'source' => 'excel_eod',
                'price_type' => 'close',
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

    public function registerEvents(): array
    {
        return [
            AfterImport::class => function(AfterImport $event) {
                $this->upload->update(['status' => 'completed']);
                try {
                    \Illuminate\Support\Facades\Artisan::call('terminal:build-data');
                    \Illuminate\Support\Facades\Artisan::call('watchlist:calculate');
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('Error building terminal/watchlist data after EOD import: ' . $e->getMessage());
                }
            },
            ImportFailed::class => function(ImportFailed $event) {
                $this->upload->update([
                    'status' => 'failed',
                    'error_message' => $event->getException()->getMessage()
                ]);
            },
        ];
    }
}
