<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
  ArrowLeft,
  ArrowRight,
  Check,
  ChevronDown,
  Grid2X2,
  List,
  LockKeyhole,
  Search,
  SlidersHorizontal,
} from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';

const props = defineProps({
  researches: { type: Array, default: () => [] },
  hasResearchAccess: { type: Boolean, default: false },
  unlockedTickers: { type: Array, default: () => [] },
  trialResearchIds: { type: Array, default: () => [] },
});

const page = usePage();
const auth = computed(() => page.props.auth ?? {});
const user = computed(() => auth.value.user ?? null);
const hasActivePremium = computed(() => Boolean(auth.value.hasActivePremium));
const isTrial = computed(() => Boolean(auth.value.isTrial));
const isPaidSubscriber = computed(() => Boolean(auth.value.isPaidSubscriber));

const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');

const searchQuery = ref('');
const selectedSector = ref('Semua');
const selectedRec = ref('Semua');
const selectedType = ref('Semua');
const selectedAnalyst = ref('Semua');
const selectedYear = ref('Semua');
const sortOrder = ref('Terbaru');
const viewMode = ref('grid');
const currentPage = ref(1);
const itemsPerPage = 10;

const cleanValues = (values) => ['Semua', ...new Set(values.filter(Boolean).map((value) => String(value).trim()))];
const uniqueSectors = computed(() => cleanValues(props.researches.map((item) => item.sector)));
const uniqueRecs = computed(() => cleanValues(props.researches.map((item) => item.recommendation?.toUpperCase())));
const uniqueTypes = computed(() => cleanValues(props.researches.map((item) => item.report_type)));
const uniqueAnalysts = computed(() => cleanValues(props.researches.map((item) => item.author?.name)));
const uniqueYears = computed(() => {
  const years = props.researches
    .map((item) => String(item.date || item.created_at || '').match(/\d{4}/)?.[0])
    .filter(Boolean)
    .sort((first, second) => Number(second) - Number(first));
  return ['Semua', ...new Set(years)];
});

const filteredResearches = computed(() => {
  const query = searchQuery.value.trim().toLowerCase();
  return props.researches
    .filter((item) => {
      const searchable = `${item.title || ''} ${item.ticker || ''} ${item.company_name || ''} ${item.sector || ''}`.toLowerCase();
      if (query && !searchable.includes(query)) return false;
      if (selectedSector.value !== 'Semua' && item.sector !== selectedSector.value) return false;
      if (selectedRec.value !== 'Semua' && item.recommendation?.toUpperCase() !== selectedRec.value) return false;
      if (selectedType.value !== 'Semua' && item.report_type !== selectedType.value) return false;
      if (selectedAnalyst.value !== 'Semua' && item.author?.name !== selectedAnalyst.value) return false;
      if (selectedYear.value !== 'Semua' && !String(item.date || item.created_at || '').includes(selectedYear.value)) return false;
      return true;
    })
    .sort((first, second) => {
      const firstDate = new Date(first.date || first.created_at || 0).getTime();
      const secondDate = new Date(second.date || second.created_at || 0).getTime();
      return sortOrder.value === 'Terbaru' ? secondDate - firstDate : firstDate - secondDate;
    });
});

const featuredReport = computed(() => props.researches.find((item) => item.is_premium) || props.researches[0] || null);
const filteredCatalog = computed(() => filteredResearches.value);
const totalPages = computed(() => Math.max(1, Math.ceil(filteredCatalog.value.length / itemsPerPage)));
const paginatedReports = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage;
  return filteredCatalog.value.slice(start, start + itemsPerPage);
});
const activeFilterCount = computed(() => [
  Boolean(searchQuery.value),
  selectedSector.value !== 'Semua',
  selectedRec.value !== 'Semua',
  selectedType.value !== 'Semua',
  selectedAnalyst.value !== 'Semua',
  selectedYear.value !== 'Semua',
].filter(Boolean).length);
const totalPremium = computed(() => props.researches.filter((item) => item.is_premium).length);
const topSectors = computed(() => {
  const counts = new Map();
  props.researches.forEach((item) => {
    if (item.sector) counts.set(item.sector, (counts.get(item.sector) || 0) + 1);
  });
  return [...counts.entries()]
    .map(([name, count]) => ({ name, count }))
    .sort((first, second) => second.count - first.count)
    .slice(0, 6);
});

