<?php

namespace App\Services\Ownership;

class LbreCompletenessMatrix
{
    private const FIRST_YEAR = 2026;

    public static function fromReports(array $reports): array
    {
        $years = [(string) self::FIRST_YEAR];
        $months = [];

        foreach ($reports as $period => $records) {
            if (!preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', (string) $period) || !is_array($records)) {
                continue;
            }

            foreach ($records as $ticker => $record) {
                $ticker = strtoupper(trim((string) $ticker));
                if (!is_array($record) || $ticker === '' || $ticker === '^JKSE') {
                    continue;
                }

                // Preserve both original and revised IDX submission months. Never substitute the reporting period.
                $sentMonths = is_array($record['sent_months'] ?? null) ? $record['sent_months'] : [];
                $sentMonths[] = self::monthFromSent($record['sent'] ?? null);
                foreach ($sentMonths as $month) {
                    if (!is_string($month) || !preg_match('/^(\d{4})-(?:0[1-9]|1[0-2])$/D', $month, $matches)
                        || (int) $matches[1] < self::FIRST_YEAR) {
                        continue;
                    }
                    $months[$month][$ticker] = true;
                    $years[] = $matches[1];
                }
            }
        }

        $years = array_values(array_unique($years));
        sort($years, SORT_STRING);
        ksort($months, SORT_STRING);

        return ['years' => $years, 'months' => array_map(
            static fn (array $tickers): array => array_map('strval', array_keys($tickers)),
            $months,
        )];
    }

    private static function monthFromSent(mixed $sent): ?string
    {
        if (!is_string($sent)) {
            return null;
        }

        $sent = trim($sent);
        if (preg_match('/^(\d{4})[-\/](\d{2})[-\/](\d{2})(?=\s|T|$)/', $sent, $parts)) {
            [, $year, $month, $day] = $parts;
        } elseif (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})(?=\s|$)/', $sent, $parts)) {
            [, $day, $month, $year] = $parts;
        } else {
            return null;
        }

        return checkdate((int) $month, (int) $day, (int) $year) ? "$year-$month" : null;
    }
}