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

    /**
     * Alamat yang dikirimi email. Dipakai waktu mengirim dan waktu dashboard menghitung jumlahnya, jadi angkanya selalu sama.
     */
    public function penerima($targetAudience = 'Semua User', $customEmails = []): \Illuminate\Support\Collection
    {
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
                return collect([]);
            } elseif ($targetAudience === 'Mitra & Subscriber Aktif') {
                try {
                    // Pelanggan berbayar yang masih aktif dan mitra terverifikasi, artinya sama dengan di Email Blast
                    $emails = $emails->merge($this->emailMenurutLangganan('active'));
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Email Blast error fetching active subscribers: " . $e->getMessage());
                }
            } elseif ($targetAudience === 'User Trial') {
                try {
                    $emails = $emails->merge($this->emailMenurutLangganan('trial'));
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Email Blast error fetching trial users: " . $e->getMessage());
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

        return $emails->filter(fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values();
    }

    private function sendEmailBlast($title, $category, $url, $targetAudience = 'Semua User', $customEmails = [], $excerpt = '')
    {
        $targetUrl = $url ?: config('app.url', 'https://researchavenir.com');
        if (!preg_match('/^https?:\/\//i', $targetUrl)) {
            $targetUrl = rtrim(config('app.url', 'https://researchavenir.com'), '/') . '/' . ltrim($targetUrl, '/');
        }

        if ($targetAudience === 'Pilih Email Spesifik (Multi-Select)' && $this->penerima($targetAudience, $customEmails)->isEmpty()) {
            return ['sent' => 0, 'total' => 0, 'error' => 'Alamat email spesifik belum dimasukkan.'];
        }

        $cleanTitle = trim(mb_convert_encoding($title, 'UTF-8', 'UTF-8'));
        $cleanCategory = trim(mb_convert_encoding($category, 'UTF-8', 'UTF-8'));
        $cleanExcerpt = trim(mb_convert_encoding($excerpt, 'UTF-8', 'UTF-8'));
        $subjectLine = str_replace(["\r", "\n"], ' ', $cleanTitle);

        $uniqueEmails = $this->penerima($targetAudience, $customEmails);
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
        </head>
        <body style="font-family: Arial, sans-serif; color: #333333; line-height: 1.6; max-width: 600px; margin: 0 auto; padding: 20px;">
            <p>Halo,</p>
            
            <p>Berikut publikasi riset terbaru dari <strong>Avenir Research</strong> per ' . $dateStr . ':</p>
            
            <h3 style="margin-bottom: 5px;">' . $safeTitle . '</h3>
            <p style="margin-top: 0; color: #555555;">' . $safeExcerpt . '</p>
            
            <p><a href="' . $safeUrl . '" style="color: #059669; text-decoration: underline; font-weight: bold;">Baca Selengkapnya &rarr;</a></p>
            
            <br>
            <p>Salam hangat,<br><strong>Tim Avenir Research</strong></p>
            
            <hr style="border: none; border-top: 1px solid #eeeeee; margin-top: 40px; margin-bottom: 20px;">
            <p style="font-size: 11px; color: #999999;">Anda menerima informasi ini karena terdaftar sebagai anggota di platform Avenir Research.</p>
        </body>
        </html>';

        $sentCount = 0;
        $fromAddress = config('mail.from.address', 'info@avenirresearch.web.id');
        $fromName = config('mail.from.name', 'Tim Avenir Research');
        
        // Optimasi: Gunakan delay bertahap untuk menjaga reputasi IP/SMTP
        // Gmail dan Brevo lebih menyukai pengiriman yang "diteteskan" (drip-feed)
        $delaySeconds = 0; 
        
        foreach ($uniqueEmails as $recipient) {
            \App\Jobs\SendEmailBlastJob::dispatch(
                $recipient, 
                $subjectLine, 
                $htmlBody, 
                $fromAddress, 
                $fromName
            )->delay(now()->addSeconds($delaySeconds));
            
            // Tambahkan delay 2 detik untuk tiap email berikutnya
            $delaySeconds += 2;
            $sentCount++;
        }

        return [
            'sent' => $sentCount,
            'total' => count($uniqueEmails),
            'error' => null
        ];
    }

    /** 'active' = langganan berbayar yang masih berlaku dan mitra terverifikasi, 'trial' = masa coba yang masih berlaku */
    private function emailMenurutLangganan(string $status): array
    {
        return array_column(app(\App\Services\Brevo\AudienceResolverService::class)->resolve('subscription_status', ['statuses' => [$status]]), 'email');
    }
}
