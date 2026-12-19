<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\McpSseController;
use App\Http\Controllers\Api\PicksMcpController;

Route::post('/mcp/picks', PicksMcpController::class)->middleware('throttle:30,1')->name('api.mcp.picks');

// Remote MCP (Model Context Protocol) Endpoints untuk Claude Connector
Route::match(['GET', 'HEAD'], '/mcp/sse', [McpSseController::class, 'handleSse'])->name('api.mcp.sse');
Route::match(['POST', 'OPTIONS'], '/mcp/sse', [McpSseController::class, 'handleMessage']);
Route::match(['POST', 'GET', 'OPTIONS', 'HEAD', 'DELETE'], '/mcp/messages', [McpSseController::class, 'handleMessage'])->name('api.mcp.messages');
Route::match(['GET', 'HEAD'], '/mcp', [McpSseController::class, 'handleSse'])->name('api.mcp.root.get');
Route::match(['POST', 'OPTIONS', 'DELETE'], '/mcp', [McpSseController::class, 'handleMessage'])->name('api.mcp.root.post');

