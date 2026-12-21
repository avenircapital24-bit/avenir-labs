<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Search } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({
  articles: { type: Array, default: () => [] },
  editorPicks: { type: Array, default: () => [] },
  trendingArticles: { type: Array, default: () => [] },
  populerTopics: { type: Array, default: () => [] },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const cleanCopy = (value) => (typeof value === 'string' ? value.replace(/[—–]/g, '-') : value);

const selectedCategory = ref('Semua');
const searchQuery = ref('');
const sortOrder = ref('Terbaru');
const filterOpen = ref(false);
const visibleCount = ref(10);

const editorialImages = [
  '/images/market-chart.webp',
  '/images/avenir-editorial-desk.webp',
  '/images/home/jakarta-business.webp',
];

const splitTopics = (value) =>
  String(value || '')
    .split(/\s*[·|,;/]\s*/)
    .map((topic) => topic.trim().replace(/\s+/g, ' '))
    .filter(Boolean);
const topicsForArticle = (article) => splitTopics(article.category);
const categoryLabelForArticle = (article) => String(article?.category || '').trim() || 'Insight';
const secondaryBadgeForArticle = (article, { hideEditorPick = false } = {}) => {
  const badge = String(article?.badge || '').trim();
  if (!badge) return '';
  const category = String(article?.category || '').trim();
  if (category && badge.toLowerCase() === category.toLowerCase()) return '';
  if (hideEditorPick && badge.toLowerCase() === 'pilihan editor') return '';
  return badge;
};

const categories = computed(() => [
  'Semua',
  ...new Set(props.articles.flatMap(topicsForArticle)),
]);

const hasFilters = computed(() =>
  Boolean(searchQuery.value.trim() || selectedCategory.value !== 'Semua' || sortOrder.value !== 'Terbaru'),
);

const panelFilterCount = computed(() =>
  [selectedCategory.value !== 'Semua', sortOrder.value !== 'Terbaru'].filter(Boolean).length,
);

watch([searchQuery, selectedCategory, sortOrder], () => {
  visibleCount.value = 10;
});

const featuredArticle = computed(() => props.articles[0] ?? null);
const editorialPicks = computed(() => {
  const featuredId = featuredArticle.value?.id;
  const picks = props.editorPicks.filter((article) => article.id !== featuredId);
  const fallback = props.articles.filter(
    (article) => article.id !== featuredId && !picks.some((pick) => pick.id === article.id),
  );
  return [...picks, ...fallback].slice(0, 4);
});

const filteredArticles = computed(() => {
  let list = [...props.articles];
  if (selectedCategory.value !== 'Semua') {
    const selected = selectedCategory.value.toLowerCase();
    list = list.filter((article) => topicsForArticle(article).some((topic) => topic.toLowerCase() === selected));
  }
  const query = searchQuery.value.trim().toLowerCase();
  if (query) {
    list = list.filter((article) =>
      `${article.title || ''} ${article.excerpt || ''} ${article.category || ''} ${article.badge || ''} ${article.author?.name || ''}`
        .toLowerCase()
        .includes(query),
    );
  }
  return list.sort((a, b) => {
    const first = new Date(a.created_at || a.published_at || 0).getTime();
    const second = new Date(b.created_at || b.published_at || 0).getTime();
    return sortOrder.value === 'Terbaru' ? second - first : first - second;
  });
});

const latestPool = computed(() => {
  const list = filteredArticles.value;
  if (!hasFilters.value && list.length > 5) {
    const featuredIds = new Set(
      [featuredArticle.value?.id, ...editorialPicks.value.map((pick) => pick.id)].filter(Boolean),
    );
    return list.filter((article) => !featuredIds.has(article.id));
  }
  return list;
});

const recentArticles = computed(() => latestPool.value.slice(0, visibleCount.value));
const hasMore = computed(() => latestPool.value.length > visibleCount.value);
const articleCountLabel = computed(() => `${latestPool.value.length} artikel`);

const imageForArticle = (article, index = 0) => article.cover_image || editorialImages[index % editorialImages.length];
const articleHref = (article) => (article?.slug ? `/artikel/${article.slug}` : '/artikel');
const formatDate = (value) => {
  if (!value) return 'Baru saja';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(date);
};

const resetFilters = () => {
  searchQuery.value = '';
  selectedCategory.value = 'Semua';
  sortOrder.value = 'Terbaru';
  visibleCount.value = 10;
};
const loadMore = () => {
  visibleCount.value += 10;
};
</script>

<template>
  <Head>
    <title>Artikel &amp; Insight | Avenir Research</title>
    <meta name="description" content="Artikel, edukasi investasi, dan analisis pasar modal Indonesia dari tim riset Avenir." />
    <meta name="robots" content="index, follow" />
    <link rel="canonical" href="https://researchavenir.com/artikel" />
    <meta property="og:title" content="Artikel &amp; Insight | Avenir Research" />
    <meta property="og:description" content="Analisis, edukasi investasi, dan perspektif pasar dari Avenir Research." />
    <meta property="og:type" content="website" />
    <meta property="og:url" content="https://researchavenir.com/artikel" />
    <meta name="twitter:card" content="summary_large_image" />

    <!-- GEO Tags -->
    <meta name="geo.region" content="ID-JK" />
    <meta name="geo.placename" content="Jakarta, Indonesia" />
    <meta name="geo.position" content="-6.2088;106.8456" />
    <meta name="ICBM" content="-6.2088, 106.8456" />
    <meta name="language" content="id-ID" />

    <!-- Schema.org CollectionPage (GEO) -->
    <component :is="'script'" type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "CollectionPage",
      "@id": "https://researchavenir.com/artikel#webpage",
      "url": "https://researchavenir.com/artikel",
      "name": "Artikel & Insight Pasar Modal | Avenir Research",
      "description": "Publikasi artikel, analisis fundamental emiten BEI, dan insight strategi investasi saham Indonesia.",
      "inLanguage": "id-ID",
      "isPartOf": {
        "@type": "WebSite",
        "@id": "https://researchavenir.com/#website",
        "name": "Avenir Research",
        "url": "https://researchavenir.com"
      },
      "publisher": {
        "@type": "Organization",
        "name": "Avenir Research",
        "url": "https://researchavenir.com",
        "logo": "https://researchavenir.com/favicon.png"
      }
    }
    </component>
  </Head>

  <div class="avenir-v2 editorial-bg-theme v2-articles min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#article-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="articles" @auth-request="openAuth" />

    <main id="article-main" tabindex="-1" class="desk wrap" :class="{ 'desk-results-active': hasFilters }">
      <header class="desk-title">
        <div>
          <h1>Artikel &amp; Insight</h1>
          <p>Pilihan editor dan analisis dari meja riset Avenir.</p>
        </div>
      </header>

      <section class="desk-tools" aria-label="Pencarian dan filter">
        <div class="desk-tools-bar">
          <label class="qsearch">
            <span>Cari artikel</span>
            <span class="qsearch-field">
              <Search :size="15" class="qsearch-icon" aria-hidden="true" />
              <input v-model="searchQuery" type="search" placeholder="Topik, emiten, atau konsep" />
            </span>
          </label>

          <button
            type="button"
            class="query-toggle"
            :class="{ 'is-open': filterOpen }"
            :aria-expanded="filterOpen"
            aria-controls="article-filter-panel"
            @click="filterOpen = !filterOpen"
          >
            <span>Filter</span>
            <span v-if="panelFilterCount" class="query-toggle-badge">{{ panelFilterCount }}</span>
          </button>
        </div>

        <div v-show="filterOpen" id="article-filter-panel" class="query-panel">
          <div class="query-grid">
            <label class="query-field">
              <span>Kategori</span>
              <span class="select-wrap">
                <select v-model="selectedCategory">
                  <option v-for="category in categories" :key="category" :value="category">{{ category }}</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>

            <label class="query-field">
              <span>Urutan</span>
              <span class="select-wrap">
                <select v-model="sortOrder">
                  <option value="Terbaru">Terbaru</option>
                  <option value="Terlama">Terlama</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>
          </div>

          <div class="filter-footer">
            <button type="button" class="query-reset" @click="resetFilters">Atur ulang</button>
          </div>
        </div>
      </section>

      <section class="desk-band desk-feature" aria-labelledby="featured-title">
        <div class="sectionhead">
          <h2 id="featured-title">Bacaan Pilihan</h2>
        </div>

        <div v-if="featuredArticle" class="desk-board">
          <div class="desk-picks">
            <article class="desk-card">
              <Link :href="articleHref(featuredArticle)" class="desk-card-link">
                <img :src="imageForArticle(featuredArticle, 0)" :alt="featuredArticle.title" loading="eager" />
                <div class="desk-card-body">
                  <p class="desk-overline">
                    <span class="desk-overline-category">{{ categoryLabelForArticle(featuredArticle) }}</span>
                    <span v-if="secondaryBadgeForArticle(featuredArticle)" class="desk-overline-badge">
                      · {{ secondaryBadgeForArticle(featuredArticle) }}
                    </span>
                  </p>
                  <h3 :title="$formatEditorialTitle(cleanCopy(featuredArticle.title))">
                    {{ $formatEditorialTitle(cleanCopy(featuredArticle.title)) }}
                  </h3>
                  <p v-if="featuredArticle.excerpt" class="editorial-card-summary">
                    {{ cleanCopy(featuredArticle.excerpt) }}
                  </p>
                  <p class="desk-meta editorial-foot">
                    <time>{{ formatDate(featuredArticle.published_at || featuredArticle.created_at) }}</time>
                  </p>
                </div>
              </Link>
            </article>

            <div class="desk-pick-rail">
              <article v-for="(article, index) in editorialPicks" :key="`editor-${article.id}`" class="desk-card compact">
                <Link :href="articleHref(article)" class="desk-card-link">
                  <img :src="imageForArticle(article, index + 1)" :alt="article.title" loading="lazy" />
                  <div class="desk-card-body">
                    <p class="desk-overline">
                      <span class="desk-overline-category">{{ categoryLabelForArticle(article) }}</span>
                      <span v-if="secondaryBadgeForArticle(article, { hideEditorPick: true })" class="desk-overline-badge">
                        · {{ secondaryBadgeForArticle(article, { hideEditorPick: true }) }}
                      </span>
                    </p>
                    <h3 :title="$formatEditorialTitle(cleanCopy(article.title))">
                      {{ $formatEditorialTitle(cleanCopy(article.title)) }}
                    </h3>
                    <p v-if="article.excerpt" class="editorial-card-summary">
                      {{ cleanCopy(article.excerpt) }}
                    </p>
                    <p class="desk-meta editorial-foot">
                      <time>{{ formatDate(article.published_at || article.created_at) }}</time>
                    </p>
                  </div>
                </Link>
              </article>
              <p v-if="!editorialPicks.length" class="desk-empty">Pilihan editor akan segera tersedia.</p>
            </div>
          </div>
        </div>
        <p v-else class="desk-empty">Belum ada artikel yang tersedia.</p>
      </section>

      <section class="desk-band" aria-labelledby="latest-title">
        <div class="sectionhead">
          <h2 id="latest-title">Artikel Terbaru</h2>
          <span class="desk-count" aria-live="polite">{{ articleCountLabel }}</span>
        </div>

        <div class="desk-list">
          <article v-for="(article, index) in recentArticles" :key="article.id" class="desk-card compact">
            <Link :href="articleHref(article)" class="desk-card-link">
              <img :src="imageForArticle(article, index)" :alt="article.title" loading="lazy" />
              <div class="desk-card-body">
                <p class="desk-overline">
                  <span class="desk-overline-category">{{ categoryLabelForArticle(article) }}</span>
                  <span v-if="secondaryBadgeForArticle(article)" class="desk-overline-badge">
                    · {{ secondaryBadgeForArticle(article) }}
                  </span>
                </p>
                <h3 :title="$formatEditorialTitle(cleanCopy(article.title))">
                  {{ $formatEditorialTitle(cleanCopy(article.title)) }}
                </h3>
                <p v-if="article.excerpt" class="editorial-card-summary">
                  {{ cleanCopy(article.excerpt) }}
                </p>
                <p class="desk-meta editorial-foot">
                  <time>{{ formatDate(article.published_at || article.created_at) }}</time>
                </p>
              </div>
            </Link>
          </article>

          <p v-if="recentArticles.length === 0" class="desk-empty">
            Tidak ada hasil untuk pencarian ini.
          </p>
        </div>

        <button v-if="hasMore" type="button" class="desk-load-more" @click="loadMore">
          Muat artikel berikutnya
        </button>
      </section>
    </main>

    <Footer />
  </div>
</template>

<style scoped>
.desk.wrap {
  width: min(1190px, calc(100% - 68px));
  margin-inline: auto;
  padding: 28px 0 44px;
}

.desk-title {
  padding: 2px 0 14px;
  border-bottom: 1px solid var(--brand-border);
}

.desk-title h1 {
  margin: 0 0 6px;
  font-size: clamp(32px, 4.2vw, 52px);
  font-weight: 760;
  line-height: 1.15;
  letter-spacing: -0.047em;
  color: var(--brand-ink);
  text-wrap: balance;
}

.desk-title p {
  margin: 0;
  max-width: 60ch;
  color: var(--brand-muted);
  font-size: 15px;
  line-height: 1.58;
}

/* Discovery tools */
.desk-tools {
  margin-top: 12px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--brand-border);
}

