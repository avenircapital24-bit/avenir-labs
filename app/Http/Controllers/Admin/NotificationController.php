<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index()
    {
        $notifications = DB::table('notifications')
            ->orderBy('created_at', 'desc')
            ->get();

        $users = collect([]);
        try {
            $users = DB::table('users')
                ->select('id', 'name', 'email')
                ->whereNotNull('email')
                ->orderBy('name', 'asc')
                ->get();
        } catch (\Exception $e) {}

        $subscribers = collect([]);
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('subscribers')) {
                $subscribers = DB::table('subscribers')
                    ->select('id', 'email')
                    ->whereNotNull('email')
                    ->get();
            }
        } catch (\Exception $e) {}

        $publishedArticles = collect([]);
        try {
            $publishedArticles = \App\Models\Article::select('id', 'title', 'slug')
                ->orderBy('created_at', 'desc')
                ->take(50)
                ->get()
                ->map(fn($item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'url' => 'https://researchavenir.com/artikel/' . ($item->slug ?: $item->id),
                    'category' => 'ARTIKEL'
                ]);
        } catch (\Exception $e) {}

        $publishedNews = collect([]);
        try {
            $publishedNews = \App\Models\News::select('id', 'title', 'slug')
                ->orderBy('created_at', 'desc')
                ->take(50)
                ->get()
                ->map(fn($item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'url' => 'https://researchavenir.com/news/' . ($item->slug ?: $item->id),
                    'category' => 'NEWS'
                ]);
        } catch (\Exception $e) {}

        $publishedResearch = collect([]);
        try {
            $publishedResearch = \App\Models\Research::select('id', 'title', 'slug')
                ->orderBy('created_at', 'desc')
                ->take(50)
                ->get()
                ->map(fn($item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'url' => 'https://researchavenir.com/katalog/' . ($item->slug ?: $item->id),
                    'category' => 'Riset Baru'
                ]);
        } catch (\Exception $e) {}

        return Inertia::render('Admin/Notifications/Index', [
            'notifications' => $notifications,
            'userList' => $users,
            'subscriberList' => $subscribers,
            'publishedArticles' => $publishedArticles,
            'publishedNews' => $publishedNews,
            'publishedResearch' => $publishedResearch,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'url' => 'nullable|string',
            'target_audience' => 'nullable|string',
            'target_emails' => 'nullable|array',
            'published_at' => 'nullable|date',
        ]);

        $id = (int) (microtime(true) * 1000);

        DB::table('notifications')->insert([
            'id' => $id,
            'title' => $request->title,
            'category' => $request->category,
            'url' => $request->url,
            'is_new' => true,
            'published_at' => $request->published_at ?: now(),
            'created_at' => now(),
            'updated_at' => now()
        ]);

        $sentCount = $this->sendEmailBlast($request->title, $request->category, $request->url, $request->target_audience, $request->target_emails ?: []);

        return redirect()->back()->with('success', "Notifikasi berhasil ditambahkan dan Email Blast dikirim ke {$sentCount} penerima!");
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'url' => 'nullable|string',
            'target_emails' => 'nullable|array',
        ]);

        DB::table('notifications')->where('id', $id)->update([
            'title' => $request->title,
            'category' => $request->category,
            'url' => $request->url,
            'updated_at' => now()
        ]);

        return redirect()->back()->with('success', 'Notifikasi berhasil diperbarui.');
    }

    public function blast(Request $request, $id)
    {
        $notif = DB::table('notifications')->where('id', $id)->first();
        if (!$notif) {
            return redirect()->back()->with('error', 'Notifikasi tidak ditemukan.');
        }

        $customEmails = $request->input('target_emails', []);
        $targetAudience = $request->input('target_audience', 'Semua User');

        $sentCount = $this->sendEmailBlast($notif->title, $notif->category, $notif->url, $targetAudience, $customEmails);

        return redirect()->back()->with('success', "Email blast berhasil dikirim ke {$sentCount} penerima!");
    }

    public function destroy($id)
    {
        DB::table('notifications')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Notifikasi berhasil dihapus.');
    }

    private function sendEmailBlast($title, $category, $url, $targetAudience = 'Semua User', $customEmails = [])
    {
        $targetUrl = $url ?: config('app.url', 'https://researchavenir.com');
        if (!preg_match('/^https?:\/\//i', $targetUrl)) {
            $targetUrl = rtrim(config('app.url', 'https://researchavenir.com'), '/') . '/' . ltrim($targetUrl, '/');
        }

        $emails = collect([]);

        // 1. Merge custom target emails if provided
        if (is_array($customEmails) && count($customEmails) > 0) {
            $emails = $emails->merge($customEmails);
        }

        // 2. Unless strictly set to 'Pilih Email Spesifik (Multi-Select)' with custom emails present,
        // fetch audience emails from database according to selected targetAudience
        if ($targetAudience !== 'Pilih Email Spesifik (Multi-Select)' || count($customEmails) === 0) {
            if ($targetAudience === 'Mitra & Subscriber Aktif') {
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('subscribers')) {
                        $subEmails = DB::table('subscribers')->whereNotNull('email')->pluck('email');
                        $emails = $emails->merge($subEmails);
                    }
                    $userEmails = DB::table('users')->whereNotNull('email')->pluck('email');
                    $emails = $emails->merge($userEmails);
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Email Blast error fetching active subscribers: " . $e->getMessage());
                }
            } else {
                // Default / 'Semua User': Fetch all registered users & subscribers
                try {
                    $userEmails = DB::table('users')->whereNotNull('email')->pluck('email');
                    $emails = $emails->merge($userEmails);
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Email Blast error fetching users: " . $e->getMessage());
                }

                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('subscribers')) {
                        $subEmails = DB::table('subscribers')->whereNotNull('email')->pluck('email');
                        $emails = $emails->merge($subEmails);
                    }
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Email Blast error fetching subscribers: " . $e->getMessage());
                }
            }
        }

        // Add admin fallback emails if configured
        if (env('ADMIN_NOTIFICATION_EMAIL')) {
            $emails->push(env('ADMIN_NOTIFICATION_EMAIL'));
        }
        if (env('ADMIN_CC_EMAIL')) {
            $emails->push(env('ADMIN_CC_EMAIL'));
        }

        $uniqueEmails = $emails->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values();
        $dateStr = now()->translatedFormat('d M Y');

        $htmlBody = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <style>
                body { font-family: "Helvetica Neue", Arial, sans-serif; background-color: #0b0f0e; color: #e2e8f0; margin: 0; padding: 20px; }
                .container { max-width: 580px; margin: 0 auto; background-color: #121715; border: 1px solid #1e2925; border-radius: 16px; overflow: hidden; padding: 32px 28px; }
                .brand { text-align: center; padding-bottom: 20px; border-bottom: 1px solid rgba(255,255,255,0.08); margin-bottom: 24px; }
                .brand-title { color: #00c878; font-size: 20px; font-weight: 900; letter-spacing: 2px; text-transform: uppercase; margin: 0; }
                .brand-sub { color: #64748b; font-size: 11px; font-weight: 600; letter-spacing: 1px; margin-top: 4px; }
                .badge { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; background: rgba(0,200,120,0.12); color: #00c878; border: 1px solid rgba(0,200,120,0.25); margin-bottom: 16px; }
                .headline { font-size: 20px; font-weight: 800; line-height: 1.4; color: #ffffff; margin: 0 0 14px 0; }
                .meta { font-size: 12px; color: #94a3b8; margin-bottom: 24px; }
                .btn-wrapper { text-align: center; margin: 32px 0 24px 0; }
                .btn { display: inline-block; padding: 14px 28px; background-color: #00c878; color: #061a12 !important; font-weight: 800; font-size: 14px; text-decoration: none; border-radius: 10px; box-shadow: 0 4px 14px rgba(0,200,120,0.3); }
                .footer { text-align: center; margin-top: 32px; padding-top: 20px; border-top: 1px solid rgba(255,255,255,0.08); font-size: 11px; color: #64748b; line-height: 1.6; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="brand">
                    <h1 class="brand-title">AVENIR RESEARCH</h1>
                    <div class="brand-sub">PT AVENIR FORTUNA CORPORINDO</div>
                </div>
                <div>
                    <span class="badge">' . htmlspecialchars($category) . '</span>
                    <h2 class="headline">' . htmlspecialchars($title) . '</h2>
                    <div class="meta">🗓️ ' . $dateStr . ' &middot; ' . htmlspecialchars($category) . '</div>
                    
                    <div class="btn-wrapper">
                        <a href="' . htmlspecialchars($targetUrl) . '" class="btn" target="_blank">Baca Selengkapnya &rarr;</a>
                    </div>
                </div>
                <div class="footer">
                    Anda menerima email ini karena terdaftar sebagai subscriber / anggota di Avenir Research.<br>
                    &copy; ' . date('Y') . ' PT Avenir Fortuna Corporindo. All rights reserved.
                </div>
            </div>
        </body>
        </html>';

        $sentCount = 0;
        foreach ($uniqueEmails as $recipient) {
            try {
                \Illuminate\Support\Facades\Mail::html($htmlBody, function($msg) use ($recipient, $title) {
                    $msg->to($recipient)->subject($title);
                });
                $sentCount++;
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("Email Blast error for {$recipient}: " . $e->getMessage());
            }
        }

        return $sentCount;
    }
}
