<?php

namespace App\Traits;

use Illuminate\Support\Str;

trait HasSeoMeta
{
    /**
     * Get resolved SEO Title with fallback to title.
     */
    public function getResolvedSeoTitleAttribute(): string
    {
        return !empty($this->seo_title) ? $this->seo_title : ($this->title ?? 'Avenir Research');
    }

    /**
     * Get resolved Meta Description with fallback to excerpt/subtitle/content.
     */
    public function getResolvedMetaDescriptionAttribute(): string
    {
        if (!empty($this->meta_description)) {
            return $this->meta_description;
        }

        $rawText = $this->excerpt ?? $this->subtitle ?? $this->content ?? '';
        return Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($rawText))), 160);
    }

    /**
     * Get resolved SEO Keywords.
     */
    public function getResolvedSeoKeywordsAttribute(): ?string
    {
        if (!empty($this->seo_keywords)) {
            return $this->seo_keywords;
        }

        if (!empty($this->tags)) {
            return is_array($this->tags) ? implode(', ', $this->tags) : $this->tags;
        }

        return $this->category ?? null;
    }

    /**
     * Get resolved Canonical URL.
     */
    public function getResolvedCanonicalUrlAttribute(): string
    {
        if (!empty($this->canonical_url)) {
            return $this->canonical_url;
        }

        return url()->current();
    }

    /**
     * Get resolved Open Graph Title.
     */
    public function getResolvedOgTitleAttribute(): string
    {
        return !empty($this->og_title) ? $this->og_title : $this->resolved_seo_title;
    }

    /**
     * Get resolved Open Graph Description.
     */
    public function getResolvedOgDescriptionAttribute(): string
    {
        return !empty($this->og_description) ? $this->og_description : $this->resolved_meta_description;
    }

    /**
     * Get resolved Open Graph Image.
     */
    public function getResolvedOgImageAttribute(): string
    {
        $rawImage = $this->og_image ?? $this->cover_image ?? $this->image ?? null;

        if (empty($rawImage)) {
            $defaultOg = \App\Models\Setting::getValue('default_og_image');
            if ($defaultOg) {
                if (str_starts_with($defaultOg, 'http://') || str_starts_with($defaultOg, 'https://')) {
                    return $defaultOg;
                }
                return url('/' . ltrim($defaultOg, '/'));
            }
            return url('/images/hero_laptop.png');
        }

        if (str_starts_with($rawImage, 'http://') || str_starts_with($rawImage, 'https://')) {
            return $rawImage;
        }

        $cleanPath = ltrim($rawImage, '/');
        if (!str_starts_with($cleanPath, 'storage/') && !str_starts_with($cleanPath, 'images/') && !str_starts_with($cleanPath, 'assets/')) {
            $cleanPath = 'storage/' . $cleanPath;
        }

        return url($cleanPath);
    }

    /**
     * Get resolved Schema Type (Article / NewsArticle).
     */
    public function getResolvedSchemaTypeAttribute(): string
    {
        if (!empty($this->schema_type)) {
            return $this->schema_type;
        }

        return ($this->getTable() === 'news') ? 'NewsArticle' : 'Article';
    }

    /**
     * Generate Google Search Console compliant JSON-LD Structured Data.
     */
    public function generateJsonLdSchema(): array
    {
        if (!empty($this->structured_data)) {
            return is_array($this->structured_data) ? $this->structured_data : (json_decode($this->structured_data, true) ?: []);
        }

        $authorName = 'Tim Avenir Research';
        if (isset($this->author)) {
            if (is_object($this->author)) {
                $authorName = $this->author->name ?? $authorName;
            } elseif (is_string($this->author)) {
                $authorName = $this->author;
            }
        }

        $datePublished = isset($this->published_at) && $this->published_at ? \Carbon\Carbon::parse($this->published_at)->toIso8601String() : ($this->created_at ? $this->created_at->toIso8601String() : now()->toIso8601String());
        $dateModified = isset($this->updated_at) && $this->updated_at ? $this->updated_at->toIso8601String() : $datePublished;

        return [
            '@context' => 'https://schema.org',
            '@type' => $this->resolved_schema_type,
            'headline' => $this->resolved_seo_title,
            'description' => $this->resolved_meta_description,
            'image' => [$this->resolved_og_image],
            'datePublished' => $datePublished,
            'dateModified' => $dateModified,
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $this->resolved_canonical_url,
            ],
            'author' => [
                '@type' => 'Person',
                'name' => $authorName,
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'Avenir Research',
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => url('/favicon.png'),
                ],
            ],
        ];
    }
}
