<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\McpSseController;

// Remote MCP (Model Context Protocol) Endpoints untuk Claude Connector
Route::match(['GET', 'HEAD'], '/mcp/sse', [McpSseController::class, 'handleSse'])->name('api.mcp.sse');
Route::match(['POST', 'OPTIONS'], '/mcp/sse', [McpSseController::class, 'handleMessage']);
Route::match(['POST', 'GET', 'OPTIONS', 'HEAD', 'DELETE'], '/mcp/messages', [McpSseController::class, 'handleMessage'])->name('api.mcp.messages');
Route::match(['GET', 'HEAD'], '/mcp', [McpSseController::class, 'handleSse'])->name('api.mcp.root.get');
Route::match(['POST', 'OPTIONS', 'DELETE'], '/mcp', [McpSseController::class, 'handleMessage'])->name('api.mcp.root.post');
Route::get('/mcp/sankey', [McpSseController::class, 'getSankeyRest'])->name('api.mcp.sankey');

// Isolated News-Only MCP Endpoints (Token Terpisah: MCP_NEWS_SECRET_KEY)
Route::match(['GET', 'HEAD'], '/mcp/news/sse', [McpSseController::class, 'handleNewsSse'])->name('api.mcp.news.sse');
Route::match(['POST', 'OPTIONS'], '/mcp/news/sse', [McpSseController::class, 'handleNewsMessage']);
Route::match(['POST', 'GET', 'OPTIONS', 'HEAD', 'DELETE'], '/mcp/news/messages', [McpSseController::class, 'handleNewsMessage'])->name('api.mcp.news.messages');
Route::match(['GET', 'HEAD'], '/mcp/news', [McpSseController::class, 'handleNewsSse'])->name('api.mcp.news.root.get');
Route::match(['POST', 'OPTIONS', 'DELETE'], '/mcp/news', [McpSseController::class, 'handleNewsMessage'])->name('api.mcp.news.root.post');
Route::post('/mcp/news/upload-cover', [McpSseController::class, 'uploadNewsCoverEndpoint'])->name('api.mcp.news.upload-cover');

Route::match(['GET', 'HEAD'], '/mcp/articles/sse', [McpSseController::class, 'handleArticlesSse'])->name('api.mcp.articles.sse');
Route::match(['POST', 'OPTIONS'], '/mcp/articles/sse', [McpSseController::class, 'handleArticlesMessage']);
Route::match(['POST', 'GET', 'OPTIONS', 'HEAD', 'DELETE'], '/mcp/articles/messages', [McpSseController::class, 'handleArticlesMessage'])->name('api.mcp.articles.messages');
Route::match(['GET', 'HEAD'], '/mcp/articles', [McpSseController::class, 'handleArticlesSse'])->name('api.mcp.articles.root.get');
Route::match(['POST', 'OPTIONS', 'DELETE'], '/mcp/articles', [McpSseController::class, 'handleArticlesMessage'])->name('api.mcp.articles.root.post');
Route::post('/mcp/articles/upload-cover', [McpSseController::class, 'uploadArticleCoverEndpoint'])->name('api.mcp.articles.upload-cover');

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

