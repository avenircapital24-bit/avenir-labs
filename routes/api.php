<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\McpSseController;
use App\Http\Controllers\Api\OrderDeskAgentController;
use App\Http\Controllers\Api\PicksMcpController;
use App\Http\Controllers\Api\PicksOAuthController;

Route::prefix('order-desk')->group(function () {
    Route::get('/portfolios/{id}', [OrderDeskAgentController::class, 'showPortfolio']);
    Route::get('/portfolios/{id}/positions', [OrderDeskAgentController::class, 'listPositions']);
    Route::post('/portfolios/{id}/proposals', [OrderDeskAgentController::class, 'storeProposal']);
    Route::post('/proposals/{pid}/execute', [OrderDeskAgentController::class, 'executeProposal']);
    Route::patch('/positions/{posId}', [OrderDeskAgentController::class, 'updatePosition']);
    Route::post('/portfolios/{id}/orders', [OrderDeskAgentController::class, 'storeOrder']);
    Route::get('/portfolios/{id}/orders', [OrderDeskAgentController::class, 'listOrders']);
    Route::post('/portfolios/{id}/pause', [OrderDeskAgentController::class, 'pausePortfolio']);
});

Route::post('/mcp/picks', PicksMcpController::class)->middleware('throttle:30,1')->name('api.mcp.picks');
Route::post('/mcp/picks/token', [PicksOAuthController::class, 'token'])->middleware('throttle:15,1');

// Remote MCP (Model Context Protocol) Endpoints untuk Claude Connector
Route::match(['GET', 'HEAD'], '/mcp/sse', [McpSseController::class, 'handleSse'])->name('api.mcp.sse');
Route::match(['POST', 'OPTIONS'], '/mcp/sse', [McpSseController::class, 'handleMessage']);
Route::match(['POST', 'GET', 'OPTIONS', 'HEAD', 'DELETE'], '/mcp/messages', [McpSseController::class, 'handleMessage'])->name('api.mcp.messages');
Route::match(['GET', 'HEAD'], '/mcp', [McpSseController::class, 'handleSse'])->name('api.mcp.root.get');
Route::match(['POST', 'OPTIONS', 'DELETE'], '/mcp', [McpSseController::class, 'handleMessage'])->name('api.mcp.root.post');

// Isolated Email Marketing (Brevo) MCP Endpoints (Token Terpisah: MCP_MARKETING_SECRET_KEY)
Route::middleware('throttle:60,1')->group(function () {
    Route::match(['GET', 'HEAD'], '/mcp/marketing/sse', [McpSseController::class, 'handleMarketingSse'])->name('api.mcp.marketing.sse');
    Route::match(['POST', 'OPTIONS'], '/mcp/marketing/sse', [McpSseController::class, 'handleMarketingMessage']);
    Route::match(['POST', 'GET', 'OPTIONS', 'HEAD', 'DELETE'], '/mcp/marketing/messages', [McpSseController::class, 'handleMarketingMessage'])->name('api.mcp.marketing.messages');
    Route::match(['GET', 'HEAD'], '/mcp/marketing', [McpSseController::class, 'handleMarketingSse'])->name('api.mcp.marketing.root.get');
    Route::match(['POST', 'OPTIONS', 'DELETE'], '/mcp/marketing', [McpSseController::class, 'handleMarketingMessage'])->name('api.mcp.marketing.root.post');
});

// Brevo Engagement Webhook (delivery, open, click, bounce, unsubscribe)
Route::post('/webhooks/brevo', [\App\Http\Controllers\Api\BrevoWebhookController::class, 'handle'])->name('api.webhooks.brevo');

