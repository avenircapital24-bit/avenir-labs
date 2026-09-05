<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import Multiselect from '@vueform/multiselect';
import '@vueform/multiselect/themes/default.css';
import LazyImage from '@/Components/LazyImage.vue';
import NewNavbar from '@/Components/NewNavbar.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';
import NewFooter from '@/Components/NewFooter.vue';


const props = defineProps({
    newsList: {
        type: Array,
        default: () => []
    },
    marketData: {
        type: Object,
        default: () => ({})
    },
    marketConfig: {
        type: Object,
        default: () => ({
            top: [],
            watchlist: [],
            trending: []
        })
    }
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const openAuth = (tab = 'login') => {
    router.visit(tab === 'register' ? '/register' : '/login');
};

// Computed split for Featured and Recent
const featuredNews = computed(() => {
    if (!props.newsList || props.newsList.length === 0) return [];
    let feat = props.newsList.filter(n => n.is_featured);
    if (feat.length < 5) {
        const featIds = feat.map(f => f.id);
        const fillers = props.newsList.filter(n => !featIds.includes(n.id)).slice(0, 5 - feat.length);
        feat = [...feat, ...fillers];
    }
    return feat.slice(0, 5);
});

const selectedCategories = ref([]);
const selectedSources = ref([]);
const selectedYear = ref('Semua');
const searchQuery = ref('');
const sortOrder = ref('Terbaru');
const visibleCount = ref(10);
const activeTab = ref('all');

const uniqueCategories = computed(() => {
    const cats = props.newsList.map(n => n.category).filter(Boolean).map(s => s.trim());
    return [...new Set(cats)];
});

const categoryPills = computed(() => {
    const defaultPills = ['Semua', 'Market', 'Corporate', 'Macro', 'Commodity', 'Global', 'Corporate Action', 'Ekonomi/Bisnis', 'Private Placement', 'Right Issue', 'Tender', 'Merger', 'Buyback'];
    const merged = new Set([...defaultPills, ...uniqueCategories.value]);
    return Array.from(merged);
});
const uniqueSources = computed(() => {
    const sources = props.newsList.map(n => n.source ? n.source.trim() : 'Avenir Research');
    return [...new Set(sources)].sort((a, b) => a.localeCompare(b));
});
const mediaPills = computed(() => {
    return ['Semua', ...uniqueSources.value];
});
const uniqueYears = computed(() => {
    const years = props.newsList.map(n => {
        if(!n.published_at) return null;
        const match = String(n.published_at).match(/\d{4}/);
        return match ? match[0] : null;
    }).filter(Boolean);
    return ['Semua', ...new Set(years)].sort((a,b) => b-a);
});

const activeCategory = computed(() => selectedCategories.value[0] || 'Semua');
const activeSource = computed(() => selectedSources.value[0] || 'Semua');

const selectCategory = (cat) => {
    if (cat === 'Semua') {
        selectedCategories.value = [];
    } else {
        selectedCategories.value = [cat];
    }
    visibleCount.value = 10;
};

const selectSource = (src) => {
    if (src === 'Semua') {
        selectedSources.value = [];
    } else {
        selectedSources.value = [src];
    }
    visibleCount.value = 10;
};

const resetFilters = () => {
    searchQuery.value = '';
    selectedCategories.value = [];
    selectedSources.value = [];
    selectedYear.value = 'Semua';
    sortOrder.value = 'Terbaru';
};

const loadMore = () => {
    visibleCount.value += 10;
};


const filteredRecentNews = computed(() => {
    let list = props.newsList || [];

    // Hanya kecualikan berita utama dari daftar terbaru jika total berita cukup banyak (> 5)
    // agar bagian 'Berita Terbaru' tidak terlihat kosong saat jumlah berita masih sedikit.
    const featuredIds = featuredNews.value.map(f => f.id);
    const hasFilters = searchQuery.value || selectedCategories.value.length > 0 || selectedSources.value.length > 0 || selectedYear.value !== 'Semua' || activeTab.value !== 'all';

    if (list.length > 5 && !hasFilters) {
        list = list.filter(n => !featuredIds.includes(n.id));
    }

    if (searchQuery.value) {
        const q = searchQuery.value.toLowerCase();
        list = list.filter(n =>
            (n.title && n.title.toLowerCase().includes(q)) ||
            (n.category && n.category.toLowerCase().includes(q))
        );
    }
    if (selectedCategories.value.length > 0) {
        list = list.filter(n => selectedCategories.value.includes(n.category));
    }
    if (selectedSources.value.length > 0) {
        list = list.filter(n => {
            const src = n.source ? n.source.trim() : 'Avenir Research';
            return selectedSources.value.includes(src);
        });
    }
    if (selectedYear.value !== 'Semua') {
        list = list.filter(n => n.published_at && String(n.published_at).includes(selectedYear.value));
    }

    if (sortOrder.value === 'Terpopuler') {
        list = [...list].sort((a, b) => b.title.length - a.title.length);
    }

    return list;
});

const displayedNews = computed(() => {
    if (activeTab.value === 'free') {
        return filteredRecentNews.value.filter(n => !n.is_paid);
    } else if (activeTab.value === 'premium') {
        return filteredRecentNews.value.filter(n => n.is_paid);
    }
    return filteredRecentNews.value;
});

const recentNews = computed(() => {
    return displayedNews.value.slice(0, visibleCount.value);
});

const hasMoreRecentNews = computed(() => {
    return displayedNews.value.length > visibleCount.value;
});

// --- Dynamic Data ---
const getQuote = (symbol, fallback) => {
    return props.marketData[symbol] || fallback;
};

const formatPrice = (val) => {
    if (typeof val === 'number') {
        return new Intl.NumberFormat('id-ID').format(val);
    }
    return val;
};


const mostRead = computed(() => {
    return [...props.newsList].sort((a, b) => b.title.length - a.title.length).slice(0, 5);
});

const watchlistNews = computed(() => {
    const list = props.marketConfig.watchlist || [];
    const result = [];

    list.forEach(sym => {
        const ticker = sym.replace('.JK', '');
        const newsItem = props.newsList.find(n => n.title.includes(ticker));
        if (newsItem) {
            result.push({
                ticker: ticker,
                title: newsItem.title,
                time: newsItem.published_at || 'Baru saja',
                slug: newsItem.slug,
                source_url: newsItem.source_url,
                author: newsItem.author
            });
        }
    });

    if (result.length < 3) {
        list.forEach(sym => {
            const ticker = sym.replace('.JK', '');
            if (!result.find(r => r.ticker === ticker)) {
                const quote = getQuote(sym, { symbol: sym, price: 0, changePercent: 0 });
                const name = quote.name || sym;
                const changeStr = (quote.changePercent > 0 ? '+' : '') + Number(quote.changePercent).toFixed(2) + '%';
                result.push({
                    ticker: ticker,
                    title: `${name} diperdagangkan di Rp ${formatPrice(quote.price)} (${changeStr})`,
                    time: 'Hari ini',
                    slug: null
                });
            }
        });
    }

    return result;
});

const trendingTickers = computed(() => {
    const list = props.marketConfig.trending || [];
    return list.map(sym => sym.replace('.JK', ''));
});

</script>

<template>
  <Head>
    <title>Berita Pasar | Avenir Research</title>
    <meta name="description" content="Berita emiten, ekonomi, dan pasar modal Indonesia yang ringkas, relevan, dan dapat ditelusuri." />
    <meta property="og:title" content="Berita Pasar | Avenir Research" />
    <meta property="og:description" content="Ikuti perkembangan emiten dan pasar modal Indonesia dalam satu newsroom." />
    <meta property="og:type" content="website" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="language" content="id-ID" />
  </Head>

  <div class="news-page">
    <NewNavbar :user="user" active="news" @auth-request="openAuth" />
      <NewMarketStrip />
       <header class="news-hero shell">
        <p class="eyebrow">NEWSROOM</p>
        <div>
          <h1>Berita pasar, tanpa kebisingan.</h1>
          <p>Perkembangan emiten, ekonomi, dan pasar modal yang dipilih untuk membantu Anda memahami apa yang berubah.</p>
        </div>
      </header>


      <main class="shell news-main">
        <section class="featured-section" aria-labelledby="featured-title">
          <div class="section-heading">
            <h2 id="featured-title">Pilihan redaksi</h2>
            <span>{{ featuredNews.length }} berita</span>
          </div>
          <div v-if="featuredNews.length" class="featured-grid">
            <component
              :is="(!featuredNews[0].author && featuredNews[0].source_url) ? 'a' : Link"
              :key="featuredNews[0].id"
              :href="(!featuredNews[0].author && featuredNews[0].source_url) ? featuredNews[0].source_url : ('/news/' + featuredNews[0].slug)"
              :target="(!featuredNews[0].author && featuredNews[0].source_url) ? '_blank' : null"
              :rel="(!featuredNews[0].author && featuredNews[0].source_url) ? 'noopener noreferrer' : null"
              class="featured-story lead-story"
            >
              <div class="story-image">
                <LazyImage v-if="featuredNews[0].cover_image" :src="featuredNews[0].cover_image" :alt="featuredNews[0].title" />
                <div v-else class="image-placeholder">{{ featuredNews[0].category || 'MARKET' }}</div>
              </div>
              <div class="story-copy">
                <p class="story-kicker">{{ featuredNews[0].category || 'Pasar' }} <span>{{ featuredNews[0].is_paid ? 'Premium' : 'Terbuka' }}</span></p>
                <h3>{{ featuredNews[0].title }}</h3>
                <p class="story-excerpt">{{ featuredNews[0].excerpt }}</p>
                <small>{{ featuredNews[0].source || featuredNews[0].author?.name || 'Avenir Research' }} · {{ featuredNews[0].created_at || 'Baru saja' }}</small>
              </div>
            </component>
            <div class="featured-side-grid">
              <component
                :is="(!news.author && news.source_url) ? 'a' : Link"
                v-for="news in featuredNews.slice(1)"
              :key="news.id"
              :href="(!news.author && news.source_url) ? news.source_url : ('/news/' + news.slug)"
              :target="(!news.author && news.source_url) ? '_blank' : null"
              :rel="(!news.author && news.source_url) ? 'noopener noreferrer' : null"
              class="featured-story"
              >
                <div class="story-image">
                  <LazyImage v-if="news.cover_image" :src="news.cover_image" :alt="news.title" />
                  <div v-else class="image-placeholder">{{ news.category || 'MARKET' }}</div>
                </div>
                <div class="story-copy">
                  <p class="story-kicker">{{ news.category || 'Pasar' }} <span>{{ news.is_paid ? 'Premium' : 'Terbuka' }}</span></p>
                  <h3>{{ news.title }}</h3>
                  <small>{{ news.source || news.author?.name || 'Avenir Research' }} · {{ news.created_at || 'Baru saja' }}</small>
                </div>
              </component>
            </div>
          </div>
          <div v-else class="empty-state">Belum ada berita pilihan.</div>
        </section>

        <div class="content-layout">
          <section class="feed-section" aria-labelledby="feed-title">
            <div class="filter-panel">
              <div class="search-row">
                <label class="search-field">
                  <span>Cari berita</span>
                  <input v-model="searchQuery" type="search" placeholder="Emiten, sektor, atau topik" />
                </label>
                <label class="year-field">
                  <span>Tahun</span>
                  <Multiselect v-model="selectedYear" :options="uniqueYears" :searchable="true" :can-clear="false" />
                </label>
                <button type="button" class="reset-button" @click="resetFilters">Atur ulang</button>
              </div>
              <div class="filter-row">
                <span>Sumber</span>
                <div class="filter-options">
                  <button v-for="source in mediaPills" :key="source" type="button" :class="{ active: activeSource === source }" @click="selectSource(source)">{{ source }}</button>
                </div>
              </div>
              <div class="filter-row">
                <span>Kategori</span>
                <div class="filter-options">
                  <button v-for="cat in categoryPills" :key="cat" type="button" :class="{ active: activeCategory === cat }" @click="selectCategory(cat)">{{ cat }}</button>
                </div>
              </div>
            </div>

            <div class="feed-heading">
              <div class="feed-tabs">
                <button type="button" :class="{ active: activeTab === 'all' }" @click="activeTab = 'all'; visibleCount = 10">Semua</button>
                <button type="button" :class="{ active: activeTab === 'free' }" @click="activeTab = 'free'; visibleCount = 10">Terbuka</button>
                <button type="button" :class="{ active: activeTab === 'premium' }" @click="activeTab = 'premium'; visibleCount = 10">Premium</button>
              </div>
              <label class="sort-field">Urutkan
                <select v-model="sortOrder"><option value="Terbaru">Terbaru</option><option value="Terpopuler">Terpopuler</option></select>
              </label>
            </div>
            <h2 id="feed-title" class="sr-only">Daftar berita</h2>

            <div class="news-feed">
              <component
                :is="(!news.author && news.source_url) ? 'a' : Link"
                v-for="news in recentNews"
                :key="news.id"
                :href="(!news.author && news.source_url) ? news.source_url : ('/news/' + news.slug)"
                :target="(!news.author && news.source_url) ? '_blank' : null"
                :rel="(!news.author && news.source_url) ? 'noopener noreferrer' : null"
                class="feed-item"
              >
                <div class="feed-copy">
                  <p>{{ news.category || 'Pasar' }} <span>{{ news.is_paid ? 'Premium' : 'Terbuka' }}</span></p>
                  <h3>{{ news.title }}</h3>
                  <small>{{ news.source || news.author?.name || 'Avenir Research' }} · {{ news.created_at ? news.created_at + ' WIB' : 'Baru saja' }}</small>
                </div>
                <div class="feed-image">
                  <img v-if="news.cover_image" :src="news.cover_image" :alt="news.title" loading="lazy" />
                  <span v-else>{{ news.category || 'NEWS' }}</span>
                </div>
              </component>
              <div v-if="recentNews.length === 0" class="empty-state">Tidak ada berita yang sesuai dengan filter ini.</div>
            </div>
            <button v-if="hasMoreRecentNews" type="button" class="load-button" @click="loadMore">Muat berita berikutnya</button>
          </section>

          <aside class="news-sidebar" aria-label="Ringkasan pasar dan berita populer">
            <section class="sidebar-block sentiment-block">
              <div class="sidebar-heading"><h2>Sentimen pasar</h2><small>24 jam</small></div>
              <p>Ringkasan nada pemberitaan pasar Indonesia.</p>
              <div class="sentiment-values"><strong>58% <small>Positif</small></strong><span>28% Netral</span><span>14% Negatif</span></div>
              <div class="sentiment-bar"><i></i><i></i><i></i></div>
            </section>

            <section class="sidebar-block">
              <div class="sidebar-heading"><h2>Paling banyak dibaca</h2><small>24 jam</small></div>
              <ol class="ranked-list">
                <li v-for="(item, idx) in mostRead" :key="item.id || idx">
                  <component :is="(!item.author && item.source_url) ? 'a' : Link" :href="(!item.author && item.source_url) ? item.source_url : (item.slug ? `/news/${item.slug}` : '/news')" :target="(!item.author && item.source_url) ? '_blank' : null">{{ item.title }}</component>
                </li>
              </ol>
            </section>

            <section class="sidebar-block">
              <div class="sidebar-heading"><h2>Dalam pantauan</h2><Link href="/market">Buka market</Link></div>
              <div class="watch-list">
                <component :is="(!item.author && item.source_url) ? 'a' : Link" v-for="item in watchlistNews" :key="item.ticker" :href="(!item.author && item.source_url) ? item.source_url : (item.slug ? `/news/${item.slug}` : '/market')" :target="(!item.author && item.source_url) ? '_blank' : null">
                  <strong>{{ item.ticker }}</strong><span>{{ item.title }}</span>
                </component>
              </div>
            </section>

            <section v-if="trendingTickers.length" class="sidebar-block">
              <div class="sidebar-heading"><h2>Ticker ramai</h2><small>24 jam</small></div>
              <div class="ticker-links"><Link v-for="ticker in trendingTickers" :key="ticker" :href="`/market?search=${ticker}`">{{ ticker }}</Link></div>
            </section>
          </aside>
        </div>
      </main>

      <NewFooter />
    </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; scroll-padding-top: 96px; background: #fff; }
:global(body) { margin: 0; background: #fff !important; }
.news-page { --ink: #111713; --paper: #fff; --muted: #657068; --emerald: #008f5a; min-height: 100dvh; overflow-x: clip; background: var(--paper); color: var(--ink); font-family: 'Roboto', Arial, sans-serif; font-size: 16px; line-height: 1.55; }
.news-page *, .news-page *::before, .news-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.news-page a { color: inherit; text-decoration: none; }
.news-page button, .news-page input, .news-page select { font: inherit; }
.news-page a:focus-visible, .news-page button:focus-visible, .news-page input:focus-visible, .news-page select:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); }
.site-header { position: relative; z-index: 20; background: var(--paper); border-bottom: 1px solid var(--ink); }
.masthead { min-height: 72px; display: grid; grid-template-columns: 240px minmax(0, 1fr) auto; align-items: center; gap: 32px; }
.wordmark { display: inline-flex; align-items: baseline; gap: 9px; width: fit-content; letter-spacing: -.05em; }
.wordmark span { font-size: 27px; font-weight: 900; line-height: 1; }
.wordmark small { color: var(--emerald); font-size: 9px; font-weight: 800; letter-spacing: .14em; }
.corporate-nav, .header-actions, .section-nav, .primary-links, .tool-links { display: flex; align-items: center; }
.corporate-nav { gap: clamp(18px, 2vw, 34px); }
.corporate-nav a, .login-link { border: 0; background: transparent; font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
.corporate-nav a:hover, .login-link:hover, .section-nav a:hover, .site-footer a:hover { color: var(--emerald); text-decoration: underline; text-underline-offset: 4px; }
.header-actions { gap: 18px; }
.subscribe-button { min-height: 40px; display: inline-flex; align-items: center; justify-content: center; padding: 0 18px; background: var(--emerald); color: var(--paper) !important; font-size: 12px; font-weight: 900; letter-spacing: .08em; transition: background-color 160ms ease, transform 160ms ease; }
.subscribe-button:hover { background: var(--ink); }
.subscribe-button:active { transform: translateY(1px); }
.menu-toggle { display: none; border: 0; background: transparent; font-size: 12px; font-weight: 900; letter-spacing: .08em; cursor: pointer; }
.section-nav-wrap { border-top: 1px solid var(--ink); }
.section-nav { min-height: 46px; justify-content: space-between; }
.primary-links, .tool-links { gap: 28px; }
.section-nav a { font-size: 14px; font-weight: 800; }
.section-nav a[aria-current='page'] { color: var(--emerald); text-decoration: underline; text-underline-offset: 5px; }
.tool-links > span { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; }
.mobile-menu { display: none; }
.eyebrow { margin: 0; color: var(--emerald); font-size: 11px; font-weight: 900; letter-spacing: .13em; }
.news-hero { display: grid; grid-template-columns: .46fr 1.54fr; gap: clamp(40px, 8vw, 140px); padding-block: clamp(72px, 9vw, 128px); border-inline: 1px solid var(--ink); border-bottom: 1px solid var(--ink); padding-inline: clamp(24px, 5vw, 72px); }
.news-hero h1 { max-width: 13ch; margin: 0; font-size: clamp(48px, 6.6vw, 96px); font-weight: 900; letter-spacing: -.06em; line-height: .92; text-wrap: balance; }
.news-hero div > p { max-width: 56ch; margin: 28px 0 0; font-size: clamp(17px, 1.4vw, 20px); line-height: 1.65; }
.news-main { padding-block: clamp(64px, 8vw, 112px); }
.section-heading { display: flex; align-items: end; justify-content: space-between; gap: 20px; margin-bottom: 28px; padding-bottom: 16px; border-bottom: 4px solid var(--ink); }
.section-heading h2 { margin: 0; font-size: clamp(32px, 3.5vw, 52px); font-weight: 900; letter-spacing: -.05em; line-height: 1; }.section-heading > span { color: var(--muted); font-size: 12px; }
.featured-grid { display: grid; grid-template-columns: 1.35fr 2fr; border-bottom: 1px solid var(--ink); }
.featured-side-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.featured-story { min-width: 0; display: block; padding: 0 20px 24px; border-bottom: 1px solid var(--ink); transition: color 180ms ease; }
.featured-side-grid .featured-story:nth-child(2n) { border-left: 1px solid var(--ink); }
.featured-side-grid .featured-story:nth-child(n + 3) { padding-top: 24px; border-bottom: 0; }
.featured-story:hover { color: var(--emerald); }
.featured-story.lead-story { display: block; padding: 0 28px 28px 0; border-right: 1px solid var(--ink); border-bottom: 0; }
.story-image { aspect-ratio: 16 / 10; overflow: hidden; background: #eef2ef; }.story-image :deep(img) { width: 100%; height: 100%; display: block; object-fit: cover; transition: transform 350ms ease; }.featured-story:hover .story-image :deep(img) { transform: scale(1.015); }
.image-placeholder { width: 100%; height: 100%; display: grid; place-items: center; color: var(--emerald); font-size: 12px; font-weight: 900; letter-spacing: .12em; }
.story-copy { min-width: 0; }.lead-story .story-copy { padding-top: 24px; }.story-kicker, .feed-copy > p { margin: 0 0 10px; color: var(--emerald); font-size: 11px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }.story-kicker span, .feed-copy > p span { margin-left: 9px; color: var(--muted); }
.story-copy h3 { margin: 0 0 12px; font-size: clamp(19px, 1.8vw, 27px); font-weight: 850; letter-spacing: -.03em; line-height: 1.12; text-wrap: balance; }.lead-story h3 { max-width: 21ch; font-size: clamp(30px, 3.4vw, 50px); line-height: 1.02; }
.story-excerpt { max-width: 62ch; margin: 0 0 20px; color: var(--muted); font-size: 16px; line-height: 1.65; }.story-copy small { color: var(--muted); font-size: 12px; }
.content-layout { display: grid; grid-template-columns: minmax(0, 1fr) 330px; gap: clamp(42px, 6vw, 84px); padding-top: clamp(72px, 9vw, 126px); }
.filter-panel { margin-bottom: 42px; padding-block: 20px; border-block: 1px solid var(--ink); }
.search-row { display: grid; grid-template-columns: minmax(220px, 1fr) 140px auto; align-items: end; gap: 16px; padding-bottom: 20px; }.search-field, .year-field { display: grid; gap: 8px; }.search-field > span, .year-field > span, .filter-row > span { color: var(--muted); font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
.search-field input { width: 100%; min-height: 44px; padding: 0 14px; border: 1px solid var(--ink); background: var(--paper); color: var(--ink); font-size: 14px; }.reset-button { min-height: 44px; padding: 0 16px; border: 1px solid var(--ink); background: var(--ink); color: var(--paper); font-size: 12px; font-weight: 800; cursor: pointer; }
.filter-row { display: grid; grid-template-columns: 78px minmax(0, 1fr); gap: 18px; padding-top: 16px; }.filter-options { display: flex; gap: 7px 18px; overflow-x: auto; padding-bottom: 2px; }.filter-options button { flex: none; padding: 0 0 3px; border: 0; border-bottom: 1px solid transparent; background: transparent; color: var(--muted); font-size: 13px; cursor: pointer; }.filter-options button:hover, .filter-options button.active { border-color: currentColor; color: var(--emerald); }
.filter-group, .year-field { --ms-bg: #fff; --ms-border-color: #111713; --ms-dropdown-bg: #fff; --ms-dropdown-border-color: #111713; --ms-option-color-pointed: #111713; --ms-option-bg-pointed: #eef5f1; --ms-option-color-selected: #fff; --ms-option-bg-selected: #008f5a; --ms-font-size: 13px; --ms-radius: 0px; --ms-ring-color: rgba(0,143,90,.3); }
.year-field :deep(.multiselect) { min-height: 44px; color: var(--ink); }
.feed-heading { display: flex; align-items: end; justify-content: space-between; gap: 24px; padding-bottom: 15px; border-bottom: 4px solid var(--ink); }.feed-tabs { display: flex; gap: 24px; }.feed-tabs button { padding: 0 0 5px; border: 0; border-bottom: 2px solid transparent; background: transparent; color: var(--muted); font-size: 17px; font-weight: 800; cursor: pointer; }.feed-tabs button.active { border-color: var(--emerald); color: var(--ink); }.sort-field { display: flex; gap: 8px; color: var(--muted); font-size: 12px; }.sort-field select { border: 0; background: transparent; color: var(--ink); font-weight: 700; }
.feed-item { display: grid; grid-template-columns: minmax(0, 1fr) 170px; gap: 28px; align-items: center; padding-block: 26px; border-bottom: 1px solid rgba(17,23,19,.25); }.feed-item:hover h3 { color: var(--emerald); text-decoration: underline; text-underline-offset: 4px; }.feed-copy h3 { max-width: 34ch; margin: 0 0 14px; font-size: clamp(20px, 2vw, 28px); font-weight: 850; letter-spacing: -.025em; line-height: 1.15; text-wrap: pretty; }.feed-copy small { color: var(--muted); font-size: 12px; }.feed-image { aspect-ratio: 16 / 10; overflow: hidden; background: #eef2ef; }.feed-image img { width: 100%; height: 100%; object-fit: cover; }.feed-image span { width: 100%; height: 100%; display: grid; place-items: center; color: var(--emerald); font-size: 11px; font-weight: 900; letter-spacing: .1em; }
.load-button { width: 100%; min-height: 50px; margin-top: 28px; border: 1px solid var(--ink); background: var(--paper); font-size: 13px; font-weight: 900; cursor: pointer; }.load-button:hover { background: var(--ink); color: var(--paper); }
.empty-state { padding: 42px 20px; border: 1px solid var(--ink); color: var(--muted); text-align: center; }
.news-sidebar { min-width: 0; }.sidebar-block { padding-block: 24px 28px; border-top: 4px solid var(--ink); }.sidebar-block + .sidebar-block { margin-top: 32px; }.sidebar-heading { display: flex; align-items: baseline; justify-content: space-between; gap: 16px; margin-bottom: 18px; }.sidebar-heading h2 { margin: 0; font-size: 20px; font-weight: 900; letter-spacing: -.025em; }.sidebar-heading small, .sidebar-heading a { color: var(--muted); font-size: 11px; }.sidebar-heading a { color: var(--emerald); font-weight: 800; }.sentiment-block > p { margin: 0 0 24px; color: var(--muted); font-size: 14px; }.sentiment-values { display: flex; align-items: end; justify-content: space-between; gap: 12px; margin-bottom: 12px; font-variant-numeric: tabular-nums; }.sentiment-values strong { color: var(--emerald); font-size: 30px; }.sentiment-values strong small { display: block; color: var(--muted); font-size: 10px; }.sentiment-values > span { color: var(--muted); font-size: 12px; }.sentiment-bar { height: 6px; display: grid; grid-template-columns: 58fr 28fr 14fr; }.sentiment-bar i:nth-child(1) { background: var(--emerald); }.sentiment-bar i:nth-child(2) { background: #8b958e; }.sentiment-bar i:nth-child(3) { background: #c95757; }
.ranked-list { margin: 0; padding: 0; list-style: none; counter-reset: rank; }.ranked-list li { counter-increment: rank; display: grid; grid-template-columns: 28px 1fr; gap: 12px; padding-block: 14px; border-bottom: 1px solid rgba(17,23,19,.2); }.ranked-list li::before { content: counter(rank, decimal-leading-zero); color: var(--emerald); font-size: 11px; font-weight: 900; }.ranked-list a { font-size: 14px; font-weight: 700; line-height: 1.45; }.ranked-list a:hover, .watch-list a:hover { color: var(--emerald); }
.watch-list { display: grid; }.watch-list a { display: grid; grid-template-columns: 48px 1fr; gap: 10px; padding-block: 13px; border-bottom: 1px solid rgba(17,23,19,.2); }.watch-list strong { color: var(--emerald); font-size: 12px; }.watch-list span { font-size: 13px; line-height: 1.45; }.ticker-links { display: flex; flex-wrap: wrap; gap: 8px; }.ticker-links a { padding: 7px 10px; border: 1px solid var(--ink); font-size: 11px; font-weight: 900; }.ticker-links a:hover { background: var(--ink); color: var(--paper); }
.site-footer { padding: 34px 0; border-top: 1px solid var(--ink); background: var(--paper); }
.footer-grid { display: grid; grid-template-columns: 1fr auto auto; align-items: end; gap: 48px; }
.footer-wordmark { margin-bottom: 4px; font-size: 20px; font-weight: 900; letter-spacing: -.03em; }
.site-footer p { margin: 0; font-size: 12px; }
.site-footer nav { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px 24px; }
.site-footer nav a { font-size: 12px; font-weight: 700; }
.copyright { white-space: nowrap; }

@media (max-width: 1100px) { .masthead { grid-template-columns: 210px minmax(0, 1fr) auto; gap: 18px; }.corporate-nav { gap: 16px; }.corporate-nav a { font-size: 12px; }.footer-grid { grid-template-columns: 1fr auto; }.copyright { grid-column: 1 / -1; }.featured-grid { grid-template-columns: 1fr; }.featured-story.lead-story { border-right: 0; border-bottom: 1px solid var(--ink); padding-right: 0; }.featured-side-grid .featured-story { padding: 24px 20px 28px 0; }.featured-side-grid .featured-story:nth-child(2n) { border-left: 0; padding-left: 20px; }.featured-side-grid .featured-story:nth-child(n + 3) { border-bottom: 0; }.content-layout { grid-template-columns: 1fr; }.news-sidebar { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; }.sidebar-block + .sidebar-block { margin-top: 0; } }
@media (max-width: 820px) { .shell { width: min(100% - 32px, 1440px); }.masthead { min-height: 64px; grid-template-columns: 1fr auto; }.corporate-nav, .login-link, .section-nav-wrap { display: none; }.header-actions { gap: 12px; }.menu-toggle { display: inline-block; }.mobile-menu { display: grid; grid-template-columns: 1fr 1fr; border-top: 1px solid var(--ink); }.mobile-menu a, .mobile-menu button { min-height: 50px; display: flex; align-items: center; padding: 0 16px; border: 0; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); background: var(--paper); color: var(--ink); font: inherit; font-size: 13px; font-weight: 800; text-align: left; }.mobile-menu a[aria-current='page'] { color: var(--emerald); }.footer-grid { grid-template-columns: 1fr; align-items: start; gap: 26px; }.site-footer nav { justify-content: start; }.copyright { grid-column: auto; } }
@media (max-width: 680px) { .shell { width: min(100% - 24px, 1440px); }.wordmark span { font-size: 23px; }.subscribe-button { min-height: 36px; padding-inline: 12px; font-size: 10px; }.news-hero { width: 100%; grid-template-columns: 1fr; gap: 30px; padding-block: 58px 66px; border-inline: 0; }.news-hero h1 { font-size: clamp(42px, 13vw, 60px); }.featured-grid { grid-template-columns: 1fr; }.featured-side-grid { grid-template-columns: 1fr; }.featured-story, .featured-story.lead-story, .featured-side-grid .featured-story { display: block; padding: 0 0 28px; margin-bottom: 28px; border: 0; border-bottom: 1px solid var(--ink); }.featured-side-grid .featured-story:nth-child(n + 3), .featured-side-grid .featured-story:nth-child(2n) { padding: 0 0 28px; border: 0; border-bottom: 1px solid var(--ink); }.featured-story:last-child { margin-bottom: 0; }.story-copy { padding-top: 18px; }.search-row { grid-template-columns: 1fr; }.reset-button { width: 100%; }.filter-row { grid-template-columns: 1fr; }.feed-heading { align-items: start; flex-direction: column; }.feed-tabs { width: 100%; gap: 18px; overflow-x: auto; }.feed-tabs button { flex: none; font-size: 15px; }.feed-item { grid-template-columns: minmax(0, 1fr) 96px; gap: 16px; }.feed-copy h3 { font-size: 19px; }.news-sidebar { grid-template-columns: 1fr; } }
@media (prefers-reduced-motion: reduce) { .news-page * { scroll-behavior: auto !important; transition-duration: .01ms !important; } }
:global(html[data-theme='dark']) { background:#111613; }
:global(html[data-theme='dark'] body) { background:#111613 !important; }
:global(html[data-theme='dark']) .news-page { --ink:#e8eee9; --paper:#111613; --muted:#a6b2aa; --emerald:#25a873; color-scheme:dark; -webkit-font-smoothing:antialiased; text-rendering:optimizeLegibility; }
:global(html[data-theme='dark']) .story-image,
:global(html[data-theme='dark']) .feed-image { background:#1b2520; }
:global(html[data-theme='dark']) .feed-item { border-bottom-color:rgba(232,238,233,.22); }
:global(html[data-theme='dark']) .ranked-list li,
:global(html[data-theme='dark']) .watch-list a { border-bottom-color:rgba(232,238,233,.2); }
:global(html[data-theme='dark']) .filter-group,
:global(html[data-theme='dark']) .year-field { --ms-bg:#111613; --ms-border-color:#e8eee9; --ms-dropdown-bg:#111613; --ms-dropdown-border-color:#e8eee9; --ms-option-color-pointed:#e8eee9; --ms-option-bg-pointed:#1b2520; --ms-option-color-selected:#111613; }
:global(html[data-theme='dark']) .news-page .search-field input,
:global(html[data-theme='dark']) .news-page .sort-field select,
:global(html[data-theme='dark']) .news-page .year-field :deep(.multiselect) {
  background:#18211d;
  color:var(--ink);
}
:global(html[data-theme='dark']) .news-page .search-field input::placeholder {
  color:#8f9d94;
}
:global(html[data-theme='dark']) .news-page .year-field :deep(.multiselect__single),
:global(html[data-theme='dark']) .news-page .year-field :deep(.multiselect__input),
:global(html[data-theme='dark']) .news-page .year-field :deep(.multiselect__content-wrapper) {
  background:#18211d;
  color:var(--ink);
}
:global(html[data-theme='dark']) .news-page .year-field :deep(.multiselect__option--highlight) {
  background:#23352b;
  color:var(--ink);
}
</style>
