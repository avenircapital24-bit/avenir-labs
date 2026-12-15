<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\News;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use App\Services\ImageService; //Convert image to webp

class NewsController extends Controller
{
    public function index(Request $request)
    {
        $query = News::query()->with('author');

        if (!auth()->user()->hasRole('admin')) {
            $query->where('author_id', auth()->id());
        } else {
            // Sembunyikan berita hasil scrape RSS (dibuat sistem tanpa author)
            $query->whereNotNull('author_id');
        }

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('title', 'like', '%' . $search . '%')
                  ->orWhere('slug', 'like', '%' . $search . '%')
                  ->orWhere('category', 'like', '%' . $search . '%');
            });
        }

        if ($request->has('type') && $request->type != 'all') {
            if ($request->type === 'premium') {
                $query->where('is_paid', true);
            } elseif ($request->type === 'gratis') {
                $query->where('is_paid', false);
            }
        }

        $news = $query->orderBy('created_at', 'desc')->paginate(10)->withQueryString();

        return Inertia::render('Admin/News/Index', [
            'news' => $news,
            'filters' => $request->only('search', 'type')
        ]);
    }

    public function create()
    {
        return Inertia::render('Admin/News/CreateEdit');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:255',
            'source_url' => 'nullable|url|max:255',
            'excerpt' => 'nullable|string',
            'content' => 'nullable|string',
            'sentiment' => 'nullable|string',
            'published_at' => 'nullable|date',
            'status' => 'required|string',
            'is_paid' => 'boolean',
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
        ], [
            'title.required' => 'Judul berita wajib diisi.',
            'title.max' => 'Judul berita maksimal 255 karakter.',
            'source_url.url' => 'URL sumber harus diawali http:// atau https://.',
            'image.image' => 'File cover harus berupa gambar (JPG, PNG, WebP, GIF).',
            'image.max' => 'Ukuran cover maksimal 5MB.',
            'published_at.date' => 'Format tanggal publikasi tidak valid.',
            'status.required' => 'Status berita wajib dipilih.',
        ]);

        if (($data['status'] ?? 'published') === 'published' && empty($data['published_at'])) {
            $data['published_at'] = now();
        }

        $data['slug'] = Str::slug($data['title']);
        // Ensure slug uniqueness
        $count = News::where('slug', 'LIKE', $data['slug'] . '%')->count();
        if ($count > 0) {
            $data['slug'] = $data['slug'] . '-' . $count;
        }

        if ($request->hasFile('image')) {
            $path = ImageService::uploadAsWebP($request->file('image'), 'news-covers', 80, 1600);
            $data['cover_image'] = '/storage/' . $path;
        }
        unset($data['image']);

        $data['author_id'] = auth()->id();

        News::create($data);

        return redirect()->route('admin.news.index')->with('success', 'Berita berhasil ditambahkan');
    }

    public function edit(News $news)
    {
        return Inertia::render('Admin/News/CreateEdit', [
            'news' => $news
        ]);
    }

    public function update(Request $request, News $news)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'category' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:255',
            'source_url' => 'nullable|url|max:255',
            'excerpt' => 'nullable|string',
            'content' => 'nullable|string',
            'sentiment' => 'nullable|string',
            'published_at' => 'nullable|date',
            'status' => 'required|string',
            'is_paid' => 'boolean',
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
        ], [
            'title.required' => 'Judul berita wajib diisi.',
            'title.max' => 'Judul berita maksimal 255 karakter.',
            'source_url.url' => 'URL sumber harus diawali http:// atau https://.',
            'image.image' => 'File cover harus berupa gambar (JPG, PNG, WebP, GIF).',
            'image.max' => 'Ukuran cover maksimal 5MB.',
            'published_at.date' => 'Format tanggal publikasi tidak valid.',
            'status.required' => 'Status berita wajib dipilih.',
        ]);

        if ($data['title'] !== $news->title) {
            $data['slug'] = Str::slug($data['title']);
            $count = News::where('slug', 'LIKE', $data['slug'] . '%')->where('id', '!=', $news->id)->count();
            if ($count > 0) {
                $data['slug'] = $data['slug'] . '-' . $count;
            }
        }

        if ($request->hasFile('image')) {
            // Delete old image
            if ($news->cover_image) {
                $oldPath = str_replace('/storage/', '', $news->cover_image);
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            
            $path = ImageService::uploadAsWebP($request->file('image'), 'news-covers', 80, 1600);
            $data['cover_image'] = '/storage/' . $path;
        }
        unset($data['image']);

        $data['author_id'] = auth()->id();

        $news->update($data);

        return redirect()->route('admin.news.index')->with('success', 'Berita berhasil diperbarui');
    }

    public function destroy(News $news)
    {
        if ($news->cover_image) {
            $oldPath = str_replace('/storage/', '', $news->cover_image);
            if (Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }
        $news->delete();

        return redirect()->route('admin.news.index')->with('success', 'Berita berhasil dihapus');
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:news,id'
        ]);

        $newsItems = News::whereIn('id', $request->ids)->get();

        foreach ($newsItems as $news) {
            if ($news->cover_image) {
                $oldPath = str_replace('/storage/', '', $news->cover_image);
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }
            $news->delete();
        }

        return redirect()->back()->with('success', 'Berita terpilih berhasil dihapus');
    }

    public function toggleFeatured(News $news)
    {
        if ($news->is_featured) {
            $news->update(['is_featured' => false]);
            $message = 'Berita dihapus dari Berita Utama';
        } else {
            $news->update(['is_featured' => true]);
            $message = 'Berita ditambahkan ke Berita Utama';
        }
        
        return redirect()->back()->with('success', $message);
    }
}
