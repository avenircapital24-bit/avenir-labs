<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AiUsageController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $provider = trim((string) $request->query('provider', 'all'));
        $status = trim((string) $request->query('status', 'all'));

        $query = AiUsageLog::with('user:id,name,email')->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('question', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('screener_query', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        if ($provider !== '' && $provider !== 'all') {
            $query->where('provider', $provider);
        }

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $logs = $query->paginate(25)->withQueryString();

        $today = now()->toDateString();
        $stats = [
            'total_requests' => AiUsageLog::count(),
            'today_requests' => AiUsageLog::whereDate('created_at', $today)->count(),
            'total_tokens' => (int) AiUsageLog::sum('total_tokens'),
            'today_tokens' => (int) AiUsageLog::whereDate('created_at', $today)->sum('total_tokens'),
            'avg_latency_ms' => (int) round((float) AiUsageLog::where('status', 'ok')->avg('latency_ms')),
            'by_provider' => AiUsageLog::selectRaw('provider, model, COUNT(*) as requests, SUM(prompt_tokens) as prompt_tokens, SUM(completion_tokens) as completion_tokens, SUM(total_tokens) as total_tokens')
                ->groupBy('provider', 'model')
                ->orderByDesc('total_tokens')
                ->get(),
        ];

        $dailyLimit = (int) config('services.datadunia.api_key')
            ? (int) config('services.datadunia.daily_limit', 20)
            : (int) config('services.gemini.daily_limit', 20);

        return Inertia::render('Admin/AiUsage/Index', [
            'logs' => $logs,
            'stats' => $stats,
            'dailyLimit' => $dailyLimit,
            'filters' => [
                'search' => $search,
                'provider' => $provider,
                'status' => $status,
            ],
        ]);
    }
}
