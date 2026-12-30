<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MacroCalendar;
use App\Models\MacroSeries;
use App\Services\Makro\Simpanan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MacroController extends Controller
{
    public static function manualCatalog(): array
    {
        return [
            ['series_key' => 'bi_rate', 'label' => 'BI Rate', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'Bank Indonesia'],
            ['series_key' => 'cpi_yoy', 'label' => 'Inflasi (IHK YoY)', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'BPS'],
            ['series_key' => 'core_cpi_yoy', 'label' => 'Inflasi Inti (YoY)', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'BPS'],
            ['series_key' => 'gdp_yoy', 'label' => 'Pertumbuhan PDB (YoY)', 'region' => 'domestik', 'frequency' => 'quarterly', 'unit' => '%', 'default_source' => 'BPS'],
            ['series_key' => 'cadangan_devisa', 'label' => 'Cadangan Devisa', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => 'US$ Miliar', 'default_source' => 'Bank Indonesia'],
            ['series_key' => 'ikk', 'label' => 'Indeks Keyakinan Konsumen (IKK)', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => 'pts', 'default_source' => 'Bank Indonesia'],
            ['series_key' => 'retail_sales', 'label' => 'Penjualan Eceran (IPR YoY)', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'Bank Indonesia'],
            ['series_key' => 'credit_growth', 'label' => 'Pertumbuhan Kredit Perbankan (YoY)', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'Bank Indonesia / OJK'],
            ['series_key' => 'm2_yoy', 'label' => 'Uang Beredar M2 (YoY)', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'Bank Indonesia'],
            ['series_key' => 'current_account', 'label' => 'Transaksi Berjalan (% PDB)', 'region' => 'domestik', 'frequency' => 'quarterly', 'unit' => '% PDB', 'default_source' => 'Bank Indonesia'],
            ['series_key' => 'unemployment_rate', 'label' => 'Pengangguran Terbuka (TPT)', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'BPS'],
            ['series_key' => 'pmi_manufaktur', 'label' => 'PMI Manufaktur Indonesia', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => 'pts', 'default_source' => 'S&P Global'],
            ['series_key' => 'trade_balance', 'label' => 'Neraca Perdagangan', 'region' => 'domestik', 'frequency' => 'monthly', 'unit' => 'US$ Miliar', 'default_source' => 'BPS'],

            ['series_key' => 'effr', 'label' => 'Fed Funds Rate (EFFR)', 'region' => 'global', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'Federal Reserve'],
            ['series_key' => 'us_cpi_yoy', 'label' => 'US CPI (YoY)', 'region' => 'global', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'US BLS'],
            ['series_key' => 'us_unrate', 'label' => 'US Unemployment Rate', 'region' => 'global', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'US BLS'],
            ['series_key' => 'us_gdp_yoy', 'label' => 'US Real GDP (YoY)', 'region' => 'global', 'frequency' => 'quarterly', 'unit' => '%', 'default_source' => 'US BEA'],
            ['series_key' => 'us_nfp', 'label' => 'US Non-Farm Payrolls (NFP)', 'region' => 'global', 'frequency' => 'monthly', 'unit' => 'ribu', 'default_source' => 'US BLS'],
            ['series_key' => 'us_pce_yoy', 'label' => 'US PCE Inflation (YoY)', 'region' => 'global', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'US BEA'],
            ['series_key' => 'us_retail_sales', 'label' => 'US Retail Sales (MoM)', 'region' => 'global', 'frequency' => 'monthly', 'unit' => '%', 'default_source' => 'US Census'],
        ];
    }

    public function index(): Response
    {
        $allSeries = MacroSeries::query()
            ->orderByDesc('as_of_date')
            ->orderByDesc('id')
            ->get();

        $latestByKey = $allSeries->unique('series_key')->keyBy('series_key');

        $manualRows = collect(self::manualCatalog())->map(function (array $item) use ($latestByKey) {
            $rec = $latestByKey->get($item['series_key']);
            return [
                'series_key' => $item['series_key'],
                'label' => $item['label'],
                'region' => $item['region'],
                'frequency' => $item['frequency'],
                'unit' => $rec?->unit ?? $item['unit'],
                'value' => $rec?->value,
                'previous_value' => $rec?->previous_value,
                'period_label' => $rec?->period_label ?? '',
                'as_of_date' => $rec?->as_of_date?->format('Y-m-d') ?? now()->toDateString(),
                'source' => $rec?->source ?? $item['default_source'],
                'status' => $rec?->status ?? 'unavailable',
                'notes' => $rec?->notes ?? '',
            ];
        })->values();

        $dailyRows = $allSeries
            ->where('frequency', 'daily')
            ->unique('series_key')
            ->sortBy('region')
            ->values()
            ->map(fn (MacroSeries $rec) => [
                'series_key' => $rec->series_key,
                'label' => $rec->label,
                'region' => $rec->region,
                'unit' => $rec->unit,
                'value' => $rec->value,
                'previous_value' => $rec->previous_value,
                'as_of_date' => $rec->as_of_date?->format('Y-m-d'),
                'source' => $rec->source,
                'status' => $rec->status,
                'is_optional' => (bool) $rec->is_optional,
                'notes' => $rec->notes,
            ]);

        $calendars = MacroCalendar::query()
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (MacroCalendar $c) => [
                'id' => $c->id,
                'region' => $c->region,
                'event_date' => $c->event_date?->format('Y-m-d'),
                'time_wib' => $c->time_wib,
                'event_name' => $c->event_name,
                'period_label' => $c->period_label,
                'impact' => $c->impact,
                'actual' => $c->actual,
                'forecast' => $c->forecast,
                'previous' => $c->previous,
                'source' => $c->source,
            ]);

        return Inertia::render('Admin/Macro/Index', [
            'manualRows' => $manualRows,
            'dailyRows' => $dailyRows,
            'calendars' => $calendars,
        ]);
    }

    public function upsertSeries(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'series_key' => 'required|string|max:64',
            'label' => 'required|string|max:120',
            'region' => 'required|in:domestik,global',
            'frequency' => 'required|in:daily,weekly,monthly,quarterly',
            'unit' => 'required|string|max:32',
            'period_label' => 'required|string|max:48',
            'as_of_date' => 'required|date',
            'value' => 'nullable|numeric',
            'previous_value' => 'nullable|numeric',
            'source' => 'required|string|max:120',
            'notes' => 'nullable|string|max:255',
        ], [
            'period_label.required' => 'Periode wajib diisi (contoh: Des 2026 atau Q3 2026).',
            'as_of_date.required' => 'Tanggal berlaku data wajib diisi.',
            'source.required' => 'Sumber resmi data wajib diisi (contoh: Bank Indonesia, BPS).',
            'value.numeric' => 'Nilai harus berupa angka.',
        ]);

        $hasValue = $data['value'] !== null && $data['value'] !== '';
        // Bulanan dan kuartalan ditaruh di akhir periodenya, bukan di tanggal rilisnya.
        try {
            [$data['period_label'], $data['as_of_date'], $data['notes']] = Simpanan::rapikan($data['series_key'], $data['frequency'], trim($data['period_label']), date('Y-m-d', strtotime($data['as_of_date'])), $data['notes'] ?? null);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['period_label' => $e->getMessage()]);
        }

        MacroSeries::updateOrCreate(
            [
                'series_key' => $data['series_key'],
                'as_of_date' => $data['as_of_date'],
            ],
            [
                'label' => $data['label'],
                'region' => $data['region'],
                'frequency' => $data['frequency'],
                'unit' => $data['unit'],
                'period_label' => trim($data['period_label']),
                'value' => $hasValue ? (float) $data['value'] : null,
                'previous_value' => (isset($data['previous_value']) && $data['previous_value'] !== null && $data['previous_value'] !== '')
                    ? (float) $data['previous_value']
                    : null,
                'source' => trim($data['source']),
                'status' => $hasValue ? 'manual' : 'unavailable',
                'is_optional' => false,
                'notes' => !empty($data['notes']) ? trim((string) $data['notes']) : null,
                'updated_by' => auth()->id(),
            ]
        );

        return redirect()->back()->with('success', "Data {$data['label']} ({$data['period_label']}) berhasil disimpan.");
    }

    public function syncDaily(): RedirectResponse
    {
        try {
            Artisan::call('macro:sync-daily', ['--history' => 30]);
            return redirect()->back()->with('success', 'Sinkronisasi data makro harian selesai.');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Gagal sinkronisasi harian: ' . $e->getMessage());
        }
    }

    public function storeCalendar(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'region' => 'required|in:domestik,global',
            'event_date' => 'required|date',
            'time_wib' => 'nullable|string|max:16',
            'event_name' => 'required|string|max:160',
            'period_label' => 'nullable|string|max:48',
            'impact' => 'required|in:high,med,low',
            'actual' => 'nullable|string|max:48',
            'forecast' => 'nullable|string|max:48',
            'previous' => 'nullable|string|max:48',
            'source' => 'required|string|max:120',
        ], [
            'event_date.required' => 'Tanggal rilis wajib diisi.',
            'event_name.required' => 'Nama rilis / event wajib diisi.',
            'source.required' => 'Sumber data wajib diisi.',
        ]);

        $data['updated_by'] = auth()->id();
        MacroCalendar::create($data);

        return redirect()->back()->with('success', 'Jadwal Catalyst Calendar berhasil ditambahkan.');
    }

    public function updateCalendar(Request $request, MacroCalendar $calendar): RedirectResponse
    {
        $data = $request->validate([
            'region' => 'required|in:domestik,global',
            'event_date' => 'required|date',
            'time_wib' => 'nullable|string|max:16',
            'event_name' => 'required|string|max:160',
            'period_label' => 'nullable|string|max:48',
            'impact' => 'required|in:high,med,low',
            'actual' => 'nullable|string|max:48',
            'forecast' => 'nullable|string|max:48',
            'previous' => 'nullable|string|max:48',
            'source' => 'required|string|max:120',
        ]);

        $data['updated_by'] = auth()->id();
        $calendar->update($data);

        return redirect()->back()->with('success', 'Catalyst Calendar berhasil diperbarui.');
    }

    public function destroyCalendar(MacroCalendar $calendar): RedirectResponse
    {
        $calendar->delete();
        return redirect()->back()->with('success', 'Item Catalyst Calendar dihapus.');
    }
}
