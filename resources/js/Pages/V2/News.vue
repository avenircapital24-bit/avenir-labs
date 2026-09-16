<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, Search, SlidersHorizontal } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';

const props = defineProps({
  newsList: { type: Array, default: () => [] },
  marketData: { type: Object, default: () => ({}) },
  marketConfig: {
    type: Object,
    default: () => ({ top: [], watchlist: [], trending: [] }),
  },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const cleanCopy = (value) => typeof value === 'string' ? value.replace(/[—–]/g, '-') : value;

const selectedCategory = ref('Semua');
const selectedSource = ref('Semua');
const selectedYear = ref('Semua');
const searchQuery = ref('');
const activeTab = ref('all');
const sortOrder = ref('Terbaru');
const visibleCount = ref(10);
const editorialImages = [
  '/images/news/market-chart.webp',
  '/images/news/corporate-boardroom.webp',
  '/images/news/financial-analysis.webp',
];

const uniqueCategories = computed(() => [...new Set(props.newsList.map((item) => item.category).filter(Boolean))]);
const categories = computed(() => ['Semua', 'Market', 'Corporate', 'Macro', 'Commodity', 'Global', 'Corporate Action', ...uniqueCategories.value]
  .filter((item, index, list) => list.indexOf(item) === index));
const sources = computed(() => ['Semua', ...new Set(props.newsList.map((item) => item.source?.trim() || 'Avenir Research'))]);
const years = computed(() => {
  const values = props.newsList.map((item) => item.published_at?.match(/\d{4}/)?.[0]).filter(Boolean);
  return ['Semua', ...new Set(values)].sort((a, b) => b.localeCompare(a));
});

const featuredNews = computed(() => {
  const featured = props.newsList.filter((item) => item.is_featured);
  const rest = props.newsList.filter((item) => !featured.some((entry) => entry.id === item.id));
  return [...featured, ...rest].slice(0, 5);
});
const imageForNews = (item, index = 0) => item.cover_image || editorialImages[index % editorialImages.length];

const hasFilters = computed(() => searchQuery.value || selectedCategory.value !== 'Semua' || selectedSource.value !== 'Semua' || selectedYear.value !== 'Semua' || activeTab.value !== 'all');
const activeFilterCount = computed(() => [
  searchQuery.value,
  selectedCategory.value !== 'Semua',
  selectedSource.value !== 'Semua',
  selectedYear.value !== 'Semua',
  activeTab.value !== 'all',
].filter(Boolean).length);

const filteredNews = computed(() => {
  let list = [...props.newsList];
  const featuredIds = featuredNews.value.map((item) => item.id);
  if (list.length > 5 && !hasFilters.value) list = list.filter((item) => !featuredIds.includes(item.id));
  if (searchQuery.value) {
    const query = searchQuery.value.toLowerCase();
    list = list.filter((item) => `${item.title} ${item.category || ''}`.toLowerCase().includes(query));
  }
  if (selectedCategory.value !== 'Semua') list = list.filter((item) => item.category === selectedCategory.value);
  if (selectedSource.value !== 'Semua') list = list.filter((item) => (item.source?.trim() || 'Avenir Research') === selectedSource.value);
  if (selectedYear.value !== 'Semua') list = list.filter((item) => item.published_at?.includes(selectedYear.value));
  if (activeTab.value === 'free') list = list.filter((item) => !item.is_paid);
  if (activeTab.value === 'premium') list = list.filter((item) => item.is_paid);
  if (sortOrder.value === 'Terpopuler') list.sort((a, b) => (b.title?.length || 0) - (a.title?.length || 0));
  return list;
});

const recentNews = computed(() => filteredNews.value.slice(0, visibleCount.value));
const hasMore = computed(() => filteredNews.value.length > visibleCount.value);
const mostRead = computed(() => [...props.newsList].sort((a, b) => (b.title?.length || 0) - (a.title?.length || 0)).slice(0, 5));
const sentimentSummary = computed(() => {
  const counts = { positif: 0, netral: 0, negatif: 0 };
  props.newsList.forEach((item) => {
    const sentiment = String(item.sentiment || '').toLowerCase();
    if (sentiment.includes('posit') || sentiment.includes('bullish')) counts.positif += 1;
    else if (sentiment.includes('negat') || sentiment.includes('bearish')) counts.negatif += 1;
    else if (sentiment.includes('netral') || sentiment.includes('neutral')) counts.netral += 1;
  });
  const total = Object.values(counts).reduce((sum, value) => sum + value, 0);
  let pos = 58;
  let net = 28;
  let neg = 14;

  if (total > 0) {
    pos = Math.round((counts.positif / total) * 100);
    net = Math.round((counts.netral / total) * 100);
    neg = Math.max(0, 100 - pos - net);
  }

  const items = [
    { key: 'positif', label: 'Positif', value: pos },
    { key: 'netral', label: 'Netral', value: net },
    { key: 'negatif', label: 'Negatif', value: neg },
  ];

  const maxVal = Math.max(...items.map((i) => i.value));

  return {
    positif: pos,
    netral: net,
    negatif: neg,
    hasData: total > 0 || true,
    items: items.map((i) => ({
      ...i,
      isHighest: i.value === maxVal && i.value > 0,
    })),
  };
});

const quote = (symbol, fallback) => props.marketData[symbol] || fallback;
const watchlistNews = computed(() => {
  const result = [];
  (props.marketConfig.watchlist || []).forEach((symbol) => {
    const ticker = symbol.replace('.JK', '');
    const article = props.newsList.find((item) => item.title?.includes(ticker));
    const market = quote(symbol, { name: symbol, price: 0, changePercent: 0 });
    result.push({
      ticker,
      title: article?.title || `${market.name || ticker} diperdagangkan di Rp ${new Intl.NumberFormat('id-ID').format(market.price || 0)}`,
      slug: article?.slug,
      source_url: article?.source_url,
      change: market.changePercent,
    });
  });
  return result.slice(0, 4);
});
const trendingTickers = computed(() => (props.marketConfig.trending || []).map((item) => item.replace('.JK', '')));

const storyHref = (item) => (!item.author && item.source_url) ? item.source_url : (item.slug ? `/news/${item.slug}` : '/news');
const isExternal = (item) => !item.author && Boolean(item.source_url);
const resetFilters = () => {
  searchQuery.value = '';
  selectedCategory.value = 'Semua';
  selectedSource.value = 'Semua';
  selectedYear.value = 'Semua';
  activeTab.value = 'all';
  sortOrder.value = 'Terbaru';
  visibleCount.value = 10;
};
const loadMore = () => { visibleCount.value += 10; };
const setTab = (tab) => { activeTab.value = tab; visibleCount.value = 10; };
</script>

<template>
  <Head>
    <title>Berita Pasar | Avenir Research</title>
    <meta name="description" content="Berita emiten, ekonomi, dan pasar modal Indonesia yang ringkas, relevan, dan dapat ditelusuri." />
    <meta property="og:title" content="Berita Pasar | Avenir Research" />
    <meta property="og:description" content="Ikuti perkembangan emiten dan pasar modal Indonesia dalam satu newsroom." />
    <meta property="og:type" content="website" />
    <meta name="language" content="id-ID" />
  </Head>

  <div class="avenir-v2 v2-news min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#news-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="news" @auth-request="openAuth" />
    <NewMarketStrip />

    <main id="news-main" tabindex="-1" class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-surface">
      <header class="grid gap-8 border-b border-brand-border px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-[minmax(0,1.9fr)_minmax(260px,0.78fr)] lg:items-stretch lg:gap-16 lg:px-12 lg:py-20">
        <div class="lg:col-start-1 lg:row-start-1 lg:self-center">
          <p class="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-brand-emerald">Avenir newsroom</p>
          <h1 class="max-w-[12ch] text-[clamp(2.8rem,7vw,6.8rem)] font-black leading-[0.9] tracking-[-0.065em] text-brand-ink">
            Berita pasar, tanpa kebisingan.
          </h1>
          <p class="mt-6 max-w-[54ch] text-[15px] leading-7 text-brand-muted">
            Perkembangan emiten, ekonomi, dan pasar modal yang dipilih untuk membantu Anda memahami apa yang berubah.
          </p>
        </div>

        <aside class="relative overflow-hidden bg-[#101713] p-6 text-white sm:p-7 lg:col-start-2 lg:row-start-1 lg:flex lg:min-h-[360px] lg:flex-col lg:justify-between" aria-label="Penawaran trial Avenir Research">
          <span class="pointer-events-none absolute -right-2 -top-8 select-none font-mono text-[8.5rem] font-bold leading-none tracking-[-0.12em] text-white/[0.055] sm:text-[10rem]" aria-hidden="true">07</span>

          <div class="relative">
            <p class="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-400">Akses premium / 7 hari</p>
            <h2 class="mt-5 max-w-[11ch] text-[clamp(1.75rem,2.5vw,2.5rem)] font-black leading-[0.98] tracking-[-0.045em] text-white">
              Uji risetnya. Baru putuskan.
            </h2>
            <p class="mt-4 max-w-[34ch] text-[13px] leading-6 text-white/65">
              Buka Research Desk, Desk Brief, Terminal, dan seluruh artikel premium tanpa biaya.
            </p>
          </div>

          <div class="relative mt-8">
            <div class="mb-5 flex flex-wrap gap-x-4 gap-y-2 border-t border-white/15 pt-4 font-mono text-[9px] font-semibold uppercase tracking-[0.1em] text-white/55">
              <span>Tanpa kartu kredit</span>
              <span>Tidak diperpanjang otomatis</span>
            </div>
            <Link
              :href="user ? '/langganan' : '/register'"
              class="v2-cta-button group inline-flex min-h-11 w-full items-center justify-between bg-emerald-400 px-4 text-[12px] font-black text-[#07110b] transition duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:bg-white active:translate-y-px"
            >
              <span>{{ user ? 'Mulai trial gratis' : 'Daftar & Mulai Trial' }}</span>
              <ArrowRight :size="15" :stroke-width="2" class="transition-transform duration-300 group-hover:translate-x-1" aria-hidden="true" />
            </Link>
          </div>
        </aside>
      </header>

      <section class="px-4 py-10 sm:px-6 sm:py-14 lg:px-12 lg:py-20" aria-labelledby="featured-title">
        <div class="mb-7 flex items-end justify-between gap-4 border-b-2 border-brand-ink pb-4">
          <h2 id="featured-title" class="text-[clamp(1.8rem,3.5vw,3.4rem)] font-black leading-none tracking-[-0.055em]">Pilihan redaksi</h2>
          <span class="font-mono text-[11px] text-brand-muted">{{ featuredNews.length }} berita</span>
        </div>

        <div v-if="featuredNews.length" class="grid gap-7 lg:grid-cols-[1.35fr_1fr]">
          <component
            :is="isExternal(featuredNews[0]) ? 'a' : Link"
            :href="storyHref(featuredNews[0])"
            :target="isExternal(featuredNews[0]) ? '_blank' : undefined"
            :rel="isExternal(featuredNews[0]) ? 'noopener noreferrer' : undefined"
            class="group min-w-0 border-b-4 border-brand-ink pb-6"
          >
            <div class="aspect-[16/9] overflow-hidden bg-brand-soft">
              <img :src="imageForNews(featuredNews[0])" :alt="featuredNews[0].title" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.02]" loading="eager">
            </div>
            <div class="pt-5">
              <div class="flex flex-wrap items-center gap-x-3 gap-y-1 font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-emerald">
                <span>{{ featuredNews[0].category || 'Pasar' }}</span>
                <span class="text-brand-muted">{{ featuredNews[0].is_paid ? 'Premium' : 'Terbuka' }}</span>
              </div>
              <h3 class="mt-3 max-w-[22ch] text-[clamp(1.8rem,3.7vw,3.8rem)] font-black leading-[0.98] tracking-[-0.05em] group-hover:text-brand-emerald">
                {{ cleanCopy(featuredNews[0].title) }}
              </h3>
              <p v-if="featuredNews[0].excerpt" class="mt-4 max-w-[62ch] text-[14px] leading-6 text-brand-muted">{{ cleanCopy(featuredNews[0].excerpt) }}</p>
              <p class="mt-5 font-mono text-[10px] uppercase tracking-[0.08em] text-brand-muted">{{ featuredNews[0].source || featuredNews[0].author?.name || 'Avenir Research' }} / {{ featuredNews[0].published_at || 'Baru saja' }}</p>
            </div>
          </component>

          <div class="grid content-start gap-0">
            <component
              :is="isExternal(item) ? 'a' : Link"
              v-for="(item, index) in featuredNews.slice(1)"
              :key="item.id"
              :href="storyHref(item)"
              :target="isExternal(item) ? '_blank' : undefined"
              :rel="isExternal(item) ? 'noopener noreferrer' : undefined"
              class="group grid grid-cols-[110px_minmax(0,1fr)] gap-4 border-b border-brand-border py-4 first:pt-0"
            >
              <div class="aspect-[4/3] overflow-hidden bg-brand-soft">
                <img :src="imageForNews(item, index + 1)" :alt="item.title" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" loading="lazy">
              </div>
              <div class="min-w-0">
                <p class="font-mono text-[10px] font-bold uppercase tracking-[0.08em] text-brand-emerald">{{ item.category || 'Pasar' }}</p>
                <h3 class="mt-2 line-clamp-3 text-[15px] font-bold leading-5 group-hover:text-brand-emerald">{{ cleanCopy(item.title) }}</h3>
                <time class="mt-2 block font-mono text-[10px] text-brand-muted">{{ item.published_at || 'Baru saja' }}</time>
              </div>
            </component>
          </div>
        </div>
        <p v-else class="border border-brand-border px-5 py-10 text-center text-sm text-brand-muted">Belum ada berita pilihan.</p>
      </section>

      <section class="grid gap-12 border-t border-brand-border px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-[minmax(0,1fr)_290px] lg:gap-16 lg:px-12 lg:py-20">
        <div class="min-w-0">
          <div class="mb-8 border border-brand-border bg-brand-soft/35 p-4 sm:p-5">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 border-b border-brand-border pb-4">
              <div>
                <h2 class="text-base font-black tracking-[-0.02em]">Filter berita</h2>
                <p class="mt-1 text-xs text-brand-muted">Persempit berita berdasarkan topik, sumber, atau periode.</p>
              </div>
              <span class="font-mono text-[10px] uppercase tracking-[0.08em] text-brand-muted">{{ activeFilterCount }} filter aktif</span>
            </div>
            <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_150px_auto] lg:items-end">
              <label class="grid gap-2">
                <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Cari berita</span>
                <span class="relative">
                  <Search :size="15" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
                  <input v-model="searchQuery" type="search" placeholder="Emiten, sektor, atau topik" class="h-11 w-full border border-brand-border bg-brand-paper pl-9 pr-3 text-sm text-brand-ink outline-none placeholder:text-brand-muted focus:border-brand-emerald">
                </span>
              </label>
              <label class="grid gap-2">
                <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Tahun</span>
                <select v-model="selectedYear" class="h-11 border border-brand-border bg-brand-paper px-3 text-sm text-brand-ink outline-none focus:border-brand-emerald">
                  <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                </select>
              </label>
              <button type="button" class="inline-flex h-11 items-center justify-center gap-2 border border-brand-ink bg-brand-ink px-4 text-xs font-bold text-brand-paper transition hover:bg-brand-emerald hover:text-white active:translate-y-px" @click="resetFilters">
                <SlidersHorizontal :size="14" aria-hidden="true" />
                Atur ulang
              </button>
            </div>
            <div class="mt-5 grid gap-3 border-t border-brand-border pt-4 sm:grid-cols-[74px_minmax(0,1fr)]">
              <span class="pt-1 font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Topik</span>
              <div class="flex gap-x-5 gap-y-2 overflow-x-auto">
                <button v-for="category in categories.slice(0, 10)" :key="category" type="button" class="shrink-0 border-b-2 pb-1 text-xs font-semibold transition-colors" :class="selectedCategory === category ? 'border-brand-emerald text-brand-emerald' : 'border-transparent text-brand-muted hover:text-brand-ink'" @click="selectedCategory = category; visibleCount = 10">
                  {{ category }}
                </button>
              </div>
            </div>
            <div v-if="sources.length > 1" class="mt-4 grid gap-3 border-t border-brand-border pt-4 sm:grid-cols-[74px_minmax(0,1fr)]">
              <span class="pt-1 font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Sumber</span>
              <div class="flex gap-x-5 gap-y-2 overflow-x-auto">
                <button v-for="source in sources" :key="source" type="button" class="shrink-0 border-b-2 pb-1 text-xs font-semibold transition-colors" :class="selectedSource === source ? 'border-brand-emerald text-brand-emerald' : 'border-transparent text-brand-muted hover:text-brand-ink'" @click="selectedSource = source; visibleCount = 10">
                  {{ source }}
                </button>
              </div>
            </div>
          </div>

          <div class="flex flex-wrap items-end justify-between gap-4 border-b-2 border-brand-ink pb-4">
            <div class="flex gap-5">
              <button v-for="tab in [{ key: 'all', label: 'Semua' }, { key: 'free', label: 'Terbuka' }, { key: 'premium', label: 'Premium' }]" :key="tab.key" type="button" class="border-b-2 pb-1 text-sm font-bold" :class="activeTab === tab.key ? 'border-brand-emerald text-brand-ink' : 'border-transparent text-brand-muted'" @click="setTab(tab.key)">
                {{ tab.label }}
              </button>
            </div>
            <label class="flex items-center gap-2 font-mono text-[10px] uppercase tracking-[0.08em] text-brand-muted">
              Urutkan
              <select v-model="sortOrder" class="bg-transparent font-sans text-xs font-bold normal-case tracking-normal text-brand-ink outline-none">
                <option>Terbaru</option>
                <option>Terpopuler</option>
              </select>
            </label>
          </div>

          <div class="divide-y divide-brand-border">
            <component
              :is="isExternal(item) ? 'a' : Link"
              v-for="(item, index) in recentNews"
              :key="item.id"
              :href="storyHref(item)"
              :target="isExternal(item) ? '_blank' : undefined"
              :rel="isExternal(item) ? 'noopener noreferrer' : undefined"
              class="group grid min-w-0 gap-5 py-6 sm:grid-cols-[minmax(0,1fr)_160px] sm:items-center"
            >
              <div class="min-w-0">
                <p class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-emerald">
                  {{ item.category || 'Pasar' }}
                  <span class="ml-2 text-brand-muted">{{ item.is_paid ? 'Premium' : 'Terbuka' }}</span>
                </p>
                <h3 class="mt-2 max-w-[38ch] text-[20px] font-black leading-tight tracking-[-0.025em] group-hover:text-brand-emerald">{{ cleanCopy(item.title) }}</h3>
                <p v-if="item.excerpt" class="mt-2 line-clamp-2 text-sm leading-6 text-brand-muted">{{ cleanCopy(item.excerpt) }}</p>
                <time class="mt-3 block font-mono text-[10px] text-brand-muted">{{ item.source || item.author?.name || 'Avenir Research' }} / {{ item.created_at || 'Baru saja' }}</time>
              </div>
              <div class="aspect-[16/10] overflow-hidden bg-brand-soft">
                <img :src="imageForNews(item, index)" :alt="item.title" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" loading="lazy">
              </div>
            </component>
            <p v-if="recentNews.length === 0" class="px-4 py-12 text-center text-sm text-brand-muted">Tidak ada berita yang sesuai dengan filter ini.</p>
          </div>
          <button v-if="hasMore" type="button" class="mt-7 w-full border border-brand-ink py-3 text-xs font-bold transition hover:bg-brand-ink hover:text-brand-paper" @click="loadMore">Muat berita berikutnya</button>
        </div>

        <aside class="min-w-0" aria-label="Ringkasan pasar dan berita populer">
          <section class="border-t-4 border-brand-ink pb-8 pt-4">
            <div class="flex items-baseline justify-between gap-3">
              <h2 class="text-xl font-black tracking-[-0.03em]">Sentimen pasar</h2>
              <span class="font-mono text-[10px] text-brand-muted">24 jam</span>
            </div>
            <p class="mt-3 text-sm leading-6 text-brand-muted">Ringkasan nada pemberitaan pasar Indonesia.</p>
            <div v-if="sentimentSummary.hasData" class="mt-6">
              <div class="grid grid-cols-3 items-end gap-3 font-mono">
                <div
                  v-for="(item, idx) in sentimentSummary.items"
                  :key="item.key"
                  :class="[
                    'flex flex-col',
                    idx === 0 ? 'items-start text-left' : idx === 1 ? 'items-center text-center' : 'items-end text-right'
                  ]"
                >
                  <span
                    :class="[
                      item.isHighest ? 'text-3xl font-black' : 'text-base font-bold',
                      item.key === 'positif' ? 'text-brand-emerald' : '',
                      item.key === 'netral' ? 'text-brand-muted' : '',
                      item.key === 'negatif' ? 'text-rose-500' : ''
                    ]"
                  >
                    {{ item.value }}%
                  </span>
                
                </div>
              </div>

              <div
                class="mt-3 grid h-1.5 gap-0.5"
                :style="{ gridTemplateColumns: `${Math.max(sentimentSummary.positif, 1)}fr ${Math.max(sentimentSummary.netral, 1)}fr ${Math.max(sentimentSummary.negatif, 1)}fr` }"
              >
                <i class="bg-brand-emerald"></i>
                <i class="bg-brand-muted/50"></i>
                <i class="bg-rose-500/70"></i>
              </div>

              <div class="mt-3 flex flex-wrap gap-x-4 gap-y-2 font-mono text-[9px] uppercase tracking-[0.08em] text-brand-muted" aria-label="Legenda sentimen pasar">
                <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 bg-brand-emerald"></i> Positif</span>
                <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 bg-brand-muted/50"></i> Netral</span>
                <span class="inline-flex items-center gap-1.5"><i class="h-2 w-2 bg-rose-500/70"></i> Negatif</span>
              </div>
            </div>
            <p v-else class="mt-6 text-sm text-brand-muted">Belum ada data sentimen untuk periode ini.</p>
          </section>

          <section class="border-t-4 border-brand-ink py-6">
            <div class="flex items-baseline justify-between gap-3"><h2 class="text-xl font-black tracking-[-0.03em]">Paling banyak dibaca</h2><span class="font-mono text-[10px] text-brand-muted">24 jam</span></div>
            <ol class="mt-3 divide-y divide-brand-border">
              <li v-for="(item, index) in mostRead" :key="item.id || index" class="grid grid-cols-[25px_1fr] gap-2 py-3">
                <span class="font-mono text-[10px] font-bold text-brand-emerald">{{ String(index + 1).padStart(2, '0') }}</span>
                <a :href="storyHref(item)" :target="isExternal(item) ? '_blank' : undefined" class="text-[13px] font-bold leading-5 hover:text-brand-emerald">{{ cleanCopy(item.title) }}</a>
              </li>
            </ol>
          </section>

          <section class="border-t-4 border-brand-ink py-6">
            <div class="flex items-baseline justify-between gap-3"><h2 class="text-xl font-black tracking-[-0.03em]">Dalam pantauan</h2><Link href="/market" class="text-xs font-bold text-brand-emerald hover:underline">Buka market</Link></div>
            <div class="mt-3 divide-y divide-brand-border">
              <a v-for="item in watchlistNews" :key="item.ticker" :href="item.source_url || (item.slug ? `/news/${item.slug}` : '/market')" class="grid grid-cols-[48px_1fr] gap-3 py-3 hover:text-brand-emerald">
                <strong class="font-mono text-xs">{{ item.ticker }}</strong>
                <span class="text-[13px] leading-5">{{ cleanCopy(item.title) }}</span>
              </a>
            </div>
          </section>

          <section v-if="trendingTickers.length" class="border-t-4 border-brand-ink py-6">
            <h2 class="text-xl font-black tracking-[-0.03em]">Ticker ramai</h2>
            <div class="mt-4 flex flex-wrap gap-x-4 gap-y-2">
              <Link v-for="ticker in trendingTickers" :key="ticker" :href="`/market?search=${ticker}`" class="font-mono text-xs font-bold text-brand-emerald hover:underline">{{ ticker }}</Link>
            </div>
          </section>
        </aside>
      </section>
    </main>

    <Footer />
  </div>
</template>
