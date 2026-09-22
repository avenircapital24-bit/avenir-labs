<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
  ArrowLeft,
  ArrowRight,
  Bookmark,
  BookmarkX,
  Building2,
  Calendar,
  Check,
  ChevronDown,
  Clock,
  ExternalLink,
  FileText,
  Filter,
  Grid2X2,
  List,
  LockKeyhole,
  Newspaper,
  RotateCcw,
  Search,
  SlidersHorizontal,
  Sparkles,
  TrendingUp,
  User,
} from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
  researches: { type: Array, default: () => [] },
  articles: { type: Array, default: () => [] },
  news: { type: Array, default: () => [] },
  unlockedTickers: { type: Array, default: () => [] },
});

const page = usePage();
const auth = computed(() => page.props.auth ?? {});
const user = computed(() => auth.value.user ?? null);
const { success: toastSuccess, error: toastError, info: toastInfo } = useToast();

// Local active tab
const activeTab = ref('research'); // 'research' | 'articles' | 'news'

// Local states for bookmarks to allow optimistic removal
const localResearches = ref([...props.researches]);
const localArticles = ref([...props.articles]);
const localNews = ref([...props.news]);

watch(() => props.researches, (newVal) => { localResearches.value = [...newVal]; }, { deep: true });
watch(() => props.articles, (newVal) => { localArticles.value = [...newVal]; }, { deep: true });
watch(() => props.news, (newVal) => { localNews.value = [...newVal]; }, { deep: true });

// Filter & search states for research
const searchQuery = ref('');
const selectedSector = ref('Semua');
const selectedRec = ref('Semua');
const sortOrder = ref('Terbaru Disimpan');
const viewMode = ref('grid'); // 'grid' | 'list'
const currentPage = ref(1);
const itemsPerPage = 9;

// Loading state for unbookmark actions
const unbookmarkingId = ref(null);

const cleanValues = (values) => ['Semua', ...new Set(values.filter(Boolean).map((value) => String(value).trim()))];
const uniqueSectors = computed(() => cleanValues(localResearches.value.map((item) => item.sector)));
const uniqueRecs = computed(() => cleanValues(localResearches.value.map((item) => item.recommendation?.toUpperCase())));

const filteredResearches = computed(() => {
  const query = searchQuery.value.trim().toLowerCase();
  return localResearches.value
    .filter((item) => {
      const searchable = `${item.title || ''} ${item.ticker || ''} ${item.company_name || ''} ${item.sector || ''}`.toLowerCase();
      if (query && !searchable.includes(query)) return false;
      if (selectedSector.value !== 'Semua' && item.sector !== selectedSector.value) return false;
      if (selectedRec.value !== 'Semua' && item.recommendation?.toUpperCase() !== selectedRec.value) return false;
      return true;
    })
    .sort((a, b) => {
      if (sortOrder.value === 'Terbaru Disimpan') {
        const dateA = new Date(a.bookmarked_at || a.created_at || 0).getTime();
        const dateB = new Date(b.bookmarked_at || b.created_at || 0).getTime();
        return dateB - dateA;
      }
      if (sortOrder.value === 'Terlama Disimpan') {
        const dateA = new Date(a.bookmarked_at || a.created_at || 0).getTime();
        const dateB = new Date(b.bookmarked_at || b.created_at || 0).getTime();
        return dateA - dateB;
      }
      if (sortOrder.value === 'Tanggal Rilis Riset') {
        const dateA = new Date(a.date || a.created_at || 0).getTime();
        const dateB = new Date(b.date || b.created_at || 0).getTime();
        return dateB - dateA;
      }
      if (sortOrder.value === 'Upside Tertinggi') {
        const upA = parseFloat(String(a.upside || '0').replace(/[^0-9.-]/g, '')) || 0;
        const upB = parseFloat(String(b.upside || '0').replace(/[^0-9.-]/g, '')) || 0;
        return upB - upA;
      }
      return 0;
    });
});

const totalPages = computed(() => Math.max(1, Math.ceil(filteredResearches.value.length / itemsPerPage)));
const paginatedReports = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage;
  return filteredResearches.value.slice(start, start + itemsPerPage);
});

const activeFilterCount = computed(() => [
  Boolean(searchQuery.value),
  selectedSector.value !== 'Semua',
  selectedRec.value !== 'Semua',
].filter(Boolean).length);

