<?php

namespace Tests\Unit\Services;

use App\Services\Ownership\LbreCompletenessMatrix;
use PHPUnit\Framework\TestCase;

class LbreCompletenessMatrixTest extends TestCase
{
    public function test_reports_are_counted_by_idx_submission_month_including_revisions(): void
    {
        $reports = [
            '2026-07' => ['aadi' => ['sent' => '05-09-2026 11:00', 'sent_months' => ['2026-08', '2026-08', '2025-12']]],
            '2025-12' => ['LEGY' => ['sent' => '05-01-2026']],
            '2026-05' => ['TEST' => ['sent' => '02-06-2026']],
            '2026-06' => ['TEST' => ['sent' => '02-07-2026']],
        ];

        $this->assertSame([
            'years' => ['2026'],
            'months' => [
                '2026-01' => ['LEGY'],
                '2026-06' => ['TEST'],
                '2026-07' => ['TEST'],
                '2026-08' => ['AADI'],
                '2026-09' => ['AADI'],
            ],
        ], LbreCompletenessMatrix::fromReports($reports));
        $this->assertArrayHasKey('2025-12', $reports);
    }

    public function test_matrix_starts_in_2026_and_skips_invalid_or_empty_reports(): void
    {
        $this->assertSame(['years' => ['2026'], 'months' => []], LbreCompletenessMatrix::fromReports([]));
        $this->assertSame([
            'years' => ['2026', '2027'],
            'months' => ['2027-01' => ['TEST']],
        ], LbreCompletenessMatrix::fromReports([
            '2026-13' => ['FAIL' => ['sent' => '2027-01-01']],
            '2026-11' => [
                'VOID' => null,
                'NONE' => [],
                'UNKN' => ['ticker' => 'UNKN'],
                'DATE' => ['sent' => '31-11-2026', 'sent_months' => ['2026-00', '2026-13']],
                '^JKSE' => ['sent' => '2026-11-01'],
            ],
            '2027-01' => ['TEST' => ['sent' => '2027-01-01T12:00:00'], ' test ' => ['sent' => '01/01/2027 12:00']],
        ]));
    }
}