.desk-tools-bar {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: end;
  gap: 8px;
}

.qsearch {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.qsearch > span:first-child,
.query-field > span:first-child {
  font-size: 13px;
  font-weight: 650;
  color: var(--brand-muted);
}

.qsearch-field {
  position: relative;
  display: block;
}

.qsearch-icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--brand-muted);
  pointer-events: none;
}

.qsearch input {
  width: 100%;
  min-width: 0;
  min-height: 42px;
  padding: 6px 12px 6px 36px;
  border: 1px solid var(--brand-border);
  border-radius: 6px;
  background: var(--brand-surface);
  color: var(--brand-ink);
  font-size: 14px;
  outline: none;
  transition: border-color 0.16s ease, box-shadow 0.16s ease;
}

.qsearch input::placeholder {
  color: var(--brand-muted);
}

.qsearch input:focus-visible,
.query-field select:focus-visible,
.query-toggle:focus-visible,
.query-reset:focus-visible,
.desk-load-more:focus-visible {
  outline: 2px solid var(--brand-focus);
  outline-offset: 2px;
}

.query-toggle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-width: 84px;
  min-height: 42px;
  padding: 0 12px;
  border: 1px solid var(--brand-border);
  border-radius: 6px;
  background: var(--brand-surface);
  color: var(--brand-accent);
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: background-color 0.16s ease, border-color 0.16s ease;
}