const reportHref = (item) => item?.slug ? `/katalog/${item.slug}` : `/katalog/${item?.id}`;
const reportImage = (item) => item?.image || '/images/avenir-editorial-desk.webp';
const displayTicker = (item) => {
  const ticker = String(item?.ticker ?? '').trim();
  if (ticker && ticker.toUpperCase() !== 'N/A') return ticker;
  return item?.company_name || item?.title || '—';
};
const formatPrice = (value) => {
  if (value === null || value === undefined || value === '') return '-';
  if (Number.isNaN(Number(value))) return value;
  return `Rp ${Number(value).toLocaleString('id-ID')}`;
};
const formatDate = (item) => {
  const value = item?.date || item?.created_at;
  if (!value) return 'Tanggal belum tersedia';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(date);
};
const isUnlocked = (item) => {
  if (!item?.is_premium) return true;
  if (props.hasResearchAccess) return true;
  if (isTrial.value) return props.trialResearchIds.includes(Number(item?.id));
  if (props.unlockedTickers.includes(item?.ticker)) return true;
  return false;
};
const reportAccessLabel = (item) => {
  if (
    item?.is_premium
    && isTrial.value
    && !props.trialResearchIds.includes(Number(item.id))
  ) {
    return 'Premium';
  }
  return isUnlocked(item) ? 'Akses terbuka' : 'Premium';
};
const selectSector = (sector) => {
  selectedSector.value = sector;
  currentPage.value = 1;
  document.querySelector('#research-catalog')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};
