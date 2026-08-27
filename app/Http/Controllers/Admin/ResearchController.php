<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Research;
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
        $query = Research::query()->with('author');

        if (!auth()->user()->hasRole('admin')) {
            $query->where('author_id', auth()->id());
        }

        if ($request->has('search')) {
            $query->where('title', 'like', '%' . $request->search . '%')
                  ->orWhere('ticker', 'like', '%' . $request->search . '%');
        }

        $researches = $query->select([
            'id', 'title', 'ticker', 'sector', 'slug', 'subtitle', 'revenue', 
            'patmi', 'sales', 'tags', 'date', 'price', 'recommendation', 
            'target_price', 'upside', 'report_type', 'is_premium', 'pdf_path', 
            'image', 'author_id', 'author_role', 'format_type', 'created_at', 'updated_at'
        ])->latest()->paginate(10)->withQueryString();

        return Inertia::render('Admin/Research/Index', [
            'researches' => $researches,
            'filters' => $request->only(['search'])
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
            $authorPosition = auth()->user()->hasRole('mitra') ? 'Contributor Research' : 'Senior Equity Analyst';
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
            'is_premium' => 'boolean',
            'pdf_path' => 'nullable',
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
            $validated['author_role'] = $profilePos ?: (auth()->user()->hasRole('mitra') ? 'Contributor Research' : 'Senior Equity Analyst');
        }

        if ($request->hasFile('pdf_path')) {
            $validated['pdf_path'] = '/storage/' . $request->file('pdf_path')->store('reports', 'public');
        }

        if ($request->hasFile('image')) {
            $validated['image'] = '/storage/' . $request->file('image')->store('covers', 'public');
        }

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
            $authorPosition = ($katalog_riset->author && $katalog_riset->author->hasRole('mitra')) ? 'Contributor Research' : 'Senior Equity Analyst';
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
            'pdf_path' => 'nullable',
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
            $validated['pdf_path'] = '/storage/' . $request->file('pdf_path')->store('reports', 'public');
        } elseif ($request->has('pdf_path') && $request->pdf_path === null) {
            $validated['pdf_path'] = null; // Allow clearing
        } else {
            unset($validated['pdf_path']); // Keep existing if string
        }

        if ($request->hasFile('image')) {
            $validated['image'] = '/storage/' . $request->file('image')->store('covers', 'public');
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