const resetFilters = () => {
  searchQuery.value = '';
  selectedSector.value = 'Semua';
  selectedRec.value = 'Semua';
  sortOrder.value = 'Terbaru Disimpan';
  currentPage.value = 1;
};

watch([searchQuery, selectedSector, selectedRec, sortOrder], () => {
  currentPage.value = 1;
});

// Stats
const totalSavedCount = computed(() => localResearches.value.length + localArticles.value.length + localNews.value.length);

const averageUpside = computed(() => {
  const upsides = localResearches.value
    .map((r) => parseFloat(String(r.upside || '').replace(/[^0-9.-]/g, '')))
    .filter((num) => !isNaN(num) && num > 0);
  if (!upsides.length) return null;
  const avg = upsides.reduce((sum, val) => sum + val, 0) / upsides.length;
  return `+${avg.toFixed(1)}%`;
});

// Format helpers
const displayTicker = (report) => report?.ticker || report?.emiten?.symbol || 'EMITEN';
const formatPrice = (price) => {
  if (!price && price !== 0) return '-';
  const num = Number(price);
  if (isNaN(num)) return price;
  return `Rp ${num.toLocaleString('id-ID')}`;
};
const formatDate = (dateStr) => {
  if (!dateStr) return '-';
  try {
    return new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    }).format(new Date(dateStr));
  } catch {
    return dateStr;
  }
};
const formatRelativeTime = (dateStr) => {
  if (!dateStr) return 'Tersimpan';
  try {
    const date = new Date(dateStr);
    const now = new Date();
    const diffMs = now - date;
    const diffDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));
    if (diffDays === 0) return 'Disimpan hari ini';
    if (diffDays === 1) return 'Disimpan kemarin';
    if (diffDays < 30) return `Disimpan ${diffDays} hari lalu`;
    return `Disimpan ${formatDate(dateStr)}`;
  } catch {
    return 'Tersimpan';
  }
};

const csrf = () => page.props.csrf_token || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
const reportHref = (report) => `/katalog/${report.slug || report.id}`;

// Optimistic Unbookmark Actions
const removeBookmark = async (report, event) => {
  if (event) { event.preventDefault(); event.stopPropagation(); }
  const reportId = report.id;
  const originalList = [...localResearches.value];

  localResearches.value = localResearches.value.filter((item) => item.id !== reportId);
  unbookmarkingId.value = reportId;

  toastInfo({
    title: 'Bookmark Dihapus',
    message: `Riset ${displayTicker(report)} telah dihapus dari koleksi tersimpan.`,
  });

  try {
    const res = await fetch(`/katalog/${reportId}/bookmark`, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrf(),
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      },
    });

    if (!res.ok) throw new Error('Gagal memperbarui bookmark');
    const data = await res.json();
    if (data.is_bookmarked) { localResearches.value = originalList; }
  } catch (err) {
    localResearches.value = originalList;
    toastError({ title: 'Gagal Menghapus Bookmark', message: 'Terjadi kendala jaringan.' });
  } finally {
    unbookmarkingId.value = null;
  }
};

const removeArticleBookmark = async (article, event) => {
  if (event) { event.preventDefault(); event.stopPropagation(); }
  const articleId = article.id;
  const originalList = [...localArticles.value];

  localArticles.value = localArticles.value.filter((item) => item.id !== articleId);

  toastInfo({
    title: 'Bookmark Dihapus',
    message: `Artikel "${article.title}" telah dihapus dari koleksi tersimpan.`,
  });

  try {
    const res = await fetch(`/artikel/${articleId}/bookmark`, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrf(),
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      },
    });

    if (!res.ok) throw new Error('Gagal memperbarui bookmark');
    const data = await res.json();
    if (data.is_bookmarked) { localArticles.value = originalList; }
  } catch (err) {
    localArticles.value = originalList;
    toastError({ title: 'Gagal Menghapus Bookmark', message: 'Terjadi kendala jaringan.' });
  }
};

const removeNewsBookmark = async (newsItem, event) => {
  if (event) { event.preventDefault(); event.stopPropagation(); }
  const newsId = newsItem.id;
  const originalList = [...localNews.value];

  localNews.value = localNews.value.filter((item) => item.id !== newsId);

  toastInfo({
    title: 'Bookmark Dihapus',
    message: `Berita "${newsItem.title}" telah dihapus dari koleksi tersimpan.`,
  });

  try {
    const res = await fetch(`/news/${newsId}/bookmark`, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrf(),
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      },
    });

    if (!res.ok) throw new Error('Gagal memperbarui bookmark');
    const data = await res.json();
    if (data.is_bookmarked) { localNews.value = originalList; }
  } catch (err) {
    localNews.value = originalList;
    toastError({ title: 'Gagal Menghapus Bookmark', message: 'Terjadi kendala jaringan.' });
  }
};
</script>

