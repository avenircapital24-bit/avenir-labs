<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CurrencyExchangeService
{
    /**
     * Dapatkan kurs USD/IDR terbaru (real-time) dari Frankfurter API.
     */
    public function getLatestLiveRate(): ?array
    {
        try {
            $response = Http::withHeaders(['User-Agent' => 'Avenir-Terminal/1.0'])
                ->timeout(10)
                ->get('https://api.frankfurter.app/latest?from=USD&to=IDR');

            if ($response->successful()) {
                $data = $response->json();
                $rate = $data['rates']['IDR'] ?? null;
                $date = $data['date'] ?? date('Y-m-d');
                if ($rate !== null) {
                    return [
                        'date' => $date,
                        'rate' => (float)$rate,
                        'source' => 'Frankfurter (ECB)',
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning("CurrencyExchangeService::getLatestLiveRate failed: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Ambil data rentang tanggal dari Frankfurter API dan hitung Kurs Penutupan (Closing) & Rata-rata (Avg).
     */
    public function fetchQuarterRateFromFrankfurter(int $year, int $quarter): ?array
    {
        $quarters = [
            1 => ['start' => "{$year}-01-01", 'end' => "{$year}-03-31", 'date' => "{$year}-03-31"],
            2 => ['start' => "{$year}-04-01", 'end' => "{$year}-06-30", 'date' => "{$year}-06-30"],
            3 => ['start' => "{$year}-07-01", 'end' => "{$year}-09-30", 'date' => "{$year}-09-30"],
            4 => ['start' => "{$year}-10-01", 'end' => "{$year}-12-31", 'date' => "{$year}-12-31"],
        ];

        if (!isset($quarters[$quarter])) return null;

        $qInfo = $quarters[$quarter];
        $today = date('Y-m-d');

        // Batasi tanggal end agar tidak melebihi hari ini
        $endDate = min($qInfo['end'], $today);
        $startDate = $qInfo['start'];

        if ($startDate > $today) {
            return null; // Kuartal di masa depan
        }

        try {
            $url = "https://api.frankfurter.app/{$startDate}..{$endDate}?from=USD&to=IDR";
            $response = Http::withHeaders(['User-Agent' => 'Avenir-Terminal/1.0'])
                ->timeout(15)
                ->get($url);

            if ($response->successful()) {
                $data = $response->json();
                $ratesMap = [];
                foreach ($data['rates'] ?? [] as $d => $r) {
                    if (isset($r['IDR'])) {
                        $ratesMap[$d] = (float)$r['IDR'];
                    }
                }

                if (!empty($ratesMap)) {
                    ksort($ratesMap);
                    $closing = end($ratesMap);
                    $avg = array_sum($ratesMap) / count($ratesMap);

                    return [
                        'year' => $year,
                        'quarter' => $quarter,
                        'period_date' => $qInfo['date'],
                        'rate_closing' => round((float)$closing, 4),
                        'rate_avg' => round((float)$avg, 4),
                        'days_count' => count($ratesMap),
                        'source' => 'Frankfurter (ECB)',
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning("CurrencyExchangeService::fetchQuarterRateFromFrankfurter ({$year} Q{$quarter}) error: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Sinkronisasi seluruh kuartal dari tahun awal sampai tahun berjalan ke tabel exchange_rates.
     */
    public function syncAllQuarters(int $startYear = 2021, ?int $endYear = null): array
    {
        $currentYear = (int)date('Y');
        $endYear = $endYear ?: $currentYear;
        $currentQuarter = (int)ceil((int)date('n') / 3);

        $results = [];

        for ($y = $startYear; $y <= $endYear; $y++) {
            $maxQ = ($y === $currentYear) ? $currentQuarter : 4;
            for ($q = 1; $q <= $maxQ; $q++) {
                $rateData = $this->fetchQuarterRateFromFrankfurter($y, $q);
                if ($rateData) {
                    DB::table('exchange_rates')->updateOrInsert(
                        [
                            'currency' => 'USD',
                            'target_currency' => 'IDR',
                            'year' => $y,
                            'quarter' => $q,
                        ],
                        [
                            'rate' => $rateData['rate_closing'],
                            'rate_closing' => $rateData['rate_closing'],
                            'rate_avg' => $rateData['rate_avg'],
                            'period_date' => $rateData['period_date'],
                            'source' => $rateData['source'],
                            'updated_at' => now(),
                        ]
                    );
                    $results[] = "{$y}-Q{$q}: Closing = {$rateData['rate_closing']}, Avg = {$rateData['rate_avg']}";
                }
            }
        }

        return $results;
    }

    /** Kurs untuk angka kumulatif sejak awal tahun: rata-rata dari kurs rata-rata tiap kuartalnya, sama dengan menu Finansial. */
    public static function rataSejakAwalTahun(int $year, int $sampai): float
    {
        return array_sum(array_map(fn ($q) => self::getQuarterRates($year, "Q{$q}")['avg'], range(1, $sampai))) / $sampai;
    }

    /**
     * Dapatkan kurs kuartal dari database atau fallback ke nilai standar.
     * Mengembalikan array ['closing' => float, 'avg' => float].
     */
    public static function getQuarterRates(int $year, $quarter = 4, ?string $period = null): array
    {
        $q = 4;
        $qStr = strtoupper(trim((string)$quarter));
        $pStr = trim((string)$period);
        if (str_contains($qStr, '1') || str_contains($pStr, '-03-31') || str_contains($pStr, 'Q1')) $q = 1;
        elseif (str_contains($qStr, '2') || str_contains($pStr, '-06-30') || str_contains($pStr, 'Q2')) $q = 2;
        elseif (str_contains($qStr, '3') || str_contains($pStr, '-09-30') || str_contains($pStr, 'Q3')) $q = 3;
        elseif (str_contains($qStr, '4') || str_contains($pStr, '-12-31') || str_contains($pStr, 'Q4') || strtolower($pStr) === 'fy') $q = 4;

        try {
            $row = DB::table('exchange_rates')
                ->where('currency', 'USD')
                ->where('target_currency', 'IDR')
                ->where('year', $year)
                ->where('quarter', $q)
                ->first();

            if ($row) {
                $closing = (float)($row->rate_closing ?: $row->rate);
                $avg = (float)($row->rate_avg ?: $closing);
                return [
                    'closing' => $closing,
                    'avg' => $avg,
                    'source' => $row->source ?? 'database',
                ];
            }
        } catch (\Throwable $e) {}

        // Fallback default in-memory jika belum di-sync atau DB tidak tersedia (hindari circular call ke FinancialScalingService)
        $fallbackByYear = [
            2021 => 14269.0,
            2022 => 15731.0,
            2023 => 15416.0,
            2024 => 16162.0,
            2025 => 16200.0,
            2026 => 16000.0,
        ];
        $defaultClosing = $fallbackByYear[$year] ?? 16000.0;
        return [
            'closing' => $defaultClosing,
            'avg' => $defaultClosing,
            'source' => 'default_fallback',
        ];
    }
}

