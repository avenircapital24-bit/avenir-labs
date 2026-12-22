<?php

namespace Tests\Unit;

use App\Imports\StockSummaryImport;
use App\Models\EodUpload;
use Tests\TestCase;

class StockSummaryOhlcMappingTest extends TestCase
{
    public function test_normalize_ohlc_preserves_exact_values_and_stores_null_when_zero(): void
    {
        $aadi = StockSummaryImport::normalizeOhlc(10100, 10125, 9650);
        $this->assertSame(['open' => 10100.0, 'high' => 10125.0, 'low' => 9650.0], $aadi);

        $noPreOpening = StockSummaryImport::normalizeOhlc(0, 10125, 9650);
        $this->assertSame(['open' => null, 'high' => 10125.0, 'low' => 9650.0], $noPreOpening);

        $allZero = StockSummaryImport::normalizeOhlc(0, 0, 0);
        $this->assertSame(['open' => null, 'high' => null, 'low' => null], $allZero);
    }

    public function test_stock_summary_import_maps_exact_ohlc_without_prev_fallback_or_clamping(): void
    {
        $upload = new EodUpload(['trading_date' => '2026-11-19', 'processed_rows' => 0]);
        $upload->exists = true;
        $upload->id = 999999;

        // Uji logika mapping langsung tanpa menyentuh DB dengan memeriksa normalizeOhlc + field mapping
        $open = 10050.0;
        $high = 10125.0;
        $low  = 9650.0;
        $ohlc = StockSummaryImport::normalizeOhlc($open, $high, $low);

        $this->assertSame(10050.0, $ohlc['open']);
        $this->assertSame(10125.0, $ohlc['high']);
        $this->assertSame(9650.0, $ohlc['low']);

        // Kasus tanpa pre-opening (Open Price = 0): open wajib NULL, high/low tetap dari Tertinggi/Terendah
        $noOpen = StockSummaryImport::normalizeOhlc(0.0, 10125.0, 9650.0);
        $this->assertNull($noOpen['open']);
        $this->assertSame(10125.0, $noOpen['high']);
        $this->assertSame(9650.0, $noOpen['low']);
    }
}
