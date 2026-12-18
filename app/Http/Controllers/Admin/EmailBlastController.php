<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessEmailBlastJob;
use App\Models\EmailBlast;
use App\Services\Brevo\BrevoApiException;
use App\Services\Brevo\BrevoEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailBlastController extends Controller
{
    protected BrevoEmailService $brevoService;

    public function __construct(BrevoEmailService $brevoService)
    {
        $this->brevoService = $brevoService;
    }

    /**
     * Display a listing of email blasts.
     */
    public function index(Request $request): Response
    {
        $query = EmailBlast::with('creator:id,name,email')
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('subject', 'like', "%{$search}%");
            });
        }

        $blasts = $query->paginate(15)->withQueryString();

        return Inertia::render('Admin/EmailBlasts/Index', [
            'blasts' => $blasts,
            'filters' => $request->only(['status', 'search']),
        ]);
    }

    /**
     * Show the form for creating a new email blast.
     */
    public function create(): Response
    {
        return Inertia::render('Admin/EmailBlasts/Create', $this->getFormContextData());
    }

    /**
     * Get shared form context data (users list, published content for auto-fill)
     */
    protected function getFormContextData(array $extra = []): array
    {
        $availableRoles = [
            ['id' => 'user', 'label' => 'User Biasa (Member)', 'description' => 'Pengguna umum terdaftar di platform'],
            ['id' => 'subscriber', 'label' => 'Subscriber (Berbayar)', 'description' => 'Member aktif paket langganan riset'],
            ['id' => 'mitra', 'label' => 'Mitra Analis', 'description' => 'Mitra analis riset pasar modal'],
            ['id' => 'tim_internal', 'label' => 'Tim Internal', 'description' => 'Staff internal dan analis Avenir'],
            ['id' => 'editor', 'label' => 'Editor Konten', 'description' => 'Tim kurasi artikel dan berita'],
            ['id' => 'client', 'label' => 'Client', 'description' => 'Klien enterprise atau institusi'],
            ['id' => 'admin', 'label' => 'Administrator', 'description' => 'Superadmin pengelola platform'],
        ];

        $users = collect([]);
        try {
            $users = \App\Models\User::with('roles:id,name')
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->orderBy('name', 'asc')
                ->get(['id', 'name', 'email'])
                ->map(fn($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'roles' => $u->roles->pluck('name')->toArray(),
                ]);
        } catch (\Throwable $e) {
            try {
                $users = \Illuminate\Support\Facades\DB::table('users')
                    ->select('id', 'name', 'email')
                    ->whereNotNull('email')
                    ->where('email', '!=', '')
                    ->orderBy('name', 'asc')
                    ->get();
            } catch (\Throwable $e2) {}
        }

        $subscribers = collect([]);
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('subscribers')) {
                $subscribers = \Illuminate\Support\Facades\DB::table('subscribers')
                    ->select('id', 'email')
                    ->whereNotNull('email')
                    ->get();
            }
        } catch (\Throwable $e) {}

        $appUrl = rtrim(config('app.url', 'https://avenir.co.id'), '/');

        $publishedArticles = collect([]);
        try {
            $publishedArticles = \App\Models\Article::select('id', 'title', 'slug', 'excerpt', 'content', 'created_at')
                ->where('status', 'published')
                ->orderBy('created_at', 'desc')
                ->take(50)
                ->get()
                ->map(fn($item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'excerpt' => $item->excerpt ?: \Illuminate\Support\Str::limit(strip_tags($item->content), 160),
                    'url' => $appUrl . '/artikel/' . ($item->slug ?: $item->id),
                    'date' => $item->created_at ? $item->created_at->format('d M Y') : null,
                    'category' => 'ARTIKEL'
                ]);
        } catch (\Throwable $e) {}

        $publishedNews = collect([]);
        try {
            $publishedNews = \App\Models\News::select('id', 'title', 'slug', 'excerpt', 'content', 'created_at')
                ->orderBy('created_at', 'desc')
                ->take(50)
                ->get()
                ->map(fn($item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'excerpt' => $item->excerpt ?: \Illuminate\Support\Str::limit(strip_tags($item->content), 160),
                    'url' => $appUrl . '/news/' . ($item->slug ?: $item->id),
                    'date' => $item->created_at ? $item->created_at->format('d M Y') : null,
                    'category' => 'NEWS'
                ]);
        } catch (\Throwable $e) {}

        $publishedResearch = collect([]);
        try {
            $publishedResearch = \App\Models\Research::select('id', 'title', 'slug', 'subtitle', 'created_at')
                ->orderBy('created_at', 'desc')
                ->take(50)
                ->get()
                ->map(fn($item) => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'excerpt' => $item->subtitle ?: $item->title,
                    'url' => $appUrl . '/katalog/' . ($item->slug ?: $item->id),
                    'date' => $item->created_at ? $item->created_at->format('d M Y') : null,
                    'category' => 'Riset Baru'
                ]);
        } catch (\Throwable $e) {}

        return array_merge([
            'userList' => $users,
            'availableRoles' => $availableRoles,
            'subscriberList' => $subscribers,
            'publishedArticles' => $publishedArticles,
            'publishedNews' => $publishedNews,
            'publishedResearch' => $publishedResearch,
            // Nilai dari .env (BREVO_SENDER_EMAIL / BREVO_SENDER_NAME).
            // Bila kosong, frontend memakai default per kategori yang sudah ada.
            'defaultSenderEmail' => config('services.brevo.sender_email'),
            'defaultSenderName' => config('services.brevo.sender_name'),
            'brevoQuota' => $this->getBrevoQuotaStatus(),
        ], $extra);
    }

    protected function getBrevoQuotaStatus(): array
    {
        try {
            return $this->brevoService->getEmailQuotaStatus();
        } catch (\Throwable $e) {
            return ['credits' => null, 'available' => null];
        }
    }

    protected function ensureBrevoQuotaAvailable(): ?RedirectResponse
    {
        try {
            $this->brevoService->assertEmailQuotaAvailable();

            return null;
        } catch (BrevoApiException $e) {
            return back()->withErrors(['brevo_quota' => $e->getMessage()]);
        }
    }

    /**
     * Store a newly created email blast in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'mode' => 'required|in:custom_content,brevo_template',
            'subject' => 'nullable|string|max:255|required_if:mode,custom_content',
            'body_content' => 'nullable|string|required_if:mode,custom_content',
            'brevo_template_id' => 'nullable|integer|required_if:mode,brevo_template',
            'template_params' => 'nullable|array',
            'attachments' => 'nullable|array',
            'attachments.*.name' => 'required_with:attachments|string|max:255',
            'attachments.*.path' => 'nullable|string',
            'attachments.*.url' => 'nullable|string',
            'attachments.*.size' => 'nullable|integer',
            'attachments.*.mime' => 'nullable|string',
            'sender_name' => 'nullable|string|max:255',
            'sender_email' => 'nullable|email|max:255',
            'target_type' => 'required|in:all_users,subscription_status,role,manual_list,custom_csv',
            'target_criteria' => 'nullable|array',
            'scheduled_at' => 'nullable|date',
            'action' => 'required|in:save_draft,schedule,send_now',
        ]);

        if ($validated['action'] === 'send_now' && ($quotaError = $this->ensureBrevoQuotaAvailable())) {
            return $quotaError;
        }

        $status = match ($validated['action']) {
            'schedule' => 'scheduled',
            'send_now' => 'processing',
            default => 'draft',
        };

        $blast = EmailBlast::create([
            'title' => $validated['title'],
            'mode' => $validated['mode'],
            'subject' => $validated['subject'] ?? null,
            'body_content' => $validated['body_content'] ?? null,
            'brevo_template_id' => $validated['brevo_template_id'] ?? null,
            'template_params' => $validated['template_params'] ?? null,
            'attachments' => $validated['attachments'] ?? null,
            'sender_name' => $validated['sender_name'] ?? config('services.brevo.sender_name'),
            'sender_email' => $validated['sender_email'] ?? config('services.brevo.sender_email'),
            'target_type' => $validated['target_type'],
            'target_criteria' => $validated['target_criteria'] ?? null,
            'scheduled_at' => !empty($validated['scheduled_at']) ? $validated['scheduled_at'] : null,
            'status' => $status,
            'created_by' => $request->user()->id,
        ]);

        if ($validated['action'] === 'send_now') {
            ProcessEmailBlastJob::dispatchSync($blast);
            return redirect()->route('admin.email-blasts.index')->with('success', 'Email blast berhasil dikirim langsung ke penerima via Brevo API.');
        }

        return redirect()->route('admin.email-blasts.index')->with('success', 'Email blast berhasil disimpan.');
    }

    /**
     * Display the specified email blast with stats and recipient log.
     */
    public function show(EmailBlast $emailBlast, Request $request): Response
    {
        $emailBlast->load('creator:id,name,email');

        $recipientsQuery = $emailBlast->recipients()->latest();

        if ($request->filled('status')) {
            $recipientsQuery->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $recipientsQuery->where(function ($q) use ($search) {
                $q->where('email', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $recipients = $recipientsQuery->paginate(25)->withQueryString();

        return Inertia::render('Admin/EmailBlasts/Show', [
            'blast' => $emailBlast,
            'recipients' => $recipients,
            'filters' => $request->only(['status', 'search']),
        ]);
    }

    /**
     * Show the form for editing the specified email blast.
     */
    public function edit(EmailBlast $emailBlast): Response|RedirectResponse
    {
        if (in_array($emailBlast->status, ['processing', 'completed'])) {
            return redirect()->route('admin.email-blasts.show', $emailBlast)
                ->with('error', 'Campaign yang sedang atau telah diproses tidak dapat diedit.');
        }

        return Inertia::render('Admin/EmailBlasts/Edit', $this->getFormContextData([
            'blast' => $emailBlast,
        ]));
    }

    /**
     * Update the specified email blast in storage.
     */
    public function update(Request $request, EmailBlast $emailBlast): RedirectResponse
    {
        if (in_array($emailBlast->status, ['processing', 'completed'])) {
            return back()->with('error', 'Campaign yang sedang atau telah diproses tidak dapat diubah.');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'mode' => 'required|in:custom_content,brevo_template',
            'subject' => 'nullable|string|max:255|required_if:mode,custom_content',
            'body_content' => 'nullable|string|required_if:mode,custom_content',
            'brevo_template_id' => 'nullable|integer|required_if:mode,brevo_template',
            'template_params' => 'nullable|array',
            'attachments' => 'nullable|array',
            'attachments.*.name' => 'required_with:attachments|string|max:255',
            'attachments.*.path' => 'nullable|string',
            'attachments.*.url' => 'nullable|string',
            'attachments.*.size' => 'nullable|integer',
            'attachments.*.mime' => 'nullable|string',
            'sender_name' => 'nullable|string|max:255',
            'sender_email' => 'nullable|email|max:255',
            'target_type' => 'required|in:all_users,subscription_status,role,manual_list,custom_csv',
            'target_criteria' => 'nullable|array',
            'scheduled_at' => 'nullable|date',
            'action' => 'required|in:save_draft,schedule,send_now',
        ]);

        if ($validated['action'] === 'send_now' && ($quotaError = $this->ensureBrevoQuotaAvailable())) {
            return $quotaError;
        }

        $status = match ($validated['action']) {
            'schedule' => 'scheduled',
            'send_now' => 'processing',
            default => 'draft',
        };

        $emailBlast->update([
            'title' => $validated['title'],
            'mode' => $validated['mode'],
            'subject' => $validated['subject'] ?? null,
            'body_content' => $validated['body_content'] ?? null,
            'brevo_template_id' => $validated['brevo_template_id'] ?? null,
            'template_params' => $validated['template_params'] ?? null,
            'attachments' => $validated['attachments'] ?? null,
            'sender_name' => $validated['sender_name'] ?? config('services.brevo.sender_name'),
            'sender_email' => $validated['sender_email'] ?? config('services.brevo.sender_email'),
            'target_type' => $validated['target_type'],
            'target_criteria' => $validated['target_criteria'] ?? null,
            'scheduled_at' => !empty($validated['scheduled_at']) ? $validated['scheduled_at'] : null,
            'status' => $status,
        ]);

        if ($validated['action'] === 'send_now') {
            ProcessEmailBlastJob::dispatchSync($emailBlast);
            return redirect()->route('admin.email-blasts.index')->with('success', 'Email blast berhasil dikirim langsung ke penerima via Brevo API.');
        }

        return redirect()->route('admin.email-blasts.index')->with('success', 'Email blast berhasil diperbarui.');
    }

    /**
     * Remove the specified email blast from storage.
     */
    public function destroy(EmailBlast $emailBlast): RedirectResponse
    {
        $emailBlast->delete();
        return redirect()->route('admin.email-blasts.index')->with('success', 'Email blast berhasil dihapus.');
    }

    /**
     * Upload image for email body banner/content
     */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate([
            'image' => 'required|file|image|mimes:jpeg,png,jpg,webp,gif|max:5120', // max 5MB
        ]);

        try {
            $file = $request->file('image');
            $filename = 'email_img_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('email-images', $filename, 'public');
            if (!$path) {
                throw new \RuntimeException('File gambar tidak dapat disimpan ke storage publik.');
            }

            // Simpan URL absolut dari host request. URL ini akan dipakai langsung
            // oleh <img> di email, sehingga harus dapat diakses oleh mail client.
            $url = rtrim($request->getSchemeAndHttpHost(), '/') . '/storage/' . ltrim($path, '/');

            return response()->json([
                'success' => true,
                'url' => $url,
                'path' => $path,
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'mime' => $file->getMimeType(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengunggah gambar: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Upload document attachment for email campaign (PDF, Excel, Word, Zip)
     */
    public function uploadAttachment(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:pdf,xlsx,xls,csv,doc,docx,ppt,pptx,zip,png,jpg,jpeg|max:15360', // max 15MB
        ]);

        try {
            $file = $request->file('file');
            $originalName = $file->getClientOriginalName();
            $filename = 'att_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('email-attachments', $filename, 'public');
            $url = asset('storage/' . $path);

            return response()->json([
                'success' => true,
                'name' => $originalName,
                'path' => $path,
                'url' => $url,
                'size' => $file->getSize(),
                'mime' => $file->getClientMimeType(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengunggah lampiran: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Send test preview email to specified address for unsaved drafts.
     */
    public function sendQuickTest(Request $request): JsonResponse
    {
        $request->validate([
            'test_email' => 'required|email',
            'subject' => 'nullable|string',
            'body_content' => 'nullable|string',
            'attachments' => 'nullable|array',
        ]);

        $recipientEmail = $request->input('test_email');
        $recipientName = $request->user()?->name ?? 'Admin User';

        $subjectInput = $request->input('subject') ?: 'Email Preview';
        $bodyContentInput = $request->input('body_content') ?: '<p>Preview Konten Email Avenir</p>';
        $attachmentsInput = $request->input('attachments') ?: [];

        try {
            $this->brevoService->assertEmailQuotaAvailable();
            $subject = '[TEST] ' . str_replace(['{{name}}', '{{email}}'], [$recipientName, $recipientEmail], $subjectInput);
            $htmlContent = str_replace(['{{name}}', '{{email}}'], [$recipientName, $recipientEmail], $bodyContentInput);

            // Prepare Brevo attachments payload
            $formattedAttachments = [];
            if (!empty($attachmentsInput)) {
                foreach ($attachmentsInput as $att) {
                    $attItem = ['name' => $att['name'] ?? 'attachment'];
                    if (!empty($att['path']) && \Illuminate\Support\Facades\Storage::disk('public')->exists($att['path'])) {
                        $attItem['content'] = base64_encode(\Illuminate\Support\Facades\Storage::disk('public')->get($att['path']));
                    } elseif (!empty($att['url'])) {
                        $attItem['url'] = $att['url'];
                    }
                    $formattedAttachments[] = $attItem;
                }
            }

            $result = $this->brevoService->sendTransactionalEmail([
                'to' => [
                    [
                        'email' => $recipientEmail,
                        'name' => $recipientName,
                    ],
                ],
                'subject' => $subject,
                'htmlContent' => $htmlContent,
                'attachment' => !empty($formattedAttachments) ? $formattedAttachments : null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Email uji coba berhasil dikirim ke ' . $recipientEmail,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim email test: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Send test preview email to specified address.
     */
    public function sendTest(Request $request, EmailBlast $emailBlast): JsonResponse
    {
        $request->validate([
            'test_email' => 'required|email',
            'subject' => 'nullable|string',
            'body_content' => 'nullable|string',
            'attachments' => 'nullable|array',
        ]);

        $recipientEmail = $request->input('test_email');
        $recipientName = $request->user()?->name ?? 'Admin User';

        $subjectInput = $request->input('subject') ?: $emailBlast->subject;
        $bodyContentInput = $request->input('body_content') ?: $emailBlast->body_content;
        $attachmentsInput = $request->input('attachments') ?: ($emailBlast->attachments ?? []);

        try {
            $this->brevoService->assertEmailQuotaAvailable();
            $subject = '[TEST] ' . ($subjectInput ? str_replace(['{{name}}', '{{email}}'], [$recipientName, $recipientEmail], $subjectInput) : 'Email Preview');
            $htmlContent = $bodyContentInput ? str_replace(['{{name}}', '{{email}}'], [$recipientName, $recipientEmail], $bodyContentInput) : null;

            $params = $emailBlast->template_params ?? [];
            $params['name'] = $recipientName;
            $params['email'] = $recipientEmail;

            // Prepare Brevo attachments payload
            $formattedAttachments = [];
            if (!empty($attachmentsInput)) {
                foreach ($attachmentsInput as $att) {
                    $attItem = ['name' => $att['name'] ?? 'attachment'];
                    if (!empty($att['path']) && \Illuminate\Support\Facades\Storage::disk('public')->exists($att['path'])) {
                        $attItem['content'] = base64_encode(\Illuminate\Support\Facades\Storage::disk('public')->get($att['path']));
                    } elseif (!empty($att['url'])) {
                        $attItem['url'] = $att['url'];
                    }
                    $formattedAttachments[] = $attItem;
                }
            }

            $result = $this->brevoService->sendTransactionalEmail([
                'to' => [
                    [
                        'email' => $recipientEmail,
                        'name' => $recipientName,
                    ],
                ],
                'subject' => $subject,
                'htmlContent' => $htmlContent ?? '<p>Test Email Content</p>',
                'attachment' => !empty($formattedAttachments) ? $formattedAttachments : null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Email uji coba berhasil dikirim ke ' . $recipientEmail,
                'data' => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim email test: ' . $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Dispatch email blast immediately.
     */
    public function dispatchBlast(EmailBlast $emailBlast): RedirectResponse
    {
        if ($emailBlast->status === 'processing') {
            return back()->with('error', 'Email blast sedang dalam proses pengiriman.');
        }

        if ($quotaError = $this->ensureBrevoQuotaAvailable()) {
            return $quotaError;
        }

        ProcessEmailBlastJob::dispatchSync($emailBlast);

        return back()->with('success', 'Email blast berhasil disiarkan langsung via Brevo API.');
    }

    /**
     * Cancel an ongoing or scheduled email blast.
     */
    public function cancel(EmailBlast $emailBlast): RedirectResponse
    {
        $emailBlast->update([
            'status' => 'cancelled',
        ]);

        return back()->with('success', 'Email blast berhasil dibatalkan.');
    }

    /**
     * Ping Brevo API to test connection
     */
    public function brevoPing(): JsonResponse
    {
        try {
            $account = $this->brevoService->getAccountInfo();
            return response()->json([
                'success' => true,
                'connected' => true,
                'account' => $account,
                'emailQuota' => $this->brevoService->getEmailQuotaStatus($account),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'connected' => false,
                'message' => $e->getMessage(),
            ], 200);
        }
    }
}
