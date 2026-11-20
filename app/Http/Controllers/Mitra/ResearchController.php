<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\Research;
use App\Services\ImageService; //Convert image to webp
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class ResearchController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Research::query()->with('author')->where('author_id', auth()->id());

        if ($request->has('search') && $request->search != '') {
            $query->where(function($q) use ($request) {
                $q->where('title', 'like', '%' . $request->search . '%')
                  ->orWhere('ticker', 'like', '%' . $request->search . '%');
            });
        }

        $researches = $query->select([
            'id', 'title', 'ticker', 'sector', 'slug', 'subtitle', 'revenue', 
            'patmi', 'sales', 'tags', 'date', 'price', 'recommendation', 
            'target_price', 'upside', 'report_type', 'is_premium', 'pdf_path', 
            'image', 'author_id', 'author_role', 'status', 'rejection_reason', 'created_at', 'updated_at'
        ])->latest()->paginate(10)->withQueryString();

        return Inertia::render('Mitra/Researches/Index', [
            'researches' => $researches,
            'filters' => $request->only(['search'])
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $authorPosition = DB::table('user_profiles')->where('user_id', auth()->id())->value('position');
        if (!$authorPosition) {
            $authorPosition = 'Research Partner';
        }

        return Inertia::render('Mitra/Researches/CreateEdit', [
            'authorPosition' => $authorPosition
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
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
            'status' => 'nullable|string',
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

        $validated['slug'] = $this->generateUniqueSlug($validated['title'], $request->input('slug'));
        $validated['author_id'] = auth()->id();
        if (empty($validated['author_role'])) {
            $profilePos = DB::table('user_profiles')->where('user_id', auth()->id())->value('position');
            $validated['author_role'] = $profilePos ?: 'Research Partner';
        }

        if ($request->hasFile('pdf_path')) {
            $validated['pdf_path'] = '/storage/' . $request->file('pdf_path')->store('reports', 'public');
        }

        if ($request->hasFile('image')) {
            $validated['image'] = '/storage/' . ImageService::uploadAsWebP($request->file('image'), 'covers', 80, 1600);
        }

        // Mitra riset tidak langsung published, melainkan pending_approval kecuali disimpan sebagai draft
        $statusInput = $request->input('status', 'pending_approval');
        $validated['status'] = ($statusInput === 'draft') ? 'draft' : 'pending_approval';
        $validated['is_premium'] = true;

        $research = Research::create($validated);

        if ($research->status === 'pending_approval') {
            $this->sendApprovalNotificationToInternalTeam($research);
            return redirect()->route('mitra.researches.index')->with('success', 'Katalog Riset berhasil diajukan dan menunggu approval dari Tim Internal.');
        }

        return redirect()->route('mitra.researches.index')->with('success', 'Katalog Riset berhasil disimpan sebagai Draft.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Research $research)
    {
        if ($research->author_id !== auth()->id()) {
            abort(403);
        }

        $authorPosition = null;
        if ($research->author_id) {
            $authorPosition = DB::table('user_profiles')->where('user_id', $research->author_id)->value('position');
        }
        if (!$authorPosition) {
            $authorPosition = $research->author_role;
        }
        if (!$authorPosition) {
            $authorPosition = 'Research Partner';
        }

        return Inertia::render('Mitra/Researches/CreateEdit', [
            'research' => $research,
            'authorPosition' => $authorPosition,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Research $research)
    {
        if ($research->author_id !== auth()->id()) {
            abort(403);
        }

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
            'status' => 'nullable|string',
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

        if ($request->filled('slug')) {
            $validated['slug'] = $this->generateUniqueSlug($validated['title'], $request->input('slug'), $research->id);
        } elseif ($research->title !== $validated['title'] || !$research->slug) {
            $validated['slug'] = $this->generateUniqueSlug($validated['title'], null, $research->id);
        }

        if ($request->hasFile('pdf_path')) {
            if ($research->pdf_path) {
                $oldPath = str_replace('/storage/', '', $research->pdf_path);
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $validated['pdf_path'] = '/storage/' . $request->file('pdf_path')->store('reports', 'public');
        } elseif ($request->has('pdf_path') && $request->pdf_path === null) {
            $validated['pdf_path'] = null; // Allow clearing
        } else {
            unset($validated['pdf_path']); // Keep existing if string
        }

        if ($request->hasFile('image')) {
            if ($research->image) {
                $oldPath = str_replace('/storage/', '', $research->image);
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $validated['image'] = '/storage/' . ImageService::uploadAsWebP($request->file('image'), 'covers', 80, 1600);
        } elseif ($request->has('image') && $request->image === null) {
            $validated['image'] = null; // Allow clearing
        } else {
            unset($validated['image']); // Keep existing if string
        }

        $previousStatus = $research->status;
        $statusInput = $request->input('status', 'pending_approval');
        $validated['status'] = ($statusInput === 'draft') ? 'draft' : 'pending_approval';
        $validated['is_premium'] = true;

        $research->update($validated);

        if ($research->status === 'pending_approval' && $previousStatus !== 'pending_approval') {
            $this->sendApprovalNotificationToInternalTeam($research);
            return redirect()->route('mitra.researches.index')->with('success', 'Katalog Riset berhasil diperbarui dan diajukan ke Tim Internal untuk approval.');
        }

        return redirect()->route('mitra.researches.index')->with('success', 'Katalog Riset berhasil diperbarui.');
    }

    /**
     * Kirim email notifikasi ke Tim Internal ketika ada katalog riset mitra yang butuh diapprove.
     */
    protected function sendApprovalNotificationToInternalTeam(Research $research): void
    {
        try {
            $recipients = \App\Models\User::role(['admin', 'tim_internal'])->pluck('email')->filter()->unique()->toArray();
            
            if (empty($recipients)) {
                $fallback = env('ADMIN_NOTIFICATION_EMAIL', config('mail.from.address', 'admin@researchavenir.com'));
                if (!empty($fallback)) {
                    $recipients = [$fallback];
                }
            }

            if (!empty($recipients)) {
                $user = auth()->user();
                $mailable = new \App\Mail\MitraResearchApprovalNotification(
                    researchTitle: $research->title,
                    mitraName: $user ? $user->name : ($research->author->name ?? 'Mitra Avenir'),
                    mitraEmail: $user ? $user->email : '-',
                    ticker: $research->ticker ?? '',
                    recommendation: $research->recommendation ?? 'NO RECOMMENDATIONS',
                    submittedAt: now()->format('d M Y, H:i') . ' WIB',
                    reviewUrl: route('admin.researches.edit', $research->id)
                );

                \Illuminate\Support\Facades\Mail::to($recipients)->send($mailable);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal mengirim email notifikasi approval katalog riset mitra: ' . $e->getMessage());
        }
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
    public function destroy(Research $research)
    {
        if ($research->author_id !== auth()->id()) {
            abort(403);
        }

        if ($research->pdf_path) {
            $oldPath = str_replace('/storage/', '', $research->pdf_path);
            if (Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }
        if ($research->image) {
            $oldPath = str_replace('/storage/', '', $research->image);
            if (Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }
        $research->delete();
        
        return redirect()->route('mitra.researches.index')->with('success', 'Katalog Riset berhasil dihapus.');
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

        $researches = Research::whereIn('id', $request->ids)->where('author_id', auth()->id())->get();

        foreach ($researches as $research) {
            if ($research->pdf_path) {
                $oldPath = str_replace('/storage/', '', $research->pdf_path);
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            if ($research->image) {
                $oldPath = str_replace('/storage/', '', $research->image);
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $research->delete();
        }

        return redirect()->back()->with('success', 'Katalog Riset terpilih berhasil dihapus.');
    }
}
