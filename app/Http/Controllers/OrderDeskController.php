<?php

namespace App\Http\Controllers;

use App\Models\OrderDeskOrder;
use App\Models\OrderDeskPlan;
use App\Services\OrderDeskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderDeskController extends Controller
{
    public function __construct(private OrderDeskService $service)
    {
    }

    public function index(): Response
    {
        $uni = $this->service->loadUni();
        $benchPath = storage_path('app/watchlist_benchmarks.json');
        $benchmarks = file_exists($benchPath)
            ? json_decode(file_get_contents($benchPath), true)
            : ['ihsg' => ['d' => [], 'c' => []], 'lq45' => ['d' => [], 'c' => []]];

        return Inertia::render('Admin/OrderDesk/Index', [
            'uni' => $uni,
            'benchmarks' => $benchmarks,
            'investingIndex' => $this->service->getInvestingIndex(),
            'initialOrders' => OrderDeskOrder::orderByDesc('created_iso')->get()->map(fn ($o) => $this->service->formatOrder($o)),
            'initialConfigs' => [
                'picks' => $this->service->formatConfig($this->service->getOrInitConfig('picks')),
                'invest' => $this->service->formatConfig($this->service->getOrInitConfig('invest')),
            ],
            'initialPlans' => [
                'picks' => OrderDeskPlan::where('pf', 'picks')->orderByDesc('date')->get(),
                'invest' => OrderDeskPlan::where('pf', 'invest')->orderByDesc('date')->get(),
            ],
        ]);
    }

    public function portfolio(string $pf, Request $request): JsonResponse
    {
        if (!in_array($pf, OrderDeskService::VALID_PFS, true)) {
            return response()->json(['message' => 'Portofolio tidak valid.'], 422);
        }
        $asof = $request->query('asof');
        return response()->json($this->service->computePortfolio($pf, $asof));
    }

    public function plans(string $pf, Request $request): JsonResponse
    {
        if (!in_array($pf, OrderDeskService::VALID_PFS, true)) {
            return response()->json(['message' => 'Portofolio tidak valid.'], 422);
        }
        $q = OrderDeskPlan::where('pf', $pf)->orderByDesc('date');
        if ($request->filled('from')) {
            $q->where('date', '>=', $request->query('from'));
        }
        if ($request->filled('to')) {
            $q->where('date', '<=', $request->query('to'));
        }
        $plans = $q->get();
        $orders = OrderDeskOrder::where('pf', $pf)->orderByDesc('created_iso')->get()
            ->map(fn ($o) => $this->service->formatOrder($o));

        return response()->json([
            'pf' => $pf,
            'plans' => $plans,
            'orders' => $orders,
        ]);
    }

    public function seed(string $pf, Request $request): JsonResponse
    {
        if (!in_array($pf, OrderDeskService::VALID_PFS, true)) {
            return response()->json(['message' => 'Portofolio tidak valid.'], 422);
        }
        $cfg = $this->service->getOrInitConfig($pf);
        if ($cfg->seed !== null) {
            return response()->json(['message' => 'Portofolio sudah memiliki basis (seed).'], 409);
        }

        $data = $request->validate([
            'from' => 'required|in:model,kosong',
            'date' => 'required|date',
            'cash' => 'required|numeric|min:0',
            'hold' => 'array',
            'navs' => 'array',
            'start' => 'nullable|date',
        ]);

        $cfg->seed = [
            'from' => $data['from'],
            'date' => $data['date'],
            'cash' => (float) $data['cash'],
            'hold' => $data['hold'] ?? [],
            'navs' => $data['navs'] ?? [],
            'start' => $data['start'] ?? $data['date'],
        ];
        $cfg->save();

        return response()->json([
            'config' => $this->service->formatConfig($cfg),
            'portfolio' => $this->service->computePortfolio($pf),
        ]);
    }

    public function savePlan(string $pf, Request $request): JsonResponse
    {
        if (!in_array($pf, OrderDeskService::VALID_PFS, true)) {
            return response()->json(['message' => 'Portofolio tidak valid.'], 422);
        }
        $cfg = $this->service->getOrInitConfig($pf);
        if ($cfg->seed === null) {
            return response()->json(['message' => 'Portofolio belum dimulai (seed).'], 422);
        }
        $data = $request->validate([
            'date' => 'required|date',
            'items' => 'required|array|min:1',
        ]);
        $key = $pf . '_' . $data['date'];
        $existing = OrderDeskPlan::where('plan_key', $key)->first();
        if ($existing) {
            return response()->json($existing);
        }
        $plan = OrderDeskPlan::create([
            'plan_key' => $key,
            'pf' => $pf,
            'date' => $data['date'],
            'items' => $data['items'],
        ]);
        return response()->json($plan, 201);
    }

    public function listOrders(Request $request): JsonResponse
    {
        $q = OrderDeskOrder::orderByDesc('created_iso');
        if ($request->filled('pf')) $q->where('pf', $request->query('pf'));
        if ($request->filled('status')) $q->where('status', $request->query('status'));
        if ($request->filled('signal')) $q->where('signal', $request->query('signal'));

        return response()->json(
            $q->get()->map(fn ($o) => $this->service->formatOrder($o))
        );
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pf' => 'required|in:picks,invest',
            'side' => 'required|in:B,S',
            's' => 'required|string|max:16',
            'type' => 'required|in:limit,open',
            'px' => 'required|numeric|gt:0',
            'lot' => 'required|integer|min:1',
            'sl' => 'nullable|numeric|gt:0',
            'tp' => 'nullable|numeric|gt:0',
            'date' => 'required|date',
            'signal' => 'required|date',
            'src' => 'required|string|max:64|not_in:mcp:picks',
            'note' => 'nullable|string|max:120',
        ]);

        $sym = strtoupper(trim($data['s']));
        $uni = $this->service->loadUni();
        if (empty($uni['e'][$sym])) {
            return response()->json(['message' => "Kode saham {$sym} tidak ditemukan di universe."], 422);
        }

        $port = $this->service->computePortfolio($data['pf']);
        $buyFee = $port['buyFee'] / 100.0;
        if ($data['side'] === 'B') {
            $needed = $data['lot'] * 100 * $data['px'] * (1 + $buyFee);
            if ($needed > $port['freeCash'] + 1) {
                return response()->json([
                    'message' => 'Total beli melebihi kas bebas (' . number_format($port['freeCash'], 0, ',', '.') . ').',
                ], 422);
            }
        } else {
            $held = collect($port['holdings'])->firstWhere('s', $sym);
            $heldLot = $held ? (int) $held['lot'] : 0;
            $pendingSell = (int) ($port['pendingSellLots'][$sym] ?? 0);
            $avail = $heldLot - $pendingSell;
            if ($data['lot'] > $avail) {
                return response()->json([
                    'message' => "Lot jual ({$data['lot']}) melebihi lot tersedia ({$avail}).",
                ], 422);
            }
        }

        $id = base_convert((string) ((int) (microtime(true) * 1000)), 10, 36) . substr(bin2hex(random_bytes(3)), 0, 4);
        $autoMatch = $request->boolean('match_immediately', true);

        $order = OrderDeskOrder::create([
            'id' => $id,
            'pf' => $data['pf'],
            'side' => $data['side'],
            's' => $sym,
            'type' => $data['type'],
            'px' => $data['px'],
            'lot' => $data['lot'],
            'sl' => $data['sl'] ?? null,
            'tp' => $data['tp'] ?? null,
            'date' => $data['date'],
            'signal' => $data['signal'],
            'src' => $data['src'],
            'note' => $data['note'] ?? null,
            'status' => $autoMatch ? 'isi' : 'antre',
            'fill_px' => $autoMatch ? (float) $data['px'] : null,
            'fill_lot' => $autoMatch ? (int) $data['lot'] : null,
            'fill_date' => $autoMatch ? $data['date'] : null,
            'created_iso' => now('Asia/Jakarta')->toIso8601String(),
        ]);

        return response()->json($this->service->formatOrder($order), 201);
    }

    public function updateOrder(string $id, Request $request): JsonResponse
    {
        $order = OrderDeskOrder::findOrFail($id);
        abort_if($order->src === 'mcp:picks' && $request->input('action') !== 'cancel', 403, 'Gunakan konektor Picks untuk order Baskara.');
        $data = $request->validate([
            'action' => 'required|in:fill,cancel,reopen',
            'fillPx' => 'nullable|numeric|gt:0',
            'fillLot' => 'nullable|integer|min:1',
            'fillDate' => 'nullable|date',
        ]);

        if ($data['action'] === 'fill') {
            if ($order->status !== 'antre') {
                return response()->json(['message' => 'Hanya order antre yang dapat ditandai terisi.'], 422);
            }
            $fillLot = (int) ($data['fillLot'] ?? $order->lot);
            if ($fillLot < 1 || $fillLot > $order->lot) {
                return response()->json(['message' => 'Lot terisi harus di antara 1 dan lot order.'], 422);
            }
            $order->status = 'isi';
            $order->fill_px = (float) ($data['fillPx'] ?? $order->px);
            $order->fill_lot = $fillLot;
            $order->fill_date = $data['fillDate'] ?? $order->date;
        } elseif ($data['action'] === 'cancel') {
            if ($order->status !== 'antre') {
                return response()->json(['message' => 'Hanya order antre yang dapat dibatalkan.'], 422);
            }
            $order->status = 'batal';
        } elseif ($data['action'] === 'reopen') {
            $order->status = 'antre';
            $order->fill_px = null;
            $order->fill_lot = null;
            $order->fill_date = null;
        }
        $order->save();

        return response()->json($this->service->formatOrder($order));
    }

    public function updateConfig(string $pf, Request $request): JsonResponse
    {
        if (!in_array($pf, OrderDeskService::VALID_PFS, true)) {
            return response()->json(['message' => 'Portofolio tidak valid.'], 422);
        }
        $cfg = $this->service->getOrInitConfig($pf);
        $data = $request->validate([
            'modal' => 'required|numeric|gt:0',
            'buyFee' => 'required|numeric|min:0|max:5',
            'sellFee' => 'required|numeric|min:0|max:5',
            'cap' => 'required|numeric|gt:0|max:100',
        ]);
        $cfg->modal = $data['modal'];
        $cfg->buy_fee = $data['buyFee'];
        $cfg->sell_fee = $data['sellFee'];
        $cfg->cap = $data['cap'];
        $cfg->save();

        return response()->json($this->service->formatConfig($cfg));
    }
}

