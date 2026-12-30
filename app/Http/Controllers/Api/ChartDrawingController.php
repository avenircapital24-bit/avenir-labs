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
        'long', 'short', 'avwap', 'frvp', 'daterange', 'highlighter', 'marker',
        'markup', 'markdown', 'markleft', 'markright', 'rotrect', 'circle', 'path', 'polyline',
    ];

    /**
     * Indikator di dialog Indikator menu Technical beserta batas parameternya. Harus sama dengan IND_DEFS di mesin Terminal
     * dan TARGET_IDS di avenir-indicators.js; tests/js/indikator-lanjut.test.mjs membandingkan ketiganya. Yang ditambahkan sejak
     * hma berasal dari resources/js/terminal/grafik/indikator-lanjut.mjs.
     *
     * @var array<string, array<string, array{min:int|float,max:int|float,int:bool}>>
     */
    private const IND_SPECS = [
        'ma' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'ema' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'wma' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'macross' => [
            'f' => ['min' => 2, 'max' => 200, 'int' => true],
            's' => ['min' => 3, 'max' => 500, 'int' => true],
        ],
        'vwap' => ['a' => ['min' => 1, 'max' => 4, 'int' => true]],
        'bb' => [
            'n' => ['min' => 2, 'max' => 500, 'int' => true],
            'k' => ['min' => 0.5, 'max' => 5, 'int' => false],
        ],
        'keltner' => [
            'n' => ['min' => 2, 'max' => 500, 'int' => true],
            'k' => ['min' => 0.5, 'max' => 10, 'int' => false],
        ],
        'donch' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'ichi' => [
            't' => ['min' => 2, 'max' => 100, 'int' => true],
            'k' => ['min' => 2, 'max' => 200, 'int' => true],
            'b' => ['min' => 2, 'max' => 400, 'int' => true],
            'g' => ['min' => 1, 'max' => 100, 'int' => true],
        ],
        'supert' => [
            'n' => ['min' => 2, 'max' => 100, 'int' => true],
            'k' => ['min' => 0.5, 'max' => 20, 'int' => false],
        ],
        'psar' => [
            'st' => ['min' => 0.001, 'max' => 0.2, 'int' => false],
            'mx' => ['min' => 0.01, 'max' => 1, 'int' => false],
        ],
        'adx' => ['n' => ['min' => 2, 'max' => 100, 'int' => true]],
        'pivot' => [],
        'zigzag' => ['pct' => ['min' => 0, 'max' => 50, 'int' => false]],
        'pola' => ['pct' => ['min' => 0, 'max' => 50, 'int' => false]],
        'rsi' => ['n' => ['min' => 2, 'max' => 100, 'int' => true]],
        'macd' => [
            'f' => ['min' => 2, 'max' => 100, 'int' => true],
            's' => ['min' => 3, 'max' => 200, 'int' => true],
            'g' => ['min' => 2, 'max' => 100, 'int' => true],
        ],
        'stoch' => [
            'n' => ['min' => 2, 'max' => 100, 'int' => true],
            'd' => ['min' => 1, 'max' => 20, 'int' => true],
        ],
        'stochrsi' => ['n' => ['min' => 2, 'max' => 100, 'int' => true]],
        'wr' => ['n' => ['min' => 2, 'max' => 100, 'int' => true]],
        'cci' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
        'mom' => ['n' => ['min' => 1, 'max' => 200, 'int' => true]],
        'roc' => ['n' => ['min' => 1, 'max' => 200, 'int' => true]],
        'vol' => [],
        'value' => [],
        'obv' => [],
        'ad' => [],
        'atr' => [
            'n' => ['min' => 2, 'max' => 100, 'int' => true],
            'm' => ['min' => 0, 'max' => 1, 'int' => true],
        ],
        'sdev' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
        'hma' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'dema' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'tema' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'vwma' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'smma' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'lsma' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'kama' => ['n' => ['min' => 2, 'max' => 500, 'int' => true]],
        'env' => [
            'n' => ['min' => 2, 'max' => 500, 'int' => true],
            'k' => ['min' => 0.1, 'max' => 50, 'int' => false],
        ],
        'gator' => [],
        'fraktal' => ['n' => ['min' => 2, 'max' => 20, 'int' => true]],
        'vortex' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
        'aroon' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
        'uo' => [
            'a' => ['min' => 1, 'max' => 100, 'int' => true],
            'b' => ['min' => 2, 'max' => 200, 'int' => true],
            'd' => ['min' => 3, 'max' => 400, 'int' => true],
        ],
        'trix' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
        'tsi' => [
            'a' => ['min' => 2, 'max' => 200, 'int' => true],
            'b' => ['min' => 2, 'max' => 100, 'int' => true],
            'g' => ['min' => 1, 'max' => 100, 'int' => true],
        ],
        'cmo' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
        'ao' => [],
        'cmf' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
        'mfi' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
        'chosc' => [
            'f' => ['min' => 1, 'max' => 100, 'int' => true],
            's' => ['min' => 2, 'max' => 200, 'int' => true],
        ],
        'pvt' => [],
        'netvol' => [],
        'volosc' => [
            'f' => ['min' => 1, 'max' => 100, 'int' => true],
            's' => ['min' => 2, 'max' => 200, 'int' => true],
        ],
        'vpvr' => [
            'n' => ['min' => 10, 'max' => 100, 'int' => true],
            'k' => ['min' => 10, 'max' => 60, 'int' => true],
        ],
        'netasing' => [],
        'fflow' => [],
        'fflowu' => [],
        'porsiasing' => ['n' => ['min' => 1, 'max' => 200, 'int' => true]],
        'frek' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
        'pertrans' => [],
        'bbpersen' => [
            'n' => ['min' => 2, 'max' => 500, 'int' => true],
            'k' => ['min' => 0.5, 'max' => 5, 'int' => false],
        ],
        'bblebar' => [
            'n' => ['min' => 2, 'max' => 500, 'int' => true],
            'k' => ['min' => 0.5, 'max' => 5, 'int' => false],
        ],
        'hv' => ['n' => ['min' => 2, 'max' => 400, 'int' => true]],
        'chop' => ['n' => ['min' => 2, 'max' => 200, 'int' => true]],
    ];

    /** Baris set indikator milik akun. Tanda ini tidak bisa menjadi kode saham, lihat normalizeSymbol(). */
    private const AKUN = '*';

    /** Baris favorit milik akun: alat gambar, jenis grafik, dan indikator. Kolom indicators-nya selalu kosong, jadi tidak terbaca sebagai set indikator. */
    private const FAVORIT = '+';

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
            'drawings.*.w' => ['nullable', 'integer', 'between:1,6'],
            'drawings.*.lock' => ['nullable', 'boolean'],
            'drawings.*.hide' => ['nullable', 'boolean'],
            // panel indikator tempat gambarnya, misalnya `rsi` atau `rsi#1` untuk RSI kedua; tanpa ini gambarnya di panel harga
            'drawings.*.panel' => ['nullable', 'string', 'regex:/^[a-z]{2,12}(#[1-9]\d?)?$/D'],
            'drawings.*.pts' => ['required', 'array', 'min:1', 'max:400'],
            'drawings.*.pts.*.t' => ['required', 'string', 'date_format:Y-m-d'],
            'drawings.*.pts.*.o' => ['required', 'numeric', 'between:-100000,100000'],
            'drawings.*.pts.*.p' => ['required', 'numeric', 'between:-1000000000000000,1000000000000000'],
        ];

        $hasIndicatorsKey = array_key_exists('indicators', $request->all());
        if ($hasIndicatorsKey && $request->input('indicators') !== null) {
            $rules += $this->indicatorRules();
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
            if (!empty($item['w'])) {
                $entry['w'] = (int) $item['w'];
            }
            if (!empty($item['panel'])) {
                $entry['panel'] = $item['panel'];
            }
            foreach (['lock', 'hide'] as $tanda) {
                if (!empty($item[$tanda])) {
                    $entry[$tanda] = true;
                }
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

        // Set akun yang masih diambil dari emiten terakhir dikunci dulu, supaya menggambar di emiten lain tidak menggantinya.
        if (!$hasIndicatorsKey) {
            $this->kunciIndikatorAkun($userId);
        }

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

    /** Set indikator grafik Technical milik akun, sama untuk semua emiten. `null` berarti belum pernah diatur. */
    public function showIndicators(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'indicators' => $this->indikatorAkun($request->user()->id),
        ]);
    }

    public function updateIndicators(Request $request): JsonResponse
    {
        abort_if(strlen((string) $request->getContent()) > 65536, 413, 'Data indikator terlalu besar.');

        $data = $request->validate(['indicators' => ['required', 'array']] + $this->indicatorRules());
        $row = ChartDrawing::updateOrCreate(
            ['user_id' => $request->user()->id, 'symbol' => self::AKUN],
            ['drawings' => [], 'indicators' => ['v' => 1, 'items' => $this->sanitizeIndicators($data['indicators']['items'])]]
        );

        return response()->json(['success' => true, 'indicators' => $row->indicators]);
    }

    public function showFavorites(Request $request): JsonResponse
    {
        $row = ChartDrawing::where('user_id', $request->user()->id)->where('symbol', self::FAVORIT)->first();

        return response()->json(['success' => true, 'favorit' => $row?->drawings]);
    }

    public function updateFavorites(Request $request): JsonResponse
    {
        abort_if(strlen((string) $request->getContent()) > 16384, 413, 'Data favorit terlalu besar.');

        $aturan = ['favorit' => ['required', 'array:alat,jenis,indikator']];
        foreach (['alat', 'jenis', 'indikator'] as $k) {
            $aturan["favorit.{$k}"] = ['present', 'array', 'max:100'];
            $aturan["favorit.{$k}.*"] = ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,20}$/D'];
        }
        $isi = $request->validate($aturan)['favorit'];
        $isi = array_map(fn ($k) => array_values(array_unique($isi[$k])), ['alat' => 'alat', 'jenis' => 'jenis', 'indikator' => 'indikator']);
        ChartDrawing::updateOrCreate(['user_id' => $request->user()->id, 'symbol' => self::FAVORIT], ['drawings' => $isi, 'indicators' => null]);

        return response()->json(['success' => true, 'favorit' => $isi]);
    }

    /** Akun yang belum punya set sendiri memakai simpanan emiten yang terakhir disimpan. Simpanan per emiten itu tidak diubah. */
    private function indikatorAkun(string $userId): ?array
    {
        $milik = ChartDrawing::where('user_id', $userId)->whereNotNull('indicators');

        return ((clone $milik)->where('symbol', self::AKUN)->first()
            ?? $milik->orderByDesc('updated_at')->orderByDesc('id')->first())?->indicators;
    }

    private function kunciIndikatorAkun(string $userId): void
    {
        $lama = $this->indikatorAkun($userId);
        if ($lama !== null) {
            ChartDrawing::createOrFirst(
                ['user_id' => $userId, 'symbol' => self::AKUN],
                ['drawings' => [], 'indicators' => $lama]
            );
        }
    }

    /** @return array<string, array<int, mixed>> */
    private function indicatorRules(): array
    {
        return [
            'indicators' => ['array'],
            'indicators.v' => ['required', 'integer', 'in:1'],
            'indicators.items' => ['present', 'array', 'max:20'],
            'indicators.items.*.id' => ['required', 'string', Rule::in(array_keys(self::IND_SPECS))],
            'indicators.items.*.on' => ['required', 'boolean'],
            'indicators.items.*.params' => ['present', 'array'],
            'indicators.items.*.color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'indicators.items.*.w' => ['nullable', 'numeric', 'between:1,6'],
        ];
    }

    /**
     * Validasi ketat dan sanitasi parameter untuk setiap item indikator.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array{id:string,params:array<string,int|float>,on:bool,color?:string,w?:float}>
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

            if (in_array($id, ['macd', 'macross'], true) && $cleanParams['s'] <= $cleanParams['f']) {
                throw ValidationException::withMessages([
                    "indicators.items.{$idx}.params.s" => 'Parameter Lambat (s) harus lebih besar dari Cepat (f).',
                ]);
            }

            $entry = [
                'id' => $id,
                'params' => $cleanParams,
                'on' => (bool) $item['on'],
            ];
            if (!empty($item['color'])) {
                $entry['color'] = $item['color'];
            }
            if (!empty($item['w'])) {
                $entry['w'] = (float) $item['w'];
            }
            $clean[] = $entry;
        }

        return $clean;
    }
}
