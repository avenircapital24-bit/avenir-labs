<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IdxFinancialReport;
use App\Services\Idx\IdxFinancialReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class IdxFinancialReportController extends Controller
{
    protected IdxFinancialReportService $service;

    public function __construct(IdxFinancialReportService $service)
    {
        $this->service = $service;
    }

    /**
     * Display the IDX Financial Reports list.
     */
    public function index(Request $request)
    {
        $search = $request->query('search');
        $year = $request->query('year');
        $period = $request->query('period');
        $status = $request->query('status', 'all'); // all, unread, read
        $perPage = $request->query('per_page', 20);

        $query = IdxFinancialReport::query()
            ->latestPublished();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('ticker', 'like', "%{$search}%")
                  ->orWhere('emiten_name', 'like', "%{$search}%")
                  ->orWhere('report_title', 'like', "%{$search}%");
            });
        }

        if ($year) {
            $query->where('year', $year);
        }

        if ($period) {
            $query->where('period', $period);
        }

        if ($status === 'unread') {
            $query->where('is_read', false);
        } elseif ($status === 'read') {
            $query->where('is_read', true);
        }

        $reports = $query->paginate($perPage)->withQueryString();

        $availableYears = IdxFinancialReport::distinct()->pluck('year')->sortDesc()->values();
        $availablePeriods = IdxFinancialReport::distinct()->pluck('period')->sort()->values();

        $totalReports = IdxFinancialReport::count();
        $unreadCount = $this->service->getUnreadCount();
        $lastCheckedInfo = $this->service->getLastCheckedInfo();

        return Inertia::render('Admin/IdxFinancialReports/Index', [
            'reports' => $reports,
            'filters' => [
                'search' => $search,
                'year' => $year,
                'period' => $period,
                'status' => $status,
                'per_page' => (int) $perPage,
            ],
            'availableYears' => $availableYears,
            'availablePeriods' => $availablePeriods,
            'stats' => [
                'total_reports' => $totalReports,
                'unread_count' => $unreadCount,
                'last_checked_info' => $lastCheckedInfo,
            ],
        ]);
    }

    /**
     * Trigger manual fetch of new reports from IDX.
     */
    public function fetch(Request $request)
    {
        $force = (bool) $request->input('force', false);
        $year = $request->input('year');
        $period = $request->input('period');

        $result = $this->service->fetchLatestReports(
            pageSize: 50,
            year: $year,
            period: $period,
            force: $force
        );

        if ($result['status'] === 'success') {
            return redirect()->back()->with('success', $result['message']);
        }

        if ($result['status'] === 'cooldown' || $result['status'] === 'info') {
            return redirect()->back()->with('info', $result['message']);
        }

        return redirect()->back()->with('error', $result['message']);
    }

    /**
     * Mark a single report as read.
     */
    public function markAsRead(int|string $id)
    {
        $this->service->markAsRead($id);
        return redirect()->back()->with('success', 'Laporan ditandai sudah dibaca.');
    }

    /**
     * Mark selected reports as read.
     */
    public function markSelectedAsRead(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:idx_financial_reports,id',
        ]);

        $count = $this->service->markSelectedAsRead($validated['ids']);

        return redirect()->back()->with('success', "{$count} laporan terpilih berhasil ditandai sudah dibaca.");
    }

    /**
     * Mark all unread reports as read.
     */
    public function markAllAsRead()
    {
        $count = $this->service->markAllAsRead();
        return redirect()->back()->with('success', "Semua laporan ({$count} item) berhasil ditandai sudah dibaca.");
    }

    /**
     * API for quick unread reports (for topbar notifications dropdown).
     */
    public function recentUnread()
    {
        return response()->json([
            'unread_count' => $this->service->getUnreadCount(),
            'reports' => $this->service->getRecentUnread(5),
            'last_checked_info' => $this->service->getLastCheckedInfo(),
        ]);
    }

    /**
     * Send test notification to Telegram monitoring group.
     */
    public function testTelegram()
    {
        $sent = $this->service->sendTelegramNotification([], isTest: true);

        if ($sent) {
            return redirect()->back()->with('success', 'Pesan uji coba berhasil dikirim ke grup Telegram Avenir Monitoring!');
        }

        return redirect()->back()->with('error', 'Gagal mengirim pesan uji coba ke Telegram. Pastikan konfigurasi bot token dan chat ID sudah benar.');
    }
}