<template>
  <Head>
    <title>Koleksi Tersimpan | Avenir Research</title>
    <meta name="description" content="Koleksi riset saham, artikel analisis pasar, dan berita penting yang Anda simpan di Avenir." />
  </Head>

  <div class="avenir-v2 min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <Navbar :user="user" active="bookmarks" />
    <NewMarketStrip />

    <main class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-surface">
      <!-- Header Banner -->
      <header class="border-b border-brand-border px-4 py-10 sm:px-6 sm:py-14 lg:px-12 lg:py-16 bg-gradient-to-b from-brand-soft/40 to-transparent">
        <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
          <div class="max-w-[760px]">
            <div class="inline-flex items-center gap-2 font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-brand-emerald">
              <Bookmark :size="13" class="fill-current" aria-hidden="true" />
              <span>Pusat Arsip Pribadi</span>
            </div>
            <h1 class="mt-3 text-[clamp(2.4rem,5vw,4.2rem)] font-black leading-[0.92] tracking-[-0.055em]">
              Koleksi Tersimpan
            </h1>
            <p class="mt-4 max-w-[60ch] text-[15px] leading-7 text-brand-muted">
              Daftar laporan riset saham, artikel ulasan mendalam, dan berita pilihan yang Anda tandai untuk dipelajari kembali dan dipantau kinerjanya.
            </p>
          </div>

          <!-- Quick Metrics Bar -->
          <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 font-mono">
            <div class="border border-brand-border bg-brand-paper p-3.5 sm:p-4">
              <span class="block text-[10px] font-bold uppercase tracking-[0.08em] text-brand-muted">Total Koleksi</span>
              <strong class="mt-1 block text-2xl font-black text-brand-ink">{{ totalSavedCount }}</strong>
            </div>
            <div class="border border-brand-border bg-brand-paper p-3.5 sm:p-4">
              <span class="block text-[10px] font-bold uppercase tracking-[0.08em] text-brand-muted">Riset Saham</span>
              <strong class="mt-1 block text-2xl font-black text-brand-emerald">{{ localResearches.length }}</strong>
            </div>
            <div v-if="averageUpside" class="col-span-2 sm:col-span-1 border border-brand-border bg-brand-paper p-3.5 sm:p-4">
              <span class="block text-[10px] font-bold uppercase tracking-[0.08em] text-brand-muted">Rata-rata Upside</span>
              <strong class="mt-1 block text-2xl font-black text-emerald-600 dark:text-emerald-400">{{ averageUpside }}</strong>
            </div>
          </div>
        </div>

        <!-- Category Tab Bar (Modular for Research, Articles, News) -->
        <nav class="mt-10 flex flex-wrap gap-2 border-b border-brand-border pb-px" aria-label="Kategori Tersimpan">
          <button
            type="button"
            class="group inline-flex min-h-11 items-center gap-2.5 border-b-2 px-4 text-xs font-bold transition-all cursor-pointer"
            :class="activeTab === 'research'
              ? 'border-brand-emerald text-brand-emerald bg-brand-paper'
              : 'border-transparent text-brand-muted hover:text-brand-ink hover:border-brand-border'"
            @click="activeTab = 'research'"
          >
            <Building2 :size="15" aria-hidden="true" />
            <span>Riset Saham</span>
            <span
              class="ml-1 rounded-full px-2 py-0.5 font-mono text-[10px] font-bold transition-colors"
              :class="activeTab === 'research' ? 'bg-brand-emerald text-white' : 'bg-brand-soft text-brand-muted group-hover:text-brand-ink'"
            >
              {{ localResearches.length }}
            </span>
          </button>

          <button
            type="button"
            class="group inline-flex min-h-11 items-center gap-2.5 border-b-2 px-4 text-xs font-bold transition-all cursor-pointer"
            :class="activeTab === 'articles'
              ? 'border-brand-emerald text-brand-emerald bg-brand-paper'
              : 'border-transparent text-brand-muted hover:text-brand-ink hover:border-brand-border'"
            @click="activeTab = 'articles'"
          >
            <FileText :size="15" aria-hidden="true" />
            <span>Artikel Analisis</span>
            <span
              class="ml-1 rounded-full px-2 py-0.5 font-mono text-[10px] font-bold transition-colors"
              :class="activeTab === 'articles' ? 'bg-brand-emerald text-white' : 'bg-brand-soft text-brand-muted group-hover:text-brand-ink'"
            >
              {{ localArticles.length }}
            </span>
          </button>

          <button
            type="button"
            class="group inline-flex min-h-11 items-center gap-2.5 border-b-2 px-4 text-xs font-bold transition-all cursor-pointer"
            :class="activeTab === 'news'
              ? 'border-brand-emerald text-brand-emerald bg-brand-paper'
              : 'border-transparent text-brand-muted hover:text-brand-ink hover:border-brand-border'"
            @click="activeTab = 'news'"
          >
            <Newspaper :size="15" aria-hidden="true" />
            <span>Berita Pilihan</span>
            <span
              class="ml-1 rounded-full px-2 py-0.5 font-mono text-[10px] font-bold transition-colors"
              :class="activeTab === 'news' ? 'bg-brand-emerald text-white' : 'bg-brand-soft text-brand-muted group-hover:text-brand-ink'"
            >
              {{ localNews.length }}
            </span>
          </button>
        </nav>
      </header>

      <!-- TAB 1: RISET SAHAM TERSIMPAN -->
      <section v-if="activeTab === 'research'" class="px-4 py-8 sm:px-6 sm:py-10 lg:px-12 lg:py-12">
        <!-- Filter & Control Bar -->
        <div v-if="localResearches.length > 0 || activeFilterCount > 0" class="mb-8 border border-brand-border bg-brand-soft/40 p-4 sm:p-5">
          <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <label class="grid gap-1.5 sm:col-span-2">
              <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Cari Riset Tersimpan</span>
              <span class="relative">
                <Search :size="15" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
                <input
                  v-model="searchQuery"
                  type="search"
                  placeholder="Ticker (BBCA, BBRI), emiten, atau judul..."
                  class="h-10 w-full border border-brand-border bg-brand-paper pl-9 pr-3 text-xs text-brand-ink outline-none placeholder:text-brand-muted focus:border-brand-emerald"
                />
              </span>
            </label>

            <label class="grid min-w-0 gap-1.5">
              <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Sektor</span>
              <span class="relative block min-w-0">
                <select v-model="selectedSector" class="h-10 w-full min-w-0 appearance-none border border-brand-border bg-brand-paper px-3 pr-8 text-xs text-brand-ink outline-none transition-colors focus:border-brand-emerald">
                  <option v-for="option in uniqueSectors" :key="option">{{ option }}</option>
                </select>
                <ChevronDown :size="15" stroke-width="1.8" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
              </span>
            </label>

            <label class="grid min-w-0 gap-1.5">
              <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Rekomendasi</span>
              <span class="relative block min-w-0">
                <select v-model="selectedRec" class="h-10 w-full min-w-0 appearance-none border border-brand-border bg-brand-paper px-3 pr-8 text-xs text-brand-ink outline-none transition-colors focus:border-brand-emerald">
                  <option v-for="option in uniqueRecs" :key="option">{{ option }}</option>
                </select>
                <ChevronDown :size="15" stroke-width="1.8" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
              </span>
            </label>
          </div>

          <!-- Secondary Toolbar: Results Count, Sort, Reset & View Toggle -->
          <div class="mt-4 flex flex-col gap-3 border-t border-brand-border pt-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
              <span class="font-mono text-[11px] font-bold text-brand-ink">
                {{ filteredResearches.length }} riset
              </span>
              <button
                v-if="activeFilterCount > 0"
                type="button"
                class="inline-flex items-center gap-1.5 font-mono text-[10px] font-bold text-brand-emerald hover:underline cursor-pointer"
                @click="resetFilters"
              >
                <RotateCcw :size="11" aria-hidden="true" /> Reset filter ({{ activeFilterCount }})
              </button>
            </div>

            <div class="flex items-center gap-3">
              <label class="relative block min-w-[170px]">
                <span class="sr-only">Urutkan</span>
                <select v-model="sortOrder" aria-label="Urutkan riset" class="h-9 w-full appearance-none border border-brand-border bg-brand-paper px-3 pr-8 font-mono text-[11px] font-bold text-brand-ink outline-none transition-colors focus:border-brand-emerald">
                  <option>Terbaru Disimpan</option>
                  <option>Terlama Disimpan</option>
                  <option>Tanggal Rilis Riset</option>
                  <option>Upside Tertinggi</option>
                </select>
                <ChevronDown :size="14" stroke-width="1.8" class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
              </label>

              <div class="flex border border-brand-border" aria-label="Mode tampilan">
                <button
                  type="button"
                  class="grid size-9 place-items-center transition-colors cursor-pointer"
                  :class="viewMode === 'grid' ? 'bg-brand-ink text-brand-paper' : 'text-brand-muted hover:text-brand-ink'"
                  aria-label="Tampilan grid"
                  :aria-pressed="viewMode === 'grid'"
                  @click="viewMode = 'grid'"
                >
                  <Grid2X2 :size="14" aria-hidden="true" />
                </button>
                <button
                  type="button"
                  class="grid size-9 place-items-center border-l border-brand-border transition-colors cursor-pointer"
                  :class="viewMode === 'list' ? 'bg-brand-ink text-brand-paper' : 'text-brand-muted hover:text-brand-ink'"
                  aria-label="Tampilan daftar"
                  :aria-pressed="viewMode === 'list'"
                  @click="viewMode = 'list'"
                >
                  <List :size="15" aria-hidden="true" />
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- GRID / LIST OF SAVED RESEARCH -->
        <div v-if="paginatedReports.length > 0" class="grid gap-4" :class="viewMode === 'grid' ? 'md:grid-cols-2 lg:grid-cols-3' : 'grid-cols-1'">
          <article
            v-for="report in paginatedReports"
            :key="`saved-research-${report.id}`"
            class="group relative flex flex-col justify-between border border-brand-border bg-brand-paper p-5 transition-all duration-200 hover:border-brand-emerald/60 hover:shadow-lg sm:p-6"
          >
            <!-- Card Header: Ticker, Sector, and Quick Unbookmark Button -->
            <div>
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <div class="flex items-center gap-2">
                    <span class="font-mono text-base font-black tracking-tight text-brand-emerald">
                      {{ displayTicker(report) }}
                    </span>
                    <span
                      v-if="report.recommendation"
                      class="border px-2 py-0.5 font-mono text-[9px] font-black uppercase tracking-wider"
                      :class="{
                        'border-emerald-500/40 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400': report.recommendation.toUpperCase() === 'BUY',
                        'border-amber-500/40 bg-amber-500/10 text-amber-600 dark:text-amber-400': report.recommendation.toUpperCase() === 'HOLD',
                        'border-rose-500/40 bg-rose-500/10 text-rose-600 dark:text-rose-400': report.recommendation.toUpperCase() === 'SELL',
                      }"
                    >
                      {{ report.recommendation }}
                    </span>
                  </div>
                  <p class="mt-1 truncate text-xs text-brand-muted font-medium">
                    {{ report.company_name || report.sector || 'Emiten Terdaftar' }}
                  </p>
                </div>

                <!-- Unbookmark Action Button -->
                <button
                  type="button"
                  class="inline-grid size-8 shrink-0 place-items-center rounded border border-brand-border text-brand-muted transition-colors hover:border-red-400 hover:bg-red-500/10 hover:text-red-500 cursor-pointer"
                  title="Hapus dari tersimpan"
                  :aria-label="`Hapus ${displayTicker(report)} dari koleksi tersimpan`"
                  :disabled="unbookmarkingId === report.id"
                  @click="removeBookmark(report, $event)"
                >
                  <Bookmark :size="14" class="fill-current text-brand-emerald hover:text-red-500" aria-hidden="true" />
                </button>
              </div>

              <!-- Title & Thesis -->
              <Link :href="reportHref(report)" class="mt-4 block group-hover:text-brand-emerald transition-colors">
                <h3 class="line-clamp-2 text-base font-black leading-snug tracking-tight">
                  {{ report.title }}
                </h3>
              </Link>

              <p v-if="report.subtitle || report.report_type" class="mt-2 line-clamp-2 text-xs leading-relaxed text-brand-muted">
                {{ report.subtitle || report.report_type }}
              </p>
            </div>

            <!-- Card Bottom: Target Metrics & Action Footer -->
            <div class="mt-6 border-t border-brand-border pt-4">
              <!-- Metrics Grid -->
              <div class="grid grid-cols-3 gap-2 font-mono text-[10px]">
                <div class="border-r border-brand-border pr-2">
                  <span class="text-brand-muted block text-[9px] uppercase">Target Price</span>
                  <strong class="text-brand-ink text-xs font-black block mt-0.5">{{ formatPrice(report.target_price) }}</strong>
                </div>
                <div class="border-r border-brand-border px-2">
                  <span class="text-brand-muted block text-[9px] uppercase">Upside</span>
                  <strong
                    class="text-xs font-black block mt-0.5"
                    :class="report.upside?.includes('-') ? 'text-rose-500' : 'text-emerald-600 dark:text-emerald-400'"
                  >
                    {{ report.upside || '-' }}
                  </strong>
                </div>
                <div class="pl-2">
                  <span class="text-brand-muted block text-[9px] uppercase">Rilis</span>
                  <span class="text-brand-ink text-xs font-medium block mt-0.5">{{ formatDate(report.date || report.created_at) }}</span>
                </div>
              </div>

              <!-- Author Info & Direct Link CTA -->
              <div class="mt-4 flex items-center justify-between gap-3 pt-2">
                <div class="flex items-center gap-1.5 min-w-0 text-[11px] text-brand-muted">
                  <User :size="12" class="shrink-0" aria-hidden="true" />
                  <span class="truncate font-medium">{{ report.author?.name || 'Avenir Analyst' }}</span>
                </div>

                <Link
                  :href="reportHref(report)"
                  class="inline-flex items-center gap-1 text-xs font-bold text-brand-emerald hover:underline"
                >
                  <span>Baca</span>
                  <ArrowRight :size="13" aria-hidden="true" />
                </Link>
              </div>

              <!-- Relative Saved Timestamp -->
              <div class="mt-2 text-right">
                <span class="font-mono text-[9px] text-brand-muted/70">
                  {{ formatRelativeTime(report.bookmarked_at) }}
                </span>
              </div>
            </div>
          </article>
        </div>

        <!-- EMPTY STATE: Saat filter tidak cocok -->
        <div v-else-if="localResearches.length > 0 && paginatedReports.length === 0" class="border border-brand-border bg-brand-paper py-16 text-center">
          <BookmarkX :size="32" class="mx-auto text-brand-muted" aria-hidden="true" />
          <h3 class="mt-3 text-lg font-black">Tidak ada riset yang cocok</h3>
          <p class="mt-1 text-xs text-brand-muted">Coba ubah kata kunci pencarian atau bersihkan filter yang aktif.</p>
          <button
            type="button"
            class="mt-5 inline-flex items-center gap-2 border border-brand-ink bg-brand-ink px-4 py-2 text-xs font-bold text-brand-paper hover:bg-brand-emerald hover:text-white cursor-pointer"
            @click="resetFilters"
          >
            <RotateCcw :size="13" aria-hidden="true" /> Reset filter
          </button>
        </div>

        <!-- EMPTY STATE UTAMA: Belum ada riset yang disimpan sama sekali -->
        <div v-else class="border border-dashed border-brand-border bg-brand-paper/70 px-6 py-16 sm:py-24 text-center">
          <div class="mx-auto grid size-16 place-items-center rounded-full bg-brand-emerald/10 text-brand-emerald">
            <Bookmark :size="28" aria-hidden="true" />
          </div>
          <h2 class="mt-5 text-xl font-black tracking-tight sm:text-2xl">
            Belum ada riset yang Anda simpan
          </h2>
          <p class="mx-auto mt-2 max-w-[48ch] text-xs sm:text-sm text-brand-muted leading-relaxed">
            Anda dapat menyimpan laporan riset dengan menekan tombol simpan pada halaman detail riset emiten untuk dibaca dan dipantau kapan saja.
          </p>
          <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            <Link
              href="/katalog"
              class="inline-flex min-h-11 items-center gap-2 border border-brand-emerald bg-brand-emerald px-6 text-xs font-black text-white transition-colors hover:bg-white hover:text-brand-header active:translate-y-px"
            >
              <span>Jelajahi Katalog Riset</span>
              <ArrowRight :size="14" aria-hidden="true" />
            </Link>
            <Link
              href="/desk-brief"
              class="inline-flex min-h-11 items-center gap-2 border border-brand-border bg-brand-paper px-5 text-xs font-bold text-brand-ink transition-colors hover:border-brand-emerald hover:text-brand-emerald"
            >
              <span>Buka Desk Brief</span>
            </Link>
          </div>
        </div>

        <!-- Pagination -->
        <nav v-if="totalPages > 1" class="mt-8 flex items-center justify-between border-t border-brand-border pt-5" aria-label="Paginasi riset tersimpan">
          <button
            type="button"
            class="inline-flex items-center gap-2 font-mono text-xs font-bold text-brand-muted hover:text-brand-emerald disabled:opacity-30 disabled:pointer-events-none cursor-pointer"
            :disabled="currentPage === 1"
            @click="currentPage--"
          >
            <ArrowLeft :size="14" aria-hidden="true" /> Sebelumnya
          </button>
          <span class="font-mono text-xs text-brand-muted">
            Halaman {{ currentPage }} dari {{ totalPages }}
          </span>
          <button
            type="button"
            class="inline-flex items-center gap-2 font-mono text-xs font-bold text-brand-muted hover:text-brand-emerald disabled:opacity-30 disabled:pointer-events-none cursor-pointer"
            :disabled="currentPage === totalPages"
            @click="currentPage++"
          >
            Berikutnya <ArrowRight :size="14" aria-hidden="true" />
          </button>
        </nav>
      </section>

      <!-- TAB 2: ARTIKEL ANALISIS TERSIMPAN -->
      <section v-else-if="activeTab === 'articles'" class="px-4 py-8 sm:px-6 sm:py-10 lg:px-12 lg:py-12">
        <div v-if="localArticles.length > 0" class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
          <article
            v-for="article in localArticles"
            :key="`saved-article-${article.id}`"
            class="group relative flex flex-col justify-between border border-brand-border bg-brand-paper p-5 transition-all duration-200 hover:border-brand-emerald/60 hover:shadow-lg sm:p-6"
          >
            <div>
              <div class="flex items-start justify-between gap-3">
                <span class="font-mono text-[10px] font-bold uppercase tracking-wider text-brand-emerald">
                  {{ article.category || 'Artikel' }}
                </span>

                <button
                  type="button"
                  class="inline-grid size-8 shrink-0 place-items-center rounded border border-brand-border text-brand-muted transition-colors hover:border-red-400 hover:bg-red-500/10 hover:text-red-500 cursor-pointer"
                  title="Hapus dari tersimpan"
                  :aria-label="`Hapus ${article.title} dari koleksi tersimpan`"
                  @click="removeArticleBookmark(article, $event)"
                >
                  <Bookmark :size="14" class="fill-current text-brand-emerald hover:text-red-500" aria-hidden="true" />
                </button>
              </div>

              <Link :href="`/artikel/${article.slug}`" class="mt-3 block group-hover:text-brand-emerald transition-colors">
                <h3 class="line-clamp-2 text-base font-black leading-snug tracking-tight">
                  {{ article.title }}
                </h3>
              </Link>

              <p v-if="article.excerpt" class="mt-2 line-clamp-3 text-xs leading-relaxed text-brand-muted">
                {{ article.excerpt }}
              </p>
            </div>

            <div class="mt-6 border-t border-brand-border pt-4">
              <div class="flex items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-1.5 min-w-0 text-brand-muted font-medium text-[11px]">
                  <User :size="12" class="shrink-0" aria-hidden="true" />
                  <span class="truncate">{{ article.author?.name || 'Avenir Analyst' }}</span>
                </div>

                <Link
                  :href="`/artikel/${article.slug}`"
                  class="inline-flex items-center gap-1 text-xs font-bold text-brand-emerald hover:underline"
                >
                  <span>Baca Artikel</span>
                  <ArrowRight :size="13" aria-hidden="true" />
                </Link>
              </div>

              <div class="mt-2 text-right">
                <span class="font-mono text-[9px] text-brand-muted/70">
                  {{ formatRelativeTime(article.bookmarked_at) }}
                </span>
              </div>
            </div>
          </article>
        </div>

        <div v-else class="border border-dashed border-brand-border bg-brand-paper/70 px-6 py-16 sm:py-20 text-center">
          <div class="mx-auto grid size-14 place-items-center rounded-full bg-brand-emerald/10 text-brand-emerald">
            <FileText :size="24" aria-hidden="true" />
          </div>
          <h3 class="mt-4 text-lg font-black tracking-tight">
            Belum ada artikel yang Anda simpan
          </h3>
          <p class="mx-auto mt-2 max-w-[46ch] text-xs text-brand-muted leading-relaxed">
            Simpan artikel analisis makro ekonomi, sektor industri, dan edukasi pasar modal dengan menekan tombol simpan pada detail artikel.
          </p>
          <div class="mt-6">
            <Link
              href="/artikel"
              class="inline-flex min-h-10 items-center gap-2 border border-brand-ink bg-brand-ink px-5 text-xs font-bold text-brand-paper transition-colors hover:bg-brand-emerald hover:text-white"
            >
              <span>Jelajahi Artikel Analisis</span>
              <ArrowRight :size="13" aria-hidden="true" />
            </Link>
          </div>
        </div>
      </section>

      <!-- TAB 3: BERITA PILIHAN TERSIMPAN -->
      <section v-else-if="activeTab === 'news'" class="px-4 py-8 sm:px-6 sm:py-10 lg:px-12 lg:py-12">
        <div v-if="localNews.length > 0" class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
          <article
            v-for="item in localNews"
            :key="`saved-news-${item.id}`"
            class="group relative flex flex-col justify-between border border-brand-border bg-brand-paper p-5 transition-all duration-200 hover:border-brand-emerald/60 hover:shadow-lg sm:p-6"
          >
            <div>
              <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-2">
                  <span class="font-mono text-[10px] font-bold uppercase tracking-wider text-brand-emerald">
                    {{ item.category || 'Berita' }}
                  </span>
                  <span v-if="item.source" class="font-mono text-[9px] text-brand-muted">
                    • {{ item.source }}
                  </span>
                </div>

                <button
                  type="button"
                  class="inline-grid size-8 shrink-0 place-items-center rounded border border-brand-border text-brand-muted transition-colors hover:border-red-400 hover:bg-red-500/10 hover:text-red-500 cursor-pointer"
                  title="Hapus dari tersimpan"
                  :aria-label="`Hapus ${item.title} dari koleksi tersimpan`"
                  @click="removeNewsBookmark(item, $event)"
                >
                  <Bookmark :size="14" class="fill-current text-brand-emerald hover:text-red-500" aria-hidden="true" />
                </button>
              </div>

              <Link :href="`/news/${item.slug}`" class="mt-3 block group-hover:text-brand-emerald transition-colors">
                <h3 class="line-clamp-2 text-base font-black leading-snug tracking-tight">
                  {{ item.title }}
                </h3>
              </Link>

              <p v-if="item.excerpt" class="mt-2 line-clamp-3 text-xs leading-relaxed text-brand-muted">
                {{ item.excerpt }}
              </p>
            </div>

            <div class="mt-6 border-t border-brand-border pt-4">
              <div class="flex items-center justify-between gap-3 text-xs">
                <span class="font-mono text-[10px] text-brand-muted">{{ item.published_at || 'Terbaru' }}</span>

                <Link
                  :href="`/news/${item.slug}`"
                  class="inline-flex items-center gap-1 text-xs font-bold text-brand-emerald hover:underline"
                >
                  <span>Baca Berita</span>
                  <ArrowRight :size="13" aria-hidden="true" />
                </Link>
              </div>

              <div class="mt-2 text-right">
                <span class="font-mono text-[9px] text-brand-muted/70">
                  {{ formatRelativeTime(item.bookmarked_at) }}
                </span>
              </div>
            </div>
          </article>
        </div>

        <div v-else class="border border-dashed border-brand-border bg-brand-paper/70 px-6 py-16 sm:py-20 text-center">
          <div class="mx-auto grid size-14 place-items-center rounded-full bg-brand-emerald/10 text-brand-emerald">
            <Newspaper :size="24" aria-hidden="true" />
          </div>
          <h3 class="mt-4 text-lg font-black tracking-tight">
            Belum ada berita yang Anda simpan
          </h3>
          <p class="mx-auto mt-2 max-w-[46ch] text-xs text-brand-muted leading-relaxed">
            Tandai berita korporasi dan pengumuman emiten penting dengan menekan tombol simpan pada detail berita pasar.
          </p>
          <div class="mt-6">
            <Link
              href="/news"
              class="inline-flex min-h-10 items-center gap-2 border border-brand-ink bg-brand-ink px-5 text-xs font-bold text-brand-paper transition-colors hover:bg-brand-emerald hover:text-white"
            >
              <span>Baca Berita Terkini</span>
              <ArrowRight :size="13" aria-hidden="true" />
            </Link>
          </div>
        </div>
      </section>
    </main>

    <Footer />
  </div>
</template>