const resetFilters = () => {
  searchQuery.value = '';
  selectedSector.value = 'Semua';
  selectedRec.value = 'Semua';
  selectedType.value = 'Semua';
  selectedAnalyst.value = 'Semua';
  selectedYear.value = 'Semua';
  sortOrder.value = 'Terbaru';
  currentPage.value = 1;
};
const changePage = (nextPage) => {
  if (nextPage < 1 || nextPage > totalPages.value) return;
  currentPage.value = nextPage;
  document.querySelector('#research-results')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const featuredCta = computed(() => {
  if (isPaidSubscriber.value) {
    return {
      label: 'Baca Riset Lengkap',
      href: reportHref(featuredReport.value),
    };
  }
  if (isTrial.value) {
    return {
      label: 'Upgrade ke Paket Penuh',
      href: '/langganan',
    };
  }
  if (user.value) {
    return {
      label: 'Mulai Trial 7 Hari',
      href: '/langganan',
    };
  }
  return {
    label: 'Daftar & Mulai Trial',
    href: '/register',
  };
});

watch([searchQuery, selectedSector, selectedRec, selectedType, selectedAnalyst, selectedYear, sortOrder], () => {
  currentPage.value = 1;
});
</script>

<template>
  <Head>
    <title>Research Desk | Avenir Research</title>
    <meta name="description" content="Jelajahi laporan riset ekuitas Indonesia berbasis data audited, analisis industri, dan valuasi dari Avenir Research." />
    <meta property="og:title" content="Research Desk | Avenir Research" />
    <meta property="og:description" content="Laporan ekuitas Indonesia dengan tesis, valuasi, dan risiko yang dapat diuji." />
    <meta property="og:type" content="website" />
    <meta property="og:image" content="/images/avenir-editorial-desk.webp" />
    <meta name="twitter:card" content="summary_large_image" />
  </Head>

  <div class="avenir-v2 min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#research-catalog" class="fixed left-3 top-3 z-50 -translate-y-24 bg-brand-primary px-4 py-2 text-xs font-bold text-brand-primary-ink focus:translate-y-0">Lewati ke katalog</a>
    <Navbar :user="user" active="research" @auth-request="openAuth" />
    <NewMarketStrip />

    <main class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-surface">
      <header class="grid border-b border-brand-border lg:grid-cols-[minmax(0,1.15fr)_minmax(360px,0.85fr)]">
        <div class="flex min-h-[390px] flex-col justify-center px-4 py-12 sm:px-6 sm:py-16 lg:min-h-[520px] lg:px-12 lg:py-20">
          <p class="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-brand-accent">Research Desk</p>
          <h1 class="mt-4 max-w-[9ch] text-[clamp(3rem,7vw,6.6rem)] font-black leading-[0.88] tracking-[-0.065em]">
            Riset yang Terukur.
          </h1>
          <p class="mt-6 max-w-[52ch] text-[15px] leading-7 text-brand-muted">
            Tesis investasi, valuasi, dan risiko emiten Indonesia yang dapat Anda uji kembali.
          </p>
          <a href="#research-catalog" class="mt-8 inline-flex min-h-11 w-fit items-center gap-3 border border-brand-primary bg-brand-primary px-5 text-xs font-black text-brand-primary-ink transition hover:bg-brand-primary-hover active:translate-y-px">
            Jelajahi laporan
            <ArrowRight :size="15" :stroke-width="2" aria-hidden="true" />
          </a>
        </div>

        <div class="relative min-h-[430px] overflow-hidden bg-[#1C3327] text-white lg:min-h-[520px]">
          <template v-if="featuredReport">
            <img :src="reportImage(featuredReport)" :alt="featuredReport.title" class="absolute inset-0 h-full w-full object-cover opacity-45" loading="eager">
            <span class="absolute inset-0 bg-[linear-gradient(180deg,rgba(8,17,13,0.22)_15%,rgba(8,17,13,0.94)_82%)]" aria-hidden="true"></span>
            <div class="relative flex h-full min-h-[430px] flex-col justify-end p-6 sm:p-8 lg:min-h-[520px] lg:p-10">
              <p class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-[#5CD69C]">Laporan unggulan</p>
              <Link :href="reportHref(featuredReport)" class="group mt-4 block">
                <h2 class="max-w-[18ch] text-[clamp(1.8rem,3.2vw,3.2rem)] font-black leading-[0.96] tracking-[-0.045em] group-hover:text-[#5CD69C]">
                  {{ $formatEditorialTitle(featuredReport.title) }}
                </h2>
                <div class="mt-5 grid grid-cols-2 gap-4 border-t border-white/20 pt-4 font-mono text-[10px] text-white/65 sm:grid-cols-3">
                  <span><b class="block text-white">{{ displayTicker(featuredReport) }}</b>Ticker</span>
                  <span><b class="block text-white">{{ featuredReport.recommendation || '-' }}</b>Rekomendasi</span>
                  <span><b class="block text-white">{{ featuredReport.upside || '-' }}</b>Upside</span>
                </div>
              </Link>
              <Link :href="featuredCta.href" class="v2-cta-button mt-7 inline-flex min-h-11 items-center justify-between bg-[#4CC98D] px-4 text-xs font-black text-[#07140D] transition hover:bg-white active:translate-y-px">
                {{ featuredCta.label }}
                <ArrowRight :size="15" :stroke-width="2" aria-hidden="true" />
              </Link>
            </div>
          </template>
          <div v-else class="flex h-full min-h-[430px] items-end p-8 lg:min-h-[520px]">
            <p class="max-w-[24ch] text-3xl font-black">Laporan baru sedang disiapkan oleh tim riset.</p>
          </div>
        </div>
      </header>

      <section class="grid border-b border-brand-border sm:grid-cols-3" aria-label="Ringkasan katalog">
        <div class="border-b border-brand-border px-5 py-5 sm:border-b-0 sm:border-r lg:px-8">
          <strong class="font-mono text-2xl font-black">{{ researches.length }}</strong>
          <span class="ml-2 text-xs text-brand-muted">laporan Tersedia</span>
        </div>
        <div class="border-b border-brand-border px-5 py-5 sm:border-b-0 sm:border-r lg:px-8">
          <strong class="font-mono text-2xl font-black">{{ totalPremium }}</strong>
          <span class="ml-2 text-xs text-brand-muted">laporan Premium</span>
        </div>
        <div class="px-5 py-5 lg:px-8">
          <strong class="font-mono text-2xl font-black">{{ uniqueSectors.length - 1 }}</strong>
          <span class="ml-2 text-xs text-brand-muted">sektor tercakup</span>
        </div>
      </section>

      <section id="research-catalog" class="scroll-mt-36 px-4 py-10 sm:px-6 sm:py-14 lg:px-12 lg:py-20">
        <div class="mb-8 max-w-[680px]">
          <h2 class="text-[clamp(2rem,4vw,3.8rem)] font-black leading-none tracking-[-0.055em]">Katalog Riset</h2>
          <p class="mt-4 max-w-[56ch] text-sm leading-6 text-brand-muted">Cari berdasarkan emiten, sektor, rekomendasi, jenis laporan, analis, atau tahun terbit.</p>
        </div>

        <div class="border border-brand-border bg-brand-soft/35 p-4 sm:p-5">
          <div class="grid gap-4 lg:grid-cols-4">
            <label class="grid gap-2 lg:col-span-2">
              <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Pencarian</span>
              <span class="relative">
                <Search :size="15" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
                <input v-model="searchQuery" type="search" placeholder="Ticker, perusahaan, atau topik" class="h-11 w-full border border-brand-border bg-brand-paper pl-9 pr-3 text-sm text-brand-ink outline-none placeholder:text-brand-muted focus:border-brand-emerald">
              </span>
            </label>
            <label class="grid min-w-0 gap-2">
              <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Sektor</span>
              <span class="relative block min-w-0">
                <select v-model="selectedSector" class="h-11 w-full min-w-0 appearance-none border border-brand-border bg-brand-paper px-3 pr-10 text-sm text-brand-ink outline-none transition-colors focus:border-brand-emerald focus:ring-2 focus:ring-brand-emerald/20">
                  <option v-for="option in uniqueSectors" :key="option">{{ option }}</option>
                </select>
                <ChevronDown :size="16" stroke-width="1.8" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
              </span>
            </label>
            <label class="grid min-w-0 gap-2">
              <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Rekomendasi</span>
              <span class="relative block min-w-0">
                <select v-model="selectedRec" class="h-11 w-full min-w-0 appearance-none border border-brand-border bg-brand-paper px-3 pr-10 text-sm text-brand-ink outline-none transition-colors focus:border-brand-emerald focus:ring-2 focus:ring-brand-emerald/20">
                  <option v-for="option in uniqueRecs" :key="option">{{ option }}</option>
                </select>
                <ChevronDown :size="16" stroke-width="1.8" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
              </span>
            </label>
            <label class="grid min-w-0 gap-2">
              <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Jenis Laporan</span>
              <span class="relative block min-w-0">
                <select v-model="selectedType" class="h-11 w-full min-w-0 appearance-none border border-brand-border bg-brand-paper px-3 pr-10 text-sm text-brand-ink outline-none transition-colors focus:border-brand-emerald focus:ring-2 focus:ring-brand-emerald/20">
                  <option v-for="option in uniqueTypes" :key="option">{{ option }}</option>
                </select>
                <ChevronDown :size="16" stroke-width="1.8" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
              </span>
            </label>
            <label class="grid min-w-0 gap-2">
              <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Analis</span>
              <span class="relative block min-w-0">
                <select v-model="selectedAnalyst" class="h-11 w-full min-w-0 appearance-none border border-brand-border bg-brand-paper px-3 pr-10 text-sm text-brand-ink outline-none transition-colors focus:border-brand-emerald focus:ring-2 focus:ring-brand-emerald/20">
                  <option v-for="option in uniqueAnalysts" :key="option">{{ option }}</option>
                </select>
                <ChevronDown :size="16" stroke-width="1.8" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
              </span>
            </label>
            <label class="grid min-w-0 gap-2">
              <span class="font-mono text-[10px] font-bold uppercase tracking-[0.1em] text-brand-muted">Tahun</span>
              <span class="relative block min-w-0">
                <select v-model="selectedYear" class="h-11 w-full min-w-0 appearance-none border border-brand-border bg-brand-paper px-3 pr-10 text-sm text-brand-ink outline-none transition-colors focus:border-brand-emerald focus:ring-2 focus:ring-brand-emerald/20">
                  <option v-for="option in uniqueYears" :key="option">{{ option }}</option>
                </select>
                <ChevronDown :size="16" stroke-width="1.8" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
              </span>
            </label>
            <button type="button" class="mt-auto inline-flex h-11 items-center justify-center gap-2 border border-brand-primary bg-brand-primary px-4 text-xs font-bold text-brand-primary-ink transition hover:bg-brand-primary-hover active:translate-y-px" @click="resetFilters">
              <SlidersHorizontal :size="14" aria-hidden="true" />
              Reset {{ activeFilterCount ? `(${activeFilterCount})` : '' }}
            </button>
          </div>
        </div>

        <div class="mt-12 grid gap-12 lg:grid-cols-[minmax(0,1fr)_270px] lg:gap-14">
          <div id="research-results" class="min-w-0 scroll-mt-36">
            <div class="grid gap-4 border-b-2 border-brand-ink pb-4 sm:flex sm:items-end sm:justify-between">
              <div>
                <h3 class="text-[clamp(1.5rem,3vw,2.5rem)] font-black leading-none tracking-[-0.045em]">Semua Laporan</h3>
                <p class="mt-2 font-mono text-[10px] text-brand-muted">{{ filteredResearches.length }} hasil ditemukan</p>
              </div>
              <div class="flex min-w-0 items-center justify-between gap-3 sm:justify-end">
                <label class="relative block min-w-0 flex-1 sm:flex-none sm:min-w-[140px]">
                  <span class="sr-only">Urutkan laporan</span>
                  <select v-model="sortOrder" aria-label="Urutkan laporan" class="h-10 w-full appearance-none border border-brand-border bg-brand-paper px-3 pr-9 text-xs font-bold text-brand-ink outline-none transition-colors focus:border-brand-emerald focus:ring-2 focus:ring-brand-emerald/20">
                    <option>Terbaru</option>
                    <option>Terlama</option>
                  </select>
                  <ChevronDown :size="15" stroke-width="1.8" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-brand-muted" aria-hidden="true" />
                </label>
                <div class="hidden sm:flex border border-brand-border" aria-label="Mode tampilan">
                  <button type="button" class="grid size-9 place-items-center transition-colors cursor-pointer" :class="viewMode === 'grid' ? 'bg-brand-ink text-brand-paper' : 'text-brand-muted hover:text-brand-ink'" aria-label="Tampilan grid" :aria-pressed="viewMode === 'grid'" @click="viewMode = 'grid'">
                    <Grid2X2 :size="14" aria-hidden="true" />
                  </button>
                  <button type="button" class="grid size-9 place-items-center border-l border-brand-border transition-colors cursor-pointer" :class="viewMode === 'list' ? 'bg-brand-ink text-brand-paper' : 'text-brand-muted hover:text-brand-ink'" aria-label="Tampilan daftar" :aria-pressed="viewMode === 'list'" @click="viewMode = 'list'">
                    <List :size="15" aria-hidden="true" />
                  </button>
                </div>
              </div>
            </div>

            <div v-if="paginatedReports.length" class="mt-6 grid gap-px bg-brand-border" :class="viewMode === 'grid' ? 'md:grid-cols-2' : 'grid-cols-1'">
              <Link v-for="report in paginatedReports" :key="report.id" :href="reportHref(report)" class="group flex min-h-[270px] flex-col bg-brand-surface p-5 transition-colors hover:bg-brand-soft sm:p-6" :class="viewMode === 'list' ? 'sm:min-h-0 sm:flex-row sm:items-center sm:gap-7' : ''">
                <div class="flex items-start justify-between gap-4" :class="viewMode === 'list' ? 'sm:w-[28%] sm:shrink-0' : ''">
                  <div>
                    <p class="font-mono text-[11px] font-black text-brand-emerald">{{ displayTicker(report) }}</p>
                    <p class="mt-1 line-clamp-1 text-[11px] text-brand-muted">{{ report.company_name || report.sector || 'Emiten Indonesia' }}</p>
                  </div>
                  <span class="border px-2 py-1 font-mono text-[9px] font-bold uppercase" :class="report.recommendation?.toUpperCase() === 'SELL' ? 'border-status-down/60 text-status-down' : 'border-brand-border text-brand-ink'">{{ report.recommendation || 'Riset' }}</span>
                </div>
                <div class="mt-7 flex-1" :class="viewMode === 'list' ? 'sm:mt-0' : ''">
                  <h4 class="line-clamp-3 text-[20px] font-black leading-tight tracking-[-0.03em] group-hover:text-brand-emerald">{{ $formatEditorialTitle(report.title) }}</h4>
                  <p class="mt-3 line-clamp-2 text-xs leading-5 text-brand-muted">{{ report.subtitle || report.report_type || 'Analisis fundamental dan valuasi dari tim Avenir Research.' }}</p>
                </div>
                <div class="mt-7 grid grid-cols-3 gap-3 border-t border-brand-border pt-4 font-mono text-[9px] text-brand-muted" :class="viewMode === 'list' ? 'sm:mt-0 sm:w-[34%] sm:shrink-0' : ''">
                  <span><b class="mb-1 block text-[11px] text-brand-ink">{{ formatPrice(report.target_price) }}</b>Target</span>
                  <span><b class="mb-1 block text-[11px] text-brand-ink">{{ report.upside || '-' }}</b>Upside</span>
                  <span><b class="mb-1 block text-[11px] text-brand-ink">{{ formatDate(report) }}</b>Terbit</span>
                </div>
                <div class="mt-5 flex items-center justify-between border-t border-brand-border pt-4" :class="viewMode === 'list' ? 'sm:mt-0 sm:border-0 sm:pt-0' : ''">
                  <span class="inline-flex items-center gap-2 font-mono text-[9px] font-bold uppercase text-brand-muted">
                    <LockKeyhole v-if="!isUnlocked(report)" :size="12" class="text-brand-emerald" aria-hidden="true" />
                    {{ isUnlocked(report) ? 'Akses terbuka' : 'Premium' }}
                  </span>
                  <ArrowRight :size="15" class="text-brand-muted transition-transform group-hover:translate-x-1 group-hover:text-brand-emerald" aria-hidden="true" />
                </div>
              </Link>
            </div>

            <div v-else class="border-b border-brand-border py-16 text-center">
              <h3 class="text-xl font-black">Laporan Tidak Ditemukan</h3>
              <p class="mt-2 text-sm text-brand-muted">Ubah kata pencarian atau kosongkan filter untuk melihat katalog.</p>
              <button type="button" class="mt-5 border border-brand-ink px-5 py-3 text-xs font-bold hover:bg-brand-ink hover:text-brand-paper" @click="resetFilters">Reset filter</button>
            </div>

            <nav v-if="totalPages > 1" class="mt-8 flex items-center justify-between border-t border-brand-border pt-5" aria-label="Paginasi laporan">
              <button type="button" class="inline-flex items-center gap-2 text-xs font-bold text-brand-muted hover:text-brand-emerald disabled:opacity-35" :disabled="currentPage === 1" @click="changePage(currentPage - 1)">
                <ArrowLeft :size="14" aria-hidden="true" /> Sebelumnya
              </button>
              <span class="font-mono text-[10px] text-brand-muted">{{ currentPage }} / {{ totalPages }}</span>
              <button type="button" class="inline-flex items-center gap-2 text-xs font-bold text-brand-muted hover:text-brand-emerald disabled:opacity-35" :disabled="currentPage === totalPages" @click="changePage(currentPage + 1)">
                Berikutnya <ArrowRight :size="14" aria-hidden="true" />
              </button>
            </nav>

            <p class="mt-8 border-t border-brand-border pt-4 text-[11px] leading-5 text-brand-muted">Materi riset disediakan sebagai informasi dan bukan rekomendasi personal untuk membeli atau menjual efek.</p>
          </div>

          <aside class="min-w-0 lg:sticky lg:top-32 lg:self-start" aria-label="Ringkasan dan akses premium">
            <section class="border-t-4 border-brand-ink pb-7 pt-4">
              <h3 class="text-xl font-black tracking-[-0.03em]">Sektor Teratas</h3>
              <div class="mt-4 flex flex-wrap gap-2">
                <button v-for="sector in topSectors" :key="sector.name" type="button" class="inline-flex min-h-9 items-center gap-2 border px-3 font-mono text-[10px] font-bold transition-colors" :class="selectedSector === sector.name ? 'border-brand-ink bg-brand-ink text-brand-paper' : 'border-brand-border text-brand-ink hover:border-brand-emerald hover:text-brand-emerald'" @click="selectSector(sector.name)">
                  {{ sector.name }}
                  <span class="border-l border-current/20 pl-2 text-brand-muted">{{ sector.count }}</span>
                </button>
              </div>
            </section>

            <section class="border-t-4 border-brand-ink py-6">
              <h3 class="text-xl font-black tracking-[-0.03em]">Yang Anda dapatkan</h3>
              <ul class="mt-4 grid gap-3 text-[13px] leading-5 text-brand-muted">
                <li v-for="benefit in ['Tesis investasi yang dapat diuji', 'Valuasi dan target harga', 'Risiko utama setiap emiten', 'Pembaruan laporan terbaru']" :key="benefit" class="flex items-start gap-2">
                  <Check :size="14" class="mt-0.5 shrink-0 text-brand-emerald" aria-hidden="true" />
                  {{ benefit }}
                </li>
              </ul>
            </section>

            <section class="relative overflow-hidden bg-[#1C3327] p-5 text-white">
              <img src="/images/avenir-editorial-desk.webp" alt="Analis menelaah data finansial" class="absolute inset-0 h-full w-full object-cover opacity-20" loading="lazy">
              <span class="absolute inset-0 bg-[#08110D]/75" aria-hidden="true"></span>
              <div class="relative">
                <h3 class="max-w-[14ch] text-2xl font-black leading-[0.98] tracking-[-0.04em]">
                  {{ isPaidSubscriber ? 'Kelola langganan Anda.' : (isTrial ? 'Tingkatkan paket Anda.' : 'Pilih akses yang sesuai.') }}
                </h3>
                <p class="mt-3 text-[13px] leading-6 text-[#ECF3EE]/75">
                  {{ isPaidSubscriber ? 'Periksa status masa aktif dan detail fasilitas paket Anda.' : (isTrial ? 'Upgrade ke langganan berbayar untuk membuka akses WhatsApp VIP dan model Excel.' : 'Lihat perbedaan durasi dan akses pada setiap paket Avenir.') }}
                </p>
                <Link :href="isPaidSubscriber ? '/profile' : '/langganan'" class="v2-cta-button mt-5 inline-flex min-h-10 w-full items-center justify-between bg-[#4CC98D] px-4 text-xs font-black text-[#07140D] transition hover:bg-white active:translate-y-px">
                  {{ isPaidSubscriber ? 'Pengaturan Profil & Paket' : (isTrial ? 'Upgrade Langganan Sekarang' : 'Bandingkan Paket') }}
                  <ArrowRight :size="14" aria-hidden="true" />
                </Link>
              </div>
            </section>
          </aside>
        </div>
      </section>
    </main>

    <Footer />
  </div>
</template>
