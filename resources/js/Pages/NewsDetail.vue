<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import NewNavbar from '@/Components/NewNavbar.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';
import NewFooter from '@/Components/NewFooter.vue';
import Paywall from '@/Components/Paywall.vue';
import { computed } from 'vue';

const props = defineProps({
    news: {
        type: Object,
        required: true,
    },
    relatedNews: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const excerpt = computed(() => (props.news.excerpt || '').replace(/<[^>]*>/g, '').trim());
const sentimentTone = computed(() => {
  const sentiment = props.news.sentiment?.toLowerCase();
  return sentiment === 'positif' ? 'positive' : sentiment === 'negatif' ? 'negative' : 'neutral';
});

const isLocked = computed(() => {
    return props.news.is_paid && !props.news.is_unlocked;
});

const pageTitle = computed(() => {
  const baseTitle = props.news?.seo_title || props.news?.title || '';
  return `${baseTitle} | Avenir Research`;
});

const seoDescription = computed(() => {
  if (props.news?.meta_description) return props.news.meta_description;
  if (props.news?.excerpt) {
    return props.news.excerpt.replace(/<[^>]*>/g, '').trim().slice(0, 160);
  }
  if (props.news?.content) {
    return props.news.content.replace(/<[^>]*>/g, '').trim().slice(0, 160);
  }
  return 'Berita pasar modal dan insight pasar saham terbaru dari Avenir Research.';
});

const seoKeywords = computed(() => {
  return props.news?.seo_keywords || props.news?.category || null;
});

const ogTitle = computed(() => {
  const baseTitle = props.news?.og_title || props.news?.seo_title || props.news?.title || '';
  return `${baseTitle} | Avenir Research`;
});

const ogDescription = computed(() => {
  return props.news?.og_description || seoDescription.value;
});

const seoImage = computed(() => {
  const img = props.news?.og_image || props.news?.cover_image;
  if (img) {
    if (img.startsWith('http')) return img;
    const cleanImg = img.replace(/^\//, '');
    if (!cleanImg.startsWith('storage/') && !cleanImg.startsWith('images/') && !cleanImg.startsWith('assets/')) {
      return `https://researchavenir.com/storage/${cleanImg}`;
    }
    return `https://researchavenir.com/${cleanImg}`;
  }
  return 'https://researchavenir.com/images/hero_laptop.png';
});

const pageUrl = computed(() => {
  return props.news?.canonical_url || `https://researchavenir.com/news/${props.news?.slug || ''}`;
});

const schemaType = computed(() => props.news?.schema_type || 'NewsArticle');

const jsonLdSchema = computed(() => {
  if (props.news?.structured_data) {
    try {
      return typeof props.news.structured_data === 'string' ? JSON.parse(props.news.structured_data) : props.news.structured_data;
    } catch (e) {
      // Fallback
    }
  }

  return {
    '@context': 'https://schema.org',
    '@type': schemaType.value,
    'headline': props.news?.seo_title || props.news?.title || '',
    'description': seoDescription.value,
    'image': [seoImage.value],
    'datePublished': props.news?.published_at || props.news?.created_at || '',
    'author': {
      '@type': 'Organization',
      'name': 'Avenir News Team'
    },
    'publisher': {
      '@type': 'Organization',
      'name': 'Avenir Research',
      'logo': {
        '@type': 'ImageObject',
        'url': 'https://researchavenir.com/favicon.png'
      }
    },
    'mainEntityOfPage': {
      '@type': 'WebPage',
      '@id': pageUrl.value
    }
  };
});
</script>

<template>
    <Head>
        <title>{{ pageTitle }}</title>
        <meta name="description" :content="seoDescription" />
        <meta v-if="seoKeywords" name="keywords" :content="seoKeywords" />
        <meta name="robots" content="index, follow, max-snippet:-1, max-image-preview:large" />
        <link rel="canonical" :href="pageUrl" />
        
        <meta property="og:title" :content="ogTitle" />
        <meta property="og:description" :content="ogDescription" />
        <meta property="og:type" content="article" />
        <meta property="og:url" :content="pageUrl" />
        <meta property="og:image" :content="seoImage" />
        
        <meta name="twitter:card" content="summary_large_image" />
        <meta name="twitter:title" :content="ogTitle" />
        <meta name="twitter:description" :content="ogDescription" />
        <meta name="twitter:image" :content="seoImage" />
        
        <!-- GEO Tags -->
        <meta name="geo.region" content="ID" />
        <meta name="geo.placename" content="Indonesia" />
        <meta name="geo.position" content="-0.789275;113.921327" />
        <meta name="ICBM" content="-0.789275, 113.921327" />
        <meta name="language" content="id-ID" />
        
        <!-- JSON-LD NewsArticle Schema -->
        <component :is="'script'" type="application/ld+json">
            {{ JSON.stringify(jsonLdSchema) }}
        </component>
    </Head>

  <div class="news-detail-page">
    <a class="skip-link" href="#article-content">Langsung ke isi berita</a>
    <NewNavbar :user="user" active="news" @auth-request="openAuth" />
    <NewMarketStrip />

    <main class="shell detail-main">
      <article aria-labelledby="article-title">
        <header class="article-header">
          <div class="article-kicker">
            <span v-if="news.category" class="category">{{ news.category }}</span>
            <span class="access-label">{{ news.is_paid ? 'Premium' : 'Gratis' }}</span>
            <span v-if="news.is_featured" class="editor-label">Pilihan editor</span>
          </div>
          <h1 id="article-title">{{ news.title }}</h1>
          <p v-if="excerpt" class="article-excerpt">{{ excerpt }}</p>
          <div class="article-byline">
            <div class="byline-copy">
              <span>Oleh</span>
              <strong>{{ news.author?.name || 'Tim Avenir Research' }}</strong>
            </div>
            <div class="publish-meta">
              <p v-if="news.published_at">Dipublikasikan {{ news.published_at }}</p>
              <a v-if="news.source_url" :href="news.source_url" target="_blank" rel="noopener noreferrer">Sumber asli ↗</a>
            </div>
          </div>
        </header>

        <figure v-if="news.cover_image" class="article-cover">
          <img :src="news.cover_image" :alt="news.title" fetchpriority="high" />
        </figure>

        <div class="reading-layout">
          <aside class="article-sidebar" aria-label="Informasi berita">
            <section v-if="news.source" class="sidebar-section">
              <h2>Sumber berita</h2>
              <p v-if="news.source">{{ news.source }}</p>
            </section>
            <section v-if="news.sentiment" class="sidebar-section">
              <h2>Sentimen berita</h2>
              <p class="sentiment" :class="sentimentTone"><i aria-hidden="true"></i>{{ news.sentiment }}</p>
            </section>
            <section v-if="news.tickers?.length" class="sidebar-section">
              <h2>Emiten terkait</h2>
              <div class="ticker-list">
                <Link v-for="ticker in news.tickers" :key="ticker.symbol" :href="`/market?search=${encodeURIComponent(ticker.symbol)}`">
                  <strong>{{ ticker.symbol }} <span aria-hidden="true">↗</span></strong>
                  <span v-if="ticker.name">{{ ticker.name }}</span>
                </Link>
              </div>
            </section>
          </aside>

          <div class="article-reading">
            <div id="article-content" class="article-content-wrap" tabindex="-1">
              <div v-if="!isLocked" class="news-content" v-html="news.content" />
              <Paywall
                v-else
                :title="user ? 'Lanjutkan membaca dengan Premium' : 'Baca berita lengkap dengan akses Premium'"
                subtitle="Ikuti perkembangan emiten dan pasar modal dengan akses berita premium Avenir Research."
                :price="'Setelah trial: mulai <strong>' + ($page.props.starting_subscription_price || 'Rp 99.000 / bulan') + '</strong>'"
              />
            </div>
          </div>

          <aside v-if="relatedNews.length" class="related-sidebar" aria-labelledby="related-title">
            <div class="related-inner">
              <div class="related-heading">
                <h2 id="related-title">Berita terkait</h2>
                <span>Berikutnya</span>
              </div>
              <ol class="related-list">
                <li v-for="(item, index) in relatedNews" :key="item.id">
                  <Link :href="`/news/${item.slug}`">
                    <span class="related-number">{{ String(index + 1).padStart(2, '0') }}</span>
                    <span class="related-copy">
                      <small>{{ item.category || 'Market' }}<template v-if="item.is_paid"> · Premium</template></small>
                      <strong>{{ item.title }}</strong>
                      <time v-if="item.published_at">{{ item.published_at }}</time>
                    </span>
                  </Link>
                </li>
              </ol>
            </div>
          </aside>
        </div>
      </article>
    </main>
    <NewFooter />
  </div>
</template>

<style scoped>
.news-detail-page {
  --ink: #111713;
  --paper: #fff;
  --muted: #657068;
  --emerald: #008f5a;
  --line: #d6ddd8;
  --surface: #eef2ef;
  --reading-width: 680px;
  min-height: 100dvh;
  background: var(--paper);
  color: var(--ink);
  font-family: 'Roboto', Arial, sans-serif;
  line-height: 1.55;
  overflow-x: clip;
}
.shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.detail-main { padding-bottom: clamp(64px, 8vw, 112px); }
.detail-main *, .detail-main *::before, .detail-main *::after { box-sizing: border-box; }
.detail-main a { color: var(--emerald); text-decoration: none; transition: color 180ms ease; }
.detail-main a:hover { color: var(--ink); text-decoration: underline; text-underline-offset: 4px; }
.news-detail-page :deep(a:focus-visible), .news-detail-page :deep(button:focus-visible) { outline: 3px solid var(--emerald); outline-offset: 4px; }
.skip-link { position: absolute; top: 8px; left: 16px; z-index: 50; padding: 12px 18px; background: var(--paper); color: var(--ink); transform: translateY(-160%); }
.skip-link:focus { transform: translateY(0); }
.article-header { max-width: 1120px; padding: clamp(48px, 6vw, 88px) 0 0; }
.article-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; margin-bottom: 22px; font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
.category { color: var(--emerald); }
.access-label { border-left: 1px solid var(--line); padding-left: 20px; color: var(--muted); }
.editor-label { color: var(--muted); }
h1 { max-width: 18ch; margin: 0; font-size: clamp(42px, 5.3vw, 76px); font-weight: 900; line-height: .98; letter-spacing: -.055em; text-wrap: balance; overflow-wrap: anywhere; }
.article-excerpt { max-width: 64ch; margin: 28px 0 0; color: #3f4942; font-size: clamp(19px, 1.7vw, 24px); line-height: 1.5; text-wrap: pretty; }
.article-byline { display: flex; flex-wrap: wrap; align-items: end; gap: 18px 48px; margin-top: 32px; padding-block: 20px 24px; border-top: 1px solid var(--line); }
.byline-copy { display: flex; align-items: baseline; gap: 6px; font-size: 13px; }
.byline-copy span, .publish-meta { color: var(--muted); }
.byline-copy strong { color: var(--ink); font-weight: 700; }
.publish-meta { display: flex; flex-wrap: wrap; gap: 8px 18px; font-size: 12px; }
.publish-meta p { margin: 0; }
.publish-meta a { font-weight: 700; }
.article-cover { margin: 8px 0 0; background: var(--surface); }
.article-cover img { display: block; width: 100%; max-height: 680px; object-fit: cover; }
.reading-layout { display: grid; grid-template-columns: minmax(170px, 210px) minmax(0, var(--reading-width)) minmax(0, 1fr); gap: clamp(44px, 6vw, 88px); margin: clamp(42px, 6vw, 76px) 0 0; }
.article-sidebar, .article-reading { min-width: 0; }
.article-reading { width: 100%; max-width: var(--reading-width); }
.sidebar-section { padding-block: 20px 24px; border-top: 1px solid var(--line); }
.sidebar-section:first-child { border-top: 4px solid var(--ink); }
.sidebar-section h2 { margin: 0 0 14px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); }
.sidebar-section p { margin: 0 0 10px; font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }
.sidebar-section > a { font-size: 12px; font-weight: 700; }
.sentiment { display: flex; align-items: center; gap: 8px; }
.sentiment i { width: 7px; height: 7px; background: currentColor; }
.positive { color: var(--emerald); }.negative { color: #ba4040; }.neutral { color: var(--muted); }
.ticker-list { display: grid; }
.ticker-list a { display: grid; gap: 4px; padding-block: 12px; border-bottom: 1px solid var(--line); }
.ticker-list strong { display: flex; justify-content: space-between; font-size: 13px; }
.ticker-list a > span { color: var(--muted); font-size: 12px; }
.related-sidebar { min-width: 0; }
.related-inner { position: sticky; top: 24px; border-top: 4px solid var(--ink); }
.related-heading { display: flex; align-items: baseline; justify-content: space-between; gap: 16px; padding: 16px 0 14px; border-bottom: 1px solid var(--line); }
.related-heading h2 { margin: 0; font-size: 18px; font-weight: 900; letter-spacing: -.025em; }
.related-heading span { color: var(--muted); font-size: 10px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
.related-list { margin: 0; padding: 0; list-style: none; }
.related-list li { border-bottom: 1px solid var(--line); }
.related-list a { display: grid; grid-template-columns: 28px minmax(0, 1fr); gap: 12px; padding: 18px 0 20px; color: var(--ink); }
.related-list a:hover { color: var(--emerald); text-decoration: none; }
.related-number { padding-top: 2px; color: var(--emerald); font-size: 10px; font-weight: 900; font-variant-numeric: tabular-nums; }
.related-copy { display: grid; gap: 7px; min-width: 0; }
.related-copy small { color: var(--emerald); font-size: 9px; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; }
.related-copy strong { font-size: 15px; font-weight: 800; line-height: 1.3; letter-spacing: -.015em; text-wrap: pretty; }
.related-copy time { color: var(--muted); font-size: 11px; }
.news-content { font-size: 18px; line-height: 1.78; overflow-wrap: anywhere; }
.news-content :deep(div), .news-content :deep(p) { max-width: 100% !important; }
.news-content :deep(p) { margin: 0 0 24px; }
.news-content :deep(h2) { margin: 48px 0 18px; padding-top: 20px; border-top: 1px solid var(--line); font-size: clamp(25px, 2.5vw, 32px); font-weight: 800; letter-spacing: -.025em; line-height: 1.2; }
.news-content :deep(h3) { margin: 30px 0 14px; font-size: 22px; font-weight: 700; line-height: 1.35; }
.news-content :deep(strong) { color: var(--ink); font-weight: 700; }
.news-content :deep(a) { color: var(--emerald); text-decoration: underline; text-underline-offset: 3px; }
.news-content :deep(ul), .news-content :deep(ol) { margin: 0 0 24px; padding-left: 24px; }
.news-content :deep(ul) { list-style: disc; }.news-content :deep(ol) { list-style: decimal; }
.news-content :deep(li) { margin-bottom: 8px; }
.news-content :deep(img), .news-content :deep(video) { max-width: 100%; height: auto; }
.news-content :deep(iframe) { max-width: 100%; }
.news-content :deep(figure) { margin: 28px 0; }
.news-content :deep(figcaption) { color: var(--muted); font-size: 12px; }
.news-content :deep(table) { display: block; width: 100%; overflow-x: auto; margin: 28px 0; border-collapse: collapse; font-size: 14px; line-height: 1.6; }
.news-content :deep(th), .news-content :deep(td) { padding: 12px 16px; border: 1px solid var(--line); text-align: left; }
.news-content :deep(th) { background: var(--surface); font-weight: 700; }
.news-content :deep(blockquote), .news-content :deep(.art-blockquote) { margin: 32px 0; padding: 12px 0 12px 24px; border-left: 3px solid var(--emerald); font-size: 21px; line-height: 1.65; font-style: italic; }
.news-content :deep(blockquote p:last-child) { margin-bottom: 0; }
.news-content :deep(pre) { overflow-x: auto; padding: 16px; background: var(--surface); font-size: 14px; }
.news-content :deep(.art-timeline) { margin-block: 32px; }
.news-content :deep(.art-timeline-item) { display: flex; flex-wrap: wrap; gap: 8px 20px; padding-block: 16px; border-bottom: 1px solid var(--line); }
.news-content :deep(.art-timeline-date) { color: var(--emerald); font-size: 13px; font-weight: 700; }
.news-content :deep(.art-timeline-desc) { flex: 1 1 240px; font-size: 16px; }
.article-content-wrap :deep(.paywall-overlay) { position: static; padding: 44px 24px; background: var(--surface); border-top: 4px solid var(--emerald); z-index: auto; }
.article-content-wrap :deep(.pw-icon) { color: var(--emerald); margin-bottom: 20px; }
.article-content-wrap :deep(.emerald-glow) { filter: none; width: 32px; height: 32px; }
.article-content-wrap :deep(.pw-title) { color: var(--ink); font-weight: 900; }
.article-content-wrap :deep(.pw-sub), .article-content-wrap :deep(.pw-link) { color: var(--muted); }
.article-content-wrap :deep(.pw-price) { border: 0; border-radius: 0; background: transparent; color: var(--muted); padding: 0; }
.article-content-wrap :deep(.pw-price strong) { color: var(--ink); }
.article-content-wrap :deep(.pw-btn-primary), .article-content-wrap :deep(.pw-btn-secondary) { border-radius: 0; box-shadow: none; }
.article-content-wrap :deep(.pw-btn-primary) { background: var(--emerald); color: #fff; }
.article-content-wrap :deep(.pw-btn-secondary) { background: var(--paper); border: 1px solid var(--ink); color: var(--ink); }
.article-content-wrap :deep(.pw-btn-primary:hover), .article-content-wrap :deep(.pw-btn-secondary:hover) { background: var(--ink); color: var(--paper); transform: none; }
.article-content-wrap :deep(.pw-link a) { color: var(--emerald); }
:global(html[data-theme='dark']) .news-detail-page { --ink: #e8eee9; --paper: #111613; --muted: #a6b2aa; --emerald: #25a873; --line: #3d4941; --surface: #1b2520; color-scheme: dark; -webkit-font-smoothing: antialiased; }
:global(html[data-theme='dark']) .article-excerpt { color: var(--muted); }
:global(html[data-theme='dark']) .negative { color: #ef7777; }
:global(html[data-theme='dark']) .news-content { color: var(--ink); }
:global(html[data-theme='dark']) .news-content :deep(p),
:global(html[data-theme='dark']) .news-content :deep(li),
:global(html[data-theme='dark']) .news-content :deep(h2),
:global(html[data-theme='dark']) .news-content :deep(h3),
:global(html[data-theme='dark']) .news-content :deep(td) { color: var(--ink) !important; }
:global(html[data-theme='dark']) .news-content :deep(table),
:global(html[data-theme='dark']) .news-content :deep(th),
:global(html[data-theme='dark']) .news-content :deep(td),
:global(html[data-theme='dark']) .news-content :deep(pre) { background-color: var(--surface) !important; border-color: var(--line) !important; }
@media (max-width: 1180px) and (min-width: 901px) {
  .reading-layout { grid-template-columns: minmax(170px, 210px) minmax(0, var(--reading-width)); }
  .related-sidebar { grid-column: 2; }
  .related-inner { position: static; margin-top: 8px; }
  .related-list { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .related-list li + li { border-left: 1px solid var(--line); }
  .related-list a { grid-template-columns: 24px minmax(0, 1fr); padding: 18px 16px 20px; }
  .related-list li:first-child a { padding-left: 0; }
}
@media (max-width: 900px) {
  .shell { width: min(100% - 32px, 1440px); }
  .reading-layout { grid-template-columns: minmax(0, 1fr); gap: 36px; }
  .article-reading { grid-row: 1; max-width: var(--reading-width); }
  .article-sidebar { grid-row: 2; }
  .related-sidebar { grid-row: 3; }
  .related-inner { position: static; }
  .article-sidebar { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 24px; }
  .sidebar-section:first-child { border-top-width: 1px; }
}
@media (max-width: 680px) {
  .article-kicker { gap: 10px 14px; margin-bottom: 20px; }.access-label { padding-left: 14px; }
  .article-byline { align-items: flex-start; flex-direction: column; gap: 12px; margin-top: 24px; }
  .news-content { font-size: 17px; line-height: 1.8; }
  .article-sidebar { grid-template-columns: 1fr; }
  .article-content-wrap :deep(.paywall-overlay) { padding: 32px 20px; }
  .article-content-wrap :deep(.pw-actions) { width: 100%; flex-direction: column; }
}
@media (max-width: 560px) { .shell { width: min(100% - 24px, 1440px); } }
@media (prefers-reduced-motion: reduce) { .news-detail-page :deep(*) { transition: none !important; scroll-behavior: auto !important; } }
</style>
