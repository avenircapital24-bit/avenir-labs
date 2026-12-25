<?php

namespace App\Http\Controllers\Mitra;

use App\Http\Controllers\Controller;
use App\Models\Article;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use App\Services\ImageService; //Convert image to webp
use App\Services\Mitra\IsiAman;

class ArticleController extends Controller
{
    public function index(Request $request)
    {
        $query = Article::query()->with('author')->where('user_id', auth()->id());

        if ($request->has('search') && $request->search != '') {
            $query->where(function($q) use ($request) {
                $q->where('title', 'like', '%' . $request->search . '%')
                  ->orWhere('category', 'like', '%' . $request->search . '%');
            });
        }

        $articles = $query->orderBy('created_at', 'desc')->paginate(10)->withQueryString();

        return Inertia::render('Mitra/Articles/Index', [
            'articles' => $articles,
            'filters' => $request->only('search')
        ]);
    }

    public function create()
    {
        return Inertia::render('Mitra/Articles/CreateEdit');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'nullable|string|max:255',
            'badge' => 'nullable|string|max:255',
            'sentiment' => 'nullable|in:positive,neutral,negative',
            'excerpt' => 'nullable|string',
            'content' => 'nullable|string',
            'is_paid' => 'boolean',
            'status' => 'required|string',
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

        $data['user_id'] = auth()->id();
        $data['author'] = auth()->user()->name;
        $data['is_paid'] = true;

        // Mitra artikel tidak langsung published, melainkan pending_approval kecuali disimpan sebagai draft
        if ($data['status'] !== 'draft') {
            $data['status'] = 'pending_approval';
        }
        $data['published_at'] = null;

        $article = Article::create(app(IsiAman::class)->tulisan($data));

        // Jika diajukan untuk approval (pending_approval), kirim notifikasi email ke tim internal
        if ($article->status === 'pending_approval') {
            $this->sendApprovalNotificationToInternalTeam($article);
            return redirect()->route('mitra.articles.index')->with('success', 'Artikel berhasil diajukan dan menunggu approval dari Tim Internal.');
        }

        return redirect()->route('mitra.articles.index')->with('success', 'Artikel berhasil disimpan sebagai Draft.');
    }

    public function edit(Article $article)
    {
        if ($article->user_id !== auth()->id()) {
            abort(403);
        }

        return Inertia::render('Mitra/Articles/CreateEdit', [
            'article' => $article
        ]);
    }

    public function update(Request $request, Article $article)
    {
        if ($article->user_id !== auth()->id()) {
            abort(403);
        }

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'nullable|string|max:255',
            'badge' => 'nullable|string|max:255',
            'sentiment' => 'nullable|in:positive,neutral,negative',
            'excerpt' => 'nullable|string',
            'content' => 'nullable|string',
            'is_paid' => 'boolean',
            'status' => 'required|string',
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

        // Mitra artikel tidak boleh langsung publish sendiri, wajib lewat approval kecuali draft
        if ($data['status'] !== 'draft') {
            $data['status'] = 'pending_approval';
        }

        $data['user_id'] = auth()->id();
        $data['author'] = auth()->user()->name;
        $data['is_paid'] = true;

        $article->update(app(IsiAman::class)->tulisan($data));

        // Kirim email jika status berubah atau diajukan kembali untuk approval
        if ($article->status === 'pending_approval' && $previousStatus !== 'pending_approval') {
            $this->sendApprovalNotificationToInternalTeam($article);
            return redirect()->route('mitra.articles.index')->with('success', 'Artikel berhasil diperbarui dan diajukan ke Tim Internal untuk approval.');
        }

        return redirect()->route('mitra.articles.index')->with('success', 'Artikel berhasil diperbarui.');
    }

    /**
     * Kirim email notifikasi ke Tim Internal ketika ada artikel mitra yang butuh diapprove.
     */
    public function sendApprovalNotificationToInternalTeam(Article $article): void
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
                $mailable = new \App\Mail\MitraArticleApprovalNotification(
                    articleTitle: $article->title,
                    mitraName: $user ? $user->name : ($article->author ?? 'Mitra Avenir'),
                    mitraEmail: $user ? $user->email : '-',
                    category: $article->category ?? 'Edukasi',
                    excerpt: $article->excerpt ?? '',
                    submittedAt: now()->format('d M Y, H:i') . ' WIB',
                    reviewUrl: route('admin.articles.edit', $article->id)
                );

                \Illuminate\Support\Facades\Mail::to($recipients)->send($mailable);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Gagal mengirim email notifikasi approval artikel mitra: ' . $e->getMessage());
        }
    }

    public function destroy(Article $article)
    {
        if ($article->user_id !== auth()->id()) {
            abort(403);
        }

        if ($article->cover_image) {
            $oldPath = str_replace('/storage/', '', $article->cover_image);
            if (Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }
        $article->delete();

        return redirect()->route('mitra.articles.index')->with('success', 'Artikel berhasil dihapus');
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:articles,id'
        ]);

        $articles = Article::whereIn('id', $request->ids)->where('user_id', auth()->id())->get();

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
        if ($article->user_id !== auth()->id()) {
            abort(403);
        }

        if ($article->badge) {
            $article->update(['badge' => null]);
            $message = 'Artikel dihapus dari Pilihan Editor';
        } else {
            $article->update(['badge' => 'Pilihan Editor']);
            $message = 'Artikel ditambahkan ke Pilihan Editor';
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

        // Jenis dan ukurannya dibaca dari gambarnya sendiri, bukan dari keterangan yang dikirim
        if (! preg_match('/^data:image\/[\w.+-]+;base64,/', $request->input('image_base64'), $awal)) {
            return response()->json(['error' => 'Invalid base64 string'], 400);
        }
        $data = base64_decode(substr($request->input('image_base64'), strlen($awal[0])), true);
        if ($data === false) {
            return response()->json(['error' => 'Base64 decode failed'], 400);
        }
        if (strlen($data) > 10 * 1024 * 1024) {
            return response()->json(['error' => 'Ukuran gambar paling besar 10 MB'], 422);
        }
        $type = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'][@getimagesizefromstring($data)[2] ?? 0] ?? null;
        if (! $type) {
            return response()->json(['error' => 'Gambarnya harus JPG, PNG, GIF, atau WebP'], 422);
        }

        $fileName = 'editor-images/' . Str::random(40) . '.' . $type;
        Storage::disk('public')->put($fileName, $data);

        return response()->json([
            'url' => '/storage/' . $fileName,
            'success' => true
        ]);
    }
}
