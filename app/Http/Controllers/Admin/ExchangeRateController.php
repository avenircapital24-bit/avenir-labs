<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CurrencyExchangeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ExchangeRateController extends Controller
{
    protected CurrencyExchangeService $currencyService;

    public function __construct(CurrencyExchangeService $currencyService)
    {
        $this->currencyService = $currencyService;
    }

    /**
     * Tampilkan daftar kurs valuta USD/IDR per kuartal.
     */
    public function index(Request $request)
    {
        $rates = DB::table('exchange_rates')
            ->where('currency', 'USD')
            ->where('target_currency', 'IDR')
            ->orderBy('year', 'desc')
            ->orderBy('quarter', 'desc')
            ->get()
            ->map(function ($r) {
                return [
                    'id' => $r->id,
                    'currency' => $r->currency,
                    'target_currency' => $r->target_currency,
                    'year' => (int)$r->year,
                    'quarter' => (int)$r->quarter,
                    'period_date' => $r->period_date,
                    'rate_closing' => (float)($r->rate_closing ?: $r->rate),
                    'rate_avg' => (float)($r->rate_avg ?: ($r->rate_closing ?: $r->rate)),
                    'source' => $r->source,
                    'updated_at' => $r->updated_at ? date('d M Y H:i', strtotime($r->updated_at)) : null,
                ];
            });

        // Ambil kurs live terbaru dari Frankfurter API
        $liveRate = $this->currencyService->getLatestLiveRate();

        return Inertia::render('Admin/ExchangeRates/Index', [
            'rates' => $rates,
            'liveRate' => $liveRate,
        ]);
    }

    /**
     * Sinkronkan kurs historis dan rata-rata dari Frankfurter API.
     */
    public function syncFrankfurter(Request $request)
    {
        $startYear = (int)($request->input('start_year') ?? 2021);
        $syncLog = $this->currencyService->syncAllQuarters($startYear);

        return redirect()->back()->with('success', 'Berhasil menyinkronkan ' . count($syncLog) . ' periode kurs dari Frankfurter API.');
    }

    /**
     * Update kurs manual per kuartal (Closing & Average).
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'rate_closing' => 'required|numeric|min:1',
            'rate_avg'     => 'required|numeric|min:1',
            'source'       => 'nullable|string|max:50',
        ]);

        $closing = (float)$validated['rate_closing'];
        $avg = (float)$validated['rate_avg'];
        $source = $validated['source'] ?: 'Manual (Admin)';

        DB::table('exchange_rates')
            ->where('id', $id)
            ->update([
                'rate'         => $closing,
                'rate_closing' => $closing,
                'rate_avg'     => $avg,
                'source'       => $source,
                'updated_at'   => now(),
            ]);

        return redirect()->back()->with('success', 'Kurs berhasil diperbarui.');
    }

    /**
     * Tambah kuartal kurs baru secara manual.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'year'         => 'required|integer|min:2000|max:2099',
            'quarter'      => 'required|integer|min:1|max:4',
            'rate_closing' => 'required|numeric|min:1',
            'rate_avg'     => 'required|numeric|min:1',
            'source'       => 'nullable|string|max:50',
        ]);

        $year = (int)$validated['year'];
        $q = (int)$validated['quarter'];
        $monthDays = [1 => '03-31', 2 => '06-30', 3 => '09-30', 4 => '12-31'];
        $periodDate = "{$year}-" . ($monthDays[$q] ?? '12-31');

        $closing = (float)$validated['rate_closing'];
        $avg = (float)$validated['rate_avg'];
        $source = $validated['source'] ?: 'Manual (Admin)';

        DB::table('exchange_rates')->updateOrInsert(
            [
                'currency' => 'USD',
                'target_currency' => 'IDR',
                'year' => $year,
                'quarter' => $q,
            ],
            [
                'rate' => $closing,
                'rate_closing' => $closing,
                'rate_avg' => $avg,
                'period_date' => $periodDate,
                'source' => $source,
                'updated_at' => now(),
            ]
        );

        return redirect()->back()->with('success', "Kurs {$year} Q{$q} berhasil ditambahkan/disimpan.");
    }
}

