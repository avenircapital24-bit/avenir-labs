<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Research;
use App\Services\ResearchPdf;
use App\Services\ImageService; //Convert image to webp
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Str;

class ResearchController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Research::query()->with(['author.roles']);

        if (!auth()->user()->hasAnyRole(['admin', 'tim_internal'])) {
            $query->where('author_id', auth()->id());
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%' . $search . '%')
                  ->orWhere('ticker', 'like', '%' . $search . '%')
                  ->orWhereHas('author', function ($sq) use ($search) {
                      $sq->where('name', 'like', '%' . $search . '%');
                  });
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $status = $request->status;
            if (in_array($status, ['pending', 'pending_approval', 'menunggu_approval'])) {
                $query->whereIn('status', ['pending', 'pending_approval', 'menunggu_approval']);
            } else {
                $query->where('status', $status);
            }
        }

        if ($request->filled('author_type') && $request->author_type !== 'all') {
            if ($request->author_type === 'mitra') {
                $query->where(function ($q) {
                    $q->whereHas('author.roles', function ($rq) {
                        $rq->where('name', 'mitra');
                    })->orWhere('author_role', 'like', '%Mitra%')
                      ->orWhere('author_role', 'like', '%Partner%');
                });
            } elseif ($request->author_type === 'internal') {
                $query->where(function ($q) {
                    $q->whereHas('author.roles', function ($rq) {
                        $rq->whereIn('name', ['admin', 'tim_internal']);
                    })->orWhereNull('author_role')
                      ->orWhere('author_role', 'not like', '%Partner%');
                });
            }
        }

        // Count base queries before pagination
        $countQuery = clone $query;
        $statusCounts = [
            'all' => (clone $countQuery)->count(),
            'published' => (clone $countQuery)->where('status', 'published')->count(),
            'pending' => (clone $countQuery)->whereIn('status', ['pending', 'pending_approval', 'menunggu_approval'])->count(),
            'draft' => (clone $countQuery)->where('status', 'draft')->count(),
            'rejected' => (clone $countQuery)->where('status', 'rejected')->count(),
        ];

        $researches = $query->select([
            'id', 'title', 'ticker', 'sector', 'slug', 'subtitle', 'content', 'revenue', 
            'patmi', 'sales', 'tags', 'date', 'price', 'recommendation', 
            'target_price', 'upside', 'report_type', 'is_premium', 'pdf_path', 
            'image', 'author_id', 'author_role', 'format_type', 'status', 'rejection_reason',
            'seo_title', 'meta_description', 'seo_keywords', 'canonical_url', 'og_title', 'og_description', 'og_image', 'schema_type', 'structured_data',
            'created_at', 'updated_at'
        ])->latest()->paginate(10)->withQueryString();

        return Inertia::render('Admin/Research/Index', [
            'researches' => $researches,
            'filters' => $request->only(['search', 'status', 'author_type']),
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $canUseHtmlFormat = auth()->user()->hasAnyRole(['admin', 'tim_internal']);
        $authorPosition = \Illuminate\Support\Facades\DB::table('user_profiles')->where('user_id', auth()->id())->value('position');
        if (!$authorPosition) {
            $authorPosition = auth()->user()->hasRole('mitra') ? 'Research Partner' : 'Senior Equity Analyst';
        }

        return Inertia::render('Admin/Research/CreateEdit', [
            'canUseHtmlFormat' => $canUseHtmlFormat,
            'authorPosition' => $authorPosition,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $canUseHtmlFormat = auth()->user()->hasAnyRole(['admin', 'tim_internal']);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'ticker' => 'nullable|string|max:50',
            'sector' => 'nullable|string|max:255',
            'recommendation' => 'nullable|string|max:50',
            'target_price' => 'nullable|string|max:255',
            'upside' => 'nullable|string|max:50',
            'report_type' => 'nullable|string|max:255',
            'author_role' => 'nullable|string|max:255',
            'format_type' => 'nullable|string|in:pdf,html',
            'status' => 'nullable|string|in:published,draft,pending_approval',
            'is_premium' => 'boolean',
            'pdf_path' => 'nullable|file|mimes:pdf',
            'image' => 'nullable',
            'content' => 'nullable|string',
            'subtitle' => 'nullable|string',
            'seo_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'seo_keywords' => 'nullable|string|max:255',
            'canonical_url' => 'nullable|string|max:500',
            'og_title' => 'nullable|string|max:255',
            'og_description' => 'nullable|string',
            'og_image' => 'nullable|string|max:500',
            'schema_type' => 'nullable|string|max:50',
            'structured_data' => 'nullable|string',
        ]);

        if (!$canUseHtmlFormat) {
            $validated['format_type'] = 'pdf';
        } else {
            $validated['format_type'] = $validated['format_type'] ?? 'pdf';
        }

        $validated['slug'] = $this->generateUniqueSlug($validated['title'], $request->input('slug'));
        $validated['author_id'] = auth()->id();

        if (empty($validated['author_role'])) {
            $profilePos = \Illuminate\Support\Facades\DB::table('user_profiles')->where('user_id', auth()->id())->value('position');
            $validated['author_role'] = $profilePos ?: (auth()->user()->hasRole('mitra') ? 'Research Partner' : 'Senior Equity Analyst');
        }

        if ($request->hasFile('pdf_path')) {
            $validated['pdf_path'] = ResearchPdf::store($request->file('pdf_path'), true);
        }

        if ($request->hasFile('image')) {
            $path = ImageService::uploadAsWebP($request->file('image'), 'covers', 80, 1600);
            $validated['image'] = '/storage/' . $path;
        }

        // Tanpa pilihan status, riset baru dari form lama tetap langsung terbit seperti sebelumnya
        $validated['status'] = $validated['status'] ?? 'published';

        Research::create($validated);

        return redirect()->route('admin.katalog-riset.index')->with('success', 'Katalog Riset berhasil ditambahkan.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Research $katalog_riset)
    {
        $canUseHtmlFormat = auth()->user()->hasAnyRole(['admin', 'tim_internal']);
        $authorPosition = null;
        if ($katalog_riset->author_id) {
            $authorPosition = \Illuminate\Support\Facades\DB::table('user_profiles')->where('user_id', $katalog_riset->author_id)->value('position');
        }
        if (!$authorPosition) {
            $authorPosition = $katalog_riset->author_role;
        }
        if (!$authorPosition) {
            $authorPosition = ($katalog_riset->author && $katalog_riset->author->hasRole('mitra')) ? 'Research Partner' : 'Senior Equity Analyst';
        }

        return Inertia::render('Admin/Research/CreateEdit', [
            'research' => $katalog_riset,
            'canUseHtmlFormat' => $canUseHtmlFormat,
            'authorPosition' => $authorPosition,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Research $katalog_riset)
    {
        $canUseHtmlFormat = auth()->user()->hasAnyRole(['admin', 'tim_internal']);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'ticker' => 'nullable|string|max:50',
            'sector' => 'nullable|string|max:255',
            'recommendation' => 'nullable|string|max:50',
            'target_price' => 'nullable|string|max:255',
            'upside' => 'nullable|string|max:50',
            'report_type' => 'nullable|string|max:255',
            'author_role' => 'nullable|string|max:255',
            'format_type' => 'nullable|string|in:pdf,html',
            'status' => 'nullable|string',
            'rejection_reason' => 'nullable|string',
            'is_premium' => 'boolean',
            'pdf_path' => 'nullable|file|mimes:pdf',
            'image' => 'nullable',
            'content' => 'nullable|string',
            'subtitle' => 'nullable|string',
            'seo_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'seo_keywords' => 'nullable|string|max:255',
            'canonical_url' => 'nullable|string|max:500',
            'og_title' => 'nullable|string|max:255',
            'og_description' => 'nullable|string',
            'og_image' => 'nullable|string|max:500',
            'schema_type' => 'nullable|string|max:50',
            'structured_data' => 'nullable|string',
        ]);

        if (!$canUseHtmlFormat) {
            $validated['format_type'] = 'pdf';
        } else {
            $validated['format_type'] = $validated['format_type'] ?? ($katalog_riset->format_type ?? 'pdf');
        }

        if ($request->filled('slug')) {
            $validated['slug'] = $this->generateUniqueSlug($validated['title'], $request->input('slug'), $katalog_riset->id);
        } elseif ($katalog_riset->title !== $validated['title'] || !$katalog_riset->slug) {
            $validated['slug'] = $this->generateUniqueSlug($validated['title'], null, $katalog_riset->id);
        }

        if ($request->hasFile('pdf_path')) {
            $validated['pdf_path'] = ResearchPdf::store($request->file('pdf_path'), true);
        } elseif ($request->has('pdf_path') && $request->pdf_path === null) {
            $validated['pdf_path'] = null; // Allow clearing
        } else {
            unset($validated['pdf_path']); // Keep existing if string
        }

        if ($request->hasFile('image')) {
            $path = ImageService::uploadAsWebP($request->file('image'), 'covers', 80, 1600);
            $validated['image'] = '/storage/' . $path;
        } elseif ($request->has('image') && $request->image === null) {
            $validated['image'] = null; // Allow clearing
        } else {
            unset($validated['image']); // Keep existing if string
        }

        $previousStatus = $katalog_riset->status;
        if (!isset($validated['status'])) {
            $validated['status'] = 'published';
        }

        $katalog_riset->update($validated);

        // Jika diapprove / dipublish oleh Admin, pastikan is_premium true
        if (in_array($katalog_riset->status, ['published', 'approved'])) {
            $katalog_riset->update(['status' => 'published', 'is_premium' => true]);
        }

        // Jika tim internal meminta revisi (status rejected), kirim email notifikasi ke Mitra
        if ($katalog_riset->status === 'rejected' && $katalog_riset->author_id && $katalog_riset->rejection_reason) {
            try {
                $authorUser = \App\Models\User::find($katalog_riset->author_id);
                if ($authorUser && $authorUser->email) {
                    $mailable = new \App\Mail\MitraResearchRevisionNotification(
                        researchTitle: $katalog_riset->title,
                        mitraName: $authorUser->name,
                        rejectionReason: $katalog_riset->rejection_reason,
                        editUrl: route('mitra.researches.edit', $katalog_riset->id)
                    );
                    \Illuminate\Support\Facades\Mail::to($authorUser->email)->send($mailable);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Gagal mengirim email revisi riset ke mitra: ' . $e->getMessage());
            }
        }

        return redirect()->route('admin.katalog-riset.index')->with('success', 'Katalog Riset berhasil diperbarui.');
    }

    /**
     * Generate standard unique slug like articles.
     */
    protected function generateUniqueSlug(string $title, ?string $slugInput = null, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($slugInput ?: $title);
        if (empty($baseSlug)) {
            $baseSlug = 'katalog-riset';
        }

        $slug = $baseSlug;
        $count = 1;

        while (Research::where('slug', $slug)->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $baseSlug . '-' . $count;
            $count++;
        }

        return $slug;
    }

    /**
     * Approve and publish a research catalog item.
     */
    public function approve(Research $katalog_riset)
    {
        if (! app(\App\Services\Honor\HonorMitra::class)->bolehTerbit('r', $katalog_riset)) {
            return redirect()->back()->with('error', 'Tulisan mitra harus disetujui nilainya dulu di dashboard baru sebelum terbit.');
        }

        $katalog_riset->update([
            'status' => 'published',
            'rejection_reason' => null
        ]);

        \Illuminate\Support\Facades\Cache::flush();

        return redirect()->back()->with('success', 'Katalog Riset "' . $katalog_riset->title . '" berhasil disetujui dan dipublikasikan!');
    }

    /**
     * Reject and send revision note to author for a research catalog item.
     */
    public function reject(Request $request, Research $katalog_riset)
    {
        $request->validate([
            'rejection_reason' => 'required|string|max:2000',
        ]);

        $reason = $request->input('rejection_reason');

        $katalog_riset->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
        ]);

        $mitraUser = $katalog_riset->author;
        if ($mitraUser && $mitraUser->email) {
            try {
                \Illuminate\Support\Facades\Mail::to($mitraUser->email)->send(
                    new \App\Mail\MitraArticleRevisionNotification(
                        articleTitle: $katalog_riset->title,
                        mitraName: $mitraUser->name,
                        rejectionReason: $reason,
                        editUrl: route('mitra.researches.edit', $katalog_riset->id)
                    )
                );
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Gagal mengirim email revisi katalog riset ke mitra: ' . $e->getMessage());
            }
        }

        \Illuminate\Support\Facades\Cache::flush();

        return redirect()->back()->with('success', 'Catatan revisi berhasil dikirim ke mitra.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Research $katalog_riset)
    {
        $katalog_riset->delete();
        return redirect()->route('admin.katalog-riset.index')->with('success', 'Katalog Riset berhasil dihapus.');
    }

    /**
     * Remove multiple resources from storage.
     */
    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:research,id',
        ]);

        Research::whereIn('id', $request->ids)->delete();

        return redirect()->back()->with('success', count($request->ids) . ' Katalog Riset berhasil dihapus.');
    }
}
