<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AvenirTerminalFlowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AvenirTerminalFlowController extends Controller
{
    protected AvenirTerminalFlowService $flowService;

    public function __construct(AvenirTerminalFlowService $flowService)
    {
        $this->flowService = $flowService;
    }

    /**
     * Endpoint data lengkap Flow & Smart Money untuk terminal (/api/terminal/flow-sme/{symbol}).
     */
    public function show(Request $request, string $symbol): JsonResponse
    {
        $cleanSymbol = strtoupper(trim(str_replace(['.JK', '.jk'], '', $symbol)));
        if (empty($cleanSymbol)) {
            return response()->json(['status' => 'error', 'message' => 'Invalid symbol'], 400);
        }

        $fresh = $request->boolean('fresh') || $request->boolean('refresh');
        $data = $this->flowService->getFlowSmeData($cleanSymbol, $fresh);
        return response()->json($data)->header('Cache-Control', 'no-cache, no-store, must-revalidate');
    }
}
