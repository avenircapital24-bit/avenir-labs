<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChartDrawing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChartDrawingController extends Controller
{
    private const TYPES = [
        'trend', 'ray', 'arrow', 'hline', 'hray', 'vline',
        'channel', 'pitch', 'rect', 'range', 'ellipse', 'tri',
        'fib', 'fibext', 'brush', 'text', 'measure',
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
            'updated_at' => $row?->updated_at?->toIso8601String(),
        ]);
    }

    public function update(Request $request, string $symbol): JsonResponse
    {
        $sym = $this->normalizeSymbol($symbol);
        abort_if(strlen((string) $request->getContent()) > 512000, 413, 'Data gambar terlalu besar.');

        $data = $request->validate([
            'drawings' => ['present', 'array', 'max:100'],
            'drawings.*.type' => ['required', 'string', Rule::in(self::TYPES)],
            'drawings.*.color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'drawings.*.text' => ['nullable', 'string', 'max:200'],
            'drawings.*.pts' => ['required', 'array', 'min:1', 'max:400'],
            'drawings.*.pts.*.t' => ['required', 'string', 'date_format:Y-m-d'],
            'drawings.*.pts.*.o' => ['required', 'numeric', 'between:-100000,100000'],
            'drawings.*.pts.*.p' => ['required', 'numeric', 'between:-1000000000,1000000000'],
        ]);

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

        $userId = $request->user()->id;

        if ($clean === []) {
            ChartDrawing::where('user_id', $userId)
                ->where('symbol', $sym)
                ->delete();

            return response()->json([
                'success' => true,
                'symbol' => $sym,
                'count' => 0,
                'updated_at' => null,
            ]);
        }

        $row = ChartDrawing::updateOrCreate(
            ['user_id' => $userId, 'symbol' => $sym],
            ['drawings' => array_values($clean)]
        );

        return response()->json([
            'success' => true,
            'symbol' => $sym,
            'count' => count($clean),
            'updated_at' => $row->updated_at?->toIso8601String(),
        ]);
    }
}
