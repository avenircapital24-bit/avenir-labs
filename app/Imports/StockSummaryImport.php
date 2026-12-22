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

    /**
     * Normalisasi nilai OHLC agar 0/kosong disimpan sebagai NULL (tidak fallback ke prev/max/min).
     *
     * @return array{open: ?float, high: ?float, low: ?float}
     */
    public static function normalizeOhlc(float $rawOpen, float $rawHigh, float $rawLow): array
    {
        return [
            'open' => $rawOpen > 0 ? $rawOpen : null,
            'high' => $rawHigh > 0 ? $rawHigh : null,
            'low'  => $rawLow > 0 ? $rawLow : null,
        ];
    }

    public function model(array $row)
    {
        // Increment processed rows count
        $this->upload->increment('processed_rows');

        $kode = $row['kode_saham'] ?? $row['stock_code'] ?? $row['kode'] ?? null;
        $dateRaw = $row['tanggal_perdagangan_terakhir'] ?? $row['last_trading_date'] ?? $row['date'] ?? null;

        // Check required fields
        if (empty($kode) || empty($dateRaw)) {
            return null;
        }

        try {
            if (is_numeric($dateRaw)) {
                $tradingDate = Carbon::instance(Date::excelToDateTimeObject($dateRaw));
            } else if (preg_match('/(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/', (string)$dateRaw, $m)) {
                $months = ['Jan'=>'01','Feb'=>'02','Mar'=>'03','Apr'=>'04','Mei'=>'05','Jun'=>'06','Jul'=>'07','Agu'=>'08','Agt'=>'08','Agust'=>'08','Sep'=>'09','Okt'=>'10','Nov'=>'11','Des'=>'12'];
                $monthStr = substr($m[2], 0, 3);
                $monthNum = $months[$monthStr] ?? '01';
                $dayStr = str_pad($m[1], 2, '0', STR_PAD_LEFT);
                $tradingDate = Carbon::parse("{$m[3]}-{$monthNum}-{$dayStr}");
            } else {
                $tradingDate = Carbon::parse($dateRaw);
            }
        } catch (\Exception $e) {
            $tradingDate = Carbon::parse($this->upload->trading_date);
        }

        $close = !empty($row['penutupan']) ? (float)$row['penutupan'] : (!empty($row['close']) ? (float)$row['close'] : (!empty($row['last_price']) ? (float)$row['last_price'] : 0));
        $prev  = !empty($row['sebelumnya']) ? (float)$row['sebelumnya'] : (!empty($row['previous_price']) ? (float)$row['previous_price'] : $close);

        $rawOpen = !empty($row['open_price']) ? (float)$row['open_price'] : (!empty($row['open']) ? (float)$row['open'] : 0);
        $rawHigh = !empty($row['tertinggi']) ? (float)$row['tertinggi'] : (!empty($row['high']) ? (float)$row['high'] : 0);
        $rawLow  = !empty($row['terendah']) ? (float)$row['terendah'] : (!empty($row['low']) ? (float)$row['low'] : 0);

        ['open' => $open, 'high' => $high, 'low' => $low] = self::normalizeOhlc($rawOpen, $rawHigh, $rawLow);

        $foreignBuy = !empty($row['foreign_buy']) ? (float)$row['foreign_buy'] : 0;
        $foreignSell = !empty($row['foreign_sell']) ? (float)$row['foreign_sell'] : 0;
        $foreignNet = $foreignBuy - $foreignSell;

        // Ekstraksi Weight For Index (Free Float) & Kode Sektor IDX-IC dari Remarks
        $weightForIndex = !empty($row['weight_for_index']) ? (int)$row['weight_for_index'] : (!empty($row['weight']) ? (int)$row['weight'] : null);
        
        $remarks = (string)($row['remarks'] ?? $row['keterangan'] ?? '');
        $sectorCode = null;
        if (strlen($remarks) >= 15) {
            $char = strtoupper(substr($remarks, 14, 1));
            if (in_array($char, ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K'])) {
                $sectorCode = $char;
            }
        }

        return StockPrice::updateOrCreate(
            [
                'kode' => strtoupper(trim((string)$kode)),
                'date' => $tradingDate->format('Y-m-d'),
            ],
            [
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'close' => $close,
                'last_price' => $prev,
                'volume' => $row['volume'] ?? 0,
                'value' => $row['nilai'] ?? $row['value'] ?? 0,
                'frequency' => $row['frekuensi'] ?? $row['frequency'] ?? 0,
                'foreign_buy' => $foreignBuy,
                'foreign_sell' => $foreignSell,
                'foreign_net' => $foreignNet,
                'listed_shares' => $row['listed_shares'] ?? 0,
                'weight_for_index' => $weightForIndex,
                'sector_code' => $sectorCode,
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
                // Check if processed rows is 0
                if ($this->upload->processed_rows === 0) {
                    $this->upload->update([
                        'status' => 'failed',
                        'error_message' => 'Gagal: 0 baris data berhasil di-import dari file Excel ini. Harap periksa nama sheet atau header kolom.',
                    ]);
                } else {
                    $this->upload->update(['status' => 'completed']);
                    $tradingDateStr = $this->upload->trading_date ? Carbon::parse($this->upload->trading_date)->toDateString() : date('Y-m-d');
                    try {
                        \App\Http\Controllers\Admin\OwnershipController::syncEodJsonFromDatabase($tradingDateStr);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Error syncing Ownership EOD JSON after EOD import: ' . $e->getMessage());
                    }
                    try {
                        \Illuminate\Support\Facades\Artisan::call('broker:sync-from-invezgo', [
                            '--date' => $tradingDateStr,
                            '--market' => 'RG',
                        ]);
                        \Illuminate\Support\Facades\Artisan::call('terminal:build-data');
                        \Illuminate\Support\Facades\Artisan::call('watchlist:calculate');
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::error('Error sync broker/building terminal/watchlist data after EOD import: ' . $e->getMessage());
                    }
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
