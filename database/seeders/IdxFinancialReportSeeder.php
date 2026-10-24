<?php

namespace Database\Seeders;

use App\Models\IdxFinancialReport;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class IdxFinancialReportSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $dummyReports = [
            [
                'ticker' => 'BBCA',
                'emiten_name' => 'PT Bank Central Asia Tbk',
                'year' => '2026',
                'period' => 'Q2',
                'report_title' => 'Laporan Keuangan Konsolidasian Periode Enam Bulan Yang Berakhir Pada Tanggal 30 Juni 2026 (Tidak Diaudit)',
                'xlsx_file_name' => 'FinancialStatement-2026-II-BBCA.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202607/FinancialStatement-2026-II-BBCA.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subMinutes(25),
                'is_read' => false,
                'read_at' => null,
            ],
            [
                'ticker' => 'BBRI',
                'emiten_name' => 'PT Bank Rakyat Indonesia (Persero) Tbk',
                'year' => '2026',
                'period' => 'Q2',
                'report_title' => 'Laporan Keuangan Konsolidasian Interim 30 Juni 2026',
                'xlsx_file_name' => 'FinancialStatement-2026-II-BBRI.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202607/FinancialStatement-2026-II-BBRI.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subHours(2)->subMinutes(15),
                'is_read' => false,
                'read_at' => null,
            ],
            [
                'ticker' => 'BMRI',
                'emiten_name' => 'PT Bank Mandiri (Persero) Tbk',
                'year' => '2026',
                'period' => 'Q2',
                'report_title' => 'Laporan Keuangan Konsolidasian Semester I 2026',
                'xlsx_file_name' => 'FinancialStatement-2026-II-BMRI.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202607/FinancialStatement-2026-II-BMRI.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subHours(5),
                'is_read' => false,
                'read_at' => null,
            ],
            [
                'ticker' => 'TLKM',
                'emiten_name' => 'PT Telkom Indonesia (Persero) Tbk',
                'year' => '2026',
                'period' => 'Q2',
                'report_title' => 'Laporan Keuangan Interim Tidak Diaudit Untuk Periode Enam Bulan Yang Berakhir 30 Juni 2026',
                'xlsx_file_name' => 'FinancialStatement-2026-II-TLKM.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202607/FinancialStatement-2026-II-TLKM.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subHours(9),
                'is_read' => false,
                'read_at' => null,
            ],
            [
                'ticker' => 'ASII',
                'emiten_name' => 'PT Astra International Tbk',
                'year' => '2026',
                'period' => 'Q2',
                'report_title' => 'Laporan Keuangan Konsolidasian 30 Juni 2026 (Tidak Diaudit)',
                'xlsx_file_name' => 'FinancialStatement-2026-II-ASII.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202607/FinancialStatement-2026-II-ASII.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subDays(1)->setHour(17)->setMinute(45),
                'is_read' => true,
                'read_at' => Carbon::now()->subDays(1)->setHour(18)->setMinute(10),
            ],
            [
                'ticker' => 'UNTR',
                'emiten_name' => 'PT United Tractors Tbk',
                'year' => '2026',
                'period' => 'Q2',
                'report_title' => 'Laporan Keuangan Interim Per 30 Juni 2026',
                'xlsx_file_name' => 'FinancialStatement-2026-II-UNTR.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202607/FinancialStatement-2026-II-UNTR.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subDays(1)->setHour(16)->setMinute(20),
                'is_read' => true,
                'read_at' => Carbon::now()->subDays(1)->setHour(17)->setMinute(0),
            ],
            [
                'ticker' => 'ICBP',
                'emiten_name' => 'PT Indofood CBP Sukses Makmur Tbk',
                'year' => '2026',
                'period' => 'Q2',
                'report_title' => 'Laporan Keuangan Konsolidasian 30 Juni 2026',
                'xlsx_file_name' => 'FinancialStatement-2026-II-ICBP.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202607/FinancialStatement-2026-II-ICBP.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subDays(2)->setHour(18)->setMinute(10),
                'is_read' => true,
                'read_at' => Carbon::now()->subDays(2)->setHour(19)->setMinute(30),
            ],
            [
                'ticker' => 'ADRO',
                'emiten_name' => 'PT Alamtri Resources Indonesia Tbk',
                'year' => '2026',
                'period' => 'Q2',
                'report_title' => 'Laporan Keuangan Konsolidasian Interim 30 Juni 2026',
                'xlsx_file_name' => 'FinancialStatement-2026-II-ADRO.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202607/FinancialStatement-2026-II-ADRO.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subDays(3)->setHour(17)->setMinute(15),
                'is_read' => true,
                'read_at' => Carbon::now()->subDays(3)->setHour(18)->setMinute(0),
            ],
            [
                'ticker' => 'AMRT',
                'emiten_name' => 'PT Sumber Alfaria Trijaya Tbk',
                'year' => '2026',
                'period' => 'Q1',
                'report_title' => 'Laporan Keuangan Konsolidasian 31 Maret 2026',
                'xlsx_file_name' => 'FinancialStatement-2026-I-AMRT.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202604/FinancialStatement-2026-I-AMRT.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subMonths(2),
                'is_read' => true,
                'read_at' => Carbon::now()->subMonths(2),
            ],
            [
                'ticker' => 'PGAS',
                'emiten_name' => 'PT Perusahaan Gas Negara Tbk',
                'year' => '2025',
                'period' => 'Tahunan',
                'report_title' => 'Laporan Keuangan Konsolidasian 31 Desember 2025 (Diaudit)',
                'xlsx_file_name' => 'FinancialStatement-2025-Tahunan-PGAS.xlsx',
                'xlsx_file_url' => 'https://www.idx.co.id/StaticData/NewsAndAnnouncement/ANNOUNCEMENTSTOCK/From_EREP/202603/FinancialStatement-2025-Tahunan-PGAS.xlsx',
                'idx_source_url' => 'https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/',
                'published_at' => Carbon::now()->subMonths(4),
                'is_read' => true,
                'read_at' => Carbon::now()->subMonths(4),
            ],
        ];

        foreach ($dummyReports as $report) {
            IdxFinancialReport::updateOrCreate(
                [
                    'ticker' => $report['ticker'],
                    'year' => $report['year'],
                    'period' => $report['period'],
                    'xlsx_file_name' => $report['xlsx_file_name'],
                ],
                $report
            );
        }
    }
}
