<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AvenirTerminalFlowService;
use Illuminate\Http\JsonResponse;

class AvenirTerminalFlowController extends Controller
{
    protected AvenirTerminalFlowService $flowService;

    public function __construct(AvenirTerminalFlowService $flowService)
    {
        $this->flowService = $flowService;
    }

    /** Data menu Flow satu emiten (/api/terminal/flow-sme/{symbol}). */
    public function show(string $symbol): JsonResponse
    {
        $kode = AvenirTerminalFlowService::kode($symbol);
        if (! preg_match('/^[A-Z0-9]{2,8}$/', $kode)) {
            return response()->json(['status' => 'error', 'message' => 'Kode emiten tidak dikenal'], 404);
        }

        return response()->json($this->flowService->getFlowData($kode))->header('Cache-Control', 'private, no-store');
    }
}
