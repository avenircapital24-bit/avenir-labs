<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Models\Article;
use App\Models\News;
use App\Models\Research;
use App\Models\Ticker;
use App\Models\User;
use App\Services\ImageService;
use App\Services\Mcp\MakroMcpService;
use App\Services\Mcp\MarketingMcpService;
use Symfony\Component\HttpFoundation\StreamedResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

class McpSseController extends Controller
{
    private array $sektors = [
        'A' => ['id' => 'Energi', 'en' => 'Energy'],
        'B' => ['id' => 'Barang Baku', 'en' => 'Basic Materials'],
        'C' => ['id' => 'Perindustrian', 'en' => 'Industrials'],
        'D' => ['id' => 'Konsumen Primer', 'en' => 'Consumer Non-Cyclicals'],
        'E' => ['id' => 'Konsumen Nonprimer', 'en' => 'Consumer Cyclicals'],
        'F' => ['id' => 'Kesehatan', 'en' => 'Healthcare'],
        'G' => ['id' => 'Keuangan', 'en' => 'Financials'],
        'H' => ['id' => 'Properti & Real Estat', 'en' => 'Properties & Real Estate'],
        'I' => ['id' => 'Teknologi', 'en' => 'Technology'],
        'J' => ['id' => 'Infrastruktur', 'en' => 'Infrastructures'],
        'K' => ['id' => 'Transportasi & Logistik', 'en' => 'Transportation & Logistic'],
    ];

    private array $namaSektorEnToId = [
        'Energy' => 'Energi',
        'Basic Materials' => 'Barang Baku',
        'Industrials' => 'Perindustrian',
        'Consumer Non-Cyclicals' => 'Konsumen Primer',
        'Consumer Cyclicals' => 'Konsumen Nonprimer',
        'Healthcare' => 'Kesehatan',
        'Financials' => 'Keuangan',
        'Properties & Real Estate' => 'Properti & Real Estat',
        'Technology' => 'Teknologi',
        'Infrastructures' => 'Infrastruktur',
        'Transportation & Logistic' => 'Transportasi & Logistik',
    ];

