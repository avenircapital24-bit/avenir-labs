<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, LockKeyhole, Search } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';
import NewsAdSlot from '@/Components/NewsAdSlot.vue';

const props = defineProps({
  newsList: { type: Array, default: () => [] },
  sentimentStats: { type: Object, default: null },
  marketData: { type: Object, default: () => ({}) },
  marketConfig: {
    type: Object,
    default: () => ({ top: [], watchlist: [], trending: [] }),
  },
  newsAdSlot: { type: Object, default: null },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const cleanCopy = (value) => (typeof value === 'string' ? value.replace(/[—–]/g, '-') : value);

const selectedCategory = ref('Semua');
const selectedSource = ref('Semua');
const selectedAccess = ref('Semua');
const selectedYear = ref('Semua');
const searchQuery = ref('');
const filterOpen = ref(false);
const visibleCount = ref(10);

const editorialImages = [
  '/images/market-chart.webp',
  '/images/avenir-editorial-desk.webp',
  '/images/home/jakarta-business.webp',
];

const uniqueCategories = computed(() => [...new Set(props.newsList.map((item) => item.category).filter(Boolean))]);
const categories = computed(() =>
  ['Semua', 'Market', 'Corporate', 'Macro', 'Commodity', 'Global', 'Corporate Action', 'Kripto', ...uniqueCategories.value]
    .filter((item, index, list) => list.indexOf(item) === index),
);
const sources = computed(() => ['Semua', ...new Set(props.newsList.map((item) => item.source?.trim() || 'Avenir Research'))]);
const years = computed(() => {
  const values = props.newsList.map((item) => (item.published_at || item.created_at)?.match(/\d{4}/)?.[0]).filter(Boolean);
  return ['Semua', ...new Set(values)].sort((a, b) => b.localeCompare(a));
});

const featuredNews = computed(() => {
  const featured = props.newsList.filter((item) => item.is_featured);
  const rest = props.newsList.filter((item) => !featured.some((entry) => entry.id === item.id));
  return [...featured, ...rest].slice(0, 5);
});
const imageForNews = (item, index = 0) => item.cover_image || editorialImages[index % editorialImages.length];

const hasFilters = computed(() =>
  Boolean(
    searchQuery.value.trim() ||
    selectedCategory.value !== 'Semua' ||
    selectedSource.value !== 'Semua' ||
    selectedAccess.value !== 'Semua' ||
    selectedYear.value !== 'Semua',
  ),
);

const panelFilterCount = computed(() =>
  [
    selectedCategory.value !== 'Semua',
    selectedSource.value !== 'Semua',
    selectedAccess.value !== 'Semua',
    selectedYear.value !== 'Semua',
  ].filter(Boolean).length,
);

watch([searchQuery, selectedCategory, selectedSource, selectedAccess, selectedYear], () => {
  visibleCount.value = 10;
});

const filteredNews = computed(() => {
  let list = [...props.newsList];
  const featuredIds = featuredNews.value.map((item) => item.id);
  if (list.length > 5 && !hasFilters.value) {
    list = list.filter((item) => !featuredIds.includes(item.id));
  }
  const query = searchQuery.value.trim().toLowerCase();
  if (query) {
    list = list.filter((item) =>
      `${item.title || ''} ${item.category || ''} ${item.excerpt || ''} ${item.source || ''}`.toLowerCase().includes(query),
    );
  }
  if (selectedCategory.value !== 'Semua') {
    list = list.filter((item) => item.category === selectedCategory.value);
  }
  if (selectedSource.value !== 'Semua') {
    list = list.filter((item) => (item.source?.trim() || 'Avenir Research') === selectedSource.value);
  }
  if (selectedAccess.value === 'Terbuka') {
    list = list.filter((item) => !item.is_paid);
  } else if (selectedAccess.value === 'Premium') {
    list = list.filter((item) => Boolean(item.is_paid));
  }
  if (selectedYear.value !== 'Semua') {
    list = list.filter((item) => (item.published_at || item.created_at || '').includes(selectedYear.value));
  }
  return list;
});

const recentNews = computed(() => filteredNews.value.slice(0, visibleCount.value));
const hasMore = computed(() => filteredNews.value.length > visibleCount.value);
const newsCountLabel = computed(() => `${filteredNews.value.length} berita`);

const sentimentSummary = computed(() => {
  const counts = { positif: 0, netral: 0, negatif: 0 };
  const serverTotal = props.sentimentStats
    ? Number(props.sentimentStats.positif || 0) + Number(props.sentimentStats.netral || 0) + Number(props.sentimentStats.negatif || 0)
    : 0;

  if (serverTotal > 0) {
    counts.positif = Number(props.sentimentStats.positif || 0);
    counts.netral = Number(props.sentimentStats.netral || 0);
    counts.negatif = Number(props.sentimentStats.negatif || 0);
  } else {
    props.newsList.forEach((item) => {
      const sentiment = String(item.sentiment || '').toLowerCase();
      if (sentiment.includes('posit') || sentiment.includes('bullish')) counts.positif += 1;
      else if (sentiment.includes('negat') || sentiment.includes('bearish')) counts.negatif += 1;
      else if (sentiment.includes('netral') || sentiment.includes('neutral')) counts.netral += 1;
    });
  }
  const total = Object.values(counts).reduce((sum, value) => sum + value, 0);
  let pos = 58;
  let net = 28;
  let neg = 14;

  if (total > 0) {
    pos = Math.round((counts.positif / total) * 100);
    net = Math.round((counts.netral / total) * 100);
    neg = Math.max(0, 100 - pos - net);
  }

  return {
    positif: pos,
    netral: net,
    negatif: neg,
  };
});

const quote = (symbol, fallback) => props.marketData[symbol] || fallback;
const watchlistNews = computed(() => {
  const result = [];
  (props.marketConfig.watchlist || []).forEach((symbol) => {
    const ticker = symbol.replace('.JK', '');
    const article = props.newsList.find((item) => item.title?.includes(ticker));
    const market = quote(symbol, { name: ticker, price: 0, changePercent: 0 });
    const hasPrice = Number(market.price || 0) > 0;
    result.push({
      ticker,
      title:
        article?.title ||
        (hasPrice
          ? `${ticker} diperdagangkan di Rp ${new Intl.NumberFormat('id-ID').format(market.price)}`
          : `Pantau ${ticker} di Avenir Terminal`),
      slug: article?.slug,
      source_url: article?.source_url,
    });
  });
  return result.slice(0, 4);
});

const newsDate = (item) => item.published_at || item.created_at || 'Baru saja';
const newsSource = (item) => item.source?.trim() || item.author?.name || 'Avenir Research';
const storyHref = (item) => (!item.author && item.source_url ? item.source_url : item.slug ? `/news/${item.slug}` : '/news');
const isExternal = (item) => !item.author && Boolean(item.source_url);

const resetFilters = () => {
  searchQuery.value = '';
  selectedCategory.value = 'Semua';
  selectedSource.value = 'Semua';
  selectedAccess.value = 'Semua';
  selectedYear.value = 'Semua';
  visibleCount.value = 10;
};
const loadMore = () => {
  visibleCount.value += 10;
};
</script>

<template>
  <Head>
    <title>Berita Pasar | Avenir Research</title>
    <meta name="description" content="Kabar pasar terbaru, pilihan redaksi, dan sentimen dalam satu halaman." />
    <meta property="og:title" content="Berita Pasar | Avenir Research" />
    <meta property="og:description" content="Ikuti perkembangan emiten dan pasar modal Indonesia dalam satu newsroom." />
    <meta property="og:type" content="website" />
    <meta name="language" content="id-ID" />
  </Head>

  <div class="avenir-v2 editorial-bg-theme v2-news min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#news-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="news" @auth-request="openAuth" />

    <main id="news-main" tabindex="-1" class="desk wrap" :class="{ 'desk-results-active': hasFilters }">
      <header class="desk-title">
        <div>
          <h1>Berita Pasar</h1>
          <p>Kabar pasar terbaru, pilihan redaksi, dan sentimen dalam satu halaman.</p>
        </div>
      </header>

      <section class="desk-tools" aria-label="Pencarian dan filter">
        <div class="desk-tools-bar">
          <label class="qsearch">
            <span>Cari berita</span>
            <span class="qsearch-field">
              <Search :size="15" class="qsearch-icon" aria-hidden="true" />
              <input v-model="searchQuery" type="search" placeholder="Emiten, sektor, atau topik" />
            </span>
          </label>

          <button
            type="button"
            class="query-toggle"
            :class="{ 'is-open': filterOpen }"
            :aria-expanded="filterOpen"
            aria-controls="news-filter-panel"
            @click="filterOpen = !filterOpen"
          >
            <span>Filter</span>
            <span v-if="panelFilterCount" class="query-toggle-badge">{{ panelFilterCount }}</span>
          </button>
        </div>

        <div v-show="filterOpen" id="news-filter-panel" class="query-panel">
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
              <span>Sumber</span>
              <span class="select-wrap">
                <select v-model="selectedSource">
                  <option v-for="source in sources" :key="source" :value="source">{{ source }}</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>

            <label class="query-field">
              <span>Akses</span>
              <span class="select-wrap">
                <select v-model="selectedAccess">
                  <option value="Semua">Semua</option>
                  <option value="Terbuka">Terbuka</option>
                  <option value="Premium">Premium</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>

            <label class="query-field">
              <span>Tahun</span>
              <span class="select-wrap">
                <select v-model="selectedYear">
                  <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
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
          <h2 id="featured-title">Pilihan Redaksi</h2>
        </div>

        <div v-if="featuredNews.length" class="desk-board">
          <div class="desk-picks">
            <article class="desk-card">
              <component
                :is="isExternal(featuredNews[0]) ? 'a' : Link"
                :href="storyHref(featuredNews[0])"
                :target="isExternal(featuredNews[0]) ? '_blank' : undefined"
                :rel="isExternal(featuredNews[0]) ? 'noopener noreferrer' : undefined"
                class="desk-card-link"
              >
                <img :src="imageForNews(featuredNews[0], 0)" :alt="featuredNews[0].title" loading="eager" />
                <div class="desk-card-body">
                  <p class="desk-overline">
                    <span>{{ featuredNews[0].category || 'Pasar' }}</span>
                    <span v-if="featuredNews[0].is_paid" class="desk-overline-paid">
                      · <LockKeyhole :size="11" aria-hidden="true" /> Premium
                    </span>
                  </p>
                  <h3 :title="$formatEditorialTitle(cleanCopy(featuredNews[0].title))">
                    {{ $formatEditorialTitle(cleanCopy(featuredNews[0].title)) }}
                  </h3>
                  <p v-if="featuredNews[0].excerpt" class="editorial-card-summary">
                    {{ cleanCopy(featuredNews[0].excerpt) }}
                  </p>
                  <p class="desk-meta editorial-foot">
                    <time>{{ newsDate(featuredNews[0]) }}</time>
                    <span>{{ newsSource(featuredNews[0]) }}</span>
                  </p>
                </div>
              </component>
            </article>

            <div class="desk-pick-rail">
              <article v-for="(item, index) in featuredNews.slice(1)" :key="item.id" class="desk-card compact">
                <component
                  :is="isExternal(item) ? 'a' : Link"
                  :href="storyHref(item)"
                  :target="isExternal(item) ? '_blank' : undefined"
                  :rel="isExternal(item) ? 'noopener noreferrer' : undefined"
                  class="desk-card-link"
                >
                  <img :src="imageForNews(item, index + 1)" :alt="item.title" loading="lazy" />
                  <div class="desk-card-body">
                    <p class="desk-overline">
                      <span>{{ item.category || 'Pasar' }}</span>
                      <span v-if="item.is_paid" class="desk-overline-paid">
                        · <LockKeyhole :size="11" aria-hidden="true" /> Premium
                      </span>
                    </p>
                    <h3 :title="$formatEditorialTitle(cleanCopy(item.title))">
                      {{ $formatEditorialTitle(cleanCopy(item.title)) }}
                    </h3>
                    <p v-if="item.excerpt" class="editorial-card-summary">
                      {{ cleanCopy(item.excerpt) }}
                    </p>
                    <p class="desk-meta editorial-foot">
                      <time>{{ newsDate(item) }}</time>
                      <span>{{ newsSource(item) }}</span>
                    </p>
                  </div>
                </component>
              </article>
            </div>
          </div>
        </div>
        <p v-else class="desk-empty">Belum ada berita pilihan.</p>
      </section>

      <section class="desk-band" aria-labelledby="latest-title">
        <div class="sectionhead">
          <h2 id="latest-title">Berita Terbaru</h2>
          <span class="desk-count" aria-live="polite">{{ newsCountLabel }}</span>
        </div>

        <div class="desk-list">
          <article v-for="(item, index) in recentNews" :key="item.id" class="desk-card compact">
            <component
              :is="isExternal(item) ? 'a' : Link"
              :href="storyHref(item)"
              :target="isExternal(item) ? '_blank' : undefined"
              :rel="isExternal(item) ? 'noopener noreferrer' : undefined"
              class="desk-card-link"
            >
              <img :src="imageForNews(item, index)" :alt="item.title" loading="lazy" />
              <div class="desk-card-body">
                <p class="desk-overline">
                  <span>{{ item.category || 'Pasar' }}</span>
                  <span v-if="item.is_paid" class="desk-overline-paid">
                    · <LockKeyhole :size="11" aria-hidden="true" /> Premium
                  </span>
                </p>
                <h3 :title="$formatEditorialTitle(cleanCopy(item.title))">
                  {{ $formatEditorialTitle(cleanCopy(item.title)) }}
                </h3>
                <p v-if="item.excerpt" class="editorial-card-summary">
                  {{ cleanCopy(item.excerpt) }}
                </p>
                <p class="desk-meta editorial-foot">
                  <time>{{ newsDate(item) }}</time>
                  <span>{{ newsSource(item) }}</span>
                </p>
              </div>
            </component>
          </article>

          <p v-if="recentNews.length === 0" class="desk-empty">
            Tidak ada berita yang sesuai dengan pencarian atau filter ini.
          </p>
        </div>

        <button v-if="hasMore" type="button" class="desk-load-more" @click="loadMore">
          Muat berita berikutnya
        </button>

        <NewsAdSlot :ad="newsAdSlot" />
      </section>

      <div class="desk-related">
        <section class="desk-sidebox" aria-labelledby="sentiment-box-title">
          <h3 id="sentiment-box-title">Sentimen Pasar</h3>
          <div
            class="sentiment-meter"
            :aria-label="`${sentimentSummary.positif}% positif, ${sentimentSummary.netral}% netral, ${sentimentSummary.negatif}% negatif`"
          >
            <i v-if="sentimentSummary.positif > 0" class="sentiment-seg-up" :style="{ width: `${sentimentSummary.positif}%` }"></i>
            <i v-if="sentimentSummary.netral > 0" class="sentiment-seg-neutral" :style="{ width: `${sentimentSummary.netral}%` }"></i>
            <i v-if="sentimentSummary.negatif > 0" class="sentiment-seg-down" :style="{ width: `${sentimentSummary.negatif}%` }"></i>
          </div>
          <p class="desk-meta">
            {{ sentimentSummary.positif }}% positif · {{ sentimentSummary.netral }}% netral · {{ sentimentSummary.negatif }}% negatif
          </p>
        </section>

        <section class="desk-sidebox" aria-labelledby="watchlist-box-title">
          <h3 id="watchlist-box-title">Pantauan Pasar</h3>
          <div v-if="watchlistNews.length" class="desk-watchlist">
            <a
              v-for="item in watchlistNews.slice(0, 3)"
              :key="item.ticker"
              :href="item.source_url || (item.slug ? `/news/${item.slug}` : `/desk-brief/terminal?symbol=${item.ticker}`)"
              class="desk-watchlist-row"
            >
              <strong class="desk-watchlist-ticker">{{ item.ticker }}</strong>
              <span class="desk-watchlist-title">{{ cleanCopy(item.title) }}</span>
            </a>
          </div>
          <p v-else class="desk-meta">Pantau pergerakan emiten utama di Avenir Terminal.</p>
          <Link href="/avenir-terminal" class="desk-sidebox-cta">Buka Terminal</Link>
        </section>
      </div>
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
  grid-template-columns: repeat(4, minmax(0, 1fr));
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

/* Pilihan Redaksi */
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

.desk-overline-paid {
  display: inline-flex;
  align-items: center;
  gap: 3px;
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

/* Compact rows (pick rail & Berita Terbaru) */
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

/* Berita Terbaru single-column list */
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

/* Bottom sideboxes */
.desk-related {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin-top: 18px;
  padding-top: 16px;
  border-top: 1px solid var(--brand-border);
}

.desk-sidebox {
  padding: 15px 16px;
  background: var(--brand-surface);
  border: 1px solid var(--brand-border);
  border-radius: 8px;
  min-width: 0;
}

.desk-sidebox h3 {
  margin: 0 0 8px;
  font-size: 16px;
  font-weight: 720;
  line-height: 1.25;
  color: var(--brand-ink);
}

.sentiment-meter {
  height: 7px;
  border-radius: 999px;
  overflow: hidden;
  display: flex;
  margin: 8px 0 8px;
  background: var(--brand-soft);
}

.sentiment-seg-up {
  display: block;
  height: 100%;
  background: var(--status-up);
}

.sentiment-seg-neutral {
  display: block;
  height: 100%;
  background: var(--brand-border);
}

.sentiment-seg-down {
  display: block;
  height: 100%;
  background: var(--status-down);
}

.desk-watchlist {
  display: grid;
  gap: 6px;
  margin-bottom: 10px;
}

.desk-watchlist-row {
  display: grid;
  grid-template-columns: 52px minmax(0, 1fr);
  gap: 8px;
  align-items: baseline;
  font-size: 13px;
  line-height: 1.4;
  color: var(--brand-ink);
  text-decoration: none;
}

.desk-watchlist-row:hover .desk-watchlist-title {
  color: var(--brand-accent);
  text-decoration: underline;
  text-underline-offset: 2px;
}

.desk-watchlist-ticker {
  font-family: var(--font-mono);
  font-size: 12px;
  font-weight: 700;
  color: var(--brand-accent);
}

.desk-watchlist-title {
  color: var(--brand-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.desk-sidebox-cta {
  display: inline-block;
  margin-top: 4px;
  font-size: 14px;
  font-weight: 680;
  color: var(--brand-link);
  text-decoration: underline;
  text-underline-offset: 3px;
}

.desk-sidebox-cta:hover {
  color: var(--brand-link-hover);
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

@media (max-width: 820px) {
  .query-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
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

  .desk-sidebox {
    padding: 13px;
  }
}

@media (max-width: 639px) {
  .desk.wrap {
    width: calc(100% - 32px);
  }
}

@media (max-width: 559px) {
  .desk-related {
    grid-template-columns: minmax(0, 1fr);
    gap: 10px;
  }
}

@media (max-width: 375px) {
  .query-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
