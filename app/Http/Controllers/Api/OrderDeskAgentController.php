<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AvenirPicksAgent\PicksAgentService;
use App\Services\OrderDeskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderDeskAgentController extends Controller
{
    public function __construct(
        private PicksAgentService $agentService,
        private OrderDeskService $orderDeskService
    ) {
    }

    private function authorizeAgent(Request $request, ?string $portfolioId = null): ?JsonResponse
    {
        $expected = (string)(config('services.order_desk_agent.token') ?: env('ORDER_DESK_AGENT_TOKEN', ''));
        $provided = $request->bearerToken() ?: $request->header('X-AGENT-TOKEN');

        if ($expected === '' || !$provided || !hash_equals($expected, (string)$provided)) {
            return response()->json(['message' => 'Unauthorized: token Order Desk Agent tidak valid.'], 401);
        }

        if ($portfolioId !== null && !in_array($portfolioId, PicksAgentService::ALLOWED_PORTFOLIOS, true)) {
            return response()->json(['message' => 'Forbidden: portofolio di luar cakupan agent.'], 403);
        }

        return null;
    }

    public function showPortfolio(string $id, Request $request): JsonResponse
    {
        if ($err = $this->authorizeAgent($request, $id)) {
            return $err;
        }

        $state = $this->agentService->getOrInitPortfolio($id);
        $rules = $this->agentService->getActiveRules();

        return response()->json([
            'portfolioId' => $state->portfolio_id,
            'status' => $state->status,
            'cash' => (float)$state->cash,
            'freeCash' => (float)$state->cash,
            'nav' => (float)$state->nav,
            'peakNav' => (float)$state->peak_nav,
            'rulesVersion' => $rules['version'],
            'rules' => $rules,
        ]);
    }

    public function listPositions(string $id, Request $request): JsonResponse
    {
        if ($err = $this->authorizeAgent($request, $id)) {
            return $err;
        }

        $positions = DB::table('agent_positions')
            ->where('portfolio_id', $id)
            ->where('status', 'OPEN')
            ->orderBy('entry_date')
            ->get();

        return response()->json(['portfolioId' => $id, 'positions' => $positions]);
    }

    public function storeProposal(string $id, Request $request): JsonResponse
    {
        if ($err = $this->authorizeAgent($request, $id)) {
            return $err;
        }

        $state = $this->agentService->getOrInitPortfolio($id);
        if ($state->status === 'PAUSED') {
            return response()->json(['message' => 'Portofolio sedang PAUSED.'], 423);
        }

        $idempotencyKey = trim((string)($request->header('Idempotency-Key') ?: $request->input('idempotencyKey', '')));
        if ($idempotencyKey === '') {
            return response()->json(['message' => 'Header Idempotency-Key wajib diisi.'], 422);
        }

        if ($existing = DB::table('agent_plan')->where('idempotency_key', $idempotencyKey)->first()) {
            return response()->json([
                'proposalId' => $existing->proposal_id,
                'status' => $existing->status,
                'duplicate' => true,
            ], 409);
        }

        $data = $request->validate([
            'execDate' => 'required|date',
            'symbol' => 'required|string|max:16',
            'side' => 'required|in:BUY,SELL',
            'orderType' => 'nullable|string|max:16',
            'lots' => 'required|integer|min:1',
            'refPrice' => 'required|numeric|gt:0',
            'stopLoss' => 'nullable|numeric|gt:0',
            'takeProfit' => 'nullable|numeric|gt:0',
            'model' => 'nullable|in:BREAKOUT,CONSENSUS,BOTH',
            'source' => 'nullable|string|max:24',
            'rulesVersion' => 'nullable|string|max:64',
            'note' => 'nullable|string|max:255',
        ]);

        if (!$this->orderDeskService->isValidBeiTick((float)$data['refPrice'])) {
            return response()->json(['message' => 'Harga referensi tidak sesuai fraksi harga BEI.'], 422);
        }

        $rules = $this->agentService->getActiveRules();
        $buyFee = 1 + ((float)($rules['fees']['buyPct'] ?? 0.15) / 100);
        $orderValue = $data['lots'] * 100 * (float)$data['refPrice'] * $buyFee;

        if ($data['side'] === 'BUY') {
            if ($orderValue > (float)$state->cash) {
                return response()->json(['message' => 'Kas bebas tidak mencukupi.'], 422);
            }
            $maxAllowed = (float)$state->nav * (((float)($rules['maxPositionPctNav'] ?? 12)) / 100);
            if ($orderValue > $maxAllowed) {
                return response()->json(['message' => 'Bobot order melebihi batas 12% NAV.'], 422);
            }
        }

        $proposalId = 'prp_' . Str::ulid();
        DB::table('agent_plan')->insert([
            'proposal_id' => $proposalId,
            'idempotency_key' => $idempotencyKey,
            'portfolio_id' => $id,
            'trade_date' => now()->toDateString(),
            'exec_date' => $data['execDate'],
            'symbol' => strtoupper(trim($data['symbol'])),
            'action' => $data['side'],
            'order_type' => $data['orderType'] ?? 'OPEN',
            'model' => $data['model'] ?? 'BOTH',
            'status' => 'PROPOSED',
            'source' => $data['source'] ?? 'AGENT',
            'rules_version' => $data['rulesVersion'] ?? $rules['version'],
            'lot' => $data['lots'],
            'ref_price' => $data['refPrice'],
            'sl' => $data['stopLoss'] ?? null,
            'tp1' => $data['takeProfit'] ?? null,
            'reason' => $data['note'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'proposalId' => $proposalId,
            'status' => 'PROPOSED',
        ], 201);
    }

    public function executeProposal(string $pid, Request $request): JsonResponse
    {
        if ($err = $this->authorizeAgent($request)) {
            return $err;
        }

        $data = $request->validate([
            'fillPrice' => 'nullable|numeric|gt:0',
            'stopLoss' => 'nullable|numeric|gt:0',
            'takeProfit' => 'nullable|numeric|gt:0',
        ]);

        return DB::transaction(function () use ($pid, $data) {
            $proposal = DB::table('agent_plan')->where('proposal_id', $pid)->lockForUpdate()->first();
            if (!$proposal) {
                return response()->json(['message' => 'Proposal tidak ditemukan.'], 404);
            }
            if ($proposal->status === 'FILLED') {
                return response()->json(['message' => 'Proposal sudah FILLED dan tidak dapat dieksekusi ulang.'], 409);
            }
            if ($proposal->status !== 'PROPOSED') {
                return response()->json(['message' => "Status proposal ({$proposal->status}) tidak valid untuk eksekusi."], 422);
            }

            $state = DB::table('agent_portfolio_states')->where('portfolio_id', $proposal->portfolio_id)->lockForUpdate()->first();
            $rules = $this->agentService->getActiveRules();
            $fillPrice = (float)($data['fillPrice'] ?? $proposal->ref_price);
            $qty = (int)$proposal->lot * 100;
            $feePct = $proposal->action === 'BUY'
                ? ((float)($rules['fees']['buyPct'] ?? 0.15) / 100)
                : ((float)($rules['fees']['sellPct'] ?? 0.25) / 100);
            $gross = $qty * $fillPrice;
            $fee = $gross * $feePct;

            if ($proposal->action === 'BUY') {
                $totalCost = $gross + $fee;
                if ($totalCost > (float)$state->cash) {
                    return response()->json(['message' => 'Kas bebas tidak mencukupi saat eksekusi.'], 422);
                }

                DB::table('agent_portfolio_states')->where('id', $state->id)->update([
                    'cash' => (float)$state->cash - $totalCost,
                    'updated_at' => now(),
                ]);

                DB::table('agent_positions')->insert([
                    'portfolio_id' => $proposal->portfolio_id,
                    'symbol' => $proposal->symbol,
                    'qty' => $qty,
                    'avg_cost' => round($totalCost / $qty, 2),
                    'entry_date' => $proposal->exec_date,
                    'entry_price' => $fillPrice,
                    'sl' => $data['stopLoss'] ?? $proposal->sl,
                    'tp1' => $data['takeProfit'] ?? $proposal->tp1,
                    'tp_hit' => false,
                    'peak_close' => $fillPrice,
                    'cycle_id' => 'cyc_' . Str::ulid(),
                    'model' => $proposal->model,
                    'status' => 'OPEN',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('agent_plan')->where('id', $proposal->id)->update([
                'status' => 'FILLED',
                'fill_price' => $fillPrice,
                'sl' => $data['stopLoss'] ?? $proposal->sl,
                'tp1' => $data['takeProfit'] ?? $proposal->tp1,
                'updated_at' => now(),
            ]);

            return response()->json([
                'proposalId' => $proposal->proposal_id,
                'status' => 'FILLED',
                'fillPrice' => $fillPrice,
            ]);
        });
    }

    public function updatePosition(int $posId, Request $request): JsonResponse
    {
        if ($err = $this->authorizeAgent($request)) {
            return $err;
        }

        $pos = DB::table('agent_positions')->where('id', $posId)->first();
        if (!$pos) {
            return response()->json(['message' => 'Posisi tidak ditemukan.'], 404);
        }

        $data = $request->validate([
            'sl' => 'nullable|numeric|gt:0',
            'tp1' => 'nullable|numeric|gt:0',
            'tp_hit' => 'nullable|boolean',
            'peak_close' => 'nullable|numeric|gt:0',
        ]);

        DB::table('agent_positions')->where('id', $posId)->update(array_merge($data, ['updated_at' => now()]));

        return response()->json(['status' => 'updated', 'position' => DB::table('agent_positions')->where('id', $posId)->first()]);
    }

    public function storeOrder(string $id, Request $request): JsonResponse
    {
        if ($err = $this->authorizeAgent($request, $id)) {
            return $err;
        }

        $data = $request->validate([
            'positionId' => 'required|integer|exists:agent_positions,id',
            'exitPrice' => 'required|numeric|gt:0',
            'exitType' => 'required|in:STOP,STOP_GAP,STOP_TRAIL',
            'execDate' => 'required|date',
        ]);

        return DB::transaction(function () use ($id, $data) {
            $pos = DB::table('agent_positions')->where('id', $data['positionId'])->where('portfolio_id', $id)->lockForUpdate()->first();
            if (!$pos || $pos->status !== 'OPEN') {
                return response()->json(['message' => 'Posisi terbuka tidak ditemukan.'], 404);
            }

            $rules = $this->agentService->getActiveRules();
            $sellFeePct = ((float)($rules['fees']['sellPct'] ?? 0.25) / 100);
            $netProceeds = ($pos->qty * (float)$data['exitPrice']) * (1 - $sellFeePct);

            $state = DB::table('agent_portfolio_states')->where('portfolio_id', $id)->lockForUpdate()->first();
            DB::table('agent_portfolio_states')->where('id', $state->id)->update([
                'cash' => (float)$state->cash + $netProceeds,
                'updated_at' => now(),
            ]);

            DB::table('agent_positions')->where('id', $pos->id)->update([
                'status' => 'CLOSED',
                'updated_at' => now(),
            ]);

            $proposalId = 'ord_' . Str::ulid();
            DB::table('agent_plan')->insert([
                'proposal_id' => $proposalId,
                'idempotency_key' => "exit-{$pos->id}-{$data['execDate']}",
                'portfolio_id' => $id,
                'trade_date' => $data['execDate'],
                'exec_date' => $data['execDate'],
                'symbol' => $pos->symbol,
                'action' => 'SELL',
                'order_type' => $data['exitType'],
                'model' => $pos->model,
                'status' => 'FILLED',
                'source' => 'AGENT',
                'rules_version' => $rules['version'],
                'lot' => (int)($pos->qty / 100),
                'ref_price' => $data['exitPrice'],
                'fill_price' => $data['exitPrice'],
                'reason' => "Exit {$data['exitType']} cycle {$pos->cycle_id}",
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json(['orderId' => $proposalId, 'status' => 'FILLED', 'netProceeds' => round($netProceeds, 2)], 201);
        });
    }

    public function listOrders(string $id, Request $request): JsonResponse
    {
        if ($err = $this->authorizeAgent($request, $id)) {
            return $err;
        }

        $q = DB::table('agent_plan')->where('portfolio_id', $id)->orderByDesc('id');
        if ($request->filled('date')) {
            $q->where('exec_date', $request->query('date'));
        }

        return response()->json(['portfolioId' => $id, 'orders' => $q->limit(100)->get()]);
    }

    public function pausePortfolio(string $id, Request $request): JsonResponse
    {
        if ($err = $this->authorizeAgent($request, $id)) {
            return $err;
        }

        $reason = (string)$request->input('reason', 'Manual pause via API');
        $this->agentService->pausePortfolio($id, $reason, 'admin-api');

        return response()->json(['portfolioId' => $id, 'status' => 'PAUSED', 'reason' => $reason]);
    }
}
