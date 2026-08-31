<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            $publishedArticles = \App\Models\Article::select('id', 'title', 'slug', 'excerpt', 'content')
                ->orderBy('created_at', 'desc')
                ->take(50)
                ->get()
                ->map(fn($item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'excerpt' => $item->excerpt ?: Str::limit(strip_tags($item->content), 160),
                    'url' => 'https://researchavenir.com/artikel/' . ($item->slug ?: $item->id),
                    'category' => 'ARTIKEL'
                ]);
        } catch (\Exception $e) {}

        $publishedNews = collect([]);
        try {
            $publishedNews = \App\Models\News::select('id', 'title', 'slug', 'excerpt', 'content')
                ->orderBy('created_at', 'desc')
                ->take(50)
                ->get()
                ->map(fn($item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'excerpt' => $item->excerpt ?: Str::limit(strip_tags($item->content), 160),
                    'url' => 'https://researchavenir.com/news/' . ($item->slug ?: $item->id),
                    'category' => 'NEWS'
                ]);
        } catch (\Exception $e) {}

        $publishedResearch = collect([]);
        try {
            $publishedResearch = \App\Models\Research::select('id', 'title', 'slug', 'subtitle')
                ->orderBy('created_at', 'desc')
                ->take(50)
                ->get()
                ->map(fn($item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'excerpt' => $item->subtitle ?: $item->title,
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
            'excerpt' => 'nullable|string',
            'url' => 'nullable|string',
            'target_audience' => 'nullable|string',
            'target_emails' => 'nullable|array',
            'published_at' => 'nullable|date',
        ]);

        $id = (int) (microtime(true) * 1000);
        $targetEmails = $request->target_emails ?: [];
        $targetAudienceInput = $request->target_audience ?: 'Semua User';

        $audienceLabel = $targetAudienceInput;
        if (!empty($targetEmails)) {
            if (count($targetEmails) === 1) {
                $audienceLabel = $targetEmails[0];
            } else {
                $audienceLabel = count($targetEmails) . ' Email Spesifik';
            }
        }

        $insertData = [
            'id' => $id,
            'title' => $request->title,
            'category' => $request->category,
            'url' => $request->url,
            'is_new' => true,
            'published_at' => $request->published_at ?: now(),
            'created_at' => now(),
            'updated_at' => now()
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'excerpt')) {
            $insertData['excerpt'] = $request->excerpt;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'target_audience')) {
            $insertData['target_audience'] = $audienceLabel;
            $insertData['target_emails'] = json_encode($targetEmails);
        }

        DB::table('notifications')->insert($insertData);

        $blastResult = $this->sendEmailBlast(
            $request->title,
            $request->category,
            $request->url,
            $targetAudienceInput,
            $targetEmails,
            $request->excerpt ?: ''
        );

        if ($blastResult['sent'] > 0) {
            return redirect()->back()->with('success', "Notifikasi berhasil ditambahkan dan Email Blast dikirim ke {$blastResult['sent']} penerima!");
        } elseif ($blastResult['total'] > 0 && !empty($blastResult['error'])) {
            return redirect()->back()->with('error', "Notifikasi disimpan, namun email gagal terkirim via SMTP: " . $blastResult['error']);
        } else {
            return redirect()->back()->with('success', "Notifikasi berhasil ditambahkan.");
        }
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'excerpt' => 'nullable|string',
            'url' => 'nullable|string',
            'target_emails' => 'nullable|array',
        ]);

        $targetEmails = $request->target_emails ?: [];
        $targetAudienceInput = $request->target_audience ?: 'Semua User';

        $audienceLabel = $targetAudienceInput;
        if (!empty($targetEmails)) {
            if (count($targetEmails) === 1) {
                $audienceLabel = $targetEmails[0];
            } else {
                $audienceLabel = count($targetEmails) . ' Email Spesifik';
            }
        }

        $updateData = [
            'title' => $request->title,
            'category' => $request->category,
            'url' => $request->url,
            'updated_at' => now()
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'excerpt')) {
            $updateData['excerpt'] = $request->excerpt;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'target_audience')) {
            $updateData['target_audience'] = $audienceLabel;
            $updateData['target_emails'] = json_encode($targetEmails);
        }

        DB::table('notifications')->where('id', $id)->update($updateData);

        return redirect()->back()->with('success', 'Notifikasi berhasil diperbarui.');
    }

    public function blast(Request $request, $id)
    {
        $notif = DB::table('notifications')->where('id', $id)->first();
        if (!$notif) {
            return redirect()->back()->with('error', 'Notifikasi tidak ditemukan.');
        }

        $savedTargetAudience = $notif->target_audience ?? 'Semua User';
        $savedTargetEmails = !empty($notif->target_emails) ? json_decode($notif->target_emails, true) : [];

        $customEmails = !empty($request->input('target_emails'))
            ? $request->input('target_emails')
            : ($savedTargetEmails ?: []);

        $targetAudience = $request->filled('target_audience') && $request->input('target_audience') !== 'Semua User'
            ? $request->input('target_audience')
            : ($savedTargetAudience ?: 'Semua User');

        if (!empty($customEmails)) {
            if (count($customEmails) === 1) {
                $targetAudience = $customEmails[0];
            } else {
                $targetAudience = count($customEmails) . ' Email Spesifik';
            }
        }

        $excerpt = $request->input('excerpt', $notif->excerpt ?? '');

        if (\Illuminate\Support\Facades\Schema::hasColumn('notifications', 'target_audience')) {
            DB::table('notifications')->where('id', $id)->update([
                'target_audience' => $targetAudience,
                'target_emails' => json_encode($customEmails),
                'updated_at' => now(),
            ]);
        }

        $blastResult = $this->sendEmailBlast($notif->title, $notif->category, $notif->url, $targetAudience, $customEmails, $excerpt);

        if ($blastResult['sent'] > 0) {
            return redirect()->back()->with('success', "Email blast untuk '{$notif->title}' berhasil dikirim ke {$blastResult['sent']} penerima ({$targetAudience})!");
        } elseif ($blastResult['total'] > 0 && !empty($blastResult['error'])) {
            return redirect()->back()->with('error', "Email blast gagal terkirim via SMTP: " . $blastResult['error']);
        } else {
            return redirect()->back()->with('success', "Email blast diproses.");
        }
    }

    public function destroy($id)
    {
        DB::table('notifications')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Notifikasi berhasil dihapus.');
    }

    private function sendEmailBlast($title, $category, $url, $targetAudience = 'Semua User', $customEmails = [], $excerpt = '')
    {
        $targetUrl = $url ?: config('app.url', 'https://researchavenir.com');
        if (!preg_match('/^https?:\/\//i', $targetUrl)) {
            $targetUrl = rtrim(config('app.url', 'https://researchavenir.com'), '/') . '/' . ltrim($targetUrl, '/');
        }

        $emails = collect([]);

        // Sanitize and filter valid emails from customEmails array
        $validCustomEmails = is_array($customEmails) 
            ? collect($customEmails)->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->values()->toArray() 
            : [];

        // 1. If specific valid custom emails provided in chip list, ONLY send to those valid custom emails!
        if (count($validCustomEmails) > 0) {
            $emails = $emails->merge($validCustomEmails);
        } else {
            // 2. Otherwise use target audience grouping from DB
            if ($targetAudience === 'Pilih Email Spesifik (Multi-Select)') {
                // Do not fallback to all users if specific mode is explicitly set without emails
                return ['sent' => 0, 'total' => 0, 'error' => 'Alamat email spesifik belum dimasukkan.'];
            } elseif ($targetAudience === 'Mitra & Subscriber Aktif') {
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
            } elseif ($targetAudience === 'User Trial') {
                try {
                    $userEmails = DB::table('users')->whereNotNull('email')->pluck('email');
                    $emails = $emails->merge($userEmails);
                } catch (\Exception $e) {}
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

        $cleanTitle = trim(mb_convert_encoding($title, 'UTF-8', 'UTF-8'));
        $cleanCategory = trim(mb_convert_encoding($category, 'UTF-8', 'UTF-8'));
        $cleanExcerpt = trim(mb_convert_encoding($excerpt, 'UTF-8', 'UTF-8'));
        $subjectLine = str_replace(["\r", "\n"], ' ', $cleanTitle);

        $uniqueEmails = $emails->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values();
        $dateStr = now()->translatedFormat('d M Y');

        $displayExcerpt = $cleanExcerpt ?: 'Berikut adalah rangkuman ulasan dan analisa terbaru dari Avenir Research. Klik tombol di bawah untuk membaca selengkapnya.';

        $safeCategory = htmlspecialchars($cleanCategory, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeTitle = htmlspecialchars($cleanTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeExcerpt = nl2br(htmlspecialchars($displayExcerpt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $safeUrl = htmlspecialchars($targetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $htmlBody = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <style>
                body { font-family: -apple-system, BlinkMacSystemFont, "Georgia", "Segoe UI", Roboto, Arial, sans-serif; background-color: #0b0f0e; color: #e2e8f0; margin: 0; padding: 24px 12px; }
                .container { max-width: 580px; margin: 0 auto; background-color: #121715; border: 1px solid rgba(255,255,255,0.08); border-radius: 20px; overflow: hidden; padding: 32px 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.6); }
                .header-brand { text-align: center; padding-bottom: 20px; margin-bottom: 24px; }
                .brand-title { color: #00c878; font-family: "Georgia", serif; font-size: 26px; font-weight: 700; letter-spacing: 0.5px; margin: 0; }
                .brand-sub { color: #829288; font-size: 10px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase; margin-top: 6px; }
                
                /* Daily Roundup Banner Hero Card */
                .hero-banner { background: linear-gradient(135deg, #15803d 0%, #047857 100%); border-radius: 16px; padding: 24px; margin-bottom: 24px; color: #ffffff; }
                .hero-badge { display: inline-flex; align-items: center; gap: 6px; font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; color: #a7f3d0; margin-bottom: 10px; }
                .hero-title { font-family: "Georgia", serif; font-size: 22px; font-weight: 700; line-height: 1.35; margin: 0 0 10px 0; color: #ffffff; }
                .hero-desc { font-size: 13px; line-height: 1.6; color: #d1fae5; margin: 0; opacity: 0.95; }
                
                /* Content Card */
                .content-card { background-color: #171c19; border: 1px solid rgba(0, 200, 120, 0.2); border-radius: 16px; padding: 24px; margin-bottom: 24px; }
                .meta-badge { display: inline-block; padding: 4px 10px; border-radius: 6px; font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; background: #00c878; color: #061a12; margin-bottom: 12px; }
                .content-title { font-family: "Georgia", serif; font-size: 19px; font-weight: 700; line-height: 1.4; color: #ffffff; margin: 0 0 12px 0; }
                .content-excerpt { font-size: 13px; line-height: 1.65; color: #94a3b8; margin-bottom: 20px; }
                
                /* Call to Action Button */
                .cta-wrapper { text-align: left; margin-top: 18px; }
                .cta-btn { display: inline-block; padding: 12px 24px; background-color: #00c878; color: #061a12 !important; font-weight: 800; font-size: 13px; text-decoration: none; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,200,120,0.25); }
                
                .footer { text-align: center; margin-top: 32px; padding-top: 20px; border-top: 1px solid rgba(255,255,255,0.06); font-size: 11px; color: #64748b; line-height: 1.6; }
            </style>
        </head>
        <body>
            <div class="container">
                <!-- Branding Header -->
                <div class="header-brand">
                    <img src="https://researchavenir.com/favicon.png" alt="Avenir Research Logo" style="width: 44px; height: 44px; margin-bottom: 8px; border-radius: 10px; display: inline-block; vertical-align: middle;">
                    <h1 class="brand-title">Avenir Research</h1>
                    <div class="brand-sub">EQUITY RESEARCH &middot; INDONESIA</div>
                </div>

                <!-- Daily Roundup Hero Card -->
                <div class="hero-banner">
                    <div class="hero-badge">📰 ' . $safeCategory . '</div>
                    <h2 class="hero-title">' . $safeTitle . '</h2>
                    <p class="hero-desc">Halo Pembaca, berikut rangkuman publikasi terbaru dari Avenir Research per ' . $dateStr . '.</p>
                </div>

                <!-- Content Highlight Card -->
                <div class="content-card">
                    <span class="meta-badge">' . $safeCategory . '</span>
                    <h3 class="content-title">' . $safeTitle . '</h3>
                    <div class="content-excerpt">' . $safeExcerpt . '</div>
                    
                    <div class="cta-wrapper">
                        <a href="' . $safeUrl . '" class="cta-btn" target="_blank">Baca Selengkapnya &rarr;</a>
                    </div>
                </div>

                <!-- Footer -->
                <div class="footer">
                    Anda menerima email ini karena terdaftar sebagai subscriber / anggota di Avenir Research.<br>
                    &copy; ' . date('Y') . ' Avenir Research. All rights reserved.
                </div>
            </div>
        </body>
        </html>';

        $sentCount = 0;
        $fromAddress = config('mail.from.address', 'admin@avenirfortuna.com');
        $fromName = config('mail.from.name', 'Avenir Research');
        $lastError = null;

        foreach ($uniqueEmails as $recipient) {
            try {
                \Illuminate\Support\Facades\Mail::html($htmlBody, function($msg) use ($recipient, $subjectLine, $fromAddress, $fromName) {
                    $msg->from($fromAddress, $fromName)
                        ->to($recipient)
                        ->subject($subjectLine);
                });
                $sentCount++;
                \Illuminate\Support\Facades\Log::info("Email Blast successfully sent to {$recipient} for category [{$cleanCategory}] - Subject: {$subjectLine}");
            } catch (\Exception $e) {
                $lastError = $e->getMessage();
                \Illuminate\Support\Facades\Log::error("Email Blast error for {$recipient}: " . $lastError);
            }
        }

        return [
            'sent' => $sentCount,
            'total' => count($uniqueEmails),
            'error' => $lastError
        ];
    }
}
