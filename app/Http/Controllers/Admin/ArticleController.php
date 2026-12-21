<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use App\Mail\MitraArticleRevisionNotification;
use App\Services\ImageService; //Convert image to webp

class ArticleController extends Controller
{
    public function index(Request $request)
    {
        $query = Article::query()->with(['author:id,name', 'author.roles:id,name']);

        if (!auth()->user()->hasAnyRole(['admin', 'tim_internal'])) {
            $query->where('user_id', auth()->id());
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', '%' . $search . '%')
                  ->orWhere('category', 'like', '%' . $search . '%')
                  ->orWhereHas('user', function ($sq) use ($search) {
                      $sq->where('name', 'like', '%' . $search . '%');
                  });
            });
        }

        if ($request->filled('author_type') && $request->author_type !== 'all') {
            if ($request->author_type === 'mitra') {
                $query->whereHas('user.roles', function ($rq) {
                    $rq->where('name', 'mitra');
                });
            } elseif ($request->author_type === 'internal') {
                $query->whereHas('user.roles', function ($rq) {
                    $rq->whereIn('name', ['admin', 'tim_internal']);
                });
            }
        }

        $countQuery = clone $query;
        $statusCounts = [
            'all' => (clone $countQuery)->count(),
            'published' => (clone $countQuery)->where('status', 'published')->count(),
            'pending' => (clone $countQuery)->whereIn('status', ['pending', 'pending_approval', 'menunggu_approval'])->count(),
            'draft' => (clone $countQuery)->where('status', 'draft')->count(),
            'rejected' => (clone $countQuery)->where('status', 'rejected')->count(),
        ];

        if ($request->filled('status') && $request->status !== 'all') {
            $status = $request->status;
            if (in_array($status, ['pending', 'pending_approval', 'menunggu_approval'])) {
                $query->whereIn('status', ['pending', 'pending_approval', 'menunggu_approval']);
            } else {
                $query->where('status', $status);
            }
        }

        $articles = $query->select([
            'id',
            'user_id',
            'title',
            'slug',
            'category',
            'badge',
            'author',
            'cover_image',
            'is_paid',
            'status',
            'rejection_reason',
            'published_at',
            'created_at',
            'updated_at',
        ])->orderBy('created_at', 'desc')->paginate(10)->withQueryString();

        return Inertia::render('Admin/Articles/Index', [
            'articles' => $articles,
            'filters' => $request->only(['search', 'status', 'author_type']),
            'statusCounts' => $statusCounts,
            'categoryOptions' => Article::CATEGORIES,
        ]);
    }

    public function create()
    {
        return Inertia::render('Admin/Articles/CreateEdit', [
            'categoryOptions' => Article::CATEGORIES,
        ]);
    }

    protected function categoryValidationRules(?Article $article = null): array
    {
        $allowed = Article::CATEGORIES;
        if ($article && filled($article->category) && !in_array($article->category, $allowed, true)) {
            $allowed[] = $article->category;
        }

        return ['nullable', 'string', 'max:255', Rule::in($allowed)];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'category' => $this->categoryValidationRules(),
            'primary_ticker' => 'nullable|string|max:20',
            'badge' => 'nullable|string|max:255',
            'sentiment' => 'nullable|in:positive,neutral,negative',
            'excerpt' => 'nullable|string',
            'content' => 'nullable|string',
            'is_paid' => 'boolean',
            'status' => 'required|in:published,draft,pending_approval,rejected',
            'rejection_reason' => 'nullable|required_if:status,rejected|string|max:2000',
            'image' => 'nullable|image|max:5120',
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

        $data['primary_ticker'] = !empty($data['primary_ticker'])
            ? strtoupper(preg_replace('/\.JK$/i', '', trim((string) $data['primary_ticker'])))
            : null;

        $data['slug'] = Str::slug($data['title']);
        $count = Article::where('slug', 'LIKE', $data['slug'] . '%')->count();
        if ($count > 0) {
            $data['slug'] = $data['slug'] . '-' . $count;
        }

        if ($request->hasFile('image')) {
            $path = ImageService::uploadAsWebp($request->file('image'), 'articles-covers', 80, 1600);
            $data['cover_image'] = '/storage/' . $path;
        }
        unset($data['image']);

        if ($data['status'] === 'published') {
            $data['published_at'] = now();
            $data['rejection_reason'] = null;
        } else {
            $data['published_at'] = null;
            if ($data['status'] !== 'rejected') {
                $data['rejection_reason'] = null;
            }
        }

        $data['user_id'] = auth()->id();
        $data['author'] = auth()->user()->name ?? 'Tim Avenir Research';

        $article = Article::create($data);

        $flashMessage = match ($article->status) {
            'draft' => 'Artikel berhasil disimpan sebagai Draft',
            'published' => 'Artikel berhasil dipublikasikan',
            'rejected' => 'Artikel ditolak dan catatan revisi telah disimpan',
            default => 'Artikel berhasil disimpan dengan status Menunggu Approval',
        };

        return redirect()->route('admin.articles.index')->with('success', $flashMessage);
    }

    public function edit(Article $article)
    {
        return Inertia::render('Admin/Articles/CreateEdit', [
            'article' => $article,
            'categoryOptions' => Article::CATEGORIES,
        ]);
    }

    public function update(Request $request, Article $article)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'category' => $this->categoryValidationRules($article),
            'primary_ticker' => 'nullable|string|max:20',
            'badge' => 'nullable|string|max:255',
            'sentiment' => 'nullable|in:positive,neutral,negative',
            'excerpt' => 'nullable|string',
            'content' => 'nullable|string',
            'is_paid' => 'boolean',
            'status' => 'required|in:published,draft,pending_approval,rejected',
            'rejection_reason' => 'nullable|required_if:status,rejected|string|max:2000',
            'image' => 'nullable|image|max:5120',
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

        $data['primary_ticker'] = !empty($data['primary_ticker'])
            ? strtoupper(preg_replace('/\.JK$/i', '', trim((string) $data['primary_ticker'])))
            : null;

        if ($data['title'] !== $article->title) {
            $data['slug'] = Str::slug($data['title']);
            $count = Article::where('slug', 'LIKE', $data['slug'] . '%')->where('id', '!=', $article->id)->count();
            if ($count > 0) {
                $data['slug'] = $data['slug'] . '-' . $count;
            }
        }

        if ($request->hasFile('image')) {
            if ($article->cover_image) {
                $oldPath = str_replace('/storage/', '', $article->cover_image);
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $path = ImageService::uploadAsWebp($request->file('image'), 'articles-covers', 80, 1600);
            $data['cover_image'] = '/storage/' . $path;
        }
        unset($data['image']);

        $previousStatus = $article->status;
        $previousReason = $article->rejection_reason;

        if ($data['status'] === 'published') {
            if (!$article->published_at) {
                $data['published_at'] = now();
            }
            $data['rejection_reason'] = null;
        } elseif ($data['status'] === 'draft') {
            $data['published_at'] = null;
            $data['rejection_reason'] = null;
        } elseif ($data['status'] === 'pending_approval') {
            $data['published_at'] = null;
            if (!array_key_exists('rejection_reason', $data) || $data['rejection_reason'] === null || $data['rejection_reason'] === '') {
                unset($data['rejection_reason']);
            }
        } elseif ($data['status'] === 'rejected') {
            $data['published_at'] = null;
        }

        // Jangan menimpa user_id dan author milik mitra jika artikel ini dibuat oleh mitra
        if (!$article->user_id) {
            $data['user_id'] = auth()->id();
        }
        if (!$article->author) {
            $data['author'] = auth()->user()->name ?? 'Tim Avenir Research';
        }

        $article->update($data);

        if (
            $article->status === 'rejected'
            && $article->rejection_reason
            && ($previousStatus !== 'rejected' || $previousReason !== $article->rejection_reason)
        ) {
            $this->sendRevisionNotificationToMitra($article, $article->rejection_reason);
        }

        $flashMessage = match ($article->status) {
            'draft' => 'Artikel berhasil disimpan sebagai Draft',
            'published' => 'Artikel berhasil diperbarui dan dipublikasikan',
            'rejected' => 'Artikel ditolak dan catatan revisi telah disimpan',
            default => 'Artikel berhasil disimpan dengan status Menunggu Approval',
        };

        return redirect()->route('admin.articles.index')->with('success', $flashMessage);
    }

    public function approve(Article $article)
    {
        $article->update([
            'status' => 'published',
            'published_at' => $article->published_at ?? now(),
            'rejection_reason' => null
        ]);

        return redirect()->back()->with('success', 'Artikel "' . $article->title . '" berhasil disetujui dan dipublikasikan!');
    }

    public function reject(Request $request, Article $article)
    {
        $request->validate([
            'rejection_reason' => 'required|string|max:2000',
        ]);

        $reason = $request->input('rejection_reason');

        $article->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
        ]);

        $this->sendRevisionNotificationToMitra($article, $reason);

        return redirect()->back()->with('success', 'Catatan revisi berhasil dikirim ke mitra dan email pemberitahuan telah terkirim.');
    }

    protected function sendRevisionNotificationToMitra(Article $article, string $reason): void
    {
        $mitraUser = $article->user ?? ($article->user_id ? \App\Models\User::find($article->user_id) : null);
        $mitraEmail = $mitraUser?->email;
        $mitraName = $mitraUser?->name ?? (is_string($article->author) ? $article->author : 'Mitra');

        if (!$mitraEmail) {
            return;
        }

        try {
            Mail::to($mitraEmail)->send(
                new MitraArticleRevisionNotification(
                    articleTitle: $article->title,
                    mitraName: $mitraName,
                    rejectionReason: $reason,
                    editUrl: route('mitra.articles.edit', $article->id)
                )
            );
        } catch (\Exception $e) {
            Log::error('Gagal mengirim email catatan revisi artikel ke mitra: ' . $e->getMessage());
        }
    }

    public function destroy(Article $article)
    {
        if ($article->cover_image) {
            $oldPath = str_replace('/storage/', '', $article->cover_image);
            if (Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }
        $article->delete();

        return redirect()->route('admin.articles.index')->with('success', 'Artikel berhasil dihapus');
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:articles,id'
        ]);

        $articles = Article::whereIn('id', $request->ids)->get();

        foreach ($articles as $article) {
            if ($article->cover_image) {
                $oldPath = str_replace('/storage/', '', $article->cover_image);
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $article->delete();
        }

        return redirect()->back()->with('success', 'Artikel terpilih berhasil dihapus');
    }

    public function toggleEditorPick(Article $article)
    {
        if ($article->badge) {
            $article->update(['badge' => null]);
            $message = 'Artikel dihapus dari Pilihan Editor';
        } else {
            $article->update(['badge' => 'Pilihan Editor']);
            $message = 'Artikel ditambahkan ke Pilihan Editor';
        }
        
        return redirect()->back()->with('success', $message);
    }

    public function preview(Article $article)
    {
        if (!auth()->user()->hasAnyRole(['admin', 'tim_internal']) && $article->user_id !== auth()->id()) {
            abort(403);
        }

        return response()->json([
            'id' => $article->id,
            'slug' => $article->slug,
            'excerpt' => $article->excerpt,
            'content' => $article->content,
            'cover_image' => $article->cover_image,
            'seo_title' => $article->seo_title,
            'meta_description' => $article->meta_description,
            'seo_keywords' => $article->seo_keywords,
            'canonical_url' => $article->canonical_url,
            'og_title' => $article->og_title,
            'og_description' => $article->og_description,
            'og_image' => $article->og_image,
            'schema_type' => $article->schema_type,
            'structured_data' => $article->structured_data,
        ]);
    }

    public function updateMetadata(Request $request, Article $article)
    {
        $data = $request->validate([
            'category' => $this->categoryValidationRules($article),
            'badge' => 'nullable|string|max:255',
            'image' => 'nullable|image|max:5120',
        ]);

        $updates = [];

        if ($request->exists('category')) {
            $updates['category'] = filled($data['category'] ?? null) ? trim((string) $data['category']) : null;
        }

        if ($request->exists('badge')) {
            $updates['badge'] = filled($data['badge'] ?? null) ? trim((string) $data['badge']) : null;
        }

        if ($request->hasFile('image')) {
            if ($article->cover_image && str_starts_with($article->cover_image, '/storage/')) {
                $oldPath = substr($article->cover_image, strlen('/storage/'));
                if ($oldPath !== '' && Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $path = ImageService::uploadAsWebp($request->file('image'), 'articles-covers', 80, 1600);
            $updates['cover_image'] = '/storage/' . $path;
        }

        if (!empty($updates)) {
            $article->timestamps = false;
            $article->forceFill($updates)->save();
            $article->timestamps = true;
        }

        $message = 'Kategori, badge, dan cover artikel berhasil diperbarui tanpa mengubah konten HTML & SEO.';

        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'article' => $article->only(['id', 'category', 'badge', 'cover_image']),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function uploadEditorImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,jpg,png,gif,webp|max:10240',
        ]);

        if ($request->hasFile('image')) {
            $path = ImageService::uploadAsWebP($request->file('image'), 'editor-images', 80, 1600);
            return response()->json([
                'url' => '/storage/' . $path,
                'success' => true
            ]);
        }

        return response()->json(['error' => 'Gagal mengunggah gambar'], 400);
    }

    public function uploadBase64Image(Request $request)
    {
        $request->validate([
            'image_base64' => 'required|string',
        ]);

        $imageBase64 = $request->input('image_base64');
        if (preg_match('/^data:image\/(\w+);base64,/', $imageBase64, $type)) {
            $data = substr($imageBase64, strpos($imageBase64, ',') + 1);
            $type = strtolower($type[1]);
            if (!in_array($type, ['jpg', 'jpeg', 'gif', 'png', 'webp'])) {
                $type = 'png';
            }
            $data = base64_decode($data);
            if ($data === false) {
                return response()->json(['error' => 'Base64 decode failed'], 400);
            }
        } else {
            return response()->json(['error' => 'Invalid base64 string'], 400);
        }

        $fileName = 'editor-images/' . Str::random(40) . '.' . $type;
        Storage::disk('public')->put($fileName, $data);

        return response()->json([
            'url' => '/storage/' . $fileName,
            'success' => true
        ]);
    }
}
