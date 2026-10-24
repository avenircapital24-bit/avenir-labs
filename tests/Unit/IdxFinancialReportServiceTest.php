<?php

namespace Tests\Unit;

use App\Models\IdxFinancialReport;
use App\Services\Idx\IdxFinancialReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IdxFinancialReportServiceTest extends TestCase
{
    protected IdxFinancialReportService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_09_21_012210_create_idx_financial_reports_table.php']);
        $this->service = new IdxFinancialReportService();
        Cache::flush();
    }

    public function test_process_report_item_creates_record_with_xlsx_and_pdf_links(): void
    {
        $mockItem = [
            'KodeEmiten' => 'BBRI',
            'NamaEmiten' => 'Bank Rakyat Indonesia (Persero) Tbk',
            'Tahun' => '2026',
            'Periode' => 'TW1',
            'JudulLaporan' => 'Laporan Keuangan Triwulan I 2026',
            'TanggalPublikasi' => '2026-04-30 17:30:00',
            'Attachments' => [
                [
                    'File_Name' => 'FinancialReport-2026-I-BBRI.xlsx',
                    'File_Path' => '/Portals/0/StaticData/ListedCompanies/FinancialStatements/2026/TW1/BBRI.xlsx',
                    'File_Type' => 'xlsx',
                ],
                [
                    'File_Name' => 'FinancialReport-2026-I-BBRI.pdf',
                    'File_Path' => '/Portals/0/StaticData/ListedCompanies/FinancialStatements/2026/TW1/BBRI.pdf',
                    'File_Type' => 'pdf',
                ]
            ]
        ];

        $created = $this->service->processReportItem($mockItem);

        $this->assertTrue($created);
        $this->assertDatabaseHas('idx_financial_reports', [
            'ticker' => 'BBRI',
            'emiten_name' => 'Bank Rakyat Indonesia (Persero) Tbk',
            'year' => '2026',
            'period' => 'Q1',
            'xlsx_file_name' => 'FinancialReport-2026-I-BBRI.xlsx',
            'xlsx_file_url' => 'https://www.idx.co.id/Portals/0/StaticData/ListedCompanies/FinancialStatements/2026/TW1/BBRI.xlsx',
            'pdf_file_name' => 'FinancialReport-2026-I-BBRI.pdf',
            'pdf_file_url' => 'https://www.idx.co.id/Portals/0/StaticData/ListedCompanies/FinancialStatements/2026/TW1/BBRI.pdf',
            'is_read' => false,
        ]);
    }

    public function test_process_report_item_prevents_duplicate_entries(): void
    {
        $mockItem = [
            'KodeEmiten' => 'TLKM',
            'NamaEmiten' => 'Telkom Indonesia (Persero) Tbk',
            'Tahun' => '2026',
            'Periode' => 'Tahunan',
            'JudulLaporan' => 'Laporan Keuangan Tahunan 2026',
            'Attachments' => [
                [
                    'File_Name' => 'FinancialReport-2026-Tahunan-TLKM.xlsx',
                    'File_Path' => '/TLKM.xlsx',
                ]
            ]
        ];

        $firstRun = $this->service->processReportItem($mockItem);
        $secondRun = $this->service->processReportItem($mockItem);

        $this->assertTrue($firstRun);
        $this->assertFalse($secondRun);
        $this->assertEquals(1, IdxFinancialReport::where('ticker', 'TLKM')->count());
    }

    public function test_fetch_latest_reports_with_mocked_http_api(): void
    {
        Http::fake([
            IdxFinancialReportService::IDX_API_URL . '*' => Http::response([
                'Results' => [
                    [
                        'KodeEmiten' => 'ASII',
                        'NamaEmiten' => 'Astra International Tbk',
                        'Tahun' => '2026',
                        'Periode' => 'TW1',
                        'Attachments' => [
                            [
                                'File_Name' => 'FinancialReport-2026-I-ASII.xlsx',
                                'File_Path' => '/ASII.xlsx',
                            ]
                        ]
                    ],
                    [
                        'KodeEmiten' => 'BMRI',
                        'NamaEmiten' => 'Bank Mandiri (Persero) Tbk',
                        'Tahun' => '2026',
                        'Periode' => 'TW1',
                        'Attachments' => [
                            [
                                'File_Name' => 'FinancialReport-2026-I-BMRI.xlsx',
                                'File_Path' => '/BMRI.xlsx',
                            ]
                        ]
                    ]
                ]
            ], 200),
        ]);

        $result = $this->service->fetchLatestReports(force: true);

        $this->assertEquals('success', $result['status']);
        $this->assertEquals(2, $result['new_count']);
        $this->assertEquals(2, $result['total_fetched']);
        $this->assertEquals(2, IdxFinancialReport::count());
    }

    public function test_mark_as_read_and_unread_counts(): void
    {
        $report1 = IdxFinancialReport::create([
            'ticker' => 'BBCA',
            'emiten_name' => 'Bank Central Asia Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        $report2 = IdxFinancialReport::create([
            'ticker' => 'BBNI',
            'emiten_name' => 'Bank Negara Indonesia (Persero) Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        $this->assertEquals(2, $this->service->getUnreadCount());

        $this->service->markAsRead($report1->id);
        $this->assertEquals(1, $this->service->getUnreadCount());
        $this->assertTrue($report1->fresh()->is_read);
        $this->assertNotNull($report1->fresh()->read_at);

        $this->service->markAllAsRead();
        $this->assertEquals(0, $this->service->getUnreadCount());
        $this->assertTrue($report2->fresh()->is_read);
    }

    public function test_mark_selected_as_read_updates_only_chosen_ids(): void
    {
        $r1 = IdxFinancialReport::create([
            'ticker' => 'ADRO',
            'emiten_name' => 'Adaro Energy Indonesia Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        $r2 = IdxFinancialReport::create([
            'ticker' => 'PTBA',
            'emiten_name' => 'Bukit Asam Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        $r3 = IdxFinancialReport::create([
            'ticker' => 'ITMG',
            'emiten_name' => 'Indo Tambangraya Megah Tbk',
            'year' => '2026',
            'period' => 'TW1',
            'is_read' => false,
        ]);

        $updatedCount = $this->service->markSelectedAsRead([$r1->id, $r3->id]);

        $this->assertEquals(2, $updatedCount);
        $this->assertTrue($r1->fresh()->is_read);
        $this->assertFalse($r2->fresh()->is_read);
        $this->assertTrue($r3->fresh()->is_read);
        $this->assertEquals(1, $this->service->getUnreadCount());
    }

    public function test_process_report_item_ignores_html_notes_and_targets_full_xlsx(): void
    {
        $mockItem = [
            'KodeEmiten' => 'UNVR',
            'NamaEmiten' => 'Unilever Indonesia Tbk',
            'Tahun' => '2026',
            'Periode' => 'TW1',
            'Attachments' => [
                [
                    'File_Name' => 'Notes_Part_1.html',
                    'File_Path' => '/notes1.html',
                    'File_Type' => 'html',
                ],
                [
                    'File_Name' => 'FinancialReport-2026-I-UNVR.xlsx',
                    'File_Path' => '/UNVR.xlsx',
                    'File_Type' => 'xlsx',
                ],
                [
                    'File_Name' => 'Notes_Part_2.htm',
                    'File_Path' => '/notes2.htm',
                    'File_Type' => 'htm',
                ]
            ]
        ];

        $created = $this->service->processReportItem($mockItem);

        $this->assertTrue($created);
        $report = IdxFinancialReport::where('ticker', 'UNVR')->first();
        $this->assertNotNull($report);
        $this->assertEquals('FinancialReport-2026-I-UNVR.xlsx', $report->xlsx_file_name);
        $this->assertEquals('https://www.idx.co.id/UNVR.xlsx', $report->xlsx_file_url);
    }

    public function test_fetch_latest_reports_when_no_new_updates_returns_friendly_message(): void
    {
        IdxFinancialReport::create([
            'ticker' => 'MEDC',
            'emiten_name' => 'Medco Energi Internasional Tbk',
            'year' => '2026',
            'period' => 'Q1',
            'published_at' => '2026-05-10 14:00:00',
            'is_read' => true,
        ]);

        Http::fake([
            IdxFinancialReportService::IDX_API_URL . '*' => Http::response([
                'Results' => [
                    [
                        'KodeEmiten' => 'MEDC',
                        'NamaEmiten' => 'Medco Energi Internasional Tbk',
                        'Tahun' => '2026',
                        'Periode' => 'TW1',
                        'TanggalPublikasi' => '2026-05-10 14:00:00',
                        'Attachments' => []
                    ]
                ]
            ], 200),
        ]);

        $result = $this->service->fetchLatestReports(force: true);

        $this->assertEquals('info', $result['status']);
        $this->assertEquals(0, $result['new_count']);
        $this->assertStringContainsString('Belum ada pembaruan laporan keuangan baru dari BEI/IDX', $result['message']);
        $this->assertStringContainsString('10 Mei 2026', $result['message']);
    }

    public function test_send_telegram_notification_success(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 123]], 200),
        ]);

        $mockReports = [
            (object) [
                'ticker' => 'BBCA',
                'emiten_name' => 'PT Bank Central Asia Tbk',
                'period' => 'Q3',
                'year' => '2026',
                'xlsx_file_name' => 'FinancialStatement-2026-III-BBCA.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/BBCA.xlsx',
                'pdf_file_url' => 'https://www.idx.co.id/BBCA.pdf',
            ]
        ];

        $sent = $this->service->sendTelegramNotification($mockReports);

        $this->assertTrue($sent);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.telegram.org') &&
                   $request['chat_id'] === '-1004413785531' &&
                   str_contains($request['text'], 'BBCA') &&
                   str_contains($request['text'], 'FinancialStatement-2026-III-BBCA.xlsx');
        });
    }

    public function test_send_telegram_notification_test_mode(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 124]], 200),
        ]);

        $sent = $this->service->sendTelegramNotification([], isTest: true);

        $this->assertTrue($sent);
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.telegram.org') &&
                   str_contains($request['text'], 'TEST NOTIFIKASI TELEGRAM');
        });
    }
}
