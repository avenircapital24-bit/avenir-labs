<?php

namespace Tests\Feature;

use App\Services\DynamicFinancialStatementService;
use App\Services\Idx\IdxXlsxFetcher;
use App\Services\LaporanKeuangan\PengisiLaporan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IdxXlsxFetcherTest extends TestCase
{
    public function test_build_idx_id_url_maps_periods_correctly(): void
    {
        $this->assertSame(
            'https://idx.id/Portals/0/StaticData/ListedCompanies/Corporate_Actions/New_Info_JSX/Jenis_Informasi/01_Laporan_Keuangan/02_Soft_Copy_Laporan_Keuangan/Laporan%20Keuangan%20Tahun%202026/TW3/AADI/FinancialStatement-2026-III-AADI.xlsx',
            IdxXlsxFetcher::buildIdxIdUrl('aadi', 2026, 'Q3')
        );

        $this->assertSame(
            'https://idx.id/Portals/0/StaticData/ListedCompanies/Corporate_Actions/New_Info_JSX/Jenis_Informasi/01_Laporan_Keuangan/02_Soft_Copy_Laporan_Keuangan/Laporan%20Keuangan%20Tahun%202025/Audit/ADMR/FinancialStatement-2025-Tahunan-ADMR.xlsx',
            IdxXlsxFetcher::buildIdxIdUrl('ADMR', 2025, 'Tahunan')
        );
    }

    public function test_fetch_and_ingest_skips_when_server_busy(): void
    {
        $pengisi = $this->createMock(PengisiLaporan::class);
        $pengisi->method('alasanBerhenti')->willReturn('sisa memori 400 MB, batasnya 500 MB');

        $dynamic = $this->createMock(DynamicFinancialStatementService::class);
        $dynamic->expects($this->never())->method('ingestXlsx');

        Http::fake();

        $fetcher = new IdxXlsxFetcher($dynamic, $pengisi);
        $res = $fetcher->fetchAndIngest('ADMR', 2026, 'Q2');

        $this->assertSame('skipped_busy', $res['status']);
        Http::assertNothingSent();
    }

    public function test_fetch_and_ingest_downloads_valid_xlsx_and_cleans_temp_file(): void
    {
        $pengisi = $this->createMock(PengisiLaporan::class);
        $pengisi->method('alasanBerhenti')->willReturn(null);

        $capturedPath = null;
        $dynamic = $this->createMock(DynamicFinancialStatementService::class);
        $dynamic->expects($this->once())
            ->method('ingestXlsx')
            ->willReturnCallback(function (string $path, ?string $filename) use (&$capturedPath) {
                $capturedPath = $path;
                $this->assertSame('FinancialStatement-2026-II-ADMR.xlsx', $filename);
                $this->assertFileExists($path);

                return ['status' => 'ok', 'filing_id' => 999];
            });

        $fakeXlsx = 'PK' . str_repeat('X', 2048);
        Http::fake([
            'idx.id/*' => Http::response($fakeXlsx, 200),
        ]);

        $fetcher = new IdxXlsxFetcher($dynamic, $pengisi);
        $res = $fetcher->fetchAndIngest('ADMR', 2026, 'Q2');

        $this->assertSame('ok', $res['status']);
        $this->assertSame(999, $res['filing_id']);
        $this->assertNotNull($capturedPath);
        $this->assertFileDoesNotExist($capturedPath);
    }
}
