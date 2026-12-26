<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Research;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class AvenirTerminalContentController extends Controller
{
    public function show(string $symbol): JsonResponse
    {
        $cleanSymbol = strtoupper(trim($symbol));
        $cleanSymbol = preg_replace('/\.JK$/i', '', $cleanSymbol);

        if ($cleanSymbol === '' || !preg_match('/^[A-Z0-9._-]{1,20}$/', $cleanSymbol)) {
            return response()->json([
                'symbol' => $cleanSymbol,
                'researches' => [],
                'articles' => [],
                'counts' => ['total' => 0, 'research' => 0, 'article' => 0],
            ]);
        }

        $researches = Research::with('author:id,name')
            ->select([
                'id',
                'title',
                'ticker',
                'sector',
                'slug',
                'subtitle',
                'date',
                'recommendation',
                'target_price',
                'upside',
                'report_type',
                'is_premium',
                'image',
                'author_id',
                'first_published_at',
                'created_at',
                'updated_at',
            ])
            ->tayang()
            ->whereRaw('UPPER(ticker) = ?', [$cleanSymbol])
            ->orderByDesc('first_published_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->limit(24)
            ->get()
            ->map(function (Research $r) {
                $dt = Carbon::make($r->first_published_at ?? $r->updated_at ?? $r->created_at);
                return [
                    'id' => $r->id,
                    'type' => 'research',
                    'title' => $r->title,
                    'subtitle' => $r->subtitle,
                    'slug' => $r->slug,
                    'url' => route('katalog.detail', ['slug' => $r->slug]),
                    'category' => $r->report_type ?: 'Laporan Riset',
                    'recommendation' => $r->recommendation,
                    'target_price' => $r->target_price,
                    'upside' => $r->upside,
                    'is_premium' => (bool) $r->is_premium,
                    'image' => $this->normalizeImagePath($r->image),
                    'author' => $r->author?->name ?? 'Tim Avenir Research',
                    'date_label' => $r->date ?: ($dt ? $dt->translatedFormat('d M Y') : ''),
                    'sort_ts' => $dt?->timestamp ?? 0,
                ];
            })
            ->values();

        $articles = Article::with('author:id,name')
            ->select([
                'id',
                'title',
                'slug',
                'category',
                'badge',
                'excerpt',
                'cover_image',
                'user_id',
                'is_paid',
                'published_at',
                'created_at',
                'updated_at',
            ])
            ->where('status', 'published')
            ->whereRaw('UPPER(primary_ticker) = ?', [$cleanSymbol])
            ->orderByDesc('published_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->limit(24)
            ->get()
            ->map(function (Article $a) {
                $dt = Carbon::make($a->published_at ?? $a->updated_at ?? $a->created_at);
                return [
                    'id' => $a->id,
                    'type' => 'article',
                    'title' => $a->title,
                    'subtitle' => $a->excerpt,
                    'slug' => $a->slug,
                    'url' => route('artikel.detail', ['slug' => $a->slug]),
                    'category' => $a->category ?: 'Artikel',
                    'badge' => $a->badge,
                    'is_premium' => (bool) $a->is_paid,
                    'image' => $this->normalizeImagePath($a->cover_image),
                    'author' => $a->author?->name ?? 'Tim Avenir Research',
                    'date_label' => $dt ? $dt->translatedFormat('d M Y') : '',
                    'sort_ts' => $dt?->timestamp ?? 0,
                ];
            })
            ->values();

        return response()->json([
            'symbol' => $cleanSymbol,
            'researches' => $researches,
            'articles' => $articles,
            'counts' => [
                'total' => $researches->count() + $articles->count(),
                'research' => $researches->count(),
                'article' => $articles->count(),
            ],
        ]);
    }

    private function normalizeImagePath(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, '/')) {
            return $trimmed;
        }
        return '/storage/' . ltrim($trimmed, '/');
    }
}
