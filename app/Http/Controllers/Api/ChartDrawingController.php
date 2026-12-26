<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChartDrawing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChartDrawingController extends Controller
{
    private const TYPES = [
        'trend', 'ray', 'arrow', 'hline', 'hray', 'vline',
        'channel', 'pitch', 'rect', 'range', 'ellipse', 'tri',
        'fib', 'fibext', 'brush', 'text', 'measure',
    ];

    /**
     * Whitelist 8 indikator fase 1 beserta batas parameter valid.
     *
     * @var array<string, array<string, array{min:int|float,max:int|float,int:bool}>>
     */
    private const IND_SPECS = [
        'ma' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'ema' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'bb' => [
            'n' => ['min' => 2, 'max' => 500, 'int' => true],
            'k' => ['min' => 0.5, 'max' => 5, 'int' => false],
        ],
        'rsi' => ['n' => ['min' => 2, 'max' => 100, 'int' => true]],
        'vol' => [],
        'macd' => [
            'f' => ['min' => 2, 'max' => 100, 'int' => true],
            's' => ['min' => 3, 'max' => 200, 'int' => true],
            'g' => ['min' => 2, 'max' => 100, 'int' => true],
        ],
        'stoch' => [
            'n' => ['min' => 2, 'max' => 100, 'int' => true],
            'd' => ['min' => 1, 'max' => 20, 'int' => true],
        ],
        'donch' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
    ];

    private function normalizeSymbol(string $symbol): string
    {
        $sym = strtoupper(trim($symbol));
        abort_unless(preg_match('/^[A-Z0-9.\-]{1,20}$/', $sym) === 1, 422, 'Kode saham tidak valid.');

        return $sym;
    }

    public function show(Request $request, string $symbol): JsonResponse
    {
        $sym = $this->normalizeSymbol($symbol);
        $row = ChartDrawing::where('user_id', $request->user()->id)
            ->where('symbol', $sym)
            ->first();

        return response()->json([
            'success' => true,
            'symbol' => $sym,
            'drawings' => $row?->drawings ?? [],
            'indicators' => $row?->indicators,
            'updated_at' => $row?->updated_at?->toIso8601String(),
        ]);
    }

    public function update(Request $request, string $symbol): JsonResponse
    {
        $sym = $this->normalizeSymbol($symbol);
        abort_if(strlen((string) $request->getContent()) > 512000, 413, 'Data gambar terlalu besar.');

        $rules = [
            'drawings' => ['present', 'array', 'max:100'],
            'drawings.*.type' => ['required', 'string', Rule::in(self::TYPES)],
            'drawings.*.color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'drawings.*.text' => ['nullable', 'string', 'max:200'],
            'drawings.*.pts' => ['required', 'array', 'min:1', 'max:400'],
            'drawings.*.pts.*.t' => ['required', 'string', 'date_format:Y-m-d'],
            'drawings.*.pts.*.o' => ['required', 'numeric', 'between:-100000,100000'],
            'drawings.*.pts.*.p' => ['required', 'numeric', 'between:-1000000000,1000000000'],
        ];

        $hasIndicatorsKey = array_key_exists('indicators', $request->all());
        if ($hasIndicatorsKey && $request->input('indicators') !== null) {
            $rules['indicators'] = ['array'];
            $rules['indicators.v'] = ['required', 'integer', 'in:1'];
            $rules['indicators.items'] = ['present', 'array', 'max:20'];
            $rules['indicators.items.*.id'] = ['required', 'string', Rule::in(array_keys(self::IND_SPECS))];
            $rules['indicators.items.*.on'] = ['required', 'boolean'];
            $rules['indicators.items.*.params'] = ['present', 'array'];
        }

        $data = $request->validate($rules);

        $clean = [];
        foreach ($data['drawings'] as $item) {
            $entry = [
                'type' => $item['type'],
                'pts' => array_map(static fn (array $pt): array => [
                    't' => $pt['t'],
                    'o' => (float) $pt['o'],
                    'p' => (float) $pt['p'],
                ], array_values($item['pts'])),
            ];

            if (!empty($item['color'])) {
                $entry['color'] = $item['color'];
            }
            if ($item['type'] === 'text') {
                $trimmedText = isset($item['text']) ? trim((string) $item['text']) : '';
                if ($trimmedText === '') {
                    continue;
                }
                $entry['text'] = $trimmedText;
            } elseif (isset($item['text']) && $item['text'] !== null && trim((string) $item['text']) !== '') {
                $entry['text'] = (string) $item['text'];
            }

            $clean[] = $entry;
        }

        $cleanIndicators = null;
        if ($hasIndicatorsKey && $request->input('indicators') !== null) {
            $cleanIndicators = [
                'v' => 1,
                'items' => $this->sanitizeIndicators($data['indicators']['items']),
            ];
        }

        $userId = $request->user()->id;
        $existing = ChartDrawing::where('user_id', $userId)
            ->where('symbol', $sym)
            ->first();

        $effectiveIndicators = $hasIndicatorsKey ? $cleanIndicators : $existing?->indicators;

        if ($clean === [] && $effectiveIndicators === null) {
            if ($existing) {
                $existing->delete();
            }

            return response()->json([
                'success' => true,
                'symbol' => $sym,
                'count' => 0,
                'updated_at' => null,
            ]);
        }

        $row = ChartDrawing::updateOrCreate(
            ['user_id' => $userId, 'symbol' => $sym],
            [
                'drawings' => array_values($clean),
                'indicators' => $effectiveIndicators,
            ]
        );

        return response()->json([
            'success' => true,
            'symbol' => $sym,
            'count' => count($clean),
            'indicators' => $row->indicators,
            'updated_at' => $row->updated_at?->toIso8601String(),
        ]);
    }

    /**
     * Validasi ketat dan sanitasi parameter untuk setiap item indikator.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array{id:string,params:array<string,int|float>,on:bool}>
     */
    private function sanitizeIndicators(array $items): array
    {
        $clean = [];
        foreach (array_values($items) as $idx => $item) {
            $id = (string) $item['id'];
            $specMap = self::IND_SPECS[$id];
            $rawParams = $item['params'];

            if (!is_array($rawParams)) {
                throw ValidationException::withMessages([
                    "indicators.items.{$idx}.params" => "Parameter indikator {$id} tidak valid.",
                ]);
            }

            foreach (array_keys($rawParams) as $key) {
                if (!array_key_exists((string) $key, $specMap)) {
                    throw ValidationException::withMessages([
                        "indicators.items.{$idx}.params.{$key}" => "Parameter {$key} tidak dikenal untuk indikator {$id}.",
                    ]);
                }
            }

            $cleanParams = [];
            foreach ($specMap as $paramKey => $rule) {
                if (!array_key_exists($paramKey, $rawParams)) {
                    throw ValidationException::withMessages([
                        "indicators.items.{$idx}.params.{$paramKey}" => "Parameter {$paramKey} wajib diisi untuk indikator {$id}.",
                    ]);
                }

                $rawVal = $rawParams[$paramKey];
                if (is_bool($rawVal) || is_array($rawVal) || is_object($rawVal) || !is_numeric($rawVal)) {
                    throw ValidationException::withMessages([
                        "indicators.items.{$idx}.params.{$paramKey}" => "Parameter {$paramKey} harus berupa angka.",
                    ]);
                }

                $num = (float) $rawVal;
                if (!is_finite($num)) {
                    throw ValidationException::withMessages([
                        "indicators.items.{$idx}.params.{$paramKey}" => "Parameter {$paramKey} tidak valid.",
                    ]);
                }

                if ($rule['int']) {
                    if (floor($num) !== $num) {
                        throw ValidationException::withMessages([
                            "indicators.items.{$idx}.params.{$paramKey}" => "Parameter {$paramKey} harus berupa bilangan bulat.",
                        ]);
                    }
                    $num = (int) $num;
                } else {
                    $num = round($num, 4);
                }

                if ($num < $rule['min'] || $num > $rule['max']) {
                    throw ValidationException::withMessages([
                        "indicators.items.{$idx}.params.{$paramKey}" => "Parameter {$paramKey} harus berada di antara {$rule['min']} dan {$rule['max']}.",
                    ]);
                }

                $cleanParams[$paramKey] = $num;
            }

            if ($id === 'macd' && $cleanParams['s'] <= $cleanParams['f']) {
                throw ValidationException::withMessages([
                    "indicators.items.{$idx}.params.s" => 'Parameter Lambat (s) pada MACD harus lebih besar dari Cepat (f).',
                ]);
            }

            $clean[] = [
                'id' => $id,
                'params' => $cleanParams,
                'on' => (bool) $item['on'],
            ];
        }

        return $clean;
    }
}
