# 21-SEO Optimization Specification - CMS Avenir

## 📌 Ringkasan Arsitektur SEO CMS

Dokumen ini mendefinisikan arsitektur dan spesifikasi standar optimasi Search Engine Optimization (SEO) untuk 3 jenis konten publikasi utama di Avenir:
1. **Artikel & Insight** (`articles`)
2. **Berita Pasar Modal (News)** (`news`)
3. **Katalog Riset Saham (Research)** (`research`)

---

## 🗄️ 10 Kolom SEO Database & Standarisasi Skema

Seluruh konten wajib didukung oleh 10 kolom standar SEO berikut:

| No | Nama Kolom / Input | Tipe Data | Deskripsi / Peran SEO | Fallback Otomatis (*Zero Breaking*) |
|---|---|---|---|---|
| 1 | **Headline (Pembaca)** | `string` | Judul utama artikel/berita/riset untuk pembaca | `title` (Mandatori) |
| 2 | **SEO Title** | `string` | Judul yang dibaca Google Search Console (50–60 karakter) | `$this->title` |
| 3 | **Meta Description** | `text` | Ringkasan konten untuk snippet hasil pencarian Google (150–160 karakter) | `$this->excerpt` / `$this->subtitle` / `Str::limit(strip_tags($content), 160)` |
| 4 | **SEO Keywords** | `string` | Kata kunci SEO terpisah koma (opsional) | `$this->tags` / `$this->category` |
| 5 | **Slug URL** | `string` | Permalink ramah SEO (`/katalog/{slug}`, `/artikel/{slug}`, `/news/{slug}`) | `Str::slug($title)` |
| 6 | **Canonical URL** | `string` | URL rujukan resmi untuk mencegah penalti *duplicate content* | `url()->current()` |
| 7 | **Open Graph Title** | `string` | Judul pratinjau saat dibagikan ke WhatsApp, LinkedIn, Facebook | `seo_title` / `title` |
| 8 | **Open Graph Description** | `text` | Deskripsi pratinjau saat dibagikan ke media sosial | `meta_description` / `excerpt` |
| 9 | **Open Graph Image** | `string` | URL Banner pratinjau sosial media (1200x630 px) | `cover_image` / `image` / `/favicon.png` |
| 10 | **Structured Data (JSON-LD)** | `json` | Schema.org terstruktur (`Article` / `NewsArticle` / `Report`) untuk Rich Snippet Google | Auto-generated via `HasSeoMeta::generateJsonLdSchema()` |

---

## ⚙️ Backend Trait & Logic (`HasSeoMeta`)

Seluruh Eloquent Model (`Article`, `News`, `Research`) wajib menggunakan Trait `App\Traits\HasSeoMeta` yang menyediakan:
- `resolved_seo_title`
- `resolved_meta_description`
- `resolved_seo_keywords`
- `resolved_canonical_url`
- `resolved_og_title`
- `resolved_og_description`
- `resolved_og_image`
- `resolved_schema_type`
- `generateJsonLdSchema()`

---

## 🎨 Interface Form Admin CMS (`SeoFormAccordion.vue`)

Formulir penambahan & penyuntingan di Admin Panel (`/admin/articles`, `/admin/news`, `/admin/katalog-riset`) serta Mitra Panel wajib menyertakan komponen `SeoFormAccordion.vue` yang menyediakan:
1. **Live Pratinjau Google Search**: Menampilkan simulasi tampilan judul, URL, dan deskripsi di halaman Google.
2. **Live Pratinjau Open Graph**: Menampilkan pratinjau kartu saat artikel di-share ke WhatsApp/LinkedIn/X.
3. **Karakter Counter**: Indikator batas aman 60 huruf (SEO Title) & 160 huruf (Meta Description).
4. **JSON-LD Structured Data**: Editor & auto-preview skema JSON-LD resmi Schema.org.

---

## 🌐 Layout & SSR Integration (`app.blade.php`)

Setiap halaman publikasi publik secara otomatis me-render metadata berikut pada tag `<head>` HTML:
```html
<title inertia>...</title>
<link rel="canonical" href="...">
<meta name="title" content="...">
<meta name="description" content="...">
<meta name="keywords" content="...">

<!-- Open Graph -->
<meta property="og:type" content="article">
<meta property="og:url" content="...">
<meta property="og:title" content="...">
<meta property="og:description" content="...">
<meta property="og:image" content="...">

<!-- Twitter -->
<meta property="twitter:card" content="summary_large_image">
<meta property="twitter:url" content="...">
<meta property="twitter:title" content="...">
<meta property="twitter:description" content="...">
<meta property="twitter:image" content="...">

<!-- Structured Data (JSON-LD) -->
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "Article",
  "headline": "...",
  "description": "...",
  "image": ["..."],
  "datePublished": "...",
  "dateModified": "...",
  "author": { "@type": "Person", "name": "..." },
  "publisher": { "@type": "Organization", "name": "Avenir Research" }
}
</script>
```