    /**
     * Verifikasi otentikasi MCP (API Key / Bearer Token)
     */
    protected function authenticateMcp(Request $request, array $headers = [], string $scope = 'full'): ?\Illuminate\Http\JsonResponse
    {
        $expectedToken = match ($scope) {
            'news' => (config('services.mcp.news_secret') ?: env('MCP_NEWS_SECRET_KEY')),
            'articles' => (config('services.mcp.articles_secret') ?: env('MCP_ARTICLES_SECRET_KEY') ?: config('services.mcp.secret') ?: env('MCP_SECRET_KEY')),
            'marketing' => (config('services.mcp.marketing_secret') ?: env('MCP_MARKETING_SECRET_KEY')),
            default => (config('services.mcp.secret') ?: env('MCP_SECRET_KEY')),
        };

        if ($scope === 'news' && empty($expectedToken)) {
            $headers['WWW-Authenticate'] = 'Bearer resource_metadata="' . url('/.well-known/oauth-protected-resource/api/mcp/news/sse') . '"';
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => [
                    'code' => -32001,
                    'message' => 'Unauthorized: MCP_NEWS_SECRET_KEY belum dikonfigurasi di server.',
                ]
            ], 401, $headers);
        }

        if ($scope === 'marketing' && empty($expectedToken)) {
            $headers['WWW-Authenticate'] = 'Bearer resource_metadata="' . url('/.well-known/oauth-protected-resource/api/mcp/marketing/sse') . '"';
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => [
                    'code' => -32001,
                    'message' => 'Unauthorized: MCP_MARKETING_SECRET_KEY belum dikonfigurasi di server.',
                ]
            ], 401, $headers);
        }

        $candidateTokens = array_values(array_filter(array_unique([
            $request->bearerToken(),
            $request->header('X-MCP-KEY'),
            $request->header('X-API-KEY'),
            $request->query('token'),
            $request->header('mcp-token'),
        ]), fn ($t) => is_string($t) && $t !== ''));

        if (!$expectedToken) {
            $isValidOAuth = $scope === 'articles' && collect($candidateTokens)->contains(
                fn ($t) => McpOAuthController::verifyArticlesOAuthToken($t)
            );
            if (!$isValidOAuth) {
                return response()->json([
                    'jsonrpc' => '2.0',
                    'id' => null,
                    'error' => [
                        'code' => -32001,
                        'message' => 'Unauthorized: MCP_SECRET_KEY belum dikonfigurasi di server.',
                    ]
                ], 401, $headers);
            }
            return null;
        }

        $isAuthorized = collect($candidateTokens)->contains(function ($token) use ($scope, $expectedToken) {
            if (hash_equals((string) $expectedToken, (string) $token)) {
                return true;
            }
            if ($scope === 'full' && McpOAuthController::verifyFullOAuthToken($token)) {
                return true;
            }
            if ($scope === 'news' && McpOAuthController::verifyNewsOAuthToken($token)) {
                return true;
            }
            if ($scope === 'articles' && McpOAuthController::verifyArticlesOAuthToken($token)) {
                return true;
            }
            if ($scope === 'marketing' && McpOAuthController::verifyMarketingOAuthToken($token)) {
                return true;
            }
            return false;
        });

        if (!$isAuthorized) {
            if ($scope === 'news') {
                $headers['WWW-Authenticate'] = 'Bearer resource_metadata="' . url('/.well-known/oauth-protected-resource/api/mcp/news/sse') . '"';
            } elseif ($scope === 'articles') {
                $headers['WWW-Authenticate'] = 'Bearer resource_metadata="' . url('/.well-known/oauth-protected-resource/api/mcp/articles/sse') . '"';
            } elseif ($scope === 'marketing') {
                $headers['WWW-Authenticate'] = 'Bearer resource_metadata="' . url('/.well-known/oauth-protected-resource/api/mcp/marketing/sse') . '"';
            } else {
                $headers['WWW-Authenticate'] = 'Bearer resource_metadata="' . url('/.well-known/oauth-protected-resource/api/mcp') . '"';
            }
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => [
                    'code' => -32001,
                    'message' => 'Unauthorized: Token atau API Key MCP tidak valid.',
                    'hint' => 'Sertakan Header "Authorization: Bearer <TOKEN>", "X-MCP-KEY: <TOKEN>", atau parameter "?token=<TOKEN>".'
                ]
            ], 401, $headers);
        }

        return null;
    }

    public function handleNewsSse(Request $request)
    {
        return $this->handleSse($request, 'news');
    }

    public function handleNewsMessage(Request $request)
    {
        return $this->handleMessage($request, 'news');
    }

    public function handleArticlesSse(Request $request)
    {
        return $this->handleSse($request, 'articles');
    }

    public function handleArticlesMessage(Request $request)
    {
        return $this->handleMessage($request, 'articles');
    }

    public function handleMarketingSse(Request $request)
    {
        return $this->handleSse($request, 'marketing');
    }

    public function handleMarketingMessage(Request $request)
    {
        return $this->handleMessage($request, 'marketing');
    }

    /**
     * Endpoint SSE Handshake untuk Claude Web Connector / Remote MCP
     * URL: GET /api/mcp/sse (atau /api/mcp/news/sse)
     */
    public function handleSse(Request $request, string $scope = 'full')
    {
        if ($request->isMethod('OPTIONS')) {
            return response('', 200, [
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS, HEAD',
                'Access-Control-Allow-Headers' => 'Content-Type, Authorization, Accept, X-Requested-With, mcp-session-id, X-MCP-KEY, X-API-KEY, mcp-token',
            ]);
        }

        if ($authError = $this->authenticateMcp($request, [], $scope)) {
            return $authError;
        }

        $sessionId = uniqid('avenir_mcp_', true);
        $queryToken = $request->query('token');

        return response()->stream(function () use ($sessionId, $scope, $queryToken) {
            // Disable all PHP output buffering so data streams immediately
            while (ob_get_level() > 0) {
                @ob_end_flush();
            }

            if (function_exists('apache_setenv')) {
                @apache_setenv('no-gzip', '1');
            }
            @ini_set('zlib.output_compression', '0');
            @ini_set('implicit_flush', '1');

            // Send 8KB padding to immediately bypass proxy and Apache output buffers
            echo ":" . str_repeat(" ", 8192) . "\n\n";
            $baseMsgPath = match ($scope) {
                'news' => '/api/mcp/news/messages',
                'articles' => '/api/mcp/articles/messages',
                'marketing' => '/api/mcp/marketing/messages',
                default => '/api/mcp/messages',
            };
            $messageUrl = url($baseMsgPath . "?sessionId={$sessionId}" . ($queryToken ? '&token=' . urlencode((string)$queryToken) : ''));
            echo "event: endpoint\n";
            echo "data: " . $messageUrl . "\n\n";
            @flush();

            // Keep SSE stream open with periodic comment heartbeats
            for ($i = 0; $i < 30; $i++) {
                if (connection_aborted()) {
                    break;
                }
                echo ": heartbeat\n\n";
                @flush();
                sleep(2);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform, private',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS, HEAD',
            'Access-Control-Allow-Headers' => 'Content-Type, Authorization, Accept, X-Requested-With, mcp-session-id',
        ]);
    }

    /**
     * Endpoint HTTP POST Messages JSON-RPC 2.0 untuk Claude Web Connector
     * URL: POST /api/mcp/messages or POST /api/mcp/sse or POST /api/mcp
     */
    public function handleMessage(Request $request, string $scope = 'full')
    {
        $headers = [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, DELETE, OPTIONS, HEAD',
            'Access-Control-Allow-Headers' => 'Content-Type, Accept, Authorization, mcp-session-id, MCP-Protocol-Version, Mcp-Method, Mcp-Name, X-MCP-KEY, X-API-KEY, mcp-token',
            'Access-Control-Expose-Headers' => 'mcp-session-id',
            'Access-Control-Max-Age' => '86400',
        ];

        if ($request->isMethod('OPTIONS')) {
            return response('', 200, $headers);
        }

        if ($authError = $this->authenticateMcp($request, $headers, $scope)) {
            return $authError;
        }

        $payload = $request->json()->all();
        if (empty($payload)) {
            $rawContent = $request->getContent();
            if (!empty($rawContent)) {
                $payload = json_decode($rawContent, true) ?: [];
            }
        }

        $method = $payload['method'] ?? null;
        $id = $payload['id'] ?? null;

        // Probing tanpa method
        if (!$method) {
            $responseData = [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'name' => 'Avenir Research MCP Server',
                    'version' => '1.2.0',
                    'status' => 'online',
                    'protocolVersion' => '2024-11-05'
                ]
            ];
            return $this->formatMcpResponse($request, $responseData, 200, $headers);
        }

        switch ($method) {
            case 'initialize':
                $responseData = [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'protocolVersion' => '2024-11-05',
                        'capabilities' => [
                            'tools' => ['listChanged' => true],
                            'resources' => ['listChanged' => true, 'subscribe' => false],
                            'prompts' => (object)[],
                        ],
                        'serverInfo' => [
                            'name' => 'avenir-mcp',
                            'version' => '1.2.0',
                        ],
                    ]
                ];
                return $this->formatMcpResponse($request, $responseData, 200, $headers);

            case 'notifications/initialized':
                if (str_contains($request->header('Accept', ''), 'text/event-stream')) {
                    $headers['Content-Type'] = 'text/event-stream';
                    $headers['Cache-Control'] = 'no-cache, no-transform';
                    return response("event: message\ndata: {}\n\n", 200, $headers);
                }
                return response()->noContent(204, $headers);

            case 'ping':
                $responseData = [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => (object)[]
                ];
                return $this->formatMcpResponse($request, $responseData, 200, $headers);

            case 'resources/list':
                $responseData = [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'resources' => $this->getResourcesList($scope)
                    ]
                ];
                return $this->formatMcpResponse($request, $responseData, 200, $headers);

            case 'resources/read':
                $uri = $payload['params']['uri'] ?? '';
                if (($scope === 'news' && $uri !== 'avenir://news/latest') || in_array($scope, ['articles', 'marketing'], true)) {
                    $resourceResult = ['contents' => [['uri' => $uri, 'mimeType' => 'text/plain', 'text' => "Akses resource ditolak pada scope {$scope} MCP."]]];
                } else {
                    $resourceResult = $this->readResource($uri);
                }
                $responseData = [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => $resourceResult
                ];
                return $this->formatMcpResponse($request, $responseData, 200, $headers);

            case 'tools/list':
                $responseData = [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'tools' => $this->getToolsSchema($scope)
                    ]
                ];
                return $this->formatMcpResponse($request, $responseData, 200, $headers);

            case 'tools/call':
                $toolName = $payload['params']['name'] ?? '';
                $arguments = $payload['params']['arguments'] ?? [];
                $result = $this->executeTool($toolName, $arguments, $scope);

                $responseData = [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                            ]
                        ]
                    ]
                ];
                return $this->formatMcpResponse($request, $responseData, 200, $headers);

            default:
                $responseData = [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => ['code' => -32601, 'message' => "Method '{$method}' not found"]
                ];
                return $this->formatMcpResponse($request, $responseData, 200, $headers);
        }
    }

    /**
     * Format response sesuai ekspektasi Claude (SSE Streamed Event atau JSON)
     */
    private function formatMcpResponse(Request $request, array $data, int $status = 200, array $headers = [])
    {
        $accept = $request->header('Accept', '');
        
        // Claude Connector mengirim "Accept: application/json, text/event-stream"
        if (str_contains($accept, 'text/event-stream')) {
            $headers['Content-Type'] = 'text/event-stream';
            $headers['Cache-Control'] = 'no-cache, no-transform';
            $body = "event: message\ndata: " . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n\n";
            return response($body, $status, $headers);
        }

        return response()->json($data, $status, $headers);
    }

    /**
     * Skema Tools MCP yang diekspos ke Claude
     */
    private function getToolsSchema(string $scope = 'full'): array
    {
        if ($scope === 'news') {
            return $this->getNewsToolsSchema();
        }
        if ($scope === 'articles') {
            return $this->getArticlesEditorialToolsSchema();
        }
        if ($scope === 'marketing') {
            return MarketingMcpService::toolsSchema();
        }

        return array_merge([
            [
                'name' => 'calculate_stock_pe_valuation',
                'description' => 'Menghitung analisis valuasi P/E historis emiten dengan metodologi Avenir: Point-in-time filing lag OJK, Filter P/E > 0, 10% Trimmed mean & deviasi standar terkoreksi (sigma_trim / 0.70), Persentil midpoint, dan Kisaran Wajar (mean +- 1 sigma).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'ticker' => ['type' => 'string', 'description' => 'Kode saham emiten (misal AADI, PGEO, BBCA, ASII)'],
                        'period' => ['type' => 'string', 'enum' => ['1y', '3y', '5y', 'all'], 'description' => "Jendela periode historis: '1y', '3y', '5y', atau 'all'. Default: '3y'"]
                    ],
                    'required' => ['ticker']
                ]
            ],
            [
                'name' => 'get_sector_pe_distribution',
                'description' => 'Menganalisis sebaran distribusi P/E emiten dalam satu sub-industri (contoh: AADI di Coal Production), median industri P/E emiten berlaba, daftar emiten merugi, dan rasio P/E vs Kapitalisasi Pasar.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'ticker' => ['type' => 'string', 'description' => 'Kode saham fokus (contoh: AADI, ADRO, BYAN, BBCA)'],
                        'level' => ['type' => 'string', 'enum' => ['sub', 'sektor'], 'description' => "Level perbandingan: 'sub' (sub-industri) atau 'sektor' (sektor utama). Default: 'sub'"],
                        'date' => ['type' => 'string', 'description' => 'Format YYYY-MM-DD (opsional, default tanggal terakhir)'],
                    ],
                    'required' => ['ticker']
                ]
            ],
            [
                'name' => 'calculate_sector_pe_ratio',
                'description' => 'Menghitung rasio P/E Sektor dan Sub-Industri harian secara agregat: Sigma(Harga * Saham) / Sigma(EPS * Saham). Mendukung metode ff_laba (free float), listed_laba, dan median.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'sector_code' => ['type' => 'string', 'description' => "Kode sektor A-K, subkode, atau '*' untuk seluruh pasar"],
                        'date' => ['type' => 'string', 'description' => 'Tanggal YYYY-MM-DD (opsional, default tanggal terakhir)'],
                        'metode' => ['type' => 'string', 'enum' => ['ff_laba', 'listed_laba', 'median'], 'description' => "Metode pembobotan: 'ff_laba' (free float tanpa emiten rugi), 'listed_laba', atau 'median'. Default: 'ff_laba'"]
                    ],
                ]
            ],
            [
                'name' => 'calculate_sector_index',
                'description' => 'Menghitung Indeks Sektoral IDX-IC resmi BEI (Capped Free-Float Market Cap 9% Weighted) dari data EOD harian.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'sector_code' => ['type' => 'string', 'description' => "Kode sektor A-K atau '*' untuk seluruh pasar"],
                        'start_date' => ['type' => 'string', 'description' => 'Tanggal awal YYYY-MM-DD'],
                        'end_date' => ['type' => 'string', 'description' => 'Tanggal akhir YYYY-MM-DD'],
                        'cap' => ['type' => 'number', 'description' => 'Batas capping pembobotan (default 0.09 = 9%)'],
                        'base_value' => ['type' => 'number', 'description' => 'Nilai basis indeks awal (default 100.0)']
                    ],
                    'required' => ['sector_code']
                ]
            ],
            [
                'name' => 'get_stock_eod',
                'description' => 'Mengambil data EOD ringkasan saham (penutupan, prev, volume, listed shares, free float) dari database Avenir.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'description' => 'Tanggal YYYY-MM-DD'],
                        'ticker' => ['type' => 'string', 'description' => 'Kode saham misal BBCA, AADI'],
                        'sector_code' => ['type' => 'string', 'description' => 'Kode sektor A-K'],
                        'limit' => ['type' => 'integer', 'description' => 'Batas baris data (default 50)']
                    ]
                ]
            ],
            [
                'name' => 'query_financials',
                'description' => 'Mengambil data laporan keuangan, laba bersih, revenue, equity, dan rasio TTM emiten.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'ticker' => ['type' => 'string', 'description' => 'Kode saham emiten (misal AADI, BBCA, ASII)']
                    ],
                    'required' => ['ticker']
                ]
            ],
            [
                'name' => 'list_raw_financial_documents',
                'description' => 'Melihat daftar dokumen asli / mentah Laporan Keuangan (Excel .xlsx, XBRL .xml, .csv) yang diunggah ke Avenir beserta ID dokumen, nama file, tipe, status, dan tanggal unggah. Gunakan tool ini sebelum memanggil read_raw_financial_document untuk mendapatkan ID atau nama file dokumen yang ingin diaudit.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'ticker' => ['type' => 'string', 'description' => 'Kode ticker saham emiten (misal AADI, BBCA, SMAR, TINS, PGEO, dll)'],
                        'upload_type' => ['type' => 'string', 'enum' => ['laporan_keuangan', 'financial_ratios', 'summary_financial_ratio', 'all'], 'description' => 'Filter tipe upload (opsional, default: all)'],
                        'limit' => ['type' => 'integer', 'description' => 'Jumlah data maksimum (default 30, max 100)'],
                        'offset' => ['type' => 'integer', 'description' => 'Offset data untuk pagination (default 0)']
                    ]
                ]
            ],
            [
                'name' => 'read_raw_financial_document',
                'description' => 'Membaca dan mengaudit isi data mentah (raw sheet cells/rows/tables) langsung dari file Laporan Keuangan asli (Excel .xlsx/.xls, XBRL .xml, atau CSV) di storage sebelum diolah database. Mendukung pemilihan sheet, pencarian baris berdasarkan kata kunci akuntansi (misal: "EBITDA", "Penyusutan", "Depresiasi", "Laba Usaha", "Beban Pokok", dll), dan inspeksi struktur sel lengkap.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'upload_id' => ['type' => 'integer', 'description' => 'ID upload dokumen (didapat dari list_raw_financial_documents)'],
                        'filename' => ['type' => 'string', 'description' => 'Nama file dokumen atau sebagian nama file (misal "FinancialStatement-2025-I-AADI.xlsx")'],
                        'ticker' => ['type' => 'string', 'description' => 'Kode ticker saham (misal "AADI", "BBCA") jika upload_id tidak diketahui'],
                        'sheet_name' => ['type' => 'string', 'description' => 'Nama sheet Excel yang ingin dibaca (opsional, default: preview sheet pertama dan list semua sheet)'],
                        'search_keyword' => ['type' => 'string', 'description' => 'Kata kunci untuk memfilter baris mentah akun akuntansi (misal "EBITDA", "Penyusutan", "Depresiasi", "Operating Profit", "Beban Penjualan", "Laba Bersih")'],
                        'max_rows' => ['type' => 'integer', 'description' => 'Batas jumlah baris yang dikembalikan (default 100, max 300)'],
                        'start_row' => ['type' => 'integer', 'description' => 'Baris awal pembacaan (default 1)']
                    ]
                ]
            ],
            [
                'name' => 'read_financial_xlsx',
                'description' => 'Membaca file asli laporan keuangan IDX (.xlsx / zip stream) untuk mengaudit nilai Laba Bersih yang Diatribusikan ke Pemilik Entitas Induk secara transparan beserta nama worksheet, koordinat sel, satuan pembulatan resmi (Ribuan/Jutaan/Penuh), mata uang, dan nilai konversi IDR/Miliar tanpa distorsi tabel database.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'ticker' => ['type' => 'string', 'description' => 'Kode ticker saham (misal "ADRO", "AKRA", "PTBA", "ELSA", "GTBO")'],
                        'year' => ['type' => 'integer', 'description' => 'Tahun laporan keuangan (misal 2026, 2025, 2024, opsional: default terbaru)'],
                        'quarter' => ['type' => 'string', 'description' => 'Kuartal / periode laporan (misal "I", "II", "III", "Tahunan", "Q1", "Q2", "Q3", "FY", opsional)'],
                        'upload_id' => ['type' => 'integer', 'description' => 'ID upload spesifik jika diketahui (opsional)'],
                        'filename' => ['type' => 'string', 'description' => 'Nama file dokumen spesifik (opsional)']
                    ],
                    'required' => ['ticker']
                ]
            ],
            [
                'name' => 'run_safe_select_query',
                'description' => 'Menjalankan query SQL SELECT read-only untuk audit integritas data.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Query SQL SELECT']
                    ],
                    'required' => ['query']
                ]
            ],
            [
                'name' => 'search_researches',
                'description' => 'Mencari dokumen dan publikasi riset emiten saham Avenir berdasarkan ticker saham, kata kunci judul/isi/tesis, sektor, atau rekomendasi harga.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'ticker' => ['type' => 'string', 'description' => 'Kode saham emiten (misal BBCA, AADI, ASII, AMMN, PTBA)'],
                        'keyword' => ['type' => 'string', 'description' => 'Kata kunci pencarian judul atau teks tesis (misal: "batu bara", "turnaround", "smelter")'],
                        'sector' => ['type' => 'string', 'description' => 'Nama atau kode sektor (misal: "Energi", "Financials", dll)'],
                        'recommendation' => ['type' => 'string', 'description' => 'Rekomendasi analis (misal: "BUY", "HOLD", "SELL", "TRADING BUY")'],
                        'limit' => ['type' => 'integer', 'description' => 'Jumlah hasil maksimal (default 20, max 50)']
                    ]
                ]
            ],
            [
                'name' => 'get_research_detail',
                'description' => 'Mengambil konten lengkap riset emiten Avenir (ringkasan, tesis investasi, target price, buy range, valuasi, teks lengkap/HTML) untuk diolah sebagai knowledge pool AI.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'ID riset di database'],
                        'slug' => ['type' => 'string', 'description' => 'Slug URL dokumen riset (misal: "ammn-ramp-up-smelter-jadi-ujian-rerating-6a32aca920b38")'],
                        'ticker' => ['type' => 'string', 'description' => 'Kode saham jika ingin mengambil publikasi riset terbitan terbaru emiten tersebut']
                    ]
                ]
            ],
            [
                'name' => 'search_articles',
                'description' => 'Mencari artikel edukasi pasar modal, analisis aksi korporasi, berita pasar (news), dan ulasan industri di platform Avenir berdasarkan kata kunci, ticker terkait, atau kategori.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'keyword' => ['type' => 'string', 'description' => 'Kata kunci topik pencarian (misal: "rights issue", "danantara", "dividen", "bunga")'],
                        'ticker' => ['type' => 'string', 'description' => 'Kode ticker saham yang dibahas dalam artikel (misal: "SINI", "GMFI", "BBRI")'],
                        'category' => ['type' => 'string', 'description' => 'Kategori artikel (opsional)'],
                        'type' => ['type' => 'string', 'enum' => ['all', 'article', 'news'], 'description' => 'Tipe konten: article (artikel edukasi/analisis), news (berita pasar), atau all. Default: all'],
                        'limit' => ['type' => 'integer', 'description' => 'Batas jumlah hasil (default 20, max 50)']
                    ]
                ]
            ],
            [
                'name' => 'get_article_detail',
                'description' => 'Mengambil isi teks utuh dan lengkap dari artikel edukasi atau berita pasar Avenir (kronologi aksi korporasi, analisis, data pendukung) untuk knowledge pool AI.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'ID artikel atau berita'],
                        'slug' => ['type' => 'string', 'description' => 'Slug URL artikel atau berita'],
                        'type' => ['type' => 'string', 'enum' => ['article', 'news'], 'description' => 'Tipe konten (default: article)']
                    ]
                ]
            ],
            [
                'name' => 'get_research_pool_summary',
                'description' => 'Mendapatkan statistik ringkas seluruh bank pengetahuan (pool) riset dan artikel Avenir: total riset per emiten, emiten paling banyak diriset, dan publikasi terbaru.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'description' => 'Batas daftar terbaru (default 10)']
                    ]
                ]
            ],
            [
                'name' => 'get_income_statement_sankey',
                'description' => 'Mengambil hasil akhir kalkulasi Income Statement Sankey TTM (read-only) termasuk seluruh nodes, links, nominal (Rp miliar), margin, atribusi induk/NCI, serta revenue breakdown (Revenue by Type). Mendukung single ticker, daftar tickers, atau pagination batch audit untuk seluruh ~985 emiten.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'ticker' => ['type' => 'string', 'description' => 'Kode saham tunggal, misal JTPE, LPKR, ABMM'],
                        'tickers' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Daftar kode saham untuk batch audit (maksimal 50 per panggilan)'
                        ],
                        'offset' => ['type' => 'integer', 'description' => 'Offset awal emiten untuk batch audit (default 0)'],
                        'limit' => ['type' => 'integer', 'description' => 'Jumlah emiten per batch jika ticker/tickers tidak diisi (default 20, maks 50)']
                    ]
                ]
            ],
            [
                'name' => 'create_article',
                'description' => 'Membuat artikel baru di platform Avenir (default status: draft agar aman sebelum publish). Mendukung konten HTML/teks, kategori, sentiment, tag ticker saham, dan SEO meta.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['title', 'content'],
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'Judul artikel (maks 255 karakter)'],
                        'content' => ['type' => 'string', 'description' => 'Isi artikel lengkap (HTML editorial yang aman atau teks)'],
                        'category' => ['type' => 'string', 'description' => 'Kategori artikel (misal: Analisis Saham, Edukasi, Aksi Korporasi, Makro)'],
                        'primary_ticker' => ['type' => 'string', 'description' => 'Kode emiten utama topik artikel (opsional, misal: "BREN", "BBRI") agar tampil di tab Riset & Artikel Terminal'],
                        'badge' => ['type' => 'string', 'description' => 'Label badge opsional (misal: Insight, Deep Dive)'],
                        'sentiment' => ['type' => 'string', 'enum' => ['positive', 'neutral', 'negative'], 'description' => 'Sentimen artikel'],
                        'excerpt' => ['type' => 'string', 'description' => 'Ringkasan singkat (opsional, otomatis diambil dari isi jika kosong)'],
                        'is_paid' => ['type' => 'boolean', 'description' => 'Apakah artikel khusus member berbayar (default: false)'],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'pending_approval', 'published'], 'description' => 'Status publikasi (default: draft)'],
                        'author' => ['type' => 'string', 'description' => 'Nama penulis (default: Tim Avenir Research)'],
                        'tickers' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Daftar kode saham terkait (misal: ["BBCA", "BMRI"])'
                        ],
                        'seo_title' => ['type' => 'string', 'description' => 'Judul SEO opsional'],
                        'meta_description' => ['type' => 'string', 'description' => 'Deskripsi meta SEO opsional'],
                        'seo_keywords' => ['type' => 'string', 'description' => 'Kata kunci SEO opsional']
                    ]
                ]
            ],
            [
                'name' => 'update_article',
                'description' => 'Mengedit artikel yang sudah ada berdasarkan id atau slug (partial update: hanya field yang dikirim yang diubah, slug lama dipertahankan kecuali update_slug=true).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'ID artikel di database'],
                        'slug' => ['type' => 'string', 'description' => 'Slug URL artikel yang akan diedit'],
                        'title' => ['type' => 'string', 'description' => 'Judul baru artikel (maks 255 karakter)'],
                        'content' => ['type' => 'string', 'description' => 'Isi artikel baru (HTML editorial aman atau teks)'],
                        'category' => ['type' => 'string', 'description' => 'Kategori artikel'],
                        'primary_ticker' => ['type' => 'string', 'description' => 'Kode emiten utama topik artikel (opsional, misal: "BREN", "BBRI")'],
                        'badge' => ['type' => 'string', 'description' => 'Badge artikel'],
                        'sentiment' => ['type' => 'string', 'enum' => ['positive', 'neutral', 'negative'], 'description' => 'Sentimen artikel'],
                        'excerpt' => ['type' => 'string', 'description' => 'Ringkasan singkat artikel'],
                        'is_paid' => ['type' => 'boolean', 'description' => 'Artikel berbayar (true/false)'],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'pending_approval', 'published'], 'description' => 'Status publikasi'],
                        'author' => ['type' => 'string', 'description' => 'Nama penulis'],
                        'tickers' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Daftar kode saham terkait (mengganti relasi ticker artikel)'
                        ],
                        'update_slug' => ['type' => 'boolean', 'description' => 'Jika true dan title berubah, slug ikut diperbarui (default: false)'],
                        'seo_title' => ['type' => 'string', 'description' => 'Judul SEO'],
                        'meta_description' => ['type' => 'string', 'description' => 'Deskripsi meta SEO'],
                        'seo_keywords' => ['type' => 'string', 'description' => 'Kata kunci SEO']
                    ]
                ]
            ],
            [
                'name' => 'create_research',
                'description' => 'Membuat dokumen riset emiten baru di katalog riset Avenir (default format_type: html, default status: draft agar aman sebelum publish).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['title', 'content'],
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'Judul riset (maks 255 karakter)'],
                        'content' => ['type' => 'string', 'description' => 'Isi lengkap riset / tesis investasi (HTML editorial aman atau teks)'],
                        'ticker' => ['type' => 'string', 'description' => 'Kode saham emiten (misal: BBCA, AADI, PTBA)'],
                        'sector' => ['type' => 'string', 'description' => 'Sektor emiten (misal: Energy, Financials)'],
                        'subtitle' => ['type' => 'string', 'description' => 'Ringkasan tesis / subjudul riset'],
                        'recommendation' => ['type' => 'string', 'description' => 'Rekomendasi analis (misal: BUY, HOLD, SELL, TRADING BUY)'],
                        'target_price' => ['type' => 'string', 'description' => 'Target harga (misal: "Rp 4.500")'],
                        'price' => ['type' => 'string', 'description' => 'Harga saat riset dibuat (opsional)'],
                        'upside' => ['type' => 'string', 'description' => 'Potensi upside (misal: "+22%")'],
                        'report_type' => ['type' => 'string', 'description' => 'Tipe laporan (misal: Initiation, Company Update, Earnings Review, Sector Report)'],
                        'format_type' => ['type' => 'string', 'enum' => ['html', 'pdf'], 'description' => 'Format riset (default: html)'],
                        'is_premium' => ['type' => 'boolean', 'description' => 'Apakah riset khusus member premium (default: true)'],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'pending_approval', 'published'], 'description' => 'Status publikasi (default: draft)'],
                        'author_role' => ['type' => 'string', 'description' => 'Jabatan penulis (default: Senior Equity Analyst)'],
                        'seo_title' => ['type' => 'string', 'description' => 'Judul SEO opsional'],
                        'meta_description' => ['type' => 'string', 'description' => 'Deskripsi meta SEO opsional'],
                        'seo_keywords' => ['type' => 'string', 'description' => 'Kata kunci SEO opsional']
                    ]
                ]
            ],
            [
                'name' => 'update_research',
                'description' => 'Mengedit dokumen riset yang sudah ada berdasarkan id atau slug (partial update: hanya field yang dikirim yang diubah, slug lama dipertahankan kecuali update_slug=true).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'ID riset di database'],
                        'slug' => ['type' => 'string', 'description' => 'Slug URL riset yang akan diedit'],
                        'title' => ['type' => 'string', 'description' => 'Judul baru riset (maks 255 karakter)'],
                        'content' => ['type' => 'string', 'description' => 'Isi riset baru (HTML editorial aman atau teks)'],
                        'ticker' => ['type' => 'string', 'description' => 'Kode saham emiten'],
                        'sector' => ['type' => 'string', 'description' => 'Sektor emiten'],
                        'subtitle' => ['type' => 'string', 'description' => 'Ringkasan tesis / subjudul riset'],
                        'recommendation' => ['type' => 'string', 'description' => 'Rekomendasi analis (BUY, HOLD, SELL, dll)'],
                        'target_price' => ['type' => 'string', 'description' => 'Target harga'],
                        'price' => ['type' => 'string', 'description' => 'Harga saham saat riset'],
                        'upside' => ['type' => 'string', 'description' => 'Potensi upside'],
                        'report_type' => ['type' => 'string', 'description' => 'Tipe laporan'],
                        'format_type' => ['type' => 'string', 'enum' => ['html', 'pdf'], 'description' => 'Format riset'],
                        'is_premium' => ['type' => 'boolean', 'description' => 'Riset premium (true/false)'],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'pending_approval', 'published'], 'description' => 'Status publikasi'],
                        'author_role' => ['type' => 'string', 'description' => 'Jabatan penulis'],
                        'update_slug' => ['type' => 'boolean', 'description' => 'Jika true dan title berubah, slug ikut diperbarui (default: false)'],
                        'seo_title' => ['type' => 'string', 'description' => 'Judul SEO'],
                        'meta_description' => ['type' => 'string', 'description' => 'Deskripsi meta SEO'],
                        'seo_keywords' => ['type' => 'string', 'description' => 'Kata kunci SEO']
                    ]
                ]
            ]
        ], MakroMcpService::toolsSchema(), $this->getArticlesEditorialToolsSchema());
    }

    /**
     * Skema Tools Editorial CMS Artikel (scoped untuk Baskara / /api/mcp/articles)
     */
    private function getArticlesEditorialToolsSchema(): array
    {
        return [
            [
                'name' => 'list_draft_articles',
                'description' => 'Menampilkan daftar artikel internal yang belum tayang (draft, pending_approval, menunggu_approval, rejected). Artikel mitra dan artikel yang sudah published otomatis dikecualikan.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['all_unpublished', 'draft', 'pending_approval', 'rejected'], 'description' => 'Filter status draft/belum tayang (default: all_unpublished)'],
                        'keyword' => ['type' => 'string', 'description' => 'Filter judul/kategori artikel (opsional)'],
                        'limit' => ['type' => 'integer', 'description' => 'Jumlah hasil per halaman (default 30, maks 100)'],
                        'offset' => ['type' => 'integer', 'description' => 'Offset pagination (default 0)']
                    ]
                ]
            ],
            [
                'name' => 'get_draft_article_detail',
                'description' => 'Mengambil detail lengkap artikel internal yang belum tayang berdasarkan id atau slug, termasuk konten HTML/teks, status, badge Pilihan Editor, dan URL cover.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'ID artikel internal'],
                        'slug' => ['type' => 'string', 'description' => 'Slug artikel internal']
                    ]
                ]
            ],
            [
                'name' => 'upload_article_cover',
                'description' => 'Mengunggah atau mengganti cover editorial 16:9 (dikonversi ke WebP di articles-covers CMS) dari image_base64 atau image_url. Jika article_id diisi, cover langsung dipasang ke artikel internal yang belum tayang tanpa mengubah isi asli.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'article_id' => ['type' => 'integer', 'description' => 'ID artikel internal yang belum tayang (opsional; jika diisi langsung memasang cover ke artikel)'],
                        'image_base64' => ['type' => 'string', 'description' => 'Data gambar dalam base64 atau data URI (data:image/png;base64,...)'],
                        'image_url' => ['type' => 'string', 'description' => 'URL publik gambar (http/https) untuk diunduh & dikonversi ke WebP']
                    ]
                ]
            ],
            [
                'name' => 'approve_internal_article',
                'description' => 'Menyetujui & mempublikasikan artikel internal yang belum tayang berdasarkan ID, tanpa mengubah isi asli. Mendukung pemasangan cover dan aktivasi Pilihan Editor sekaligus, dengan read-back status serta URL cover/publikasi.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['id'],
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'ID artikel internal yang akan di-approve/publish'],
                        'is_editor_pick' => ['type' => 'boolean', 'description' => 'Jika true, aktifkan badge Pilihan Editor sebelum publish (opsional)'],
                        'cover_image' => ['type' => 'string', 'description' => 'Path cover dari upload_article_cover (/storage/articles-covers/xxx.webp) (opsional)'],
                        'cover_image_base64' => ['type' => 'string', 'description' => 'Data base64 / data URI gambar cover baru (opsional)'],
                        'cover_image_url' => ['type' => 'string', 'description' => 'URL gambar eksternal cover baru (opsional)']
                    ]
                ]
            ],
            [
                'name' => 'set_article_editor_pick',
                'description' => 'Mengaktifkan atau menonaktifkan badge Pilihan Editor pada artikel internal yang belum tayang berdasarkan ID (tanpa mengubah isi asli).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['id'],
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'ID artikel internal yang belum tayang'],
                        'is_editor_pick' => ['type' => 'boolean', 'description' => 'true untuk mengaktifkan Pilihan Editor, false untuk menghapus (default: true)']
                    ]
                ]
            ],
        ];
    }

    private function getNewsToolsSchema(): array
    {
        return [
            [
                'name' => 'search_news',
                'description' => 'Mencari berita pasar dan News Insight di platform Avenir (khusus tabel news) berdasarkan kata kunci, ticker, kategori, atau status.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'keyword' => ['type' => 'string', 'description' => 'Kata kunci judul, ringkasan, atau isi berita'],
                        'ticker' => ['type' => 'string', 'description' => 'Kode ticker saham terkait (misal: BBCA, PTBA)'],
                        'category' => ['type' => 'string', 'description' => 'Kategori berita (Market, Corporate Action, Macroekonomi, Global, Commodity, Fixed Income, Emiten)'],
                        'status' => ['type' => 'string', 'enum' => ['all', 'published', 'draft'], 'description' => 'Filter status (default: all)'],
                        'limit' => ['type' => 'integer', 'description' => 'Batas jumlah hasil (default 20, maks 50)']
                    ]
                ]
            ],
            [
                'name' => 'get_news_detail',
                'description' => 'Mengambil detail lengkap berita / News Insight berdasarkan id atau slug.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'ID berita di database'],
                        'slug' => ['type' => 'string', 'description' => 'Slug URL berita']
                    ]
                ]
            ],
            [
                'name' => 'create_news',
                'description' => 'Membuat dan langsung menayangkan (publish) News / News Insight baru di /admin/news (default status: published agar langsung tayang tanpa masuk draft dulu; bisa juga set status: draft bila diminta).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['title', 'content'],
                    'properties' => [
                        'title' => ['type' => 'string', 'description' => 'Judul berita / News Insight (maks 255 karakter)'],
                        'content' => ['type' => 'string', 'description' => 'Isi lengkap berita (HTML editorial aman atau teks)'],
                        'category' => ['type' => 'string', 'description' => 'Kategori (Market, Corporate Action, Macroekonomi, Global, Commodity, Fixed Income, Emiten)'],
                        'source' => ['type' => 'string', 'description' => 'Nama sumber berita (default: AvenirLabs)'],
                        'source_url' => ['type' => 'string', 'description' => 'URL sumber asli opsional'],
                        'excerpt' => ['type' => 'string', 'description' => 'Ringkasan singkat (otomatis dibuat dari isi jika kosong)'],
                        'sentiment' => ['type' => 'string', 'enum' => ['positive', 'neutral', 'negative'], 'description' => 'Sentimen berita'],
                        'status' => ['type' => 'string', 'enum' => ['published', 'draft'], 'description' => 'Status publikasi (default: published)'],
                        'is_paid' => ['type' => 'boolean', 'description' => 'Apakah berita khusus member berbayar (default: false)'],
                        'is_featured' => ['type' => 'boolean', 'description' => 'Tandai sebagai Berita Utama / Insight Pilihan (default: false)'],
                        'cover_image' => ['type' => 'string', 'description' => 'Path cover dari upload_news_cover (misal: /storage/news-covers/xxx.webp) atau URL gambar (opsional)'],
                        'cover_image_base64' => ['type' => 'string', 'description' => 'Data base64 / data URI gambar cover untuk langsung diunggah & disimpan sebagai WebP (opsional)'],
                        'cover_image_url' => ['type' => 'string', 'description' => 'URL gambar eksternal (16:9) untuk diunduh & disimpan ke CMS sebagai cover WebP (opsional)'],
                        'tickers' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Daftar kode saham terkait (misal: ["BBCA", "BMRI"])'
                        ],
                        'seo_title' => ['type' => 'string', 'description' => 'Judul SEO opsional'],
                        'meta_description' => ['type' => 'string', 'description' => 'Deskripsi meta SEO opsional'],
                        'seo_keywords' => ['type' => 'string', 'description' => 'Kata kunci SEO opsional']
                    ]
                ]
            ],
            [
                'name' => 'update_news',
                'description' => 'Mengedit News / News Insight yang sudah ada berdasarkan id atau slug (partial update: hanya field yang dikirim yang diubah, slug lama dipertahankan kecuali update_slug=true).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer', 'description' => 'ID berita di database'],
                        'slug' => ['type' => 'string', 'description' => 'Slug URL berita yang akan diedit'],
                        'title' => ['type' => 'string', 'description' => 'Judul baru berita (maks 255 karakter)'],
                        'content' => ['type' => 'string', 'description' => 'Isi berita baru (HTML editorial aman atau teks)'],
                        'category' => ['type' => 'string', 'description' => 'Kategori berita'],
                        'source' => ['type' => 'string', 'description' => 'Nama sumber berita'],
                        'source_url' => ['type' => 'string', 'description' => 'URL sumber asli'],
                        'excerpt' => ['type' => 'string', 'description' => 'Ringkasan singkat'],
                        'sentiment' => ['type' => 'string', 'enum' => ['positive', 'neutral', 'negative'], 'description' => 'Sentimen berita'],
                        'status' => ['type' => 'string', 'enum' => ['published', 'draft'], 'description' => 'Status publikasi'],
                        'is_paid' => ['type' => 'boolean', 'description' => 'Berita berbayar (true/false)'],
                        'is_featured' => ['type' => 'boolean', 'description' => 'Berita Utama / Insight Pilihan (true/false)'],
                        'cover_image' => ['type' => ['string', 'null'], 'description' => 'Path cover dari upload_news_cover (/storage/news-covers/xxx.webp), URL, atau null untuk hapus cover'],
                        'cover_image_base64' => ['type' => 'string', 'description' => 'Data base64 / data URI gambar cover baru untuk langsung diunggah sebagai WebP'],
                        'cover_image_url' => ['type' => 'string', 'description' => 'URL gambar eksternal baru untuk diunduh & disimpan ke CMS sebagai WebP'],
                        'tickers' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Daftar kode saham terkait (mengganti relasi ticker berita)'
                        ],
                        'update_slug' => ['type' => 'boolean', 'description' => 'Jika true dan title berubah, slug ikut diperbarui (default: false)'],
                        'seo_title' => ['type' => 'string', 'description' => 'Judul SEO'],
                        'meta_description' => ['type' => 'string', 'description' => 'Deskripsi meta SEO'],
                        'seo_keywords' => ['type' => 'string', 'description' => 'Kata kunci SEO']
                    ]
                ]
            ],
            [
                'name' => 'upload_news_cover',
                'description' => 'Mengunggah gambar cover News (format WebP di news-covers CMS) dari base64/data URI atau URL eksternal, lalu mengembalikan path cover_image untuk dipakai di create_news atau update_news.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'image_base64' => ['type' => 'string', 'description' => 'Isi gambar dalam base64 atau data:image/png;base64,...'],
                        'image_url' => ['type' => 'string', 'description' => 'URL publik gambar (http/https) untuk diunduh & dikonversi ke WebP']
                    ]
                ]
            ]
        ];
    }

    /**
     * Eksekusi tool MCP
     */
    private function executeTool(string $toolName, array $args, string $scope = 'full'): array
    {
        $articleEditorialTools = [
            'list_draft_articles',
            'get_draft_article_detail',
            'upload_article_cover',
            'approve_internal_article',
            'set_article_editor_pick',
        ];

        if ($scope === 'news' && !in_array($toolName, ['search_news', 'get_news_detail', 'create_news', 'update_news', 'upload_news_cover'], true)) {
            return [
                'status' => 'error',
                'message' => "Akses ditolak: Endpoint News MCP hanya mengizinkan operasi baca, buat, edit, unggah cover, dan publish News."
            ];
        }

        if ($scope === 'articles' && !in_array($toolName, $articleEditorialTools, true)) {
            return [
                'status' => 'error',
                'message' => "Akses ditolak: Endpoint Articles Editorial MCP hanya mengizinkan daftar/detail draft internal, upload cover, set Pilihan Editor, dan approval artikel internal yang belum tayang."
            ];
        }

        if ($scope === 'marketing') {
            if (!in_array($toolName, MarketingMcpService::TOOLS, true)) {
                return [
                    'status' => 'error',
                    'message' => 'Akses ditolak: Endpoint Marketing MCP hanya mengizinkan operasi Email Marketing Brevo.',
                ];
            }
            return app(MarketingMcpService::class)->execute($toolName, $args);
        }

        if (in_array($toolName, MakroMcpService::TOOLS, true)) {
            $tulis = in_array($toolName, MakroMcpService::TULIS, true);
            if ($tulis && ! config('services.makro.mcp_tulis', true)) {
                return ['status' => 'error', 'message' => "Operasi tulis '{$toolName}' dinonaktifkan oleh konfigurasi server (MCP_ALLOW_WRITE=false)."];
            }
            $hasil = app(MakroMcpService::class)->execute($toolName, $args);
            if ($tulis && $hasil['status'] === 'success' && empty($hasil['diulang'])) {
                $this->auditMcpWrite($toolName, 'macro_series', $hasil['jumlah'], $hasil['batch'], $toolName === 'undo_macro_values' ? 'undone' : 'saved');
            }

            return $hasil;
        }

        try {
            switch ($toolName) {
                case 'list_draft_articles':
                    return $this->toolListDraftArticles($args);

                case 'get_draft_article_detail':
                    return $this->toolGetDraftArticleDetail($args);

                case 'upload_article_cover':
                    return $this->toolUploadArticleCover($args);

                case 'approve_internal_article':
                    return $this->toolApproveInternalArticle($args);

                case 'set_article_editor_pick':
                    return $this->toolSetArticleEditorPick($args);

                case 'search_news':
                    return $this->toolSearchNews($args);

                case 'get_news_detail':
                    return $this->toolGetNewsDetail($args);

                case 'create_news':
                    return $this->toolCreateNews($args);

                case 'update_news':
                    return $this->toolUpdateNews($args);

                case 'upload_news_cover':
                    return $this->toolUploadNewsCover($args);
                case 'search_researches':
                    return $this->toolSearchResearches($args);

                case 'get_research_detail':
                    return $this->toolGetResearchDetail($args);

                case 'search_articles':
                    return $this->toolSearchArticles($args);

                case 'get_article_detail':
                    return $this->toolGetArticleDetail($args);

                case 'get_research_pool_summary':
                    return $this->toolGetResearchPoolSummary($args);

                case 'calculate_stock_pe_valuation':
                    return $this->toolCalculateStockPeValuation($args);

                case 'get_sector_pe_distribution':
                    return $this->toolGetSectorPeDistribution($args);

                case 'calculate_sector_pe_ratio':
                    return $this->toolCalculateSectorPeRatio($args);

                case 'calculate_sector_index':
                    return $this->toolCalculateSectorIndex($args);

                case 'get_stock_eod':
                    return $this->toolGetStockEod($args);

                case 'query_financials':
                    return $this->toolQueryFinancials($args);

                case 'list_raw_financial_documents':
                    return $this->toolListRawFinancialDocuments($args);

                case 'read_raw_financial_document':
                    return $this->toolReadRawFinancialDocument($args);

                case 'read_financial_xlsx':
                    return $this->toolReadFinancialXlsx($args);

                case 'run_safe_select_query':
                    return $this->toolRunSafeSelectQuery($args);

                case 'get_income_statement_sankey':
                    return $this->toolGetIncomeStatementSankey($args);

                case 'create_article':
                    return $this->toolCreateArticle($args);

                case 'update_article':
                    return $this->toolUpdateArticle($args);

                case 'create_research':
                    return $this->toolCreateResearch($args);

                case 'update_research':
                    return $this->toolUpdateResearch($args);

                default:
                    return ['status' => 'error', 'message' => "Tool '{$toolName}' tidak dikenal."];
            }
        } catch (\Throwable $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    /**
     * Tool: Distribusi Sektor P/E (Sesuai distribusi_sektor-1.py)
     */
    private function toolGetSectorPeDistribution(array $args): array
    {
        $ticker = strtoupper(trim($args['ticker'] ?? 'AADI'));
        $level = strtolower(trim($args['level'] ?? 'sub'));
        $date = $args['date'] ?? DB::table('stock_prices')->max('date');

        // Cari data master emiten fokus
        $focusStock = DB::table('master_stocks')->where('code', $ticker)->first();
        if (!$focusStock) {
            return ['status' => 'error', 'message' => "Emiten {$ticker} tidak ditemukan di master stock."];
        }

        $sectorRaw = $focusStock->sector ?: '';
        $sectorIdName = $this->namaSektorEnToId[$sectorRaw] ?? $sectorRaw;
        $subIndustry = $focusStock->sub_industry ?: $sectorRaw;
        $subIndustryCode = $focusStock->sub_industry_code ?: '';

        // Ambil semua emiten dalam sub-industri atau sektor yang sama
        $query = DB::table('master_stocks as ms')
            ->leftJoin('stock_prices as sp', function ($join) use ($date) {
                $join->on('sp.kode', '=', 'ms.code')
                     ->where('sp.date', '=', $date);
            })
            ->leftJoin('emiten_financials as ef', function ($join) {
                $join->on('ef.kode', '=', 'ms.code')
                     ->whereRaw('ef.id = (SELECT id FROM emiten_financials WHERE kode = ms.code ORDER BY `year` DESC, `period` DESC LIMIT 1)');
            });

        if ($level === 'sektor' || empty($subIndustry)) {
            $query->where(function ($q) use ($sectorRaw, $sectorIdName) {
                $q->where('ms.sector', $sectorRaw)
                  ->orWhere('ms.sector', $sectorIdName);
            });
            $groupName = "Sektor {$sectorIdName}";
        } else {
            $query->where(function ($q) use ($subIndustry, $subIndustryCode) {
                $q->where('ms.sub_industry', $subIndustry);
                if (!empty($subIndustryCode)) {
                    $q->orWhere('ms.sub_industry_code', $subIndustryCode);
                }
            });
            $groupName = "Sub-Industri {$subIndustry}";
        }

        $rows = $query->select([
            'ms.code as kode',
            'ms.name as company_name',
            'ms.sector',
            'ms.sub_industry',
            'sp.close',
            DB::raw('COALESCE(NULLIF(sp.listed_shares, 0), 1) as listed_shares'),
            DB::raw('COALESCE(NULLIF(ef.eps, 0), NULLIF(ms.eps, 0), NULLIF(ms.avg_eps, 0), 0) as eps'),
            'ef.year',
            'ef.period'
        ])->get();

        $semua = [];
        $berlaba = [];
        $rugi = [];
        $kosong = [];
        $diLuarSumbu = []; // P/E > 70
        $xMaks = 70.0;

        foreach ($rows as $r) {
            $close = (float) ($r->close > 0 ? $r->close : 0);
            $eps = (float) ($r->eps != 0 ? $r->eps : 0);
            $listed = (float) ($r->listed_shares > 0 ? $r->listed_shares : 1);
            $mcTriliun = ($close * $listed) / 1e12;

            if ($close > 0 && $eps > 0) {
                $pe = $close / $eps;
                $item = [
                    'kode' => $r->kode,
                    'nama' => $r->company_name,
                    'harga' => $close,
                    'eps' => $eps,
                    'pe' => round($pe, 2),
                    'market_cap_triliun' => round($mcTriliun, 2),
                    'status' => 'Berlaba'
                ];
                $berlaba[] = $item;
                $semua[] = $item;
                if ($pe > $xMaks) {
                    $diLuarSumbu[] = $item;
                }
            } elseif ($close > 0 && $eps < 0) {
                $item = [
                    'kode' => $r->kode,
                    'nama' => $r->company_name,
                    'harga' => $close,
                    'eps' => $eps,
                    'pe' => null,
                    'market_cap_triliun' => round($mcTriliun, 2),
                    'status' => 'Merugi'
                ];
                $rugi[] = $item;
                $semua[] = $item;
            } else {
                $item = [
                    'kode' => $r->kode,
                    'nama' => $r->company_name,
                    'harga' => $close,
                    'eps' => 0,
                    'pe' => null,
                    'market_cap_triliun' => round($mcTriliun, 2),
                    'status' => 'Data Laporan Keuangan Belum Tersedia'
                ];
                $kosong[] = $item;
                $semua[] = $item;
            }
        }

        // Urutkan emiten berlaba dari P/E terkecil ke terbesar
        usort($berlaba, fn($a, $b) => $a['pe'] <=> $b['pe']);

        $peList = array_column($berlaba, 'pe');
        $medianIndustri = count($peList) > 0 ? $this->calculateMedian($peList) : null;

        // Cari peringkat emiten fokus
        $peFokus = null;
        $peringkat = null;
        foreach ($berlaba as $idx => $b) {
            if ($b['kode'] === $ticker) {
                $peFokus = $b['pe'];
                $peringkat = $idx + 1;
                break;
            }
        }

        $totalBerlaba = count($berlaba);
        $posisi = 'Tengah';
        if ($peringkat !== null && $totalBerlaba > 0) {
            if ($peringkat <= $totalBerlaba / 3) {
                $posisi = 'Termurah (Undervalued)';
            } elseif ($peringkat > (2 * $totalBerlaba) / 3) {
                $posisi = 'Termahal (Overvalued)';
            }
        }

        return [
            'status' => 'success',
            'emiten_fokus' => $ticker,
            'grup' => $groupName,
            'level' => $level,
            'tanggal' => $date,
            'pe_ttm' => $peFokus,
            'peringkat_termurah' => $peringkat ? "{$peringkat} / {$totalBerlaba}" : "Merugi/Data Kosong",
            'posisi_valuasi' => $posisi,
            'median_industri' => $medianIndustri ? round($medianIndustri, 2) : null,
            'emiten_merugi_count' => count($rugi),
            'emiten_data_kosong_count' => count($kosong),
            'emiten_luar_sumbu_count' => count($diLuarSumbu),
            'total_emiten' => count($semua),
            'jumlah_berlaba' => $totalBerlaba,
            'emiten_berlaba' => $berlaba,
            'emiten_merugi' => $rugi,
            'emiten_data_kosong' => $kosong,
            'emiten_luar_sumbu' => $diLuarSumbu,
        ];
    }

    /**
     * Tool: Kalkulasi P/E Sektor Harian Agregat (pe_sektor_harian-1.py)
     */
    private function toolCalculateSectorPeRatio(array $args): array
    {
        $sectorCode = trim($args['sector_code'] ?? '*');
        $metode = $args['metode'] ?? 'ff_laba';
        $date = $args['date'] ?? DB::table('stock_prices')->max('date');

        $query = DB::table('stock_prices as sp')
            ->leftJoin('master_stocks as ms', 'ms.code', '=', 'sp.kode')
            ->leftJoin('emiten_financials as ef', function ($join) {
                $join->on('ef.kode', '=', 'sp.kode')
                     ->whereRaw('ef.id = (SELECT id FROM emiten_financials WHERE kode = sp.kode ORDER BY `year` DESC, `period` DESC LIMIT 1)');
            })
            ->where('sp.date', $date)
            ->where('sp.close', '>', 0);

        $targetName = 'Seluruh Pasar / IHSG';

        if ($sectorCode !== '*' && strtoupper($sectorCode) !== 'IHSG' && strtoupper($sectorCode) !== 'PASAR') {
            $codeUpper = strtoupper($sectorCode);
            if (isset($this->sektors[$codeUpper])) {
                $item = $this->sektors[$codeUpper];
                $indName = $item['id'];
                $enName = $item['en'];
                $targetName = "Sektor {$indName} ({$codeUpper})";
                $query->where(function ($q) use ($codeUpper, $enName, $indName) {
                    $q->where('sp.sector_code', $codeUpper)
                      ->orWhere('ms.sector', $enName)
                      ->orWhere('ms.sector', $indName)
                      ->orWhere('ms.sub_industry_code', 'LIKE', "{$codeUpper}%");
                });
            } else {
                // Cari apakah sectorCode adalah nama bahasa Inggris atau Indonesia
                $matchedCode = null;
                foreach ($this->sektors as $code => $item) {
                    if (strcasecmp($item['id'], $sectorCode) === 0 || strcasecmp($item['en'], $sectorCode) === 0) {
                        $matchedCode = $code;
                        break;
                    }
                }

                if ($matchedCode) {
                    $item = $this->sektors[$matchedCode];
                    $indName = $item['id'];
                    $enName = $item['en'];
                    $targetName = "Sektor {$indName} ({$matchedCode})";
                    $query->where(function ($q) use ($matchedCode, $enName, $indName) {
                        $q->where('sp.sector_code', $matchedCode)
                          ->orWhere('ms.sector', $enName)
                          ->orWhere('ms.sector', $indName)
                          ->orWhere('ms.sub_industry_code', 'LIKE', "{$matchedCode}%");
                    });
                } else {
                    // Sub-industri nama atau sub_industry_code
                    $targetName = "Sub-Industri {$sectorCode}";
                    $query->where(function ($q) use ($sectorCode) {
                        $q->where('ms.sub_industry', 'LIKE', "%{$sectorCode}%")
                          ->orWhere('ms.sub_industry_code', $sectorCode)
                          ->orWhere('ms.sector', 'LIKE', "%{$sectorCode}%");
                    });
                }
            }
        }

        $rows = $query->select([
            'sp.kode',
            'sp.close',
            DB::raw('COALESCE(NULLIF(sp.weight_for_index, 0), NULLIF(sp.listed_shares, 0), 1) as ff'),
            DB::raw('COALESCE(NULLIF(sp.listed_shares, 0), 1) as listed'),
            DB::raw('COALESCE(NULLIF(ef.eps, 0), NULLIF(ms.eps, 0), NULLIF(ms.avg_eps, 0), 0) as eps')
        ])->get();

        $totalKap = 0.0;
        $totalLaba = 0.0;
        $peRatios = [];
        $validCount = 0;

        foreach ($rows as $r) {
            $close = (float) $r->close;
            $eps = (float) $r->eps;
            $shares = ($metode === 'ff_laba') ? (float) $r->ff : (float) $r->listed;

            // Buang emiten rugi jika metode ff_laba atau listed_laba
            if ($eps <= 0 || $shares <= 0) {
                continue;
            }

            $totalKap += ($close * $shares);
            $totalLaba += ($eps * $shares);
            $peRatios[] = $close / $eps;
            $validCount++;
        }

        if ($metode === 'median') {
            $peSektor = !empty($peRatios) ? $this->calculateMedian($peRatios) : null;
        } else {
            $peSektor = ($totalLaba > 0) ? ($totalKap / $totalLaba) : null;
        }

        return [
            'status' => 'success',
            'kelompok' => $targetName,
            'tanggal' => $date,
            'metode' => $metode,
            'pe_agregat' => $peSektor ? round($peSektor, 2) : null,
            'total_kapitalisasi_miliar' => round($totalKap / 1e9, 2),
            'total_laba_miliar' => round($totalLaba / 1e9, 2),
            'jumlah_emiten_berlaba_dihitung' => $validCount,
            'total_emiten_tercatat' => count($rows)
        ];
    }

    /**
     * Tool: Indeks Sektoral IDX Capped Free Float 9%
     */
    private function toolCalculateSectorIndex(array $args): array
    {
        $mcpController = new McpConnectorController();
        $fakeRequest = new Request($args);
        $res = $mcpController->calculateSector($fakeRequest);
        return json_decode($res->getContent(), true) ?: ['status' => 'error'];
    }

    /**
     * Tool: Get Stock EOD
     */
    private function toolGetStockEod(array $args): array
    {
        $date = $args['date'] ?? DB::table('stock_prices')->max('date');
        $ticker = $args['ticker'] ?? null;
        $limit = (int) ($args['limit'] ?? 50);

        $query = DB::table('stock_prices as sp')
            ->leftJoin('master_stocks as ms', 'ms.code', '=', 'sp.kode')
            ->where('sp.date', $date);

        if ($ticker) {
            $query->where('sp.kode', strtoupper(trim($ticker)));
        }

        $rows = $query->select([
            'sp.date', 'sp.kode', 'sp.close', 'sp.last_price as prev',
            'sp.open', 'sp.high', 'sp.low', 'sp.volume', 'sp.value',
            'sp.listed_shares', 'sp.weight_for_index', 'sp.sector_code',
            'ms.name as company_name', 'ms.sector', 'ms.sub_industry'
        ])->orderBy('sp.value', 'desc')->limit($limit)->get();

        return [
            'status' => 'success',
            'date' => $date,
            'count' => count($rows),
            'data' => $rows
        ];
    }

    /**
     * Tool: Query Financials
     */
    private function toolQueryFinancials(array $args): array
    {
        $ticker = strtoupper(trim($args['ticker'] ?? ''));
        $rows = DB::table('emiten_financials')
            ->where('kode', $ticker)
            ->orderBy('year', 'desc')
            ->orderBy('period', 'desc')
            ->limit(12)
            ->get();

        $master = DB::table('master_stocks')->where('code', $ticker)->first();

        $indRatios = null;
        if ($master && !empty($master->sub_industry)) {
            $indRatios = DB::table('industry_financial_ratios')
                ->where('sector', 'LIKE', "%{$master->sub_industry}%")
                ->orWhere('sector', 'LIKE', "%{$master->sector}%")
                ->first();
        }

        $enrichedRows = $rows->map(function ($r) use ($master) {
            $rowArr = (array) $r;
            $epsVal = (float)($rowArr['eps'] ?? 0);
            if ($epsVal == 0 && $master && (float)$master->eps != 0) {
                $rowArr['eps'] = (float)$master->eps;
            } else {
                $rowArr['eps'] = $epsVal != 0 ? $epsVal : null;
            }

            $bvpsVal = (float)($rowArr['bvps'] ?? 0);
            if ($bvpsVal == 0 && $master && (float)$master->book_value != 0) {
                $rowArr['bvps'] = (float)$master->book_value;
            } else {
                $rowArr['bvps'] = $bvpsVal != 0 ? $bvpsVal : null;
            }

            return $rowArr;
        });

        if ($enrichedRows->isEmpty() && $master) {
            $enrichedRows = collect([
                [
                    'kode' => $master->code,
                    'year' => date('Y', strtotime($master->fs_date ?: 'now')),
                    'period' => 'TTM (Master Stock)',
                    'eps' => (float) $master->eps,
                    'book_value' => (float) $master->book_value,
                    'bvps' => (float) $master->book_value,
                    'roe' => (float) $master->roe,
                    'fs_date' => $master->fs_date
                ]
            ]);
        }

        return [
            'status' => 'success',
            'ticker' => $ticker,
            'company_name' => $master->name ?? null,
            'sector' => $master->sector ?? null,
            'sub_industry' => $master->sub_industry ?? null,
            'master_ratios' => $master ? [
                'eps_ttm' => (float) $master->eps,
                'book_value' => (float) $master->book_value,
                'roe' => (float) $master->roe,
                'fs_date' => $master->fs_date,
            ] : null,
            'industry_benchmark' => $indRatios ? [
                'sector' => $indRatios->sector,
                'avg_eps' => (float) $indRatios->avg_eps,
                'avg_bvps' => (float) $indRatios->avg_bvps,
                'avg_per' => (float) $indRatios->avg_per,
                'avg_pbv' => (float) $indRatios->avg_pbv,
                'avg_der' => (float) $indRatios->avg_der,
            ] : null,
            'count' => count($enrichedRows),
            'financials' => $enrichedRows
        ];
    }

    /**
     * Tool: Safe Select Query (Strict Read-Only & SQL Injection Guarded)
     */
    private function toolRunSafeSelectQuery(array $args): array
    {
        $rawQuery = trim($args['query'] ?? '');
        if (empty($rawQuery)) {
            return ['status' => 'error', 'message' => 'Query SQL tidak boleh kosong.'];
        }

        // 1. Remove SQL comments (/* ... */, -- ..., # ...)
        $cleanQuery = preg_replace('/\/\*.*?\*\//s', '', $rawQuery);
        $cleanQuery = preg_replace('/--.*$/m', '', $cleanQuery);
        $cleanQuery = preg_replace('/#.*$/m', '', $cleanQuery);
        $cleanQuery = trim($cleanQuery);

        // 2. Reject multi-statement queries (separated by ';')
        $queryNoTrailingSemi = rtrim($cleanQuery, ';');
        if (str_contains($queryNoTrailingSemi, ';')) {
            return ['status' => 'error', 'message' => 'Multi-statement SQL (penggunaan titik koma ganda) dilarang demi keamanan database.'];
        }

        // 3. Strict prefix check: Must start with SELECT or WITH
        $upperQuery = strtoupper(trim($queryNoTrailingSemi));
        if (!str_starts_with($upperQuery, 'SELECT') && !str_starts_with($upperQuery, 'WITH')) {
            return ['status' => 'error', 'message' => 'Akses ditolak. MCP hanya diizinkan menjalankan query SELECT read-only. Operasi modifikasi atau penghapusan data dilarang keras.'];
        }

        // 4. Forbidden DDL/DML keywords regex check (word boundaries)
        $forbiddenRegex = '/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|REPLACE|GRANT|REVOKE|EXEC|EXECUTE|CALL|LOCK|INTO|SET|LOAD_FILE|OUTFILE|DUMPFILE)\b/i';
        if (preg_match($forbiddenRegex, $queryNoTrailingSemi, $matches)) {
            $matchedKeyword = strtoupper($matches[1]);
            return ['status' => 'error', 'message' => "Klausa '{$matchedKeyword}' dilarang. Seluruh operasi MCP bersifat Read-Only."];
        }

        // 5. Ensure safe LIMIT (default 50 if missing)
        if (!preg_match('/\bLIMIT\s+\d+/i', $queryNoTrailingSemi)) {
            $queryNoTrailingSemi .= ' LIMIT 50';
        }

        try {
            $rows = DB::select($queryNoTrailingSemi);
            $count = count($rows);

            if ($count > 100) {
                $rows = array_slice($rows, 0, 100);
            }

            return [
                'status' => 'success',
                'count' => $count,
                'data' => $rows
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'error',
                'message' => 'Gagal mengeksekusi query SQL: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Tool: Analisis Valuasi P/E Historis Emiten (Metodologi Avenir)
     */
    private function toolCalculateStockPeValuation(array $args): array
    {
        $ticker = strtoupper(trim($args['ticker'] ?? 'AADI'));
        $period = strtolower(trim($args['period'] ?? '3y'));

        $stock = DB::table('master_stocks')->where('code', $ticker)->first();
        if (!$stock) {
            return ['status' => 'error', 'message' => "Emiten {$ticker} tidak ditemukan."];
        }

        $spLatest = DB::table('stock_prices')->where('kode', $ticker)->where('listed_shares', '>', 0)->orderBy('date', 'desc')->first();
        $defaultShares = $spLatest ? (float)$spLatest->listed_shares : null;

        $finRows = DB::table('emiten_financials')
            ->where('kode', $ticker)
            ->orderBy('year', 'asc')
            ->orderBy('period', 'asc')
            ->get();

        $priceRows = DB::table('stock_prices')
            ->where('kode', $ticker)
            ->where('close', '>', 0)
            ->orderBy('date', 'asc')
            ->get(['date', 'close']);

        if ($finRows->isEmpty() || $priceRows->isEmpty()) {
            return ['status' => 'error', 'message' => "Data harga atau laporan keuangan {$ticker} belum lengkap."];
        }

        $getQNum = function ($pStr) {
            $p = strtoupper((string)$pStr);
            if (str_contains($p, 'Q1') || str_contains($p, '-03-')) return 1;
            if (str_contains($p, 'Q2') || str_contains($p, '-06-')) return 2;
            if (str_contains($p, 'Q3') || str_contains($p, '-09-')) return 3;
            if (str_contains($p, 'Q4') || str_contains($p, '-12-') || str_contains($p, 'FY')) return 4;
            return 1;
        };

        $getFilingDate = function ($yr, $q) {
            if ($q === 1) return "{$yr}-04-30";
            if ($q === 2) return "{$yr}-08-31";
            if ($q === 3) return "{$yr}-10-31";
            if ($q === 4) return ($yr + 1) . "-03-31";
            return "{$yr}-04-30";
        };

        $qByYear = [];
        foreach ($finRows as $r) {
            $y = (int)$r->year;
            $q = $getQNum($r->period ?? $r->quarter);
            $qByYear[$y][$q] = $r;
        }

        $filings = [];
        foreach ($finRows as $r) {
            $y = (int)$r->year;
            $q = $getQNum($r->period ?? $r->quarter);
            $sh = (float)($r->shares_outstanding ?: ($defaultShares ?: 1));
            if ($sh < 1e6) $sh *= 1e9;

            $poCurr = $r->net_profit_parent ?: $r->net_profit;
            $poPrev = isset($qByYear[$y - 1][$q]) ? ($qByYear[$y - 1][$q]->net_profit_parent ?: $qByYear[$y - 1][$q]->net_profit) : null;
            $poFyPrev = isset($qByYear[$y - 1][4]) ? ($qByYear[$y - 1][4]->net_profit_parent ?: $qByYear[$y - 1][4]->net_profit) : null;

            $ttmPo = null;
            if ($poCurr !== null && $poPrev !== null && $poFyPrev !== null) {
                $ttmPo = (float)$poFyPrev + (float)$poCurr - (float)$poPrev;
            } elseif ($q === 4 && $poCurr !== null) {
                $ttmPo = (float)$poCurr;
            }

            $epsVal = null;
            if ($ttmPo !== null && $sh > 0) {
                if (abs($ttmPo) >= 1e11) {
                    $epsVal = round($ttmPo / $sh, 2);
                } else {
                    $epsVal = round(($ttmPo * 1e9) / $sh, 2);
                }
            } elseif ($r->eps && (float)$r->eps > 0) {
                $epsVal = (float)$r->eps;
            }

            if ($epsVal !== null && $epsVal > 0) {
                $fDate = $getFilingDate($y, $q);
                $filings[] = ['date' => $fDate, 'eps' => $epsVal, 'period' => "{$y} Q{$q}"];
            }
        }

        usort($filings, fn($a, $b) => strcmp($a['date'], $b['date']));

        $dailyPe = [];
        foreach ($priceRows as $p) {
            $dStr = substr((string)$p->date, 0, 10);
            $closePx = (float)$p->close;
            if ($closePx <= 0) continue;

            $activeEps = null;
            for ($k = count($filings) - 1; $k >= 0; $k--) {
                if ($filings[$k]['date'] <= $dStr) {
                    $activeEps = $filings[$k]['eps'];
                    break;
                }
            }

            if ($activeEps !== null && $activeEps > 0) {
                $peVal = round($closePx / $activeEps, 2);
                $dailyPe[] = [
                    'date' => $dStr,
                    'close' => $closePx,
                    'eps_ttm' => $activeEps,
                    'pe' => $peVal,
                ];
            }
        }

        if (empty($dailyPe)) {
            return ['status' => 'error', 'message' => 'Tidak ada deret data P/E valid.'];
        }

        // Filter periode
        $lastDate = Carbon::parse(end($dailyPe)['date']);
        $yrsMap = ['1y' => 1, '3y' => 3, '5y' => 5];
        if (isset($yrsMap[$period])) {
            $limitDate = $lastDate->copy()->subYears($yrsMap[$period])->toDateString();
            $filteredSeries = array_values(array_filter($dailyPe, fn($x) => $x['date'] >= $limitDate));
        } else {
            $filteredSeries = $dailyPe;
        }

        $validPes = array_values(array_filter(array_column($filteredSeries, 'pe'), fn($x) => $x !== null && $x > 0));
        if (empty($validPes)) {
            return ['status' => 'error', 'message' => 'Deret P/E valid tidak mencukupi.'];
        }

        $normPe = function ($v) {
            if ($v > 70) {
                return 70 + log($v - 69);
            }
            return $v;
        };

        $normSeries = array_map($normPe, $validPes);
        sort($normSeries);

        $len = count($normSeries);
        $drop = ($len >= 10) ? (int)floor($len * 0.10) : 0;
        $trimmed = ($drop > 0) ? array_slice($normSeries, $drop, $len - 2 * $drop) : $normSeries;

        $meanVal = round(array_sum($trimmed) / count($trimmed), 2);
        $tLen = count($trimmed);
        $variance = 0;
        if ($tLen > 1) {
            foreach ($trimmed as $tv) {
                $variance += ($tv - $meanVal) ** 2;
            }
            $variance /= ($tLen - 1);
        }
        $sdTrim = sqrt($variance);
        $sdVal = round($sdTrim / 0.70, 2);

        $curPe = end($dailyPe)['pe'];
        $curNorm = $normPe($curPe);

        $countLess = 0;
        $countEqual = 0;
        foreach ($validPes as $pv) {
            if ($pv < $curPe) $countLess++;
            elseif ($pv == $curPe) $countEqual++;
        }
        $pctlVal = round((($countLess + 0.5 * $countEqual) / count($validPes)) * 100, 1);

        if ($curPe <= 0) {
            $status = 'Rugi';
        } elseif ($curNorm > $meanVal + 2 * $sdVal) {
            $status = 'Sangat Mahal';
        } elseif ($curNorm > $meanVal + $sdVal) {
            $status = 'Mahal';
        } elseif ($curNorm < $meanVal - 2 * $sdVal) {
            $status = 'Sangat Murah';
        } elseif ($curNorm < $meanVal - $sdVal) {
            $status = 'Murah';
        } else {
            $status = 'Wajar';
        }

        $bandLow = max(0.1, round($meanVal - $sdVal, 2));
        $bandHigh = round($meanVal + $sdVal, 2);

        return [
            'status' => 'success',
            'ticker' => $ticker,
            'nama' => $stock->name,
            'sektor' => $stock->sector,
            'sub_industri' => $stock->sub_industry,
            'periode_jendela' => $period,
            'tanggal_terkini' => end($dailyPe)['date'],
            'harga_terakhir' => end($dailyPe)['close'],
            'eps_ttm_terkini' => end($dailyPe)['eps_ttm'],
            'pe_terkini' => $curPe,
            'status_valuasi' => $status,
            'mean_pe' => $meanVal,
            'standar_deviasi' => $sdVal,
            'kisaran_wajar' => "{$bandLow} – {$bandHigh}",
            'persentil' => "{$pctlVal}%",
            'pita_deviasi_standar' => [
                '-2sd' => max(0.1, round($meanVal - 2 * $sdVal, 2)),
                '-1sd' => $bandLow,
                'mean' => $meanVal,
                '+1sd' => $bandHigh,
                '+2sd' => round($meanVal + 2 * $sdVal, 2),
            ]
        ];
    }

    private function calculateMedian(array $arr): float
    {
        sort($arr);
        $count = count($arr);
        if ($count === 0) return 0.0;
        $mid = (int) floor($count / 2);
        if ($count % 2 === 0) {
            return ($arr[$mid - 1] + $arr[$mid]) / 2.0;
        }
        return (float) $arr[$mid];
    }

    /**
     * MCP Resources: List raw financial document and knowledge pool resources
     */
    private function getResourcesList(string $scope = 'full'): array
    {
        if (in_array($scope, ['news', 'articles', 'marketing'], true)) {
            return [];
        }
        $resources = [
            [
                'uri' => 'pool://summary',
                'name' => 'Avenir Research & Article Knowledge Pool Summary',
                'description' => 'Statistik ringkasan pool pengetahuan publikasi riset, tesis valuasi emiten, dan artikel edukasi Avenir',
                'mimeType' => 'application/json'
            ],
            [
                'uri' => 'research://latest',
                'name' => 'Latest Research Publications',
                'description' => 'Daftar publikasi riset saham emiten paling mutakhir di platform Avenir',
                'mimeType' => 'application/json'
            ],
            [
                'uri' => 'articles://latest',
                'name' => 'Latest Articles & News',
                'description' => 'Daftar artikel edukasi dan berita pasar terbaru di platform Avenir',
                'mimeType' => 'application/json'
            ]
        ];

        try {
            $uploads = DB::table('financial_ratio_uploads')
                ->where('status', 'completed')
                ->orderBy('id', 'desc')
                ->limit(30)
                ->get();

            foreach ($uploads as $u) {
                $resources[] = [
                    'uri' => "financials://raw/{$u->id}",
                    'name' => "Raw Financial Document: {$u->filename}",
                    'description' => "Dokumen mentah laporan keuangan {$u->filename} (Upload ID {$u->id}, Tipe {$u->upload_type})",
                    'mimeType' => 'text/plain'
                ];
            }
        } catch (\Throwable $e) {
            // Abaikan error DB jika tabel belum ready
        }

        return $resources;
    }

    /**
     * MCP Resources: Read specific raw financial document resource
     */
    private function readResource(string $uri): array
    {
        try {
            if ($uri === 'pool://summary') {
                $result = $this->toolGetResearchPoolSummary([]);
                return [
                    'contents' => [
                        [
                            'uri' => $uri,
                            'mimeType' => 'application/json',
                            'text' => json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                        ]
                    ]
                ];
            }

            if ($uri === 'research://latest') {
                $result = $this->toolSearchResearches(['limit' => 15]);
                return [
                    'contents' => [
                        [
                            'uri' => $uri,
                            'mimeType' => 'application/json',
                            'text' => json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                        ]
                    ]
                ];
            }

            if ($uri === 'articles://latest') {
                $result = $this->toolSearchArticles(['limit' => 15]);
                return [
                    'contents' => [
                        [
                            'uri' => $uri,
                            'mimeType' => 'application/json',
                            'text' => json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                        ]
                    ]
                ];
            }

            if (preg_match('/financials:\/\/raw\/(\d+)/', $uri, $matches)) {
                $uploadId = (int)$matches[1];
                $result = $this->toolReadRawFinancialDocument(['upload_id' => $uploadId, 'max_rows' => 150]);
                return [
                    'contents' => [
                        [
                            'uri' => $uri,
                            'mimeType' => 'text/plain',
                            'text' => json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                        ]
                    ]
                ];
            }
            return [
                'contents' => [
                    [
                        'uri' => $uri,
                        'mimeType' => 'text/plain',
                        'text' => json_encode(['error' => 'URI resource tidak valid.'], JSON_PRETTY_PRINT)
                    ]
                ]
            ];
        } catch (\Throwable $e) {
            return [
                'contents' => [
                    [
                        'uri' => $uri,
                        'mimeType' => 'text/plain',
                        'text' => json_encode(['error' => $e->getMessage()], JSON_PRETTY_PRINT)
                    ]
                ]
            ];
        }
    }

    /**
     * Tool: Melihat daftar dokumen mentah laporan keuangan yang diunggah
     */
    private function toolListRawFinancialDocuments(array $args): array
    {
        $ticker = isset($args['ticker']) ? strtoupper(trim($args['ticker'])) : null;
        $uploadType = $args['upload_type'] ?? 'all';
        $limit = min(100, max(1, (int)($args['limit'] ?? 30)));
        $offset = max(0, (int)($args['offset'] ?? 0));

        $query = DB::table('financial_ratio_uploads');
        if ($ticker) {
            $query->where('filename', 'like', "%{$ticker}%");
        }
        if ($uploadType !== 'all') {
            $query->where('upload_type', $uploadType);
        }

        $totalCount = $query->count();
        $records = $query->orderBy('id', 'desc')
            ->offset($offset)
            ->limit($limit)
            ->get();

        $docs = [];
        foreach ($records as $r) {
            $diskPath = null;
            if ($r->file_path) {
                $candidatePaths = [
                    Storage::disk('local')->path($r->file_path),
                    storage_path('app/' . $r->file_path),
                    storage_path('app/private/' . $r->file_path),
                    base_path($r->file_path),
                ];
                foreach ($candidatePaths as $cp) {
                    if (File::exists($cp)) {
                        $diskPath = $cp;
                        break;
                    }
                }
            }
            $exists = $diskPath && File::exists($diskPath);
            $sizeKb = $exists ? round(File::size($diskPath) / 1024, 2) : null;
            $hasIdxPattern = (bool) preg_match('/FinancialStatement-(\d{4})-(I|II|III|IV|1|2|3|4|TAHUNAN|FY)-([A-Z0-9]+)\.xlsx/i', (string) $r->filename);

            $docs[] = [
                'id' => (int)$r->id,
                'filename' => $r->filename,
                'upload_type' => $r->upload_type,
                'status' => $r->status,
                'total_records' => $r->total_records,
                'file_exists' => $exists,
                'resolvable_on_demand' => $exists || $hasIdxPattern,
                'file_size_kb' => $sizeKb,
                'uploaded_at' => (string)$r->created_at,
                'log_message' => $r->log_message,
            ];
        }

        return [
            'status' => 'success',
            'filter_ticker' => $ticker,
            'filter_upload_type' => $uploadType,
            'total_documents' => $totalCount,
            'count_returned' => count($docs),
            'documents' => $docs,
            'audit_guide' => 'Gunakan upload_id atau filename dengan tool read_raw_financial_document untuk membaca sel, sheet, dan baris mentah laporan keuangan sebelum diolah database.'
        ];
    }

    /**
     * Tool: Membaca isi data mentah (raw sheet cells/rows) dari file Excel/XBRL asli
     */
    private function toolReadRawFinancialDocument(array $args): array
    {
        $uploadId = isset($args['upload_id']) ? (int)$args['upload_id'] : null;
        $filename = isset($args['filename']) ? trim($args['filename']) : null;
        $ticker = isset($args['ticker']) ? strtoupper(trim($args['ticker'])) : null;
        $sheetNameReq = isset($args['sheet_name']) ? trim($args['sheet_name']) : null;
        $keyword = isset($args['search_keyword']) ? trim($args['search_keyword']) : null;
        $maxRows = min(300, max(10, (int)($args['max_rows'] ?? 100)));
        $startRow = max(1, (int)($args['start_row'] ?? 1));

        $upload = null;
        if ($uploadId) {
            $upload = DB::table('financial_ratio_uploads')->where('id', $uploadId)->first();
        } elseif ($filename) {
            $upload = DB::table('financial_ratio_uploads')->where('filename', 'like', "%{$filename}%")->orderBy('id', 'desc')->first();
        } elseif ($ticker) {
            $upload = DB::table('financial_ratio_uploads')->where('filename', 'like', "%{$ticker}%")->orderBy('id', 'desc')->first();
        }

        if (!$upload) {
            return [
                'status' => 'error',
                'message' => "Dokumen laporan keuangan tidak ditemukan. Gunakan tool list_raw_financial_documents untuk melihat daftar file mentah yang tersedia."
            ];
        }

        $resolved = $this->resolveRawFinancialDocumentPath($upload);
        $fullPath = $resolved['path'] ?? null;
        $resolvedSource = $resolved['source'] ?? 'none';

        if (!$fullPath || !File::exists($fullPath)) {
            return [
                'status' => 'error',
                'message' => "File mentah '{$upload->filename}' (ID {$upload->id}) tidak ditemukan di storage lokal, R2, maupun fallback IDX."
            ];
        }

        $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));

        // Jika file adalah Text/XML/XBRL/JSON
        if (in_array($ext, ['xml', 'json', 'txt', 'html', 'htm'])) {
            $content = File::get($fullPath);
            $lines = explode("\n", $content);
            $totalLines = count($lines);

            $matchedLines = [];
            if ($keyword) {
                foreach ($lines as $lineIdx => $lineText) {
                    if (stripos($lineText, $keyword) !== false) {
                        $matchedLines[] = [
                            'line' => $lineIdx + 1,
                            'content' => trim($lineText)
                        ];
                        if (count($matchedLines) >= $maxRows) break;
                    }
                }
            } else {
                $slice = array_slice($lines, $startRow - 1, $maxRows, true);
                foreach ($slice as $lineIdx => $lineText) {
                    $matchedLines[] = [
                        'line' => $lineIdx + 1,
                        'content' => trim($lineText)
                    ];
                }
            }

            return [
                'status' => 'success',
                'document_id' => (int)$upload->id,
                'filename' => $upload->filename,
                'file_type' => $ext,
                'total_lines' => $totalLines,
                'search_keyword' => $keyword,
                'lines_returned' => count($matchedLines),
                'lines' => $matchedLines,
                'audit_note' => "Data mentah dibaca langsung dari file {$ext} asli tanpa perantara kalkulasi database."
            ];
        }

        // Jika file adalah Excel / Spreadsheet / CSV
        try {
            $reader = IOFactory::createReaderForFile($fullPath);
            $reader->setReadDataOnly(true);
            $sheetNames = $reader->listWorksheetNames($fullPath);

            $targetSheetName = $sheetNameReq;
            if (!$targetSheetName || !in_array($targetSheetName, $sheetNames)) {
                $targetSheetName = $sheetNames[0] ?? null;
            }

            if ($targetSheetName) {
                $reader->setLoadSheetsOnly([$targetSheetName]);
            }

            $spreadsheet = $reader->load($fullPath);
            $sheet = $spreadsheet->getActiveSheet();
            $rawRows = $sheet->toArray(null, true, true, true);

            $cleanRows = [];
            $headerRow = null;

            foreach ($rawRows as $rIdx => $rowCols) {
                $hasVal = false;
                $rowClean = [];
                foreach ($rowCols as $colLetter => $cellVal) {
                    $cStr = $cellVal !== null ? trim((string)$cellVal) : '';
                    if ($cStr !== '') {
                        $hasVal = true;
                    }
                    $rowClean[$colLetter] = $cellVal;
                }

                if (!$hasVal) continue;

                if ($headerRow === null) {
                    $headerRow = ['row_index' => $rIdx, 'cells' => $rowClean];
                }

                if ($keyword) {
                    $matchesKeyword = false;
                    foreach ($rowClean as $val) {
                        if ($val !== null && stripos((string)$val, $keyword) !== false) {
                            $matchesKeyword = true;
                            break;
                        }
                    }
                    if ($matchesKeyword) {
                        $cleanRows[] = ['row_index' => $rIdx, 'cells' => $rowClean];
                    }
                } else {
                    if ($rIdx >= $startRow && count($cleanRows) < $maxRows) {
                        $cleanRows[] = ['row_index' => $rIdx, 'cells' => $rowClean];
                    }
                }
            }

            return [
                'status' => 'success',
                'document_id' => (int)$upload->id,
                'filename' => $upload->filename,
                'source' => $resolvedSource,
                'file_type' => $ext,
                'available_sheets' => $sheetNames,
                'active_sheet' => $targetSheetName,
                'total_sheet_rows' => count($rawRows),
                'search_keyword' => $keyword,
                'header_row' => $headerRow,
                'rows_returned' => count($cleanRows),
                'rows' => array_slice($cleanRows, 0, $maxRows),
                'audit_note' => "Data mentah sel dibaca langsung dari file Excel asli ({$resolvedSource}) sheet '{$targetSheetName}'. Anda dapat memeriksa nama akun akuntansi, nomor baris, dan nilai numerik asli."
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'error',
                'message' => "Gagal membaca isi file spreadsheet: " . $e->getMessage()
            ];
        }
    }

    /**
     * Resolve raw XBRL/Excel file path on-demand: local storage -> /tmp cache -> R2 (s3) -> IDX official URL (plus ZIP extraction).
     */
    private function resolveRawFinancialDocumentPath(object $upload): array
    {
        $cacheDir = sys_get_temp_dir() . '/mcp_raw_cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }
        foreach (glob($cacheDir . '/*') ?: [] as $old) {
            if (is_file($old) && filemtime($old) < (time() - 3600)) {
                @unlink($old);
            }
        }

        $extractIfZip = function (string $filePath) use ($cacheDir, $upload): ?string {
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            if ($ext !== 'zip') {
                return $filePath;
            }
            if (!class_exists(\ZipArchive::class)) {
                return null;
            }
            $zip = new \ZipArchive();
            if ($zip->open($filePath) !== true) {
                return null;
            }
            $extracted = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (preg_match('/\.(xlsx|xls|xlsm|xml|json)$/i', (string) $name)) {
                    $dest = $cacheDir . '/u' . $upload->id . '_' . basename((string) $name);
                    $stream = $zip->getStream($name);
                    if ($stream) {
                        file_put_contents($dest, stream_get_contents($stream));
                        fclose($stream);
                        $extracted = $dest;
                        break;
                    }
                }
            }
            $zip->close();
            return $extracted;
        };

        // 1. Local storage
        if (!empty($upload->file_path)) {
            $candidates = [
                Storage::disk('local')->path($upload->file_path),
                storage_path('app/' . $upload->file_path),
                storage_path('app/private/' . $upload->file_path),
                base_path($upload->file_path),
            ];
            foreach ($candidates as $cp) {
                if (File::exists($cp)) {
                    $ready = $extractIfZip($cp);
                    if ($ready && File::exists($ready)) {
                        return ['path' => $ready, 'source' => 'local'];
                    }
                }
            }
        }

        // 2. Short-lived /tmp cache (valid 1 hour)
        $safeBase = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $upload->filename);
        $cachedPath = $cacheDir . '/u' . $upload->id . '_' . $safeBase;
        if (is_file($cachedPath) && filesize($cachedPath) > 1024 && filemtime($cachedPath) >= (time() - 3600)) {
            return ['path' => $cachedPath, 'source' => 'tmp_cache'];
        }

        // 3. Cloudflare R2 (s3) direct object
        if (!empty($upload->file_path)) {
            try {
                $s3 = Storage::disk('s3');
                $r2Keys = array_unique([
                    ltrim((string) $upload->file_path, '/'),
                    'financial-ratios-uploads/' . basename((string) $upload->file_path),
                ]);
                foreach ($r2Keys as $r2Key) {
                    if ($s3->exists($r2Key)) {
                        $tmpR2 = $cacheDir . '/r2_' . $upload->id . '_' . basename($r2Key);
                        file_put_contents($tmpR2, $s3->get($r2Key));
                        $ready = $extractIfZip($tmpR2);
                        if ($ready && is_file($ready) && filesize($ready) > 1024) {
                            if ($ready !== $tmpR2) {
                                @unlink($tmpR2);
                            }
                            if ($ready !== $cachedPath) {
                                @copy($ready, $cachedPath);
                            }
                            return ['path' => $cachedPath, 'source' => 'cloudflare_r2'];
                        }
                        @unlink($tmpR2);
                    }
                }
            } catch (\Throwable) {
                // Continue to IDX fallback
            }
        }

        // 4. IDX official XBRL fallback (FinancialStatement-YYYY-Q-TICKER.xlsx)
        if (preg_match('/FinancialStatement-(\d{4})-(I|II|III|IV|1|2|3|4|TAHUNAN|FY)-([A-Z0-9]+)\.xlsx/i', (string) $upload->filename, $m)) {
            $year = $m[1];
            $qRaw = strtoupper($m[2]);
            $ticker = strtoupper($m[3]);
            $twMap = ['I' => 'TW1', '1' => 'TW1', 'II' => 'TW2', '2' => 'TW2', 'III' => 'TW3', '3' => 'TW3', 'IV' => 'Audit', '4' => 'Audit', 'TAHUNAN' => 'Audit', 'FY' => 'Audit'];
            $tw = $twMap[$qRaw] ?? 'TW3';
            $idxUrl = "https://idx.id/Portals/0/StaticData/ListedCompanies/Corporate_Actions/New_Info_JSX/Jenis_Informasi/01_Laporan_Keuangan/02_Soft_Copy_Laporan_Keuangan/Laporan%20Keuangan%20Tahun%20{$year}/{$tw}/{$ticker}/" . rawurlencode((string) $upload->filename);

            try {
                $resp = \Illuminate\Support\Facades\Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0',
                ])->timeout(20)->get($idxUrl);
                if ($resp->successful() && strlen($resp->body()) > 2048 && str_starts_with($resp->body(), 'PK')) {
                    file_put_contents($cachedPath, $resp->body());
                    return ['path' => $cachedPath, 'source' => 'idx_official'];
                }
            } catch (\Throwable) {
                // Ignore
            }
        }

        return ['path' => null, 'source' => 'none'];
    }
    /**
     * Tool: Membaca file Excel asli (.xlsx / zip) laporan keuangan IDX secara langsung
     * dan mengekstrak Laba Bersih Atribusi Entitas Induk & EPS (Earnings Per Share) per lembar saham,
     * worksheet, koordinat sel, satuan pembulatan, & mata uang.
     */
    private function toolReadFinancialXlsx(array $args): array
    {
        $ticker = strtoupper(trim($args['ticker'] ?? ''));
        if (empty($ticker)) {
            return ['status' => 'error', 'message' => "Parameter 'ticker' wajib diisi (misal: 'ADRO', 'AKRA', 'PTBA')."];
        }

        $year = isset($args['year']) ? (int)$args['year'] : null;
        $quarter = isset($args['quarter']) ? trim($args['quarter']) : null;
        $uploadId = isset($args['upload_id']) ? (int)$args['upload_id'] : null;
        $filename = isset($args['filename']) ? trim($args['filename']) : null;

        // Cari record dokumen
        $query = DB::table('financial_ratio_uploads');
        if ($uploadId) {
            $query->where('id', $uploadId);
        } elseif ($filename) {
            $query->where('filename', 'like', "%{$filename}%");
        } else {
            $query->where('filename', 'like', "%{$ticker}%");
            if ($year) {
                $query->where('filename', 'like', "%{$year}%");
            }
            if ($quarter) {
                $qNormalized = strtoupper($quarter);
                if (in_array($qNormalized, ['1', 'Q1'])) $qNormalized = '-I-';
                elseif (in_array($qNormalized, ['2', 'Q2', '6M', '6M26'])) $qNormalized = '-II-';
                elseif (in_array($qNormalized, ['3', 'Q3', '9M', '9M26'])) $qNormalized = '-III-';
                elseif (in_array($qNormalized, ['4', 'Q4', 'FY', 'TAHUNAN'])) $qNormalized = 'Tahunan';
                $query->where('filename', 'like', "%{$qNormalized}%");
            }
        }

        $candidates = $query->orderBy('id', 'desc')->get();
        if ($candidates->isEmpty()) {
            return [
                'status' => 'error',
                'ticker' => $ticker,
                'message' => "Dokumen laporan keuangan untuk ticker '{$ticker}' tidak ditemukan dalam daftar upload."
            ];
        }

        // Cari file yang fisiknya benar-benar ada di storage server
        $validUpload = null;
        $fullPath = null;
        foreach ($candidates as $cand) {
            $checkPaths = [
                storage_path('app/private/' . $cand->file_path),
                storage_path('app/' . $cand->file_path),
                base_path($cand->file_path),
            ];
            foreach ($checkPaths as $cp) {
                if (File::exists($cp)) {
                    $validUpload = $cand;
                    $fullPath = $cp;
                    break 2;
                }
            }
        }

        if (!$validUpload || !$fullPath) {
            return [
                'status' => 'error',
                'ticker' => $ticker,
                'candidates_count' => count($candidates),
                'message' => "File fisik laporan keuangan '{$ticker}' belum tersedia atau telah diarsipkan. ID upload terakhir tercatat di database: " . ($candidates[0]->id ?? '-') . " ({$candidates[0]->filename})."
            ];
        }

        $tempFile = null;
        try {
            $isZip = str_ends_with(strtolower($fullPath), '.zip');
            if ($isZip) {
                $tempFile = tempnam(sys_get_temp_dir(), 'idx_xlsx_') . '.xlsx';
                File::copy($fullPath, $tempFile);
                $loadPath = $tempFile;
            } else {
                $loadPath = $fullPath;
            }

            // Gunakan reader Xlsx yang mendukung OOXML (.xlsx)
            $reader = new \PhpOffice\PhpSpreadsheet\Reader\Xlsx();
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($loadPath);
            $sheetNames = $spreadsheet->getSheetNames();

            // 1. Ekstrak data Umum (Satuan Pembulatan, Mata Uang, Kurs Konversi, Nama Entitas) dari Sheet 1000000
            $rounding = 'Penuh';
            $currency = 'IDR';
            $entityName = '';
            $conversionRate = null;

            if (in_array('1000000', $sheetNames)) {
                $infoSheet = $spreadsheet->getSheetByName('1000000');
                $infoRows = $infoSheet->toArray(null, true, true, true);
                foreach ($infoRows as $r) {
                    $line = implode(' ', array_filter($r));
                    if (stripos($line, 'Pembulatan') !== false) {
                        foreach ($r as $c) {
                            if ($c && preg_match('/(ribu|thousand|juta|million|miliar|billion|penuh|full)/i', (string)$c)) {
                                $rounding = trim((string)$c);
                            }
                        }
                    }
                    if (stripos($line, 'Mata uang pelaporan') !== false) {
                        foreach ($r as $c) {
                            if ($c && preg_match('/(idr|usd|rupiah|dolar)/i', (string)$c)) {
                                $currency = trim((string)$c);
                            }
                        }
                    }
                    if (stripos($line, 'Kurs konversi') !== false) {
                        foreach ($r as $c) {
                            if (is_numeric($c) && (float)$c > 1000) {
                                $conversionRate = (float)$c;
                            }
                        }
                    }
                    if (stripos($line, 'Nama entitas') !== false) {
                        foreach ($r as $c) {
                            if ($c && stripos((string)$c, 'Nama entitas') === false && stripos((string)$c, 'Entity name') === false) {
                                $entityName = trim((string)$c);
                                break;
                            }
                        }
                    }
                }
            }

            $isUsd = stripos($currency, 'usd') !== false || stripos($currency, 'dollar') !== false;
            $fxRate = $isUsd ? ($conversionRate ?: 16200.0) : 1.0;

            // Hitung skala pengali resmi IDX
            $scaleMult = 1.0;
            if (stripos($rounding, 'ribu') !== false) {
                $scaleMult = 1e3;
            } elseif (stripos($rounding, 'juta') !== false) {
                $scaleMult = 1e6;
            } elseif (stripos($rounding, 'miliar') !== false) {
                $scaleMult = 1e9;
            }

            // 2. Cari baris Laba Bersih yang Diatribusikan ke Pemilik Entitas Induk & EPS
            $profitData = null;
            $epsData = null;
            $checkedSheets = [];

            foreach ($sheetNames as $sname) {
                if (str_starts_with($sname, '13') || stripos($sname, 'laba') !== false || stripos($sname, 'profit') !== false) {
                    $checkedSheets[] = $sname;
                    $sheet = $spreadsheet->getSheetByName($sname);
                    $rows = $sheet->toArray(null, true, true, true);

                    // Header periode biasanya di baris 4
                    $periodHeader = trim((string)($rows[4]['B'] ?? 'CurrentPeriod'));

                    foreach ($rows as $rIdx => $rCols) {
                        $label = trim((string)($rCols['A'] ?? ''));
                        if (empty($label)) continue;

                        // Ekstrak Laba Bersih Atribusi Entitas Induk
                        if ($profitData === null && stripos($label, 'entitas induk') !== false && stripos($label, 'laba') !== false && stripos($label, 'komprehensif') === false && stripos($label, 'per saham') === false) {
                            $rawVal = null;
                            $cellCoord = "B{$rIdx}";

                            if (isset($rCols['B']) && is_numeric($rCols['B'])) {
                                $rawVal = (float)$rCols['B'];
                                $cellCoord = "B{$rIdx}";
                            } elseif (isset($rCols['C']) && is_numeric($rCols['C'])) {
                                $rawVal = (float)$rCols['C'];
                                $cellCoord = "C{$rIdx}";
                            }

                            if ($rawVal !== null) {
                                $nominalOrg = $rawVal * $scaleMult;
                                $nominalIdr = $nominalOrg * $fxRate;
                                $valMiliar = $nominalIdr / 1e9;

                                $profitData = [
                                    'worksheet' => $sname,
                                    'cell' => $cellCoord,
                                    'account_name' => $label,
                                    'raw_value' => $rawVal,
                                    'unit' => $rounding,
                                    'currency' => $currency,
                                    'period' => $periodHeader,
                                    'fx_rate' => $fxRate,
                                    'net_profit_parent_original' => $nominalOrg,
                                    'net_profit_parent_idr' => $nominalIdr,
                                    'net_profit_parent_miliar' => round($valMiliar, 2),
                                ];
                            }
                        }

                        // Ekstrak EPS Dasar / Earnings Per Share
                        if ($epsData === null && (stripos($label, 'per saham dasar') !== false || stripos($label, 'basic earnings') !== false) && stripos($label, 'dilusian') === false && stripos($label, 'dihentikan') === false) {
                            $rawEps = null;
                            $epsCellCoord = "B{$rIdx}";

                            if (isset($rCols['B']) && is_numeric($rCols['B'])) {
                                $rawEps = (float)$rCols['B'];
                                $epsCellCoord = "B{$rIdx}";
                            } elseif (isset($rCols['C']) && is_numeric($rCols['C'])) {
                                $rawEps = (float)$rCols['C'];
                                $epsCellCoord = "C{$rIdx}";
                            }

                            if ($rawEps !== null) {
                                $epsIdr = $rawEps;
                                if ($isUsd) {
                                    $epsIdr = $rawEps * $fxRate;
                                } elseif ($scaleMult == 1000.0 && abs($rawEps) < 1.0) {
                                    $epsIdr = $rawEps * 1000.0;
                                }

                                $epsData = [
                                    'worksheet' => $sname,
                                    'cell' => $epsCellCoord,
                                    'account_name' => $label,
                                    'raw_eps' => $rawEps,
                                    'eps_idr' => round($epsIdr, 4),
                                    'period' => $periodHeader,
                                    'unit' => $isUsd ? 'USD / share' : 'IDR / share'
                                ];
                            }
                        }

                        if ($profitData !== null && $epsData !== null) {
                            break 2;
                        }
                    }
                }
            }

            return [
                'status' => 'success',
                'ticker' => $ticker,
                'entity_name' => $entityName ?: $ticker,
                'document_id' => (int)$validUpload->id,
                'filename' => $validUpload->filename,
                'file_type' => strtolower(pathinfo($validUpload->filename, PATHINFO_EXTENSION)),
                'available_sheets' => $sheetNames,
                'checked_income_sheets' => $checkedSheets,
                'currency' => $currency,
                'unit' => $rounding,
                'fx_rate' => $fxRate,
                'data' => $profitData ?: [
                    'note' => 'Baris laba atribusi induk tidak ditemukan pada sheet laba rugi terdeteksi.',
                    'currency' => $currency,
                    'unit' => $rounding
                ],
                'eps_data' => $epsData ?: [
                    'note' => 'Baris EPS tidak ditemukan pada sheet laba rugi terdeteksi.'
                ],
                'audit_note' => "Nilai dibaca langsung dari sel fisik file IDX tanpa melalui agregasi database."
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'error',
                'ticker' => $ticker,
                'filename' => $validUpload->filename,
                'message' => "Gagal membaca struktur Excel dokumen: " . $e->getMessage()
            ];
        } finally {
            if ($tempFile && File::exists($tempFile)) {
                @unlink($tempFile);
            }
        }
    }

    /**
     * Konversi konten HTML menjadi teks bersih ramah token LLM
     */
    private function cleanHtmlToText(?string $html): string
    {
        if (empty($html)) return '';
        $text = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $text = preg_replace('/<\/(p|div|h[1-6]|li|tr|blockquote)>/i', "\n", $text);
        $text = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $text);
        $text = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = explode("\n", $text);
        $cleanedLines = array_map(function($line) {
            return trim(preg_replace('/\s+/', ' ', $line));
        }, $lines);
        $text = implode("\n", $cleanedLines);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        return trim($text);
    }

    /**
     * Tool: Pencarian Katalog Riset Saham Avenir
     */
    private function toolSearchResearches(array $args): array
    {
        $ticker = !empty($args['ticker']) ? strtoupper(trim($args['ticker'])) : null;
        $keyword = !empty($args['keyword']) ? trim($args['keyword']) : null;
        $sector = !empty($args['sector']) ? trim($args['sector']) : null;
        $recommendation = !empty($args['recommendation']) ? strtoupper(trim($args['recommendation'])) : null;
        $limit = min(max((int)($args['limit'] ?? 20), 1), 50);

        $query = DB::table('research');

        if ($ticker) {
            $query->where('ticker', $ticker);
        }
        if ($keyword) {
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', "%{$keyword}%")
                  ->orWhere('subtitle', 'like', "%{$keyword}%")
                  ->orWhere('content', 'like', "%{$keyword}%")
                  ->orWhere('tags', 'like', "%{$keyword}%");
            });
        }
        if ($sector) {
            $query->where('sector', 'like', "%{$sector}%");
        }
        if ($recommendation) {
            $query->where('recommendation', 'like', "%{$recommendation}%");
        }

        if (Schema::hasColumn('research', 'status')) {
            $query->where(function($q) {
                $q->whereNull('status')->orWhere('status', 'published');
            });
        }

        $items = $query->orderBy('id', 'desc')->limit($limit)->get();

        $results = [];
        foreach ($items as $r) {
            $results[] = [
                'id' => $r->id,
                'title' => $r->title,
                'slug' => $r->slug ?? null,
                'ticker' => $r->ticker,
                'sector' => $r->sector,
                'recommendation' => $r->recommendation,
                'target_price' => $r->target_price,
                'price' => $r->price,
                'upside' => $r->upside,
                'report_type' => $r->report_type,
                'format_type' => $r->format_type ?? 'pdf',
                'is_premium' => (bool)($r->is_premium ?? false),
                'published_at' => $r->date ?? $r->created_at,
                'summary' => !empty($r->content) ? Str::limit(strip_tags($r->content), 200) : ($r->subtitle ?? null),
                'view_url' => !empty($r->slug) ? url("/katalog/{$r->slug}") : null,
            ];
        }

        return [
            'status' => 'success',
            'count' => count($results),
            'filters' => [
                'ticker' => $ticker,
                'keyword' => $keyword,
                'sector' => $sector,
                'recommendation' => $recommendation
            ],
            'researches' => $results,
            'pool_guide' => 'Gunakan tool get_research_detail dengan parameter id atau slug untuk membaca tesis dan teks konten lengkap.'
        ];
    }

    /**
     * Tool: Ambil Konten Lengkap Riset Emiten
     */
    private function toolGetResearchDetail(array $args): array
    {
        $id = !empty($args['id']) ? (int)$args['id'] : null;
        $slug = !empty($args['slug']) ? trim($args['slug']) : null;
        $ticker = !empty($args['ticker']) ? strtoupper(trim($args['ticker'])) : null;

        $query = DB::table('research');

        if ($id) {
            $query->where('id', $id);
        } elseif ($slug) {
            $query->where('slug', $slug);
        } elseif ($ticker) {
            $query->where('ticker', $ticker)->orderBy('id', 'desc');
        } else {
            return ['status' => 'error', 'message' => 'Parameter id, slug, atau ticker wajib diisi.'];
        }

        $r = $query->first();
        if (!$r) {
            return ['status' => 'error', 'message' => 'Dokumen riset tidak ditemukan.'];
        }

        $cleanText = $this->cleanHtmlToText($r->content ?? '');

        return [
            'status' => 'success',
            'research' => [
                'id' => $r->id,
                'title' => $r->title,
                'slug' => $r->slug ?? null,
                'ticker' => $r->ticker,
                'sector' => $r->sector,
                'subtitle' => $r->subtitle,
                'recommendation' => $r->recommendation,
                'target_price' => $r->target_price,
                'price' => $r->price,
                'upside' => $r->upside,
                'revenue' => $r->revenue,
                'patmi' => $r->patmi,
                'sales' => $r->sales,
                'tags' => $r->tags,
                'report_type' => $r->report_type,
                'format_type' => $r->format_type ?? 'pdf',
                'is_premium' => (bool)($r->is_premium ?? false),
                'published_at' => $r->date ?? $r->created_at,
                'pdf_url' => $r->has_pdf ? route('katalog.download', $r->id) : null,
                'view_url' => !empty($r->slug) ? url("/katalog/{$r->slug}") : null,
                'content_text' => $cleanText ?: ($r->subtitle ?? 'Tidak ada teks isi.'),
                'content_html' => ($r->format_type ?? 'pdf') === 'html' ? $r->content : null,
            ]
        ];
    }

    /**
     * Tool: Pencarian Artikel Edukasi & Berita Pasar
     */
    private function toolSearchArticles(array $args): array
    {
        $keyword = !empty($args['keyword']) ? trim($args['keyword']) : null;
        $ticker = !empty($args['ticker']) ? strtoupper(trim($args['ticker'])) : null;
        $category = !empty($args['category']) ? trim($args['category']) : null;
        $type = strtolower(trim($args['type'] ?? 'all'));
        $limit = min(max((int)($args['limit'] ?? 20), 1), 50);

        $results = [];

        // 1. Artikel Edukasi / Riset Ringkas
        if ($type === 'all' || $type === 'article') {
            $qArticles = DB::table('articles');
            if (Schema::hasColumn('articles', 'status')) {
                $qArticles->where('status', 'published');
            }
            if ($keyword) {
                $qArticles->where(function ($q) use ($keyword) {
                    $q->where('title', 'like', "%{$keyword}%")
                      ->orWhere('excerpt', 'like', "%{$keyword}%")
                      ->orWhere('content', 'like', "%{$keyword}%");
                });
            }
            if ($category) {
                $qArticles->where('category', 'like', "%{$category}%");
            }
            if ($ticker) {
                $qArticles->where(function ($q) use ($ticker) {
                    $q->where('title', 'like', "%{$ticker}%")
                      ->orWhere('content', 'like', "%{$ticker}%");
                });
            }

            $articles = $qArticles->orderBy('id', 'desc')->limit($limit)->get();
            foreach ($articles as $a) {
                $results[] = [
                    'id' => $a->id,
                    'type' => 'article',
                    'title' => $a->title,
                    'slug' => $a->slug,
                    'category' => $a->category ?? 'Artikel Riset',
                    'badge' => $a->badge ?? null,
                    'author' => $a->author ?? 'Tim Avenir Research',
                    'excerpt' => $a->excerpt ?? Str::limit(strip_tags($a->content ?? ''), 200),
                    'published_at' => $a->published_at ?? $a->created_at,
                    'is_paid' => (bool)($a->is_paid ?? false),
                    'view_url' => url("/artikel/{$a->slug}"),
                ];
            }
        }

        // 2. Berita Pasar (News)
        if (($type === 'all' || $type === 'news') && Schema::hasTable('news')) {
            $qNews = DB::table('news');
            if (Schema::hasColumn('news', 'status')) {
                $qNews->where('status', 'published');
            }
            if ($keyword) {
                $qNews->where(function ($q) use ($keyword) {
                    $q->where('title', 'like', "%{$keyword}%")
                      ->orWhere('content', 'like', "%{$keyword}%");
                });
            }
            if ($ticker) {
                $qNews->where(function ($q) use ($ticker) {
                    $q->where('title', 'like', "%{$ticker}%")
                      ->orWhere('content', 'like', "%{$ticker}%");
                });
            }

            $newsItems = $qNews->orderBy('id', 'desc')->limit($limit)->get();
            foreach ($newsItems as $n) {
                $results[] = [
                    'id' => $n->id,
                    'type' => 'news',
                    'title' => $n->title,
                    'slug' => $n->slug,
                    'category' => 'Berita Pasar',
                    'badge' => $n->badge ?? 'NEWS',
                    'author' => $n->author ?? 'Avenir News Desk',
                    'excerpt' => $n->excerpt ?? Str::limit(strip_tags($n->content ?? ''), 200),
                    'published_at' => $n->published_at ?? $n->created_at,
                    'is_paid' => (bool)($n->is_paid ?? false),
                    'view_url' => url("/news/{$n->slug}"),
                ];
            }
        }

        usort($results, fn($a, $b) => strcmp($b['published_at'] ?? '', $a['published_at'] ?? ''));
        $results = array_slice($results, 0, $limit);

        return [
            'status' => 'success',
            'count' => count($results),
            'filters' => [
                'keyword' => $keyword,
                'ticker' => $ticker,
                'category' => $category,
                'type' => $type
            ],
            'articles' => $results,
            'pool_guide' => 'Gunakan tool get_article_detail dengan parameter id atau slug untuk membaca teks konten utuh.'
        ];
    }

    /**
     * Tool: Ambil Konten Lengkap Artikel atau Berita
     */
    private function toolGetArticleDetail(array $args): array
    {
        $id = !empty($args['id']) ? (int)$args['id'] : null;
        $slug = !empty($args['slug']) ? trim($args['slug']) : null;
        $type = strtolower(trim($args['type'] ?? 'article'));

        if (!$id && !$slug) {
            return ['status' => 'error', 'message' => 'Parameter id atau slug wajib diisi.'];
        }

        $tableName = ($type === 'news' && Schema::hasTable('news')) ? 'news' : 'articles';
        $query = DB::table($tableName);

        if ($id) {
            $query->where('id', $id);
        } else {
            $query->where('slug', $slug);
        }

        $item = $query->first();

        if (!$item && $type === 'article' && Schema::hasTable('news')) {
            $queryNews = DB::table('news');
            if ($id) $queryNews->where('id', $id);
            else $queryNews->where('slug', $slug);
            $item = $queryNews->first();
            if ($item) $tableName = 'news';
        }

        if (!$item) {
            return ['status' => 'error', 'message' => "Artikel atau berita tidak ditemukan."];
        }

        $cleanText = $this->cleanHtmlToText($item->content ?? '');

        return [
            'status' => 'success',
            'type' => $tableName === 'news' ? 'news' : 'article',
            'data' => [
                'id' => $item->id,
                'title' => $item->title,
                'slug' => $item->slug,
                'category' => $item->category ?? ($tableName === 'news' ? 'Berita Pasar' : null),
                'badge' => $item->badge ?? null,
                'author' => $item->author ?? 'Tim Avenir Research',
                'excerpt' => $item->excerpt ?? null,
                'published_at' => $item->published_at ?? $item->created_at,
                'is_paid' => (bool)($item->is_paid ?? false),
                'view_url' => $tableName === 'news' ? url("/news/{$item->slug}") : url("/artikel/{$item->slug}"),
                'content_text' => $cleanText ?: 'Tidak ada teks konten.',
                'content_html' => $item->content ?? null,
            ]
        ];
    }

    /**
     * Tool: Ringkasan Seluruh Pool Pengetahuan Riset & Artikel Avenir
     */
    private function toolGetResearchPoolSummary(array $args): array
    {
        $limit = min(max((int)($args['limit'] ?? 10), 1), 30);
        $totalResearches = DB::table('research')->count();
        $totalArticles = Schema::hasTable('articles') ? DB::table('articles')->count() : 0;
        $totalNews = Schema::hasTable('news') ? DB::table('news')->count() : 0;

        $tickerCoverage = DB::table('research')
            ->select('ticker', DB::raw('count(*) as total'))
            ->whereNotNull('ticker')
            ->where('ticker', '!=', '')
            ->groupBy('ticker')
            ->orderBy('total', 'desc')
            ->limit(25)
            ->get();

        $latestResearches = DB::table('research')
            ->select('id', 'title', 'ticker', 'recommendation', 'target_price', 'date', 'slug')
            ->orderBy('id', 'desc')
            ->limit($limit)
            ->get();

        $latestArticles = Schema::hasTable('articles')
            ? DB::table('articles')
                ->select('id', 'title', 'slug', 'category', 'published_at')
                ->orderBy('id', 'desc')
                ->limit($limit)
                ->get()
            : [];

        return [
            'status' => 'success',
            'overview' => [
                'total_researches' => $totalResearches,
                'total_articles' => $totalArticles,
                'total_news' => $totalNews,
                'pool_knowledge_type' => 'Equity Research Publications, Valuation Theses, and Market Analysis Articles'
            ],
            'top_researched_tickers' => $tickerCoverage,
            'latest_researches' => $latestResearches,
            'latest_articles' => $latestArticles,
            'query_guide' => 'Gunakan search_researches atau search_articles untuk menemukan dokumen, lalu gunakan get_research_detail atau get_article_detail untuk membaca seluruh teks.'
        ];
    }

    /**
     * Endpoint HTTP GET read-only untuk batch audit Sankey Income Statement.
     */
    public function getSankeyRest(Request $request)
    {
        $authErr = $this->authenticateMcp($request);
        if ($authErr !== null) {
            return $authErr;
        }
        $args = [
            'ticker' => $request->query('ticker'),
            'tickers' => $request->query('tickers') ? explode(',', (string) $request->query('tickers')) : null,
            'offset' => $request->query('offset', 0),
            'limit' => $request->query('limit', 20),
        ];
        return response()->json($this->toolGetIncomeStatementSankey($args));
    }

    /**
     * Tool MCP: Income Statement Sankey TTM (nodes, links, nominal Rp miliar, revenue breakdown).
     */
    private function toolGetIncomeStatementSankey(array $args): array
    {
        $dataPath = storage_path('app/terminal/avenir-terminal-data.js');
        if (!is_file($dataPath)) {
            return ['status' => 'error', 'message' => 'Dataset avenir-terminal-data.js belum tersedia.'];
        }

        $raw = (string) @file_get_contents($dataPath);
        $raw = preg_replace('/^\s*window\.__TERMINAL_DB\s*=\s*/', '', $raw);
        $raw = preg_replace('/;\s*$/', '', $raw);
        $db = json_decode($raw, true);
        $issMap = [];
        if (is_array($db['iss'] ?? null)) {
            foreach ($db['iss'] as $row) {
                $c = strtoupper(trim((string) ($row['c'] ?? '')));
                if ($c !== '') {
                    $issMap[$c] = $row;
                }
            }
        } elseif (is_array($db['ISS'] ?? null)) {
            $issMap = $db['ISS'];
        }
        if (empty($issMap)) {
            return ['status' => 'error', 'message' => 'Data ISS di avenir-terminal-data.js kosong atau tidak valid.'];
        }

        $singleTicker = strtoupper(trim((string) ($args['ticker'] ?? '')));
        $tickersArg = is_array($args['tickers'] ?? null) ? $args['tickers'] : [];
        $allCodes = array_keys($issMap);
        sort($allCodes);

        if ($singleTicker !== '') {
            $selected = isset($issMap[$singleTicker]) ? [$singleTicker] : [];
        } elseif (!empty($tickersArg)) {
            $selected = [];
            foreach ($tickersArg as $t) {
                $tk = strtoupper(trim((string) $t));
                if ($tk !== '' && isset($issMap[$tk])) {
                    $selected[] = $tk;
                }
                if (count($selected) >= 50) break;
            }
        } else {
            $offset = max(0, (int) ($args['offset'] ?? 0));
            $limit = min(50, max(1, (int) ($args['limit'] ?? 20)));
            $selected = array_slice($allCodes, $offset, $limit);
        }

        $items = [];
        foreach ($selected as $code) {
            $issRow = $issMap[$code];
            if (empty($issRow['q'])) {
                $tickerPath = storage_path("app/terminal/terminal-data/{$code}.json");
                if (is_file($tickerPath)) {
                    $tJson = json_decode((string) @file_get_contents($tickerPath), true);
                    if (is_array($tJson['QREAL'] ?? null)) {
                        $issRow['q'] = $tJson['QREAL'];
                    }
                }
            }
            $items[] = $this->computeSankeyTtmForIssuer($code, $issRow);
        }

        return [
            'status' => 'success',
            'total_issuers' => count($allCodes),
            'returned_count' => count($items),
            'unit' => 'Rp miliar',
            'updated_at' => $db['updated_at'] ?? null,
            'items' => $singleTicker !== '' ? ($items[0] ?? null) : $items,
        ];
    }

    private function computeSankeyTtmForIssuer(string $code, array $iss): array
    {
        $q = $iss['q'] ?? [];
        $labels = $q['labels'] ?? [];
        $revArr = $q['rev_q'] ?? ($q['rev'] ?? []);
        $gpArr = $q['gp_q'] ?? ($q['gp'] ?? []);
        $opArr = $q['op_q'] ?? ($q['op'] ?? []);
        $ebitdaArr = $q['ebitda_q'] ?? ($q['ebitda'] ?? []);
        $ebtArr = $q['ebt_q'] ?? ($q['ebt'] ?? ($q['pbt'] ?? []));
        $niArr = $q['ni_q'] ?? ($q['ni'] ?? []);
        $poArr = $q['po_q'] ?? ($q['po'] ?? $niArr);
        $sellArr = $q['selling_expenses'] ?? [];
        $gnaArr = $q['general_admin_expenses'] ?? [];
        $otherOpIncArr = $q['other_operating_income'] ?? [];
        $otherOpExpArr = $q['other_operating_expenses'] ?? [];
        $intArr = $q['interest_expense'] ?? [];
        $assocArr = $q['share_profit_associate'] ?? [];
        $jvArr = $q['share_profit_jv'] ?? [];
        $finIncArr = $q['finance_income'] ?? [];
        $nonOpIncArr = $q['other_non_operating_income'] ?? [];
        $nonOpExpArr = $q['other_non_operating_expense'] ?? [];
        $segArr = $q['rev_segments'] ?? [];

        $validIdxs = [];
        foreach ($revArr as $i => $v) {
            if ($v !== null && (float) $v != 0.0) {
                $validIdxs[] = $i;
            }
        }
        $qIdxs = array_slice($validIdxs, -4);
        if (empty($qIdxs)) {
            return ['ticker' => $code, 'name' => $iss['n'] ?? $code, 'status' => 'no_data'];
        }

        $sumField = function (array $arr) use ($qIdxs): ?float {
            $s = 0.0;
            $has = false;
            foreach ($qIdxs as $i) {
                if (isset($arr[$i]) && $arr[$i] !== null) {
                    $s += (float) $arr[$i];
                    $has = true;
                }
            }
            return $has ? $s : null;
        };

        // Konversi ke Rp juta (internal Sankey unit), lalu output akhir dalam Rp miliar (/1000)
        $rev = ($sumField($revArr) ?? 0.0) * 1000.0;
        $gp = ($v = $sumField($gpArr)) !== null ? $v * 1000.0 : null;
        $op = ($v = $sumField($opArr)) !== null ? $v * 1000.0 : null;
        $ebitda = ($v = $sumField($ebitdaArr)) !== null ? $v * 1000.0 : null;
        $ebt = ($sumField($ebtArr) ?? 0.0) * 1000.0;
        $ni = ($sumField($niArr) ?? 0.0) * 1000.0;
        $po = ($v = $sumField($poArr)) !== null ? $v * 1000.0 : null;
        $sellExp = abs(($sumField($sellArr) ?? 0.0) * 1000.0);
        $gnaExp = abs(($sumField($gnaArr) ?? 0.0) * 1000.0);
        $otherOpInc = abs(($sumField($otherOpIncArr) ?? 0.0) * 1000.0);
        $otherOpExp = abs(($sumField($otherOpExpArr) ?? 0.0) * 1000.0);
        $intExp = abs(($sumField($intArr) ?? 0.0) * 1000.0);
        $assocVal = ($sumField($assocArr) ?? 0.0) * 1000.0;
        $jvVal = ($sumField($jvArr) ?? 0.0) * 1000.0;
        $finIncVal = ($sumField($finIncArr) ?? 0.0) * 1000.0;
        $nonOpInc = abs(($sumField($nonOpIncArr) ?? 0.0) * 1000.0);
        $nonOpExp = abs(($sumField($nonOpExpArr) ?? 0.0) * 1000.0);

        $qFirst = $labels[$qIdxs[0]] ?? '';
        $qLast = $labels[end($qIdxs)] ?? '';
        $period = count($qIdxs) === 4 ? "TTM ({$qFirst}–{$qLast})" : "{$qLast} · kuartalan";

        if ($rev <= 0) {
            return ['ticker' => $code, 'name' => $iss['n'] ?? $code, 'period' => $period, 'status' => 'non_positive_revenue'];
        }

        $isBankSector = strtolower(trim((string) ($iss['si'] ?? ($iss['sub_industry'] ?? '')))) === 'banks';
        if ($isBankSector) {
            $intInc = ($finIncVal > 0 && $rev < $finIncVal * 0.25) ? $finIncVal : $rev;
            $intExpBank = $intExp;
            $nii = $gp !== null ? $gp : ($intInc - $intExpBank);
            if ($intExpBank <= 0.01 && $gp !== null && $intInc > $gp) {
                $intExpBank = $intInc - $gp;
            } elseif ($gp !== null && $intInc > $gp && abs(($intInc - $gp) - $intExpBank) > max(1.0, $intInc * 0.02)) {
                $intExpBank = $intInc - $gp;
            }

            $nodes = [];
            $links = [];
            $addN = function (string $id, string $l, int $c, float $v, string $k, ?float $signed = null) use (&$nodes) {
                $nodes[] = [
                    'id' => $id,
                    'label' => $l,
                    'col' => $c,
                    'value_billion' => round(max(abs($v), 0.1) / 1000.0, 3),
                    'signed_billion' => round(($signed ?? $v) / 1000.0, 3),
                    'kind' => $k,
                ];
            };
            $addN('rev', 'Pendapatan bunga', 0, $intInc, 'p');

            $stages = [];
            $stages[] = [
                'l' => $nii >= 0 ? 'Pendapatan bunga bersih' : 'Beban bunga bersih',
                'signed' => $nii,
                'cost' => $intExpBank > 0.01 ? [['Beban bunga', $intExpBank]] : [],
                'inc' => [],
            ];
            $curV = $nii;

            if ($op !== null) {
                $opCost = [];
                $opInc = [];
                $netOpexFromNii = $nii - $op;
                if ($otherOpInc > 0.01) {
                    $opInc[] = ['Pendapatan nonbunga', $otherOpInc];
                }
                $totalOpexNeed = $netOpexFromNii + $otherOpInc;
                if ($gnaExp > 0.01) {
                    if ($otherOpInc <= 0.01 && $gnaExp + $otherOpExp > $netOpexFromNii) {
                        $impliedNonInt = ($gnaExp + $otherOpExp) - $netOpexFromNii;
                        if ($impliedNonInt > max(0.5, $intInc * 0.0005)) {
                            $opInc[] = ['Pendapatan nonbunga & lainnya', $impliedNonInt];
                        }
                        $opCost[] = ['Beban umum & administrasi', $gnaExp];
                        if ($otherOpExp > 0.01) {
                            $opCost[] = ['CKPN & beban operasional lainnya', $otherOpExp];
                        }
                    } else {
                        $opCost[] = ['Beban umum & administrasi', $gnaExp];
                        $remOpex = $totalOpexNeed - $gnaExp;
                        if ($otherOpExp > 0.01 && $otherOpExp <= $remOpex + 1.0) {
                            $opCost[] = ['CKPN & beban operasional lainnya', $otherOpExp];
                            $rem2 = $remOpex - $otherOpExp;
                            if ($rem2 > $intInc * 0.002) {
                                $opCost[] = ['Beban operasional lainnya', $rem2];
                            }
                        } elseif ($remOpex > $intInc * 0.002) {
                            $opCost[] = ['CKPN & beban operasional lainnya (netto)', $remOpex];
                        }
                    }
                } else {
                    if ($totalOpexNeed > $intInc * 0.002) {
                        $opCost[] = ['CKPN & beban operasional (netto)', $totalOpexNeed];
                    } elseif ($totalOpexNeed < -$intInc * 0.002) {
                        $opInc[] = ['Pendapatan nonbunga (netto)', abs($totalOpexNeed)];
                    }
                }
                $stages[] = ['l' => $op >= 0 ? 'Laba operasional' : 'Rugi operasional', 'signed' => $op, 'cost' => $opCost, 'inc' => $opInc];
                $curV = $op;
            }

            $nonOpDiff = $ebt - $curV;
            $ebtCost = [];
            $ebtInc = [];
            $remNonOp = $nonOpDiff;
            if (abs($assocVal) > 0.01) {
                if ($assocVal > 0) $ebtInc[] = ['Laba entitas asosiasi', $assocVal];
                else $ebtCost[] = ['Rugi entitas asosiasi', abs($assocVal)];
                $remNonOp -= $assocVal;
            }
            if (abs($jvVal) > 0.01) {
                if ($jvVal > 0) $ebtInc[] = ['Laba ventura bersama', $jvVal];
                else $ebtCost[] = ['Rugi ventura bersama', abs($jvVal)];
                $remNonOp -= $jvVal;
            }
            if ($nonOpInc > 0.01) {
                $ebtInc[] = ['Pendapatan bukan operasional', $nonOpInc];
                $remNonOp -= $nonOpInc;
            }
            if ($nonOpExp > 0.01) {
                $ebtCost[] = ['Beban bukan operasional', $nonOpExp];
                $remNonOp += $nonOpExp;
            }
            if ($remNonOp < -max(0.5, $intInc * 0.0005)) {
                $ebtCost[] = [count($ebtCost) ? 'Beban bukan operasional lainnya' : 'Beban bukan operasional', abs($remNonOp)];
            } elseif ($remNonOp > max(0.5, $intInc * 0.0005)) {
                $ebtInc[] = [count($ebtInc) ? 'Pendapatan bukan operasional lainnya' : 'Pendapatan bukan operasional', $remNonOp];
            }
            if (!empty($ebtCost) || !empty($ebtInc) || $curV != $ebt) {
                $stages[] = ['l' => $ebt >= 0 ? 'Laba sebelum pajak' : 'Rugi sebelum pajak', 'signed' => $ebt, 'cost' => $ebtCost, 'inc' => $ebtInc];
                $curV = $ebt;
            }

            $taxDiff = $curV - $ni;
            $stages[] = [
                'l' => $ni >= 0 ? 'Laba bersih' : 'Rugi bersih',
                'signed' => $ni,
                'cost' => $taxDiff > 0 ? [['Beban pajak penghasilan', $taxDiff]] : [],
                'inc' => $taxDiff < 0 ? [['Manfaat pajak penghasilan', abs($taxDiff)]] : [],
            ];

            $prev = 'rev';
            $pv = $intInc;
            foreach ($stages as $si => $s) {
                $col = $si + 1;
                $id = "m{$si}";
                $co = $s['cost'];
                $ic = $s['inc'];
                $cs = array_sum(array_map(fn($x) => $x[1], $co));
                $rawNet = $s['signed'] ?? ($pv - $cs + array_sum(array_map(fn($x) => $x[1], $ic)));
                $isLoss = $rawNet < 0;
                foreach ($co as $idx => $x) {
                    if ($x[1] <= 0) continue;
                    $addN("{$id}c{$idx}", $x[0], $col, $x[1], 'c');
                    $links[] = ['source' => $prev, 'target' => "{$id}c{$idx}", 'value_billion' => round($x[1] / 1000.0, 3)];
                }
                foreach ($ic as $idx => $x) {
                    if ($x[1] <= 0) continue;
                    $addN("{$id}i{$idx}", $x[0], $col - 1, $x[1], 'p');
                    $links[] = ['source' => "{$id}i{$idx}", 'target' => $id, 'value_billion' => round($x[1] / 1000.0, 3)];
                }
                if ($pv >= 0 && $isLoss) {
                    $defId = "{$id}def";
                    $addN($defId, 'Defisit ' . mb_strtolower(preg_replace('/^(Rugi|Laba)\s+/i', '', $s['l'])), $col - 1, abs($rawNet), 'c', $rawNet);
                    $links[] = ['source' => $defId, 'target' => $id, 'value_billion' => round(abs($rawNet) / 1000.0, 3)];
                } elseif ($pv - $cs > 0) {
                    $links[] = ['source' => $prev, 'target' => $id, 'value_billion' => round(($pv - $cs) / 1000.0, 3)];
                } elseif ($pv < 0 && $isLoss) {
                    $links[] = ['source' => $prev, 'target' => $id, 'value_billion' => round(min(abs($pv), abs($rawNet)) / 1000.0, 3)];
                }
                $addN($id, $s['l'], $col, $rawNet, $isLoss ? 'c' : 'p', $rawNet);
                $prev = $id;
                $pv = $rawNet;
            }

            if ($po !== null && abs($ni) > 0 && abs($ni - $po) > max(0.5, abs($ni) * 0.0005)) {
                $lastCol = count($stages) + 1;
                $nci = $ni - $po;
                $addN('po', $po >= 0 ? 'Laba pemilik entitas induk' : 'Rugi entitas induk', $lastCol, abs($po), $po >= 0 ? 'p' : 'c', $po);
                $addN('nci', 'Laba kepentingan nonpengendali', $lastCol, abs($nci), $nci >= 0 ? 'p' : 'c', $nci);
                $links[] = ['source' => $prev, 'target' => 'po', 'value_billion' => round(abs($po) / 1000.0, 3)];
                $links[] = ['source' => $prev, 'target' => 'nci', 'value_billion' => round(abs($nci) / 1000.0, 3)];
            }

            return [
                'ticker' => $code,
                'name' => $iss['n'] ?? $code,
                'sector' => $iss['s'] ?? null,
                'sub_industry' => $iss['si'] ?? 'Banks',
                'engine' => 'banking',
                'period' => $period,
                'status' => 'ok',
                'summary' => [
                    'interest_income_billion' => round($intInc / 1000.0, 3),
                    'interest_expense_billion' => round($intExpBank / 1000.0, 3),
                    'net_interest_income_billion' => round($nii / 1000.0, 3),
                    'operating_profit_billion' => $op !== null ? round($op / 1000.0, 3) : null,
                    'ebt_billion' => round($ebt / 1000.0, 3),
                    'net_income_billion' => round($ni / 1000.0, 3),
                    'net_income_parent_billion' => $po !== null ? round($po / 1000.0, 3) : null,
                ],
                'nodes' => $nodes,
                'links' => $links,
            ];
        }

        // Revenue breakdown TTM dengan Universal Category Normalization
        $parentRe = '/^(tipe pendapatan|type of revenue|jumlah pendapatan|total revenue|total|jumlah|subtotal|penjualan dan pendapatan usaha|sales and revenue)$/i';
        $subRe = '/^(pendapatan dari produk|pendapatan dari jasa|pendapatan produk|pendapatan jasa|revenue from products|revenue from services|total produk|total jasa|jumlah produk|jumlah jasa)$/i';
        $canonMap = [
            'ethanol' => 'etanol', 'carbon dioxide' => 'karbon dioksida', 'fertilizer' => 'pupuk', 'fertilizers' => 'pupuk',
            'others' => 'lainnya', 'other' => 'lainnya', 'lain lain' => 'lainnya', 'coal' => 'batubara',
            'coal sales' => 'penjualan batubara', 'logistics' => 'logistik', 'gold' => 'emas',
            'nickel ore' => 'bijih nikel', 'ferronickel' => 'feronikel',
        ];
        $prettyMap = [
            'etanol' => 'Etanol', 'karbon dioksida' => 'Karbon dioksida', 'pupuk' => 'Pupuk', 'lainnya' => 'Lainnya',
            'batubara' => 'Batubara', 'penjualan batubara' => 'Penjualan batubara', 'logistik' => 'Logistik',
            'emas' => 'Emas', 'bijih nikel' => 'Bijih nikel', 'feronikel' => 'Feronikel',
        ];
        $segLabels = [];
        $getCleanSegs = function (int $idx) use ($segArr, $parentRe, $subRe, $canonMap, $prettyMap, &$segLabels): array {
            $arr = is_array($segArr[$idx] ?? null) ? $segArr[$idx] : [];
            $hasLeaf = false;
            foreach ($arr as $s) {
                $nm = trim((string) ($s['name'] ?? ($s['label'] ?? '')));
                $val = (float) ($s['value'] ?? ($s['val'] ?? 0));
                if ($nm !== '' && $val > 0 && !preg_match($parentRe, $nm) && !preg_match($subRe, $nm)) {
                    $hasLeaf = true;
                    break;
                }
            }
            $merged = [];
            foreach ($arr as $s) {
                $rawNm = trim((string) ($s['name'] ?? ($s['label'] ?? '')));
                $val = (float) ($s['value'] ?? ($s['val'] ?? 0));
                if ($rawNm === '' || $val <= 0 || preg_match($parentRe, $rawNm)) continue;
                if ($hasLeaf && preg_match($subRe, $rawNm)) continue;
                $clean = preg_replace('/\(\s*\)|\[\s*\]/u', ' ', $rawNm);
                $clean = preg_replace('/\s+/u', ' ', trim((string) $clean, " \t\n\r\0\x0B.,;:-"));
                $k = mb_strtolower($clean, 'UTF-8');
                $k = preg_replace('/\bservices\b/u', 'service', $k);
                $k = preg_replace('/\bproducts\b/u', 'product', $k);
                $k = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $k);
                $k = preg_replace('/\s+/u', ' ', trim((string) $k));
                if (isset($canonMap[$k])) $k = $canonMap[$k];
                $pretty = $prettyMap[$k] ?? $clean;
                if (!isset($segLabels[$k]) || (!isset($prettyMap[$k]) && preg_match('/[A-Z]/', $pretty) && preg_match('/^[a-z\s]+$/', $segLabels[$k]))) {
                    $segLabels[$k] = $pretty;
                }
                $merged[$k] = ($merged[$k] ?? 0.0) + $val;
            }
            return $merged;
        };
        $alignUnit = function (array $segs, float $targetRevK): array {
            $rawS = array_sum($segs);
            if ($rawS <= 0 || $targetRevK <= 0) return ['segs' => $segs, 'sum' => $rawS];
            $bestF = 1.0;
            $bestErr = INF;
            foreach ([1e-6, 1e-3, 1.0, 1e3, 1e6] as $fc) {
                $err = abs(log10(($rawS * $fc) / $targetRevK));
                if ($err < $bestErr) {
                    $bestErr = $err;
                    $bestF = $fc;
                }
            }
            $scaled = [];
            foreach ($segs as $k => $v) $scaled[$k] = $v * $bestF;
            return ['segs' => $scaled, 'sum' => $rawS * $bestF];
        };
        $parseYrQ = function (string $lbl): ?array {
            if (preg_match('/(\d{2,4})\s*Q([1-4])/i', $lbl, $m)) {
                return ['y' => $m[1], 'q' => (int) $m[2]];
            }
            return null;
        };
        $ytdRevFor = function (int $idx) use ($labels, $revArr, $parseYrQ): float {
            $cur = $parseYrQ((string) ($labels[$idx] ?? ''));
            if (!$cur) return ((float) ($revArr[$idx] ?? 0)) * 1000.0;
            $sum = 0.0;
            for ($j = 0; $j <= $idx; $j++) {
                $p = $parseYrQ((string) ($labels[$j] ?? ''));
                if ($p && $p['y'] === $cur['y'] && $p['q'] <= $cur['q']) {
                    $sum += (float) ($revArr[$j] ?? 0);
                }
            }
            return $sum * 1000.0;
        };

        $segMap = [];
        $validQCount = 0;
        $partialReconciled = false;
        foreach ($qIdxs as $idx) {
            $curClean = $getCleanSegs($idx);
            if (count($curClean) < 2) continue;
            $revK = ((float) ($revArr[$idx] ?? 0)) * 1000.0;
            $ytdK = $ytdRevFor($idx);
            $curInfo = $parseYrQ((string) ($labels[$idx] ?? ''));
            $asStandalone = $alignUnit($curClean, $revK);
            $asYtd = $alignUnit($curClean, $ytdK);
            $isYtd = $curInfo && $curInfo['q'] > 1 && $ytdK > $revK * 1.25
                && (abs($asYtd['sum'] - $ytdK) / max($ytdK, 1.0)) < (abs($asStandalone['sum'] - $revK) / max($revK, 1.0));

            if ($isYtd && $idx > 0) {
                $prevClean = $getCleanSegs($idx - 1);
                $prevInfo = $parseYrQ((string) ($labels[$idx - 1] ?? ''));
                if (count($prevClean) >= 2 && $prevInfo && $prevInfo['y'] === $curInfo['y']) {
                    $prevAligned = $alignUnit($prevClean, $ytdRevFor($idx - 1));
                    $qDiffSum = 0.0;
                    $diffs = [];
                    foreach ($asYtd['segs'] as $k => $v) {
                        $diff = $v - ($prevAligned['segs'][$k] ?? 0.0);
                        if ($diff > 0) {
                            $diffs[$k] = $diff;
                            $qDiffSum += $diff;
                        }
                    }
                    if ($revK > 0 && abs($qDiffSum - $revK) / $revK <= 0.04) {
                        foreach ($diffs as $k => $v) $segMap[$k] = ($segMap[$k] ?? 0.0) + $v;
                        $validQCount++;
                        $partialReconciled = true;
                        continue;
                    }
                }
            }

            $bench = $isYtd ? $ytdK : $revK;
            $chosen = $isYtd ? $asYtd : $asStandalone;
            if ($bench > 0 && abs($chosen['sum'] - $bench) / $bench <= 0.04) {
                foreach ($chosen['segs'] as $k => $v) $segMap[$k] = ($segMap[$k] ?? 0.0) + $v;
                $validQCount++;
                $partialReconciled = true;
            }
        }

        $rawSum = array_sum($segMap);
        $fullReconciled = $validQCount === count($qIdxs) && count($segMap) >= 2 && $rawSum > 0 && (abs($rawSum - $rev) / $rev <= 0.035);
        $useSegs = $fullReconciled || ($partialReconciled && count($segMap) >= 2 && $rawSum > 0);
        $revBreakdown = [];
        $nodes = [];
        $links = [];
        $c0 = 0;

        $addN = function (string $id, string $l, int $c, float $v, string $k, ?float $signed = null) use (&$nodes) {
            $nodes[] = [
                'id' => $id,
                'label' => $l,
                'col' => $c,
                'value_billion' => round(max(abs($v), 0.1) / 1000.0, 3),
                'signed_billion' => round(($signed ?? $v) / 1000.0, 3),
                'kind' => $k,
            ];
        };

        if ($useSegs) {
            $factor = $fullReconciled ? 1.0 : ($rev / $rawSum);
            $major = [];
            $otherSeg = 0.0;
            foreach ($segMap as $k => $v) {
                $val = $v * $factor;
                if ($val / $rev < 0.02) $otherSeg += $val;
                else $major[] = ['name' => $segLabels[$k] ?? $k, 'val' => $val];
            }
            if ($otherSeg > 0) $major[] = ['name' => 'Lainnya', 'val' => $otherSeg];
            if (count($major) >= 2) {
                usort($major, fn($a, $b) => $b['val'] <=> $a['val']);
                foreach ($major as $idx => $s) {
                    $addN("r{$idx}", $s['name'], 0, $s['val'], 'p');
                    $links[] = ['source' => "r{$idx}", 'target' => 'rev', 'value_billion' => round($s['val'] / 1000.0, 3)];
                    $revBreakdown[] = [
                        'name' => $s['name'],
                        'value_billion' => round($s['val'] / 1000.0, 3),
                        'pct' => round(($s['val'] / $rev) * 100.0, 2),
                    ];
                }
                $c0 = 1;
            }
        }

        $addN('rev', 'Pendapatan', $c0, $rev, 'p');

        $stages = [];
        $curV = $rev;
        $otherOpexBillion = 0.0;
        if ($gp !== null && $gp < $rev) {
            $stages[] = ['l' => $gp >= 0 ? 'Laba bruto' : 'Rugi bruto', 'signed' => $gp, 'cost' => [['Beban pokok penjualan', $rev - $gp]], 'inc' => []];
            $curV = $gp;
            if ($op !== null && $op <= $gp) {
                $opCost = [];
                $opInc = [];
                $totalOpex = $gp - $op;
                $used = 0.0;
                if ($sellExp > 0 && $sellExp <= max($totalOpex, $gp) * 1.5) {
                    $opCost[] = ['Beban penjualan', $sellExp];
                    $used += $sellExp;
                }
                if ($gnaExp > 0 && $gnaExp <= max($totalOpex, $gp) * 1.5) {
                    $opCost[] = ['Beban umum & administrasi', $gnaExp];
                    $used += $gnaExp;
                }
                $rem = $totalOpex - $used;
                if ($rem > $rev * 0.002) {
                    $opCost[] = [count($opCost) ? 'Beban usaha lainnya' : 'Beban usaha', $rem];
                    $otherOpexBillion = round($rem / 1000.0, 3);
                } elseif ($rem < -$rev * 0.002) {
                    $opInc[] = ['Pendapatan usaha lainnya', abs($rem)];
                }
                if (!empty($opCost) || !empty($opInc)) {
                    $stages[] = ['l' => $op >= 0 ? 'Laba usaha' : 'Rugi usaha', 'signed' => $op, 'cost' => $opCost, 'inc' => $opInc];
                    $curV = $op;
                }
            }
        } elseif ($ebitda !== null && $op !== null && $ebitda > $op && $ebitda < $rev) {
            $stages[] = ['l' => $ebitda >= 0 ? 'EBITDA' : 'Rugi EBITDA', 'signed' => $ebitda, 'cost' => [['Beban operasional', $rev - $ebitda]], 'inc' => []];
            $stages[] = ['l' => $op >= 0 ? 'Laba usaha' : 'Rugi usaha', 'signed' => $op, 'cost' => [['Penyusutan & amortisasi', $ebitda - $op]], 'inc' => []];
            $curV = $op;
        } elseif ($op !== null && $op < $rev) {
            $stages[] = ['l' => $op >= 0 ? 'Laba usaha' : 'Rugi usaha', 'signed' => $op, 'cost' => [['Beban usaha', $rev - $op]], 'inc' => []];
            $curV = $op;
        }

        $ebtCost = [];
        $ebtInc = [];
        if ($intExp > 0 && $intExp < abs($curV ?: $rev) * 5) {
            $ebtCost[] = ['Beban bunga & keuangan', $intExp];
        }
        $otherNet = ($ebt - $curV) + (!empty($ebtCost) ? $intExp : 0.0);
        if (abs($assocVal) > $rev * 0.005) {
            if ($assocVal > 0) $ebtInc[] = ['Bagian laba entitas asosiasi', $assocVal];
            else $ebtCost[] = ['Bagian rugi entitas asosiasi', abs($assocVal)];
            $otherNet -= $assocVal;
        }
        if ($finIncVal > $rev * 0.005) {
            $ebtInc[] = ['Pendapatan keuangan & investasi', $finIncVal];
            $otherNet -= $finIncVal;
        }
        if ($otherNet < -$rev * 0.001) $ebtCost[] = [count($ebtCost) ? 'Beban / rugi lainnya' : 'Beban & lain-lain', abs($otherNet)];
        elseif ($otherNet > $rev * 0.001) $ebtInc[] = ['Pendapatan lain-lain', $otherNet];
        if (!empty($ebtCost) || !empty($ebtInc) || $curV != $ebt) {
            $stages[] = ['l' => $ebt >= 0 ? 'Laba sebelum pajak' : 'Rugi sebelum pajak', 'signed' => $ebt, 'cost' => $ebtCost, 'inc' => $ebtInc];
            $curV = $ebt;
        }

        $taxDiff = $curV - $ni;
        $stages[] = [
            'l' => $ni >= 0 ? 'Laba bersih' : 'Rugi bersih',
            'signed' => $ni,
            'cost' => $taxDiff > 0 ? [['Pajak penghasilan', $taxDiff]] : [],
            'inc' => $taxDiff < 0 ? [['Manfaat pajak', abs($taxDiff)]] : [],
        ];

        $prev = 'rev';
        $pv = $rev;
        foreach ($stages as $si => $s) {
            $col = $c0 + $si + 1;
            $id = "m{$si}";
            $co = $s['cost'];
            $ic = $s['inc'];
            $cs = array_sum(array_map(fn($x) => $x[1], $co));
            $rawNet = $s['signed'] ?? ($pv - $cs + array_sum(array_map(fn($x) => $x[1], $ic)));
            $isLoss = $rawNet < 0;
            foreach ($co as $idx => $x) {
                if ($x[1] <= 0) continue;
                $addN("{$id}c{$idx}", $x[0], $col, $x[1], 'c');
                $links[] = ['source' => $prev, 'target' => "{$id}c{$idx}", 'value_billion' => round($x[1] / 1000.0, 3)];
            }
            foreach ($ic as $idx => $x) {
                if ($x[1] <= 0) continue;
                $addN("{$id}i{$idx}", $x[0], $col - 1, $x[1], 'p');
                $links[] = ['source' => "{$id}i{$idx}", 'target' => $id, 'value_billion' => round($x[1] / 1000.0, 3)];
            }
            if ($pv >= 0 && $isLoss) {
                $defId = "{$id}def";
                $addN($defId, 'Defisit ' . mb_strtolower(preg_replace('/^(Rugi|Laba)\s+/i', '', $s['l'])), $col - 1, abs($rawNet), 'c', $rawNet);
                $links[] = ['source' => $defId, 'target' => $id, 'value_billion' => round(abs($rawNet) / 1000.0, 3)];
            } elseif ($pv - $cs > 0) {
                $links[] = ['source' => $prev, 'target' => $id, 'value_billion' => round(($pv - $cs) / 1000.0, 3)];
            } elseif ($pv < 0 && $isLoss) {
                $links[] = ['source' => $prev, 'target' => $id, 'value_billion' => round(min(abs($pv), abs($rawNet)) / 1000.0, 3)];
            }
            $addN($id, $s['l'], $col, abs($rawNet), $isLoss ? 'c' : 'p', $rawNet);
            $prev = $id;
            $pv = $rawNet;
        }

        $nciBillion = null;
        if ($po !== null && abs($ni) > 0 && abs($ni - $po) > max(0.5, abs($ni) * 0.0005)) {
            $lastCol = $c0 + count($stages) + 1;
            $nci = $ni - $po;
            $nciBillion = round($nci / 1000.0, 3);
            $addN('po', $po >= 0 ? 'Pemilik entitas induk' : 'Rugi entitas induk', $lastCol, abs($po), $po >= 0 ? 'p' : 'c', $po);
            $addN('nci', 'Non-pengendali', $lastCol, abs($nci), $nci >= 0 ? 'p' : 'c', $nci);
            $links[] = ['source' => $prev, 'target' => 'po', 'value_billion' => round(abs($po) / 1000.0, 3)];
            $links[] = ['source' => $prev, 'target' => 'nci', 'value_billion' => round(abs($nci) / 1000.0, 3)];
        }

        return [
            'ticker' => $code,
            'name' => $iss['n'] ?? $code,
            'period' => $period,
            'quarters' => array_values(array_map(fn($i) => $labels[$i] ?? '', $qIdxs)),
            'revenue_breakdown' => $revBreakdown,
            'nodes' => $nodes,
            'links' => $links,
            'summary' => [
                'revenue_billion' => round($rev / 1000.0, 3),
                'gross_profit_billion' => $gp !== null ? round($gp / 1000.0, 3) : null,
                'operating_profit_billion' => $op !== null ? round($op / 1000.0, 3) : null,
                'operating_margin_pct' => ($op !== null && $rev > 0) ? round(($op / $rev) * 100.0, 2) : null,
                'selling_expenses_billion' => round($sellExp / 1000.0, 3),
                'general_admin_expenses_billion' => round($gnaExp / 1000.0, 3),
                'other_opex_billion' => $otherOpexBillion,
                'interest_expense_billion' => round($intExp / 1000.0, 3),
                'share_profit_associate_billion' => round($assocVal / 1000.0, 3),
                'finance_income_billion' => round($finIncVal / 1000.0, 3),
                'ebt_billion' => round($ebt / 1000.0, 3),
                'net_profit_billion' => round($ni / 1000.0, 3),
                'net_profit_parent_billion' => $po !== null ? round($po / 1000.0, 3) : null,
                'nci_billion' => $nciBillion,
            ],
            'audit_flags' => [
                'has_revenue_breakdown' => count($revBreakdown) >= 2,
                'rev_segments_reconciled' => $fullReconciled,
                'valid_quarters_count' => $validQCount,
            ],
        ];
    }

    /**
     * Sanitasi HTML editorial untuk mencegah XSS (<script>, <iframe>, event handler on*, javascript:).
     */
    private function sanitizeEditorialHtml(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }
        $clean = trim($html);
        if ($clean === '') {
            return '';
        }

        // Hapus tag berbahaya beserta isinya
        $clean = preg_replace('/<\s*(script|style|iframe|object|embed|form|input|button|textarea|select|meta|link|base)\b[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $clean);
        $clean = preg_replace('/<\s*(script|style|iframe|object|embed|form|input|button|textarea|select|meta|link|base)\b[^>]*\/?>/is', '', $clean);

        // Hapus event handler inline (onclick=, onload=, onerror=, dll) dan URI javascript:/data:text/html
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
        $clean = preg_replace('/(href|src)\s*=\s*(["\'])\s*(?:javascript|vbscript|data\s*:\s*text\/html):.*?\2/i', '$1=$2#$2', $clean);

        return trim($clean);
    }

    /**
     * Cek apakah operasi tulis MCP diizinkan dan catat audit log.
     */
    private function checkMcpWritePermission(string $toolName): ?array
    {
        if (filter_var(env('MCP_ALLOW_WRITE', true), FILTER_VALIDATE_BOOLEAN) === false) {
            return [
                'status' => 'error',
                'message' => "Operasi tulis '{$toolName}' dinonaktifkan oleh konfigurasi server (MCP_ALLOW_WRITE=false)."
            ];
        }
        return null;
    }

    private function auditMcpWrite(string $toolName, string $entity, int $id, string $slug, string $status): void
    {
        Log::info('MCP_WRITE_ACTION', [
            'tool' => $toolName,
            'entity' => $entity,
            'id' => $id,
            'slug' => $slug,
            'status' => $status,
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }

    private function resolveDefaultAuthorId(?string $authorName = null): int|string|null
    {
        $name = $authorName !== null ? trim($authorName) : '';
        if ($name !== '') {
            $matchedId = User::where('name', $name)->value('id');
            if ($matchedId !== null && $matchedId !== '') {
                return $matchedId;
            }
        }

        return User::whereHas('roles', fn($q) => $q->where('name', 'admin'))
            ->orderBy('id')
            ->value('id');
    }

    private function generateUniqueArticleSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'artikel-avenir';
        $slug = $base;
        $count = 1;
        while (Article::where('slug', $slug)->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $count;
            $count++;
        }
        return $slug;
    }

    private function generateUniqueResearchSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'katalog-riset';
        $slug = $base;
        $count = 1;
        while (Research::where('slug', $slug)->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $count;
            $count++;
        }
        return $slug;
    }

    private function syncArticleTickers(Article $article, array $tickers): array
    {
        $symbols = array_values(array_unique(array_filter(array_map(
            fn($t) => strtoupper(trim((string)$t)),
            $tickers
        ))));
        if (empty($symbols)) {
            $article->tickers()->sync([]);
            return [];
        }
        $matched = Ticker::whereIn('symbol', $symbols)->pluck('id', 'symbol');
        $article->tickers()->sync($matched->values()->all());
        return $matched->keys()->all();
    }

    /**
     * Tool: Buat Artikel Baru via MCP (Aman: default draft, sanitized HTML, audit log)
     */
    private function toolCreateArticle(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('create_article')) {
            return $err;
        }

        $title = trim((string)($args['title'] ?? ''));
        $rawContent = (string)($args['content'] ?? '');
        if ($title === '' || mb_strlen($title) > 255) {
            return ['status' => 'error', 'message' => 'Parameter title wajib diisi (maks 255 karakter).'];
        }
        if (trim($rawContent) === '') {
            return ['status' => 'error', 'message' => 'Parameter content wajib diisi.'];
        }

        $allowedStatuses = ['draft', 'pending_approval', 'published'];
        $status = (string)($args['status'] ?? 'draft');
        if (!in_array($status, $allowedStatuses, true)) {
            return ['status' => 'error', 'message' => 'Status tidak valid. Pilih: draft, pending_approval, atau published.'];
        }

        $sentiment = isset($args['sentiment']) ? (string)$args['sentiment'] : null;
        if ($sentiment !== null && !in_array($sentiment, ['positive', 'neutral', 'negative'], true)) {
            return ['status' => 'error', 'message' => 'Sentiment harus positive, neutral, atau negative.'];
        }

        $content = $this->sanitizeEditorialHtml($rawContent);
        $excerpt = isset($args['excerpt']) && trim((string)$args['excerpt']) !== ''
            ? trim((string)$args['excerpt'])
            : Str::limit($this->cleanHtmlToText($content), 220);

        $slug = $this->generateUniqueArticleSlug($title);

        $authorName = isset($args['author']) && trim((string)$args['author']) !== ''
            ? Str::limit(trim((string)$args['author']), 255, '')
            : 'Tim Avenir Research';

        $primaryTicker = isset($args['primary_ticker']) && trim((string)$args['primary_ticker']) !== ''
            ? Str::limit(strtoupper(preg_replace('/\.JK$/i', '', trim((string)$args['primary_ticker']))), 20, '')
            : null;

        $article = Article::create([
            'title' => $title,
            'slug' => $slug,
            'category' => isset($args['category']) ? Str::limit(trim((string)$args['category']), 255, '') : null,
            'primary_ticker' => $primaryTicker,
            'badge' => isset($args['badge']) ? Str::limit(trim((string)$args['badge']), 255, '') : null,
            'sentiment' => $sentiment,
            'excerpt' => $excerpt,
            'content' => $content,
            'is_paid' => (bool)($args['is_paid'] ?? false),
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
            'user_id' => $this->resolveDefaultAuthorId($authorName),
            'author' => $authorName,
            'seo_title' => isset($args['seo_title']) ? Str::limit(trim((string)$args['seo_title']), 255, '') : null,
            'meta_description' => isset($args['meta_description']) ? trim((string)$args['meta_description']) : null,
            'seo_keywords' => isset($args['seo_keywords']) ? Str::limit(trim((string)$args['seo_keywords']), 255, '') : null,
        ]);

        $attachedTickers = [];
        if (isset($args['tickers']) && is_array($args['tickers'])) {
            $attachedTickers = $this->syncArticleTickers($article, $args['tickers']);
        }

        if ($status === 'published') {
            Cache::flush();
        }

        $this->auditMcpWrite('create_article', 'article', $article->id, $article->slug, $article->status);

        return [
            'status' => 'success',
            'message' => "Artikel berhasil dibuat dengan status '{$article->status}'.",
            'article' => [
                'id' => $article->id,
                'title' => $article->title,
                'slug' => $article->slug,
                'status' => $article->status,
                'category' => $article->category,
                'primary_ticker' => $article->primary_ticker,
                'is_paid' => (bool)$article->is_paid,
                'tickers' => $attachedTickers,
                'view_url' => url("/artikel/{$article->slug}"),
                'admin_edit_url' => url("/admin/articles/{$article->id}/edit"),
            ],
        ];
    }

    /**
     * Tool: Edit Artikel Existing via MCP (Partial update aman)
     */
    private function toolUpdateArticle(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('update_article')) {
            return $err;
        }

        $id = !empty($args['id']) ? (int)$args['id'] : null;
        $slug = !empty($args['slug']) ? trim((string)$args['slug']) : null;

        if (!$id && !$slug) {
            return ['status' => 'error', 'message' => 'Parameter id atau slug artikel wajib diisi.'];
        }

        $article = $id ? Article::find($id) : Article::where('slug', $slug)->first();
        if (!$article) {
            return ['status' => 'error', 'message' => 'Artikel tidak ditemukan.'];
        }

        $updates = [];

        if (array_key_exists('title', $args)) {
            $title = trim((string)$args['title']);
            if ($title === '' || mb_strlen($title) > 255) {
                return ['status' => 'error', 'message' => 'Title tidak boleh kosong dan maksimal 255 karakter.'];
            }
            $updates['title'] = $title;
            if (!empty($args['update_slug']) && $title !== $article->title) {
                $updates['slug'] = $this->generateUniqueArticleSlug($title, $article->id);
            }
        }

        if (array_key_exists('content', $args)) {
            $content = $this->sanitizeEditorialHtml((string)$args['content']);
            if ($content === '') {
                return ['status' => 'error', 'message' => 'Content tidak boleh kosong.'];
            }
            $updates['content'] = $content;
        }

        if (array_key_exists('status', $args)) {
            $status = (string)$args['status'];
            if (!in_array($status, ['draft', 'pending_approval', 'published'], true)) {
                return ['status' => 'error', 'message' => 'Status tidak valid. Pilih: draft, pending_approval, atau published.'];
            }
            $updates['status'] = $status;
            if ($status === 'published' && !$article->published_at) {
                $updates['published_at'] = now();
            }
        }

        if (array_key_exists('sentiment', $args)) {
            $sentiment = $args['sentiment'] !== null ? (string)$args['sentiment'] : null;
            if ($sentiment !== null && !in_array($sentiment, ['positive', 'neutral', 'negative'], true)) {
                return ['status' => 'error', 'message' => 'Sentiment harus positive, neutral, atau negative.'];
            }
            $updates['sentiment'] = $sentiment;
        }

        if (array_key_exists('primary_ticker', $args)) {
            $pt = $args['primary_ticker'] !== null ? trim((string)$args['primary_ticker']) : '';
            $updates['primary_ticker'] = $pt !== ''
                ? Str::limit(strtoupper(preg_replace('/\.JK$/i', '', $pt)), 20, '')
                : null;
        }

        foreach (['category', 'badge', 'author', 'seo_title', 'seo_keywords'] as $strField) {
            if (array_key_exists($strField, $args)) {
                $updates[$strField] = $args[$strField] !== null
                    ? Str::limit(trim((string)$args[$strField]), 255, '')
                    : null;
            }
        }

        foreach (['excerpt', 'meta_description'] as $textField) {
            if (array_key_exists($textField, $args)) {
                $updates[$textField] = $args[$textField] !== null ? trim((string)$args[$textField]) : null;
            }
        }

        if (array_key_exists('is_paid', $args)) {
            $updates['is_paid'] = (bool)$args['is_paid'];
        }

        $attachedTickers = null;
        if (isset($args['tickers']) && is_array($args['tickers'])) {
            $attachedTickers = $this->syncArticleTickers($article, $args['tickers']);
        }

        if (empty($updates) && $attachedTickers === null) {
            return ['status' => 'error', 'message' => 'Tidak ada field yang diubah.'];
        }

        $wasPublished = $article->status === 'published';
        if (!empty($updates)) {
            $article->update($updates);
        }

        if ($wasPublished || $article->status === 'published') {
            Cache::flush();
        }

        $this->auditMcpWrite('update_article', 'article', $article->id, $article->slug, $article->status);

        return [
            'status' => 'success',
            'message' => 'Artikel berhasil diperbarui.',
            'article' => [
                'id' => $article->id,
                'title' => $article->title,
                'slug' => $article->slug,
                'status' => $article->status,
                'updated_fields' => array_keys($updates),
                'tickers' => $attachedTickers,
                'view_url' => url("/artikel/{$article->slug}"),
                'admin_edit_url' => url("/admin/articles/{$article->id}/edit"),
            ],
        ];
    }

    /**
     * Tool: Buat Riset Emiten Baru via MCP (Aman: default draft, format_type html, sanitized HTML, audit log)
     */
    private function toolCreateResearch(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('create_research')) {
            return $err;
        }

        $title = trim((string)($args['title'] ?? ''));
        $rawContent = (string)($args['content'] ?? '');
        if ($title === '' || mb_strlen($title) > 255) {
            return ['status' => 'error', 'message' => 'Parameter title wajib diisi (maks 255 karakter).'];
        }
        if (trim($rawContent) === '') {
            return ['status' => 'error', 'message' => 'Parameter content wajib diisi.'];
        }

        $allowedStatuses = ['draft', 'pending_approval', 'published'];
        $status = (string)($args['status'] ?? 'draft');
        if (!in_array($status, $allowedStatuses, true)) {
            return ['status' => 'error', 'message' => 'Status tidak valid. Pilih: draft, pending_approval, atau published.'];
        }

        $formatType = (string)($args['format_type'] ?? 'html');
        if (!in_array($formatType, ['html', 'pdf'], true)) {
            return ['status' => 'error', 'message' => 'format_type harus html atau pdf.'];
        }

        $content = $this->sanitizeEditorialHtml($rawContent);
        $slug = $this->generateUniqueResearchSlug($title);
        $ticker = isset($args['ticker']) && trim((string)$args['ticker']) !== ''
            ? strtoupper(Str::limit(trim((string)$args['ticker']), 50, ''))
            : null;

        $research = Research::create([
            'title' => $title,
            'slug' => $slug,
            'ticker' => $ticker,
            'sector' => isset($args['sector']) ? Str::limit(trim((string)$args['sector']), 255, '') : null,
            'subtitle' => isset($args['subtitle']) ? trim((string)$args['subtitle']) : null,
            'recommendation' => isset($args['recommendation']) ? strtoupper(Str::limit(trim((string)$args['recommendation']), 50, '')) : null,
            'target_price' => isset($args['target_price']) ? Str::limit(trim((string)$args['target_price']), 255, '') : null,
            'price' => isset($args['price']) ? Str::limit(trim((string)$args['price']), 255, '') : null,
            'upside' => isset($args['upside']) ? Str::limit(trim((string)$args['upside']), 50, '') : null,
            'report_type' => isset($args['report_type']) ? Str::limit(trim((string)$args['report_type']), 255, '') : 'Company Update',
            'format_type' => $formatType,
            'is_premium' => array_key_exists('is_premium', $args) ? (bool)$args['is_premium'] : true,
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
            'author_id' => $this->resolveDefaultAuthorId(),
            'author_role' => isset($args['author_role']) && trim((string)$args['author_role']) !== ''
                ? Str::limit(trim((string)$args['author_role']), 255, '')
                : 'Senior Equity Analyst',
            'content' => $content,
            'seo_title' => isset($args['seo_title']) ? Str::limit(trim((string)$args['seo_title']), 255, '') : null,
            'meta_description' => isset($args['meta_description']) ? trim((string)$args['meta_description']) : null,
            'seo_keywords' => isset($args['seo_keywords']) ? Str::limit(trim((string)$args['seo_keywords']), 255, '') : null,
        ]);

        if ($status === 'published') {
            Cache::flush();
        }

        $this->auditMcpWrite('create_research', 'research', $research->id, $research->slug, $research->status);

        return [
            'status' => 'success',
            'message' => "Dokumen riset berhasil dibuat dengan status '{$research->status}'.",
            'research' => [
                'id' => $research->id,
                'title' => $research->title,
                'slug' => $research->slug,
                'ticker' => $research->ticker,
                'recommendation' => $research->recommendation,
                'target_price' => $research->target_price,
                'status' => $research->status,
                'is_premium' => (bool)$research->is_premium,
                'view_url' => url("/katalog/{$research->slug}"),
                'admin_edit_url' => url("/admin/katalog-riset/{$research->id}/edit"),
            ],
        ];
    }

    /**
     * Tool: Edit Riset Emiten Existing via MCP (Partial update aman)
     */
    private function toolUpdateResearch(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('update_research')) {
            return $err;
        }

        $id = !empty($args['id']) ? (int)$args['id'] : null;
        $slug = !empty($args['slug']) ? trim((string)$args['slug']) : null;

        if (!$id && !$slug) {
            return ['status' => 'error', 'message' => 'Parameter id atau slug riset wajib diisi.'];
        }

        $research = $id ? Research::find($id) : Research::where('slug', $slug)->first();
        if (!$research) {
            return ['status' => 'error', 'message' => 'Dokumen riset tidak ditemukan.'];
        }

        $updates = [];

        if (array_key_exists('title', $args)) {
            $title = trim((string)$args['title']);
            if ($title === '' || mb_strlen($title) > 255) {
                return ['status' => 'error', 'message' => 'Title tidak boleh kosong dan maksimal 255 karakter.'];
            }
            $updates['title'] = $title;
            if (!empty($args['update_slug']) && $title !== $research->title) {
                $updates['slug'] = $this->generateUniqueResearchSlug($title, $research->id);
            }
        }

        if (array_key_exists('content', $args)) {
            $content = $this->sanitizeEditorialHtml((string)$args['content']);
            if ($content === '') {
                return ['status' => 'error', 'message' => 'Content tidak boleh kosong.'];
            }
            $updates['content'] = $content;
        }

        if (array_key_exists('status', $args)) {
            $status = (string)$args['status'];
            if (!in_array($status, ['draft', 'pending_approval', 'published'], true)) {
                return ['status' => 'error', 'message' => 'Status tidak valid. Pilih: draft, pending_approval, atau published.'];
            }
            $updates['status'] = $status;
            if ($status === 'published' && !$research->published_at) {
                $updates['published_at'] = now();
            }
        }

        if (array_key_exists('format_type', $args)) {
            $fmt = (string)$args['format_type'];
            if (!in_array($fmt, ['html', 'pdf'], true)) {
                return ['status' => 'error', 'message' => 'format_type harus html atau pdf.'];
            }
            $updates['format_type'] = $fmt;
        }

        if (array_key_exists('ticker', $args)) {
            $updates['ticker'] = $args['ticker'] !== null && trim((string)$args['ticker']) !== ''
                ? strtoupper(Str::limit(trim((string)$args['ticker']), 50, ''))
                : null;
        }

        if (array_key_exists('recommendation', $args)) {
            $updates['recommendation'] = $args['recommendation'] !== null && trim((string)$args['recommendation']) !== ''
                ? strtoupper(Str::limit(trim((string)$args['recommendation']), 50, ''))
                : null;
        }

        foreach (['sector', 'target_price', 'price', 'report_type', 'author_role', 'seo_title', 'seo_keywords'] as $strField) {
            if (array_key_exists($strField, $args)) {
                $updates[$strField] = $args[$strField] !== null
                    ? Str::limit(trim((string)$args[$strField]), 255, '')
                    : null;
            }
        }

        if (array_key_exists('upside', $args)) {
            $updates['upside'] = $args['upside'] !== null ? Str::limit(trim((string)$args['upside']), 50, '') : null;
        }

        foreach (['subtitle', 'meta_description'] as $textField) {
            if (array_key_exists($textField, $args)) {
                $updates[$textField] = $args[$textField] !== null ? trim((string)$args[$textField]) : null;
            }
        }

        if (array_key_exists('is_premium', $args)) {
            $updates['is_premium'] = (bool)$args['is_premium'];
        }

        if (empty($updates)) {
            return ['status' => 'error', 'message' => 'Tidak ada field yang diubah.'];
        }

        $wasPublished = $research->status === 'published';
        $research->update($updates);

        if ($wasPublished || $research->status === 'published') {
            Cache::flush();
        }

        $this->auditMcpWrite('update_research', 'research', $research->id, $research->slug, $research->status);

        return [
            'status' => 'success',
            'message' => 'Dokumen riset berhasil diperbarui.',
            'research' => [
                'id' => $research->id,
                'title' => $research->title,
                'slug' => $research->slug,
                'ticker' => $research->ticker,
                'status' => $research->status,
                'updated_fields' => array_keys($updates),
                'view_url' => url("/katalog/{$research->slug}"),
                'admin_edit_url' => url("/admin/katalog-riset/{$research->id}/edit"),
            ],
        ];
    }

    private function generateUniqueNewsSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'news-avenir';
        $slug = $base;
        $count = 1;
        while (News::where('slug', $slug)->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $count;
            $count++;
        }
        return $slug;
    }

    private function syncNewsTickers(News $news, array $tickers): array
    {
        $symbols = array_values(array_unique(array_filter(array_map(
            fn($t) => strtoupper(trim((string)$t)),
            $tickers
        ))));
        if (empty($symbols)) {
            $news->tickers()->sync([]);
            return [];
        }
        $matched = Ticker::whereIn('symbol', $symbols)->pluck('id', 'symbol');
        $news->tickers()->sync($matched->values()->all());
        return $matched->keys()->all();
    }

    /**
     * Tool: Cari Berita / News Insight (khusus tabel news)
     */
    private function toolSearchNews(array $args): array
    {
        $keyword = trim((string)($args['keyword'] ?? ''));
        $ticker = strtoupper(trim((string)($args['ticker'] ?? '')));
        $category = trim((string)($args['category'] ?? ''));
        $status = (string)($args['status'] ?? 'all');
        $limit = min(max((int)($args['limit'] ?? 20), 1), 50);

        $query = News::query()->with('tickers:id,symbol');

        if ($status !== 'all' && in_array($status, ['published', 'draft'], true)) {
            $query->where('status', $status);
        }

        if ($category !== '') {
            $query->where('category', 'LIKE', "%{$category}%");
        }

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'LIKE', "%{$keyword}%")
                    ->orWhere('excerpt', 'LIKE', "%{$keyword}%")
                    ->orWhere('content', 'LIKE', "%{$keyword}%");
            });
        }

        if ($ticker !== '') {
            $query->whereHas('tickers', fn($q) => $q->where('symbol', $ticker));
        }

        $items = $query->orderByDesc('published_at')->orderByDesc('id')->limit($limit)->get();

        return [
            'status' => 'success',
            'count' => $items->count(),
            'news' => $items->map(fn($n) => [
                'id' => $n->id,
                'title' => $n->title,
                'slug' => $n->slug,
                'category' => $n->category,
                'sentiment' => $n->sentiment,
                'status' => $n->status,
                'is_featured' => (bool)$n->is_featured,
                'is_paid' => (bool)$n->is_paid,
                'published_at' => $n->published_at?->toIso8601String(),
                'cover_image' => $n->cover_image,
                'cover_url' => $n->cover_image ? url($n->cover_image) : null,
                'tickers' => $n->tickers->pluck('symbol')->all(),
                'excerpt' => $n->excerpt,
                'view_url' => url("/news/{$n->slug}"),
            ])->all(),
        ];
    }

    /**
     * Tool: Ambil Detail Lengkap Berita / News Insight
     */
    private function toolGetNewsDetail(array $args): array
    {
        $id = !empty($args['id']) ? (int)$args['id'] : null;
        $slug = !empty($args['slug']) ? trim((string)$args['slug']) : null;

        if (!$id && !$slug) {
            return ['status' => 'error', 'message' => 'Parameter id atau slug berita wajib diisi.'];
        }

        $news = $id
            ? News::with('tickers:id,symbol')->find($id)
            : News::with('tickers:id,symbol')->where('slug', $slug)->first();

        if (!$news) {
            return ['status' => 'error', 'message' => 'Berita tidak ditemukan.'];
        }

        return [
            'status' => 'success',
            'news' => [
                'id' => $news->id,
                'title' => $news->title,
                'slug' => $news->slug,
                'category' => $news->category,
                'source' => $news->source,
                'source_url' => $news->source_url,
                'sentiment' => $news->sentiment,
                'status' => $news->status,
                'is_featured' => (bool)$news->is_featured,
                'is_paid' => (bool)$news->is_paid,
                'published_at' => $news->published_at?->toIso8601String(),
                'cover_image' => $news->cover_image,
                'cover_url' => $news->cover_image ? url($news->cover_image) : null,
                'tickers' => $news->tickers->pluck('symbol')->all(),
                'excerpt' => $news->excerpt,
                'content' => $news->content,
                'content_text' => $this->cleanHtmlToText($news->content),
                'seo_title' => $news->seo_title,
                'meta_description' => $news->meta_description,
                'seo_keywords' => $news->seo_keywords,
                'view_url' => url("/news/{$news->slug}"),
                'admin_edit_url' => url("/admin/news/{$news->id}/edit"),
            ],
        ];
    }

    /**
     * Tool: Buat & Langsung Publish News / News Insight via MCP
     */
    private function toolCreateNews(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('create_news')) {
            return $err;
        }

        $title = trim((string)($args['title'] ?? ''));
        $rawContent = (string)($args['content'] ?? '');
        if ($title === '' || mb_strlen($title) > 255) {
            return ['status' => 'error', 'message' => 'Parameter title wajib diisi (maks 255 karakter).'];
        }
        if (trim($rawContent) === '') {
            return ['status' => 'error', 'message' => 'Parameter content wajib diisi.'];
        }

        $status = (string)($args['status'] ?? 'published');
        if (!in_array($status, ['published', 'draft'], true)) {
            return ['status' => 'error', 'message' => 'Status tidak valid. Pilih: published atau draft.'];
        }

        $sentiment = isset($args['sentiment']) ? (string)$args['sentiment'] : null;
        if ($sentiment !== null && !in_array($sentiment, ['positive', 'neutral', 'negative'], true)) {
            return ['status' => 'error', 'message' => 'Sentiment harus positive, neutral, atau negative.'];
        }

        $sourceUrl = isset($args['source_url']) && trim((string)$args['source_url']) !== ''
            ? trim((string)$args['source_url'])
            : null;
        if ($sourceUrl !== null && !filter_var($sourceUrl, FILTER_VALIDATE_URL)) {
            return ['status' => 'error', 'message' => 'Format source_url tidak valid.'];
        }

        $content = $this->sanitizeEditorialHtml($rawContent);
        $excerpt = isset($args['excerpt']) && trim((string)$args['excerpt']) !== ''
            ? trim((string)$args['excerpt'])
            : Str::limit($this->cleanHtmlToText($content), 220);

        $slug = $this->generateUniqueNewsSlug($title);

        $coverImage = null;
        if (!empty($args['cover_image_base64']) || !empty($args['cover_image_url'])) {
            $coverRes = $this->saveNewsCoverFromInput(
                !empty($args['cover_image_base64']) ? (string)$args['cover_image_base64'] : null,
                !empty($args['cover_image_url']) ? (string)$args['cover_image_url'] : null
            );
            if (($coverRes['status'] ?? '') !== 'success') {
                return $coverRes;
            }
            $coverImage = $coverRes['cover_image'];
        } elseif (!empty($args['cover_image']) && trim((string)$args['cover_image']) !== '') {
            $coverImage = Str::limit(trim((string)$args['cover_image']), 500, '');
        }

        $news = News::create([
            'title' => $title,
            'slug' => $slug,
            'category' => isset($args['category']) && trim((string)$args['category']) !== ''
                ? Str::limit(trim((string)$args['category']), 255, '')
                : 'Market',
            'source' => isset($args['source']) && trim((string)$args['source']) !== ''
                ? Str::limit(trim((string)$args['source']), 255, '')
                : 'AvenirLabs',
            'source_url' => $sourceUrl ? Str::limit($sourceUrl, 255, '') : null,
            'excerpt' => $excerpt,
            'content' => $content,
            'cover_image' => $coverImage,
            'sentiment' => $sentiment,
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
            'is_paid' => (bool)($args['is_paid'] ?? false),
            'is_featured' => (bool)($args['is_featured'] ?? false),
            'author_id' => $this->resolveDefaultAuthorId(),
            'seo_title' => isset($args['seo_title']) ? Str::limit(trim((string)$args['seo_title']), 255, '') : null,
            'meta_description' => isset($args['meta_description']) ? trim((string)$args['meta_description']) : null,
            'seo_keywords' => isset($args['seo_keywords']) ? Str::limit(trim((string)$args['seo_keywords']), 255, '') : null,
        ]);

        $attachedTickers = [];
        if (isset($args['tickers']) && is_array($args['tickers'])) {
            $attachedTickers = $this->syncNewsTickers($news, $args['tickers']);
        }

        if ($status === 'published') {
            Cache::flush();
        }

        $this->auditMcpWrite('create_news', 'news', $news->id, $news->slug, $news->status);

        return [
            'status' => 'success',
            'message' => $news->status === 'published'
                ? 'News berhasil dibuat dan langsung ditayangkan (published).'
                : "News berhasil disimpan dengan status '{$news->status}'.",
            'news' => [
                'id' => $news->id,
                'title' => $news->title,
                'slug' => $news->slug,
                'category' => $news->category,
                'status' => $news->status,
                'is_featured' => (bool)$news->is_featured,
                'is_paid' => (bool)$news->is_paid,
                'cover_image' => $news->cover_image,
                'cover_url' => $news->cover_image ? url($news->cover_image) : null,
                'tickers' => $attachedTickers,
                'published_at' => $news->published_at?->toIso8601String(),
                'view_url' => url("/news/{$news->slug}"),
                'admin_edit_url' => url("/admin/news/{$news->id}/edit"),
            ],
        ];
    }

    /**
     * Tool: Edit News / News Insight Existing via MCP (Partial update aman)
     */
    private function toolUpdateNews(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('update_news')) {
            return $err;
        }

        $id = !empty($args['id']) ? (int)$args['id'] : null;
        $slug = !empty($args['slug']) ? trim((string)$args['slug']) : null;

        if (!$id && !$slug) {
            return ['status' => 'error', 'message' => 'Parameter id atau slug berita wajib diisi.'];
        }

        $news = $id ? News::find($id) : News::where('slug', $slug)->first();
        if (!$news) {
            return ['status' => 'error', 'message' => 'Berita tidak ditemukan.'];
        }

        $updates = [];

        if (array_key_exists('title', $args)) {
            $title = trim((string)$args['title']);
            if ($title === '' || mb_strlen($title) > 255) {
                return ['status' => 'error', 'message' => 'Title tidak boleh kosong dan maksimal 255 karakter.'];
            }
            $updates['title'] = $title;
            if (!empty($args['update_slug']) && $title !== $news->title) {
                $updates['slug'] = $this->generateUniqueNewsSlug($title, $news->id);
            }
        }

        if (array_key_exists('content', $args)) {
            $content = $this->sanitizeEditorialHtml((string)$args['content']);
            if ($content === '') {
                return ['status' => 'error', 'message' => 'Content tidak boleh kosong.'];
            }
            $updates['content'] = $content;
        }

        if (array_key_exists('status', $args)) {
            $status = (string)$args['status'];
            if (!in_array($status, ['published', 'draft'], true)) {
                return ['status' => 'error', 'message' => 'Status tidak valid. Pilih: published atau draft.'];
            }
            $updates['status'] = $status;
            if ($status === 'published' && !$news->published_at) {
                $updates['published_at'] = now();
            }
        }

        if (array_key_exists('sentiment', $args)) {
            $sentiment = $args['sentiment'] !== null ? (string)$args['sentiment'] : null;
            if ($sentiment !== null && !in_array($sentiment, ['positive', 'neutral', 'negative'], true)) {
                return ['status' => 'error', 'message' => 'Sentiment harus positive, neutral, atau negative.'];
            }
            $updates['sentiment'] = $sentiment;
        }

        if (array_key_exists('source_url', $args)) {
            $sourceUrl = $args['source_url'] !== null && trim((string)$args['source_url']) !== ''
                ? trim((string)$args['source_url'])
                : null;
            if ($sourceUrl !== null && !filter_var($sourceUrl, FILTER_VALIDATE_URL)) {
                return ['status' => 'error', 'message' => 'Format source_url tidak valid.'];
            }
            $updates['source_url'] = $sourceUrl ? Str::limit($sourceUrl, 255, '') : null;
        }

        foreach (['category', 'source', 'seo_title', 'seo_keywords'] as $strField) {
            if (array_key_exists($strField, $args)) {
                $updates[$strField] = $args[$strField] !== null
                    ? Str::limit(trim((string)$args[$strField]), 255, '')
                    : null;
            }
        }

        foreach (['excerpt', 'meta_description'] as $textField) {
            if (array_key_exists($textField, $args)) {
                $updates[$textField] = $args[$textField] !== null ? trim((string)$args[$textField]) : null;
            }
        }

        if (array_key_exists('is_paid', $args)) {
            $updates['is_paid'] = (bool)$args['is_paid'];
        }

        if (array_key_exists('is_featured', $args)) {
            $updates['is_featured'] = (bool)$args['is_featured'];
        }

        if (!empty($args['cover_image_base64']) || !empty($args['cover_image_url'])) {
            $coverRes = $this->saveNewsCoverFromInput(
                !empty($args['cover_image_base64']) ? (string)$args['cover_image_base64'] : null,
                !empty($args['cover_image_url']) ? (string)$args['cover_image_url'] : null
            );
            if (($coverRes['status'] ?? '') !== 'success') {
                return $coverRes;
            }
            $this->deleteOldNewsCoverIfLocal($news->cover_image);
            $updates['cover_image'] = $coverRes['cover_image'];
        } elseif (array_key_exists('cover_image', $args)) {
            $newCover = $args['cover_image'] !== null && trim((string)$args['cover_image']) !== ''
                ? Str::limit(trim((string)$args['cover_image']), 500, '')
                : null;
            if ($newCover !== $news->cover_image) {
                $this->deleteOldNewsCoverIfLocal($news->cover_image);
            }
            $updates['cover_image'] = $newCover;
        }

        $attachedTickers = null;
        if (isset($args['tickers']) && is_array($args['tickers'])) {
            $attachedTickers = $this->syncNewsTickers($news, $args['tickers']);
        }

        if (empty($updates) && $attachedTickers === null) {
            return ['status' => 'error', 'message' => 'Tidak ada field yang diubah.'];
        }

        $wasPublished = $news->status === 'published';
        if (!empty($updates)) {
            $news->update($updates);
        }

        if ($wasPublished || $news->status === 'published') {
            Cache::flush();
        }

        $this->auditMcpWrite('update_news', 'news', $news->id, $news->slug, $news->status);

        return [
            'status' => 'success',
            'message' => 'News berhasil diperbarui.',
            'news' => [
                'id' => $news->id,
                'title' => $news->title,
                'slug' => $news->slug,
                'status' => $news->status,
                'is_featured' => (bool)$news->is_featured,
                'cover_image' => $news->cover_image,
                'cover_url' => $news->cover_image ? url($news->cover_image) : null,
                'updated_fields' => array_keys($updates),
                'tickers' => $attachedTickers,
                'view_url' => url("/news/{$news->slug}"),
                'admin_edit_url' => url("/admin/news/{$news->id}/edit"),
            ],
        ];
    }

    /**
     * Endpoint HTTP Multipart Upload Cover khusus News MCP (opsional untuk script/otomasi)
     */
    public function uploadNewsCoverEndpoint(Request $request)
    {
        if ($authError = $this->authenticateMcp($request, [], 'news')) {
            return $authError;
        }

        if ($err = $this->checkMcpWritePermission('upload_news_cover')) {
            return response()->json($err, 403);
        }

        if ($request->hasFile('image')) {
            $request->validate([
                'image' => 'required|image|max:8192',
            ]);
            $path = ImageService::uploadAsWebp($request->file('image'), 'news-covers', 80, 1600);
            $coverImage = '/storage/' . $path;
            Log::info('MCP_NEWS_COVER_UPLOAD', ['cover_image' => $coverImage, 'ip' => $request->ip()]);

            return response()->json([
                'status' => 'success',
                'cover_image' => $coverImage,
                'cover_url' => url($coverImage),
            ]);
        }

        $res = $this->saveNewsCoverFromInput(
            $request->input('image_base64'),
            $request->input('image_url')
        );

        return response()->json($res, ($res['status'] ?? '') === 'success' ? 200 : 422);
    }

    private function toolUploadNewsCover(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('upload_news_cover')) {
            return $err;
        }

        return $this->saveNewsCoverFromInput(
            isset($args['image_base64']) ? (string)$args['image_base64'] : null,
            isset($args['image_url']) ? (string)$args['image_url'] : null
        );
    }

    /**
     * Endpoint HTTP Multipart Upload Cover khusus Articles Editorial MCP
     */
    public function uploadArticleCoverEndpoint(Request $request)
    {
        if ($authError = $this->authenticateMcp($request, [], 'articles')) {
            return $authError;
        }

        if ($err = $this->checkMcpWritePermission('upload_article_cover')) {
            return response()->json($err, 403);
        }

        if ($request->hasFile('image')) {
            $request->validate(['image' => 'required|image|max:8192']);
            $path = ImageService::uploadAsWebp($request->file('image'), 'articles-covers', 80, 1600);
            $coverImage = '/storage/' . $path;
            Log::info('MCP_ARTICLE_COVER_UPLOAD', ['cover_image' => $coverImage, 'ip' => $request->ip()]);

            return response()->json([
                'status' => 'success',
                'cover_image' => $coverImage,
                'cover_url' => url($coverImage),
            ]);
        }

        $res = $this->saveCoverFromInput(
            $request->input('image_base64'),
            $request->input('image_url'),
            'articles-covers',
            'MCP_ARTICLE_COVER_UPLOAD'
        );

        return response()->json($res, ($res['status'] ?? '') === 'success' ? 200 : 422);
    }

    private function isInternalArticle(Article $article): bool
    {
        if (!$article->user_id) {
            return true;
        }

        $user = $article->user;
        if (!$user) {
            return true;
        }

        if ($user->hasAnyRole(['admin', 'tim_internal'])) {
            return true;
        }

        return !$user->hasRole('mitra');
    }

    private function formatArticleReadBack(Article $article, bool $includeContent = false): array
    {
        $payload = [
            'id' => $article->id,
            'title' => $article->title,
            'slug' => $article->slug,
            'status' => $article->status,
            'category' => $article->category,
            'badge' => $article->badge,
            'is_editor_pick' => $article->badge === 'Pilihan Editor',
            'author' => $article->author ?? 'Tim Avenir Research',
            'cover_image' => $article->cover_image,
            'cover_url' => $article->cover_image ? url($article->cover_image) : null,
            'has_cover' => !empty($article->cover_image),
            'published_at' => $article->published_at?->toIso8601String(),
            'created_at' => $article->created_at?->toIso8601String(),
            'updated_at' => $article->updated_at?->toIso8601String(),
            'view_url' => url("/artikel/{$article->slug}"),
            'admin_edit_url' => url("/admin/articles/{$article->id}/edit"),
        ];

        if ($includeContent) {
            $payload['excerpt'] = $article->excerpt;
            $payload['primary_ticker'] = $article->primary_ticker;
            $payload['sentiment'] = $article->sentiment;
            $payload['is_paid'] = (bool)$article->is_paid;
            $payload['tickers'] = $article->tickers()->pluck('symbol')->all();
            $payload['content_text'] = $this->cleanHtmlToText($article->content ?? '');
            $payload['content_html'] = $article->content;
        }

        return $payload;
    }

    private function findInternalUnpublishedArticle(?int $id, ?string $slug = null): array
    {
        if (!$id && !$slug) {
            return [null, ['status' => 'error', 'message' => 'Parameter id atau slug artikel wajib diisi.']];
        }

        $article = $id
            ? Article::with('user.roles')->find($id)
            : Article::with('user.roles')->where('slug', $slug)->first();

        if (!$article) {
            return [null, ['status' => 'error', 'message' => 'Artikel tidak ditemukan.']];
        }

        if (!$this->isInternalArticle($article)) {
            return [null, ['status' => 'error', 'message' => 'Akses ditolak: Artikel milik mitra tidak dapat dimodifikasi melalui MCP ini.']];
        }

        if ($article->status === 'published') {
            return [null, ['status' => 'error', 'message' => 'Akses ditolak: Artikel sudah tayang (published). Kontrol akses dibatasi pada artikel internal yang belum tayang.']];
        }

        return [$article, null];
    }

    private function toolListDraftArticles(array $args): array
    {
        $statusFilter = strtolower(trim((string)($args['status'] ?? 'all_unpublished')));
        $keyword = !empty($args['keyword']) ? trim((string)$args['keyword']) : null;
        $limit = min(max((int)($args['limit'] ?? 30), 1), 100);
        $offset = max((int)($args['offset'] ?? 0), 0);

        $query = Article::query()
            ->with('user.roles')
            ->where(function ($q) {
                $q->whereNull('user_id')
                  ->orWhereHas('user.roles', fn ($rq) => $rq->whereIn('name', ['admin', 'tim_internal']))
                  ->orWhereDoesntHave('user.roles', fn ($rq) => $rq->where('name', 'mitra'));
            });

        if ($statusFilter === 'all_unpublished') {
            $query->where('status', '!=', 'published');
        } elseif ($statusFilter === 'pending_approval') {
            $query->whereIn('status', ['pending', 'pending_approval', 'menunggu_approval']);
        } elseif (in_array($statusFilter, ['draft', 'rejected'], true)) {
            $query->where('status', $statusFilter);
        } else {
            return ['status' => 'error', 'message' => 'Filter status tidak valid. Pilih: all_unpublished, draft, pending_approval, atau rejected.'];
        }

        if ($keyword) {
            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'like', "%{$keyword}%")
                  ->orWhere('category', 'like', "%{$keyword}%")
                  ->orWhere('author', 'like', "%{$keyword}%");
            });
        }

        $total = (clone $query)->count();
        $articles = $query->orderBy('created_at', 'desc')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(fn (Article $a) => $this->formatArticleReadBack($a, false))
            ->values()
            ->all();

        return [
            'status' => 'success',
            'total' => $total,
            'count' => count($articles),
            'offset' => $offset,
            'limit' => $limit,
            'articles' => $articles,
        ];
    }

    private function toolGetDraftArticleDetail(array $args): array
    {
        $id = !empty($args['id']) ? (int)$args['id'] : null;
        $slug = !empty($args['slug']) ? trim((string)$args['slug']) : null;

        [$article, $err] = $this->findInternalUnpublishedArticle($id, $slug);
        if ($err) {
            return $err;
        }

        return [
            'status' => 'success',
            'article' => $this->formatArticleReadBack($article, true),
        ];
    }

    private function toolUploadArticleCover(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('upload_article_cover')) {
            return $err;
        }

        $article = null;
        if (!empty($args['article_id'])) {
            [$article, $findErr] = $this->findInternalUnpublishedArticle((int)$args['article_id']);
            if ($findErr) {
                return $findErr;
            }
        }

        $coverRes = $this->saveCoverFromInput(
            isset($args['image_base64']) ? (string)$args['image_base64'] : null,
            isset($args['image_url']) ? (string)$args['image_url'] : null,
            'articles-covers',
            'MCP_ARTICLE_COVER_UPLOAD'
        );

        if (($coverRes['status'] ?? '') !== 'success') {
            return $coverRes;
        }

        if ($article) {
            $this->deleteOldCoverIfLocal($article->cover_image, '/storage/articles-covers/');
            $article->update(['cover_image' => $coverRes['cover_image']]);
            $article->refresh();
            $this->auditMcpWrite('upload_article_cover', 'article', $article->id, $article->slug, $article->status);

            return [
                'status' => 'success',
                'message' => 'Cover artikel berhasil diunggah dan dipasang ke draft artikel.',
                'cover_image' => $coverRes['cover_image'],
                'cover_url' => $coverRes['cover_url'],
                'article' => $this->formatArticleReadBack($article, false),
            ];
        }

        return $coverRes;
    }

    private function toolApproveInternalArticle(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('approve_internal_article')) {
            return $err;
        }

        $id = !empty($args['id']) ? (int)$args['id'] : null;
        [$article, $findErr] = $this->findInternalUnpublishedArticle($id);
        if ($findErr) {
            return $findErr;
        }

        $updates = [
            'status' => 'published',
            'published_at' => $article->published_at ?? now(),
            'rejection_reason' => null,
        ];

        if (!empty($args['cover_image_base64']) || !empty($args['cover_image_url'])) {
            $coverRes = $this->saveCoverFromInput(
                !empty($args['cover_image_base64']) ? (string)$args['cover_image_base64'] : null,
                !empty($args['cover_image_url']) ? (string)$args['cover_image_url'] : null,
                'articles-covers',
                'MCP_ARTICLE_COVER_UPLOAD'
            );
            if (($coverRes['status'] ?? '') !== 'success') {
                return $coverRes;
            }
            $this->deleteOldCoverIfLocal($article->cover_image, '/storage/articles-covers/');
            $updates['cover_image'] = $coverRes['cover_image'];
        } elseif (!empty($args['cover_image'])) {
            $coverPath = Str::limit(trim((string)$args['cover_image']), 500, '');
            if ($coverPath !== $article->cover_image) {
                $this->deleteOldCoverIfLocal($article->cover_image, '/storage/articles-covers/');
            }
            $updates['cover_image'] = $coverPath;
        }

        if (array_key_exists('is_editor_pick', $args)) {
            $updates['badge'] = $args['is_editor_pick'] ? 'Pilihan Editor' : null;
        }

        $article->update($updates);
        $article->refresh();
        Cache::flush();

        $this->auditMcpWrite('approve_internal_article', 'article', $article->id, $article->slug, $article->status);

        return [
            'status' => 'success',
            'message' => 'Artikel internal berhasil di-approve dan dipublikasikan.',
            'article' => $this->formatArticleReadBack($article, false),
        ];
    }

    private function toolSetArticleEditorPick(array $args): array
    {
        if ($err = $this->checkMcpWritePermission('set_article_editor_pick')) {
            return $err;
        }

        $id = !empty($args['id']) ? (int)$args['id'] : null;
        [$article, $findErr] = $this->findInternalUnpublishedArticle($id);
        if ($findErr) {
            return $findErr;
        }

        $isEditorPick = array_key_exists('is_editor_pick', $args) ? (bool)$args['is_editor_pick'] : true;
        $article->update(['badge' => $isEditorPick ? 'Pilihan Editor' : null]);
        $article->refresh();

        $this->auditMcpWrite('set_article_editor_pick', 'article', $article->id, $article->slug, $article->status);

        return [
            'status' => 'success',
            'message' => $isEditorPick ? 'Artikel ditandai sebagai Pilihan Editor.' : 'Label Pilihan Editor dihapus dari artikel.',
            'article' => $this->formatArticleReadBack($article, false),
        ];
    }

    private function saveNewsCoverFromInput(?string $base64Input, ?string $imageUrl): array
    {
        return $this->saveCoverFromInput($base64Input, $imageUrl, 'news-covers', 'MCP_NEWS_COVER_UPLOAD');
    }

    private function saveCoverFromInput(?string $base64Input, ?string $imageUrl, string $directory = 'news-covers', string $logTag = 'MCP_NEWS_COVER_UPLOAD'): array
    {
        $binary = null;

        if ($base64Input !== null && trim($base64Input) !== '') {
            $raw = trim($base64Input);
            if (preg_match('/^data:image\/[a-zA-Z0-9+.-]+;base64,(.*)$/s', $raw, $m)) {
                $raw = $m[1];
            }
            $decoded = base64_decode($raw, true);
            if ($decoded === false || $decoded === '') {
                return ['status' => 'error', 'message' => 'Format image_base64 tidak valid.'];
            }
            $binary = $decoded;
        } elseif ($imageUrl !== null && trim($imageUrl) !== '') {
            $url = trim($imageUrl);
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
                return ['status' => 'error', 'message' => 'URL gambar harus menggunakan skema http atau https yang valid.'];
            }
            $host = parse_url($url, PHP_URL_HOST);
            $ip = $host ? @gethostbyname($host) : null;
            if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return ['status' => 'error', 'message' => 'Host URL gambar tidak diizinkan.'];
            }

            try {
                $resp = Http::timeout(15)->get($url);
                if (!$resp->successful()) {
                    return ['status' => 'error', 'message' => "Gagal mengunduh gambar dari URL (HTTP {$resp->status()})."];
                }
                $binary = $resp->body();
            } catch (\Throwable $e) {
                return ['status' => 'error', 'message' => 'Gagal mengunduh gambar: ' . $e->getMessage()];
            }
        } else {
            return ['status' => 'error', 'message' => 'Wajib mengisi image_base64 atau image_url.'];
        }

        if (strlen($binary) > 8 * 1024 * 1024) {
            return ['status' => 'error', 'message' => 'Ukuran gambar maksimal 8 MB.'];
        }

        $relPath = ImageService::storeBinaryAsWebp($binary, $directory, 80, 1600);
        if (!$relPath) {
            return ['status' => 'error', 'message' => 'File bukan gambar yang valid (mendukung PNG, JPG, WEBP, GIF).'];
        }

        $coverImage = '/storage/' . $relPath;
        Log::info($logTag, ['cover_image' => $coverImage, 'ip' => request()->ip()]);

        return [
            'status' => 'success',
            'message' => 'Gambar cover berhasil diunggah ke media CMS.',
            'cover_image' => $coverImage,
            'cover_url' => url($coverImage),
        ];
    }

    private function deleteOldNewsCoverIfLocal(?string $coverImage): void
    {
        $this->deleteOldCoverIfLocal($coverImage, '/storage/news-covers/');
    }

    private function deleteOldCoverIfLocal(?string $coverImage, string $prefix): void
    {
        if (!$coverImage || !str_starts_with($coverImage, $prefix)) {
            return;
        }
        $oldPath = str_replace('/storage/', '', $coverImage);
        if (Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }
    }
}
