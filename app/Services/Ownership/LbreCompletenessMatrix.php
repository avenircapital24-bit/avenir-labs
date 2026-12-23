<?php

namespace App\Services\Ownership;

class LbreCompletenessMatrix
{
    private const FIRST_YEAR = 2026;

    public static function fromReports(array $reports): array
    {
        $years = [(string) self::FIRST_YEAR];
        $months = [];

        // A report belongs to its reporting period, not its original or revised submission date.
        foreach ($reports as $period => $records) {
            if (!preg_match('/^(\d{4})-(?:0[1-9]|1[0-2])$/D', (string) $period, $matches)
                || (int) $matches[1] < self::FIRST_YEAR || !is_array($records)) {
                continue;
            }

            $tickers = [];
            foreach ($records as $ticker => $record) {
                if (is_array($record) && $record !== [] && trim((string) $ticker) !== '') {
                    $tickers[] = strtoupper(trim((string) $ticker));
                }
            }
            if ($tickers === []) {
                continue;
            }

            $months[$period] = array_values(array_unique($tickers));
            $years[] = $matches[1];
        }

        $years = array_values(array_unique($years));
        sort($years, SORT_STRING);
        ksort($months, SORT_STRING);

        return ['years' => $years, 'months' => $months];
    }
}