.query-toggle:hover,
.query-toggle.is-open {
  background: var(--brand-soft);
}

.query-toggle-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: 999px;
  background: var(--brand-primary);
  color: var(--brand-primary-ink);
  font-size: 11px;
  font-weight: 700;
  line-height: 1;
}

.query-panel {
  margin-top: 10px;
  border: 1px solid var(--brand-border);
  border-radius: 8px;
  background: var(--brand-surface);
  overflow: hidden;
}

.query-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
  padding: 12px;
}

.query-field {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.select-wrap {
  position: relative;
  display: block;
}

.query-field select {
  width: 100%;
  min-width: 0;
  min-height: 40px;
  appearance: none;
  padding: 6px 32px 6px 10px;
  border: 1px solid var(--brand-border);
  border-radius: 6px;
  background: var(--brand-paper);
  color: var(--brand-ink);
  font-size: 13.5px;
  outline: none;
}

.select-chevron {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--brand-muted);
  pointer-events: none;
}

.filter-footer {
  display: flex;
  justify-content: flex-end;
  padding: 8px 12px 10px;
  border-top: 1px solid var(--brand-border);
  background: var(--brand-soft);
}

.query-reset {
  min-height: 36px;
  padding: 6px 12px;
  border: 1px solid var(--brand-border);
  border-radius: 6px;
  background: var(--brand-surface);
  color: var(--brand-accent);
  font-size: 13px;
  font-weight: 650;
  cursor: pointer;
  transition: background-color 0.16s ease;
}

.query-reset:hover {
  background: var(--brand-paper);
}

.desk-results-active .desk-feature,
.desk-results-active .desk-related {
  display: none;
}

/* Section heads & bands */
.desk-band {
  padding: 20px 0 16px;
}

.sectionhead {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 12px;
}

.sectionhead h2 {
  margin: 0;
  font-size: clamp(22px, 2.8vw, 31px);
  font-weight: 760;
  line-height: 1.24;
  letter-spacing: -0.035em;
  color: var(--brand-ink);
}

.desk-count {
  font-size: 13px;
  color: var(--brand-muted);
}

/* Bacaan Pilihan */
.desk-picks {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
  gap: 20px;
}

.desk-pick-rail {
  align-self: start;
  display: grid;
  gap: 0;
  border-top: 1px solid var(--brand-border);
}

.desk-card {
  border: 1px solid var(--brand-border);
  background: var(--brand-surface);
  border-radius: 9px;
  overflow: hidden;
  min-width: 0;
}

.desk-card-link {
  display: block;
  height: 100%;
  color: inherit;
  text-decoration: none;
}

.desk-card-body {
  padding: 13px 15px 15px;
  min-width: 0;
}

.desk-card img {
  display: block;
  width: 100%;
  height: auto;
  aspect-ratio: 16 / 9;
  object-fit: cover;
  background: var(--brand-soft);
}

.desk-overline {
  display: flex;
  align-items: center;
  gap: 4px;
  margin: 0;
  color: var(--brand-accent);
  font-weight: 700;
  font-size: 13px;
  line-height: 1.35;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.desk-overline-category {
  overflow: hidden;
  text-overflow: ellipsis;
  min-width: 0;
}

.desk-overline-badge {
  display: inline-flex;
  align-items: center;
  flex-shrink: 0;
  color: var(--brand-muted);
  font-weight: 600;
}

.desk-card h3 {
  margin: 4px 0 7px;
  font-size: clamp(18px, 2vw, 27px);
  font-weight: 720;
  line-height: 1.3;
  letter-spacing: -0.024em;
  color: var(--brand-ink);
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  min-block-size: 2lh;
  max-block-size: 2lh;
  overflow-wrap: anywhere;
  transition: color 0.16s ease;
}

.desk-card-link:hover h3 {
  color: var(--brand-accent);
}

.editorial-card-summary {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  min-block-size: 2lh;
  max-block-size: 2lh;
  margin: 2px 0 8px;
  color: var(--brand-muted);
  font-size: 0.8125rem;
  line-height: 1.42;
}

.desk-meta {
  margin: 0;
  color: var(--brand-muted);
  font-size: 13px;
  line-height: 1.4;
}

.editorial-foot {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px;
  min-height: 1.35em;
  white-space: nowrap;
}

.editorial-foot span {
  overflow: hidden;
  text-overflow: ellipsis;
  text-align: right;
}

/* Compact rows (pick rail & Artikel Terbaru) */
.desk-card.compact {
  border-radius: 0;
  border: 0;
  border-bottom: 1px solid var(--brand-border);
  background: transparent;
}

.desk-card.compact .desk-card-link {
  display: grid;
  grid-template-columns: 111px minmax(0, 1fr);
  gap: 13px;
  align-items: start;
  padding: 12px 0;
  height: auto;
}

.desk-pick-rail .desk-card.compact .desk-card-link {
  min-height: 107px;
}

.desk-card.compact .desk-card-body {
  padding: 0;
}

.desk-card.compact img {
  border-radius: 6px;
}

.desk-card.compact h3 {
  font-size: 16px;
  line-height: 1.35;
  letter-spacing: -0.018em;
  margin: 3px 0 5px;
}

/* Artikel Terbaru single-column list */
.desk-list {
  border-top: 1px solid var(--brand-border);
}

.desk-list .desk-card.compact .desk-card-link {
  grid-template-columns: clamp(112px, 14vw, 148px) minmax(0, 1fr);
  gap: 16px;
  padding-block: 13px;
  min-height: 118px;
}

.desk-list .desk-card.compact h3 {
  font-size: clamp(16px, 1.7vw, 21px);
  line-height: 1.32;
}

.desk-empty {
  padding: 28px 16px;
  text-align: center;
  color: var(--brand-muted);
  font-size: 14px;
  border-bottom: 1px solid var(--brand-border);
}

.desk-load-more {
  margin-top: 18px;
  width: 100%;
  min-height: 44px;
  padding: 10px 16px;
  border: 1px solid var(--brand-border);
  border-radius: 8px;
  background: var(--brand-surface);
  color: var(--brand-ink);
  font-size: 13.5px;
  font-weight: 700;
  cursor: pointer;
  transition: background-color 0.16s ease, border-color 0.16s ease;
}

.desk-load-more:hover {
  background: var(--brand-soft);
  border-color: var(--brand-accent);
}

/* Tablet breakpoints (640px - 1023px) */
@media (max-width: 1023px) {
  .desk.wrap {
    width: calc(100% - 48px);
    padding: 22px 0 34px;
  }

  .desk-picks {
    grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr);
    gap: 16px;
  }

  .desk-pick-rail .desk-card.compact .desk-card-link {
    grid-template-columns: 92px minmax(0, 1fr);
    gap: 11px;
  }

  .desk-list .desk-card.compact .desk-card-link {
    grid-template-columns: clamp(96px, 15vw, 132px) minmax(0, 1fr);
    gap: 13px;
  }
}

/* Mobile breakpoints (<= 720px / <= 639px) */
@media (max-width: 720px) {
  .desk.wrap {
    padding: 16px 0 28px;
  }

  .desk-title {
    padding-bottom: 10px;
  }

  .desk-title h1 {
    font-size: clamp(28px, 7.5vw, 34px);
    text-wrap: pretty;
  }

  .desk-title p {
    font-size: 14px;
  }

  .desk-tools {
    margin-top: 10px;
  }

  .desk-band {
    padding: 16px 0 12px;
  }

  .desk-picks {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
  }

  .desk-card-body {
    padding: 12px;
  }

  .desk-card h3 {
    font-size: 18px;
    line-height: 1.34;
  }

  .desk-card.compact h3,
  .desk-list .desk-card.compact h3 {
    font-size: 15.5px;
    line-height: 1.38;
  }

  .desk-pick-rail .desk-card.compact .desk-card-link {
    grid-template-columns: 76px minmax(0, 1fr);
    gap: 10px;
    min-height: 96px;
  }

  .desk-list .desk-card.compact .desk-card-link {
    grid-template-columns: 80px minmax(0, 1fr);
    gap: 10px;
    min-height: 98px;
  }

  .editorial-foot {
    font-size: 12px;
  }
}

@media (max-width: 639px) {
  .desk.wrap {
    width: calc(100% - 32px);
  }
}

@media (max-width: 480px) {
  .query-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
