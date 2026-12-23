<?php

namespace Tests\Unit\Services;

use App\Services\Ownership\LbreCompletenessMatrix;
use PHPUnit\Framework\TestCase;

class LbreCompletenessMatrixTest extends TestCase
{
    public function test_reports_are_counted_by_period_not_submission_month(): void
    {
        $reports = [
            '2026-07' => ['aadi' => ['sent' => '05-08-2026', 'sent_months' => ['2026-08', '2026-09']]],
            '2025-12' => ['LEGY' => ['sent' => '05-01-2026']],
            '2026-05' => ['TEST' => ['sent' => '02-06-2026']],
            '2026-06' => ['TEST' => ['sent' => '02-07-2026']],
        ];

        $this->assertSame([
            'years' => ['2026'],
            'months' => ['2026-05' => ['TEST'], '2026-06' => ['TEST'], '2026-07' => ['AADI']],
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
            '2026-13' => ['FAIL' => ['ticker' => 'FAIL']],
            '2026-11' => ['VOID' => null, 'NONE' => []],
            '2027-01' => ['TEST' => ['ticker' => 'TEST'], ' test ' => ['ticker' => 'TEST']],
        ]));
    }
}