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
        $url = !empty($this->canonical_url) ? $this->canonical_url : url()->current();
        $url = preg_replace('#^https?://(www\.)?researchavenir\.com#i', 'https://researchavenir.com', $url);
        $url = rtrim($url, '/');
        return ($url === 'https://researchavenir.com') ? 'https://researchavenir.com/' : $url;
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
            $rawImage = $defaultOg ?: 'images/hero_laptop.webp';
        }

        return \App\Helpers\OgImageHelper::getOptimizedOgUrl($rawImage);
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
        $tersimpan = null;
        if (!empty($this->structured_data)) {
            $tersimpan = is_array($this->structured_data) ? $this->structured_data : (json_decode($this->structured_data, true) ?: []);
            /* Yang ditulis tangan dipakai apa adanya. Yang dibuat otomatis oleh editor baru dilengkapi di bawah dengan
               tanggal, alamat, gambar, dan penulis dari database, karena itu bisa berubah setelah tulisannya disimpan. */
            $manual = isset($this->seo_manual) ? json_decode((string) $this->seo_manual, true) : null;
            if (!$tersimpan || !is_array($manual) || in_array('structured_data', $manual)) {
                return $tersimpan;
            }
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

        $skema = [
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

        return $tersimpan ? array_replace($tersimpan, array_intersect_key($skema, array_flip(['image', 'datePublished', 'dateModified', 'mainEntityOfPage', 'author', 'publisher']))) : $skema;
    }
}
