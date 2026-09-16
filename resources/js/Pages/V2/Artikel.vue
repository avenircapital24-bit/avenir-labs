<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, Clock3, Search, SlidersHorizontal } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';

const props = defineProps({
  articles: { type: Array, default: () => [] },
  editorPicks: { type: Array, default: () => [] },
  trendingArticles: { type: Array, default: () => [] },
  populerTopics: { type: Array, default: () => [] },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const selectedCategory = ref('Semua');
const searchQuery = ref('');
const sortOrder = ref('Terbaru');
const visibleCount = ref(8);
const editorialImages = [
  '/images/news/financial-analysis.webp',
  '/images/news/market-chart.webp',
  '/images/news/corporate-boardroom.webp',
];

const splitTopics = (value) => String(value || '')
  .split(/\s*[·|,;/]\s*/)
  .map((topic) => topic.trim().replace(/\s+/g, ' '))
  .filter(Boolean);
const topicsForArticle = (article) => splitTopics(article.category);
const categories = computed(() => [
  'Semua',
  ...new Set(props.articles.flatMap(topicsForArticle)),
]);
const popularTopics = computed(() => {
  const counts = new Map();
  props.articles.forEach((article) => {
    topicsForArticle(article).forEach((topic) => {
      counts.set(topic, (counts.get(topic) || 0) + 1);
    });
  });
  return [...counts.entries()]
    .map(([name, count]) => ({ name, count }))
    .sort((first, second) => second.count - first.count || first.name.localeCompare(second.name))
    .slice(0, 10);
});
const activeFilterCount = computed(() => [
  Boolean(searchQuery.value),
  selectedCategory.value !== 'Semua',
  sortOrder.value !== 'Terbaru',
].filter(Boolean).length);

const filteredArticles = computed(() => {
  let list = [...props.articles];
  if (selectedCategory.value !== 'Semua') {
    const selected = selectedCategory.value.toLowerCase();
    list = list.filter((article) => topicsForArticle(article).some((topic) => topic.toLowerCase() === selected));
  }
  if (searchQuery.value) {
    const query = searchQuery.value.toLowerCase();
    list = list.filter((article) => `${article.title || ''} ${article.excerpt || ''}`.toLowerCase().includes(query));
  }
  return list.sort((a, b) => {
    const first = new Date(a.created_at || a.published_at || 0).getTime();
    const second = new Date(b.created_at || b.published_at || 0).getTime();
    return sortOrder.value === 'Terbaru' ? second - first : first - second;
  });
});

const featuredArticle = computed(() => filteredArticles.value[0] ?? null);
const recentArticles = computed(() => filteredArticles.value.slice(1, visibleCount.value + 1));
const hasMore = computed(() => filteredArticles.value.length > visibleCount.value + 1);
const editorialPicks = computed(() => {
  const featuredId = featuredArticle.value?.id;
  const picks = props.editorPicks.filter((article) => article.id !== featuredId);
  const fallback = props.articles.filter((article) => article.id !== featuredId && !picks.some((pick) => pick.id === article.id));
  return [...picks, ...fallback].slice(0, 4);
});
const imageForArticle = (article, index = 0) => article.cover_image || editorialImages[index % editorialImages.length];
const articleHref = (article) => article?.slug ? `/artikel/${article.slug}` : '/artikel';
const getReadTime = (article) => {
  if (article.read_time) return article.read_time;
  const wordCount = `${article.excerpt || article.title || ''}`.trim().split(/\s+/).filter(Boolean).length;
  return Math.max(4, Math.ceil(wordCount / 25));
};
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
  visibleCount.value = 8;
};
const selectCategory = (category) => {
  selectedCategory.value = category;
  visibleCount.value = 8;
};
const loadMore = () => { visibleCount.value += 6; };
</script>

<template>
  <Head>
    <title>Artikel & Insight | Avenir Research</title>
    <meta name="description" content="Artikel, edukasi investasi, dan analisis pasar modal Indonesia dari tim riset Avenir." />
    <meta name="robots" content="index, follow" />
    <link rel="canonical" href="https://researchavenir.com/artikel" />
    <meta property="og:title" content="Artikel & Insight | Avenir Research" />
    <meta property="og:description" content="Analisis, edukasi investasi, dan perspektif pasar dari Avenir Research." />
    <meta property="og:type" content="website" />
    <meta property="og:url" content="https://researchavenir.com/artikel" />
    <meta name="twitter:card" content="summary_large_image" />
  </Head>

  <div class="avenir-v2 min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#article-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="articles" @auth-request="openAuth" />
    <NewMarketStrip />

    <main id="article-main" tabindex="-1" class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-surface">
      <header class="grid gap-8 border-b border-brand-border px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-[minmax(0,1.9fr)_minmax(260px,0.78fr)] lg:items-stretch lg:gap-16 lg:px-12 lg:py-20">
        <div class="lg:col-start-1 lg:row-start-1 lg:self-center">
          <p class="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-brand-emerald">Jurnal Avenir</p>
          <h1 class="mt-3 max-w-[10ch] text-[clamp(2.8rem,7vw,6.8rem)] font-black leading-[0.9] tracking-[-0.065em] text-brand-ink">
            Baca pasar lebih utuh.
          </h1>
          <p class="mt-6 max-w-[54ch] text-[15px] leading-7 text-brand-muted">
            Analisis, edukasi investasi, dan perspektif untuk memberi konteks sebelum Anda mengambil keputusan.
          </p>
        </div>

        <aside class="relative isolate overflow-hidden bg-[#101713] p-6 text-white sm:p-7 lg:col-start-2 lg:row-start-1 lg:flex lg:min-h-[360px] lg:flex-col lg:justify-between" aria-label="Penawaran trial Avenir Research">
          <img src="/images/market-chart.webp" alt="Grafik candlestick pergerakan pasar" class="absolute inset-0 -z-20 h-full w-full object-cover opacity-35" loading="eager">
          <span class="absolute inset-0 -z-10 bg-[linear-gradient(180deg,rgba(8,18,12,0.38)_0%,rgba(8,18,12,0.94)_72%)]" aria-hidden="true"></span>
          <span class="pointer-events-none absolute -right-2 -top-8 select-none font-mono text-[8.5rem] font-bold leading-none tracking-[-0.12em] text-white/[0.08] sm:text-[10rem]" aria-hidden="true">07</span>
          <div class="relative">
            <p class="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-400">Akses premium / 7 hari</p>
            <h2 class="mt-5 max-w-[11ch] text-[clamp(1.75rem,2.5vw,2.5rem)] font-black leading-[0.98] tracking-[-0.045em] text-white">
              Baca yang premium selama 7 hari.
            </h2>
            <p class="mt-4 max-w-[34ch] text-[13px] leading-6 text-white/65">
              Akses seluruh artikel premium, Research Desk, Desk Brief, dan Avenir Terminal tanpa biaya selama masa trial.
            </p>
          </div>
          <div class="relative mt-8">
            <div class="mb-5 flex flex-wrap gap-x-4 gap-y-2 border-t border-white/15 pt-4 font-mono text-[9px] font-semibold uppercase tracking-[0.1em] text-white/55">
              <span>Tanpa kartu kredit</span>
              <span>Tidak diperpanjang otomatis</span>
            </div>
            <Link :href="user ? '/langganan' : '/register'" class="v2-cta-button group inline-flex min-h-11 w-full items-center justify-between bg-emerald-400 px-4 text-[12px] font-black text-[#07110b] transition duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:bg-white active:translate-y-px">
              <span>{{ user ? 'Mulai trial gratis' : 'Daftar & Mulai Trial' }}</span>
              <ArrowRight :size="15" :stroke-width="2" class="transition-transform duration-300 group-hover:translate-x-1" aria-hidden="true" />
            </Link>
          </div>
        </aside>
      </header>

      <section class="px-4 py-10 sm:px-6 sm:py-14 lg:px-12 lg:py-20" aria-labelledby="featured-title">
        <div class="mb-7 flex items-end justify-between gap-4 border-b-2 border-brand-ink pb-4">
          <h2 id="featured-title" class="text-[clamp(1.8rem,3.5vw,3.4rem)] font-black leading-none tracking-[-0.055em]">Bacaan pilihan</h2>
          <span class="font-mono text-[11px] text-brand-muted">{{ filteredArticles.length }} artikel</span>
        </div>

        <div v-if="featuredArticle" class="grid gap-7 lg:grid-cols-[1.35fr_1fr]">
          <Link :href="articleHref(featuredArticle)" class="group min-w-0 border-b-4 border-brand-ink pb-6">
            <div class="aspect-[16/9] overflow-hidden bg-brand-soft">
              <img :src="imageForArticle(featuredArticle)" :alt="featuredArticle.title" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.02]" loading="eager">
            </div>
            <div class="pt-5">
              <div class="flex flex-wrap items-center gap-x-3 gap-y-1 font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-emerald">
                <span>{{ featuredArticle.badge || featuredArticle.category || 'Insight' }}</span>
                <span class="text-brand-muted">{{ getReadTime(featuredArticle) }} menit baca</span>
              </div>
              <h3 class="mt-3 max-w-[23ch] text-[clamp(1.8rem,3.7vw,3.8rem)] font-black leading-[0.98] tracking-[-0.05em] group-hover:text-brand-emerald">{{ featuredArticle.title }}</h3>
              <p v-if="featuredArticle.excerpt" class="mt-4 max-w-[62ch] text-[14px] leading-6 text-brand-muted">{{ featuredArticle.excerpt }}</p>
              <p class="mt-5 font-mono text-[10px] uppercase tracking-[0.08em] text-brand-muted">{{ featuredArticle.author?.name || 'Tim Riset Avenir' }} / {{ formatDate(featuredArticle.published_at || featuredArticle.created_at) }}</p>
            </div>
          </Link>

          <div class="grid content-start gap-0 border-t-4 border-brand-ink">
            <div class="flex items-baseline justify-between gap-4 border-b border-brand-border py-4">
              <h3 class="text-lg font-black tracking-[-0.03em]">Dari meja editor</h3>
              <span class="font-mono text-[10px] text-brand-muted">{{ editorialPicks.length }} pilihan</span>
            </div>
            <Link v-for="(article, index) in editorialPicks" :key="`editor-${article.id}`" :href="articleHref(article)" class="group grid grid-cols-[96px_minmax(0,1fr)] gap-4 border-b border-brand-border py-4">
              <div class="aspect-[4/3] overflow-hidden bg-brand-soft">
                <img :src="imageForArticle(article, index + 1)" :alt="article.title" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" loading="lazy">
              </div>
              <div class="min-w-0">
                <p class="font-mono text-[10px] font-bold uppercase tracking-[0.08em] text-brand-emerald">{{ article.badge || article.category || 'Pilihan editor' }}</p>
                <h3 class="mt-2 line-clamp-3 text-[15px] font-bold leading-5 group-hover:text-brand-emerald">{{ article.title }}</h3>
                <time class="mt-2 block font-mono text-[10px] text-brand-muted">{{ getReadTime(article) }} menit / {{ formatDate(article.published_at || article.created_at) }}</time>
              </div>
            </Link>
            <p v-if="!editorialPicks.length" class="py-5 text-sm text-brand-muted">Pilihan editor akan segera tersedia.</p>
          </div>
        </div>
        <p v-else class="border border-brand-border px-5 py-10 text-center text-sm text-brand-muted">Belum ada artikel yang tersedia.</p>
      </section>

      <section class="grid gap-12 border-t border-brand-border px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-[minmax(0,1fr)_290px] lg:gap-16 lg:px-12 lg:py-20">
        <div class="min-w-0">
          <div class="mb-8 border border-brand-border bg-brand-soft/35 p-4 sm:p-5">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 border-b border-brand-border pb-4">
              <div>
                <h2 class="text-base font-black tracking-[-0.02em]">Temukan artikel</h2>
                <p class="mt-1 text-xs text-brand-muted">Cari berdasarkan tema atau kata kunci yang sedang Anda pelajari.</p>
              </div>
              <span class="font-mono text-[10px] uppercase tracking-[0.08em] text-brand-muted">{{ activeFilterCount }} filter aktif</span>
            </div>
            <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_150px_auto] lg:items-end">
              <label class="grid gap-2">
                <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Cari artikel</span>
                <span class="relative">
                  <Search :size="15" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
                  <input v-model="searchQuery" type="search" placeholder="Topik, emiten, atau konsep" class="h-11 w-full border border-brand-border bg-brand-paper pl-9 pr-3 text-sm text-brand-ink outline-none placeholder:text-brand-muted focus:border-brand-emerald">
                </span>
              </label>
              <label class="grid gap-2">
                <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Urutkan</span>
                <select v-model="sortOrder" class="h-11 border border-brand-border bg-brand-paper px-3 text-sm text-brand-ink outline-none focus:border-brand-emerald">
                  <option>Terbaru</option>
                  <option>Terlama</option>
                </select>
              </label>
              <button type="button" class="inline-flex h-11 items-center justify-center gap-2 border border-brand-ink bg-brand-ink px-4 text-xs font-bold text-brand-paper transition hover:bg-brand-emerald hover:text-white active:translate-y-px" @click="resetFilters">
                <SlidersHorizontal :size="14" aria-hidden="true" />
                Atur ulang
              </button>
            </div>
            <div class="mt-5 grid gap-3 border-t border-brand-border pt-4 sm:grid-cols-[74px_minmax(0,1fr)]">
              <span class="pt-1 font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Tema</span>
              <div class="no-scrollbar flex gap-x-5 gap-y-2 overflow-x-auto">
                <button v-for="category in categories" :key="category" type="button" class="shrink-0 border-b-2 pb-1 text-xs font-semibold transition-colors" :class="selectedCategory === category ? 'border-brand-emerald text-brand-emerald' : 'border-transparent text-brand-muted hover:text-brand-ink'" @click="selectCategory(category)">
                  {{ category }}
                </button>
              </div>
            </div>
          </div>

          <div class="flex items-end justify-between gap-4 border-b-2 border-brand-ink pb-4">
            <h2 class="text-[clamp(1.6rem,3vw,2.5rem)] font-black leading-none tracking-[-0.045em]">Artikel terbaru</h2>
            <span class="font-mono text-[10px] text-brand-muted" aria-live="polite">{{ recentArticles.length }} tampil</span>
          </div>

          <div class="divide-y divide-brand-border">
            <Link v-for="(article, index) in recentArticles" :key="article.id" :href="articleHref(article)" class="group grid min-w-0 gap-5 py-6 sm:grid-cols-[minmax(0,1fr)_160px] sm:items-center">
              <div class="min-w-0">
                <p class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-emerald">{{ article.badge || article.category || 'Insight' }}</p>
                <h3 class="mt-2 max-w-[38ch] text-[20px] font-black leading-tight tracking-[-0.025em] group-hover:text-brand-emerald">{{ article.title }}</h3>
                <p v-if="article.excerpt" class="mt-2 line-clamp-2 text-sm leading-6 text-brand-muted">{{ article.excerpt }}</p>
                <time class="mt-3 flex items-center gap-2 font-mono text-[10px] text-brand-muted"><Clock3 :size="12" aria-hidden="true" /> {{ getReadTime(article) }} menit / {{ formatDate(article.published_at || article.created_at) }}</time>
              </div>
              <div class="aspect-[16/10] overflow-hidden bg-brand-soft">
                <img :src="imageForArticle(article, index)" :alt="article.title" class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.03]" loading="lazy">
              </div>
            </Link>
            <p v-if="recentArticles.length === 0" class="px-4 py-12 text-center text-sm text-brand-muted">Tidak ada artikel yang sesuai dengan filter ini.</p>
          </div>
          <button v-if="hasMore" type="button" class="mt-7 w-full border border-brand-ink py-3 text-xs font-bold transition hover:bg-brand-ink hover:text-brand-paper active:translate-y-px" @click="loadMore">Muat artikel berikutnya</button>
        </div>

        <aside class="min-w-0 lg:sticky lg:top-24 lg:self-start" aria-label="Artikel populer dan akses premium">
          <section class="border-t-4 border-brand-ink pb-8 pt-4">
            <div class="flex items-baseline justify-between gap-3">
              <h2 class="text-xl font-black tracking-[-0.03em]">Sedang dibaca</h2>
              <BookOpen :size="16" class="text-brand-emerald" aria-hidden="true" />
            </div>
            <ol class="mt-3 divide-y divide-brand-border">
              <li v-for="(article, index) in trendingArticles.slice(0, 5)" :key="`trending-${article.id}`" class="grid grid-cols-[25px_1fr] gap-2 py-3">
                <span class="font-mono text-[10px] font-bold text-brand-emerald">0{{ index + 1 }}</span>
                <Link :href="articleHref(article)" class="text-[13px] font-bold leading-5 hover:text-brand-emerald">{{ article.title }}</Link>
              </li>
              <li v-if="!trendingArticles.length" class="py-4 text-sm text-brand-muted">Belum ada artikel populer.</li>
            </ol>
          </section>

          <section v-if="popularTopics.length" class="border-t-4 border-brand-ink py-6">
            <h2 class="text-xl font-black tracking-[-0.03em]">Topik populer</h2>
            <div class="mt-4 flex flex-wrap gap-2">
              <button
                v-for="topic in popularTopics"
                :key="topic.name"
                type="button"
                class="inline-flex min-h-9 items-center gap-2 border px-3 font-mono text-[10px] font-bold uppercase tracking-[0.06em] transition-colors active:translate-y-px"
                :class="selectedCategory === topic.name ? 'border-brand-ink bg-brand-ink text-brand-paper' : 'border-brand-border bg-brand-paper text-brand-ink hover:border-brand-emerald hover:text-brand-emerald'"
                :aria-pressed="selectedCategory === topic.name"
                @click="selectCategory(topic.name)"
              >
                <span>{{ topic.name }}</span>
                <span class="border-l border-current/25 pl-2 text-brand-muted">{{ topic.count }}</span>
              </button>
            </div>
          </section>

          <section class="mt-2 border border-brand-border bg-brand-soft/45 p-5">
            <p class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-brand-emerald">Pilih akses</p>
            <h2 class="mt-3 max-w-[13ch] text-2xl font-black leading-[0.98] tracking-[-0.04em] text-brand-ink">Cari paket yang sesuai cara Anda membaca.</h2>
            <p class="mt-3 text-[13px] leading-6 text-brand-muted">Bandingkan durasi, harga, dan akses sebelum mulai berlangganan.</p>
            <Link href="/langganan" class="mt-5 inline-flex min-h-10 w-full items-center justify-between border border-brand-ink bg-brand-ink px-4 text-xs font-black text-brand-paper transition hover:border-brand-emerald hover:bg-brand-emerald hover:text-white active:translate-y-px">
              Bandingkan paket <ArrowRight :size="14" aria-hidden="true" />
            </Link>
          </section>
        </aside>
      </section>
    </main>

    <Footer />
  </div>
</template>
