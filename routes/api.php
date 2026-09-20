<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\McpSseController;

// Remote MCP (Model Context Protocol) Endpoints untuk Claude Connector
Route::match(['GET', 'HEAD'], '/mcp/sse', [McpSseController::class, 'handleSse'])->name('api.mcp.sse');
Route::match(['POST', 'OPTIONS'], '/mcp/sse', [McpSseController::class, 'handleMessage']);
Route::match(['POST', 'GET', 'OPTIONS', 'HEAD'], '/mcp/messages', [McpSseController::class, 'handleMessage'])->name('api.mcp.messages');
Route::match(['GET', 'POST', 'OPTIONS', 'HEAD'], '/mcp', [McpSseController::class, 'handleMessage'])->name('api.mcp.root');
