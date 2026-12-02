<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
  ArrowRight,
  ChevronRight,
  ArrowUpRight,
  TrendingUp,
  SlidersHorizontal,
  Plus,
  Check,
  Compass,
  LineChart,
  Building2,
  Layers,
  Search,
  BarChart3,
  ShieldCheck,
  Zap
} from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const page = usePage();
const activatingTrial = ref(false);

const props = defineProps({
  risetUnggulan: { type: Array, default: () => [] },
  insightTerbaru: { type: Array, default: () => [] },
  headlinesPasar: { type: Array, default: () => [] },
  isEligibleForTrial: { type: Boolean, default: false },
});

const sectorTabs = [
  'Semua Sektor',
  'Perbankan',
  'Telekomunikasi',
  'Konsumer',
  'Energi & Tambang',
  'Teknologi',
];
const activeSector = ref('Semua Sektor');

const defaultRiset = [
  { ticker: 'BBCA IJ', name: 'Bank Central Asia Tbk', headline: 'BBCA: Ekspansi Margin dan Efisiensi Operasional Topang Kinerja Kuartal I', sector: 'Perbankan', targetPrice: 'Rp 11.600', upside: '+18,7%', rating: 'BUY', date: '14 Mei 2026', slug: 'bbca', image: '/images/home/jakarta-skyline.webp' },
  { ticker: 'BBRI IJ', name: 'Bank Rakyat Indonesia Tbk', headline: 'BBRI: Pertumbuhan Kredit Ultra Mikro Mengakselerasi Return on Equity', sector: 'Perbankan', targetPrice: 'Rp 5.900', upside: '+14,6%', rating: 'BUY', date: '8 Mei 2026', slug: 'bbri', image: '/images/home/jakarta-business.webp' },
  { ticker: 'BMRI IJ', name: 'Bank Mandiri Tbk', headline: 'BMRI: Digital Banking Livin Perkuat Struktur Pendanaan Murah CASA', sector: 'Perbankan', targetPrice: 'Rp 7.800', upside: '+15,2%', rating: 'BUY', date: '5 Mei 2026', slug: 'bmri', image: '/images/home/jakarta-towers.webp' },
  { ticker: 'BBNI IJ', name: 'Bank Negara Indonesia Tbk', headline: 'BBNI: Transformasi Kualitas Aset & Perluasan Segmen Korporasi Blue Chip', sector: 'Perbankan', targetPrice: 'Rp 6.200', upside: '+16,8%', rating: 'BUY', date: '2 Mei 2026', slug: 'bbni', image: '/images/home/jakarta-skyline.webp' },

  { ticker: 'TLKM IJ', name: 'Telkom Indonesia Tbk', headline: 'TLKM: Monetisasi Infra Data Center & Sinergi Fixed-Mobile Convergence', sector: 'Telekomunikasi', targetPrice: 'Rp 4.250', upside: '+16,2%', rating: 'BUY', date: '12 Mei 2026', slug: 'tlkm', image: '/images/home/jakarta-towers.webp' },
  { ticker: 'ISAT IJ', name: 'Indosat Ooredoo Hutchison', headline: 'ISAT: Utilisasi Jaringan AI Cloud & Pertumbuhan ARPU Pasca Merger', sector: 'Telekomunikasi', targetPrice: 'Rp 12.800', upside: '+21,0%', rating: 'BUY', date: '10 Mei 2026', slug: 'isat', image: '/images/home/jakarta-skyline.webp' },
  { ticker: 'GOTO IJ', name: 'GoTo Gojek Tokopedia Tbk', headline: 'GOTO: Jalur Menuju Profitabilitas Berkelanjutan & Ekosistem Fintech', sector: 'Teknologi', targetPrice: 'Rp 95', upside: '+28,4%', rating: 'BUY', date: '6 Mei 2026', slug: 'goto', image: '/images/home/jakarta-business.webp' },
  { ticker: 'EXCL IJ', name: 'XL Axiata Tbk', headline: 'EXCL: Pertumbuhan Pelanggan Pascabayar & Integrasi Jaringan Efisien', sector: 'Telekomunikasi', targetPrice: 'Rp 2.850', upside: '+19,5%', rating: 'BUY', date: '3 Mei 2026', slug: 'excl', image: '/images/home/jakarta-towers.webp' },

  { ticker: 'ICBP IJ', name: 'Indofood CBP Sukses Makmur Tbk', headline: 'ICBP: Permintaan Mi Instan Global dan Daya Beli Domestik Tetap Resilien', sector: 'Konsumer', targetPrice: 'Rp 12.100', upside: '+11,4%', rating: 'BUY', date: '7 Mei 2026', slug: 'icbp', image: '/images/home/jakarta-business.webp' },
  { ticker: 'ASII IJ', name: 'Astra International Tbk', headline: 'ASII: Dominasi Pasar Otomotif dan Diversifikasi Pertambangan Emas Kontributif', sector: 'Konsumer', targetPrice: 'Rp 5.850', upside: '+8,3%', rating: 'HOLD', date: '9 Mei 2026', slug: 'asii', image: '/images/home/jakarta-skyline.webp' },
  { ticker: 'ADRO IJ', name: 'Adaro Energy Indonesia Tbk', headline: 'ADRO: Transformasi Energi Hijau Aluminium & Arus Kas Operasional Kuat', sector: 'Energi & Tambang', targetPrice: 'Rp 3.650', upside: '+19,8%', rating: 'BUY', date: '11 Mei 2026', slug: 'adro', image: '/images/home/jakarta-skyline.webp' },
  { ticker: 'MDKA IJ', name: 'Merdeka Copper Gold Tbk', headline: 'MDKA: Katalis Produksi Tembaga Tujuh Bukit & Prospek Nikel AIM Project', sector: 'Energi & Tambang', targetPrice: 'Rp 3.100', upside: '+24,0%', rating: 'BUY', date: '4 Mei 2026', slug: 'mdka', image: '/images/home/jakarta-business.webp' },
];

const defaultInsight = [
  { title: 'Outlook IHSG: Menguji Resistance 7.400, Apa Sinyalnya?', date: '15 Mei 2026', image: '/images/home/jakarta-skyline.webp', slug: 'outlook-ihsg' },
  { title: 'BI Tahan Suku Bunga, Stabilitas Rupiah Jadi Kunci', date: '14 Mei 2026', image: '/images/home/jakarta-business.webp', slug: 'bi-tahan-suku-bunga' },
  { title: 'Banking Sector: Kredit Tumbuh, NIM Masih Terjaga', date: '13 Mei 2026', image: '/images/home/jakarta-towers.webp', slug: 'banking-sector-kredit' },
  { title: 'Konsumsi Domestik Menguat, Peluang Sektor Ritel Terbuka', date: '11 Mei 2026', image: '/images/home/jakarta-skyline.webp', slug: 'konsumsi-domestik-retail' },
  { title: 'Transisi Energi & Nikel: Menakar Margin Smelter 2026', date: '10 Mei 2026', image: '/images/home/jakarta-business.webp', slug: 'transisi-energi-nikel' },
];

const defaultHeadlines = [
  { ticker: 'BBRI', text: 'BBRI Catat Laba Kuartal Pertama Naik 12% YoY', time: '09:12', slug: 'bbri-catat-laba', cover_image: '/images/home/jakarta-skyline.webp' },
  { ticker: 'BMRI', text: 'BMRI Salurkan Kredit Rp 620 Triliun pada Kuartal Pertama', time: '08:48', slug: 'bmri-salurkan-kredit', cover_image: '/images/home/jakarta-business.webp' },
  { ticker: 'TLKM', text: 'TLKM Siapkan Spin-off Bisnis Data Center', time: '08:31', slug: 'tlkm-spinoff', cover_image: '/images/home/jakarta-towers.webp' },
  { ticker: 'MDKA', text: 'MDKA Melanjutkan Akuisisi Tambang Emas Baru', time: '08:05', slug: 'mdka-akuisisi', cover_image: '/images/home/jakarta-skyline.webp' },
  { ticker: 'IHSG', text: 'IHSG Menguat 1,35% ke Level 7.275', time: '07:45', slug: 'ihsg-menguat', cover_image: '/images/home/jakarta-business.webp' },
];

const fallbackImages = [
  '/images/home/jakarta-skyline.webp',
  '/images/home/jakarta-business.webp',
  '/images/home/jakarta-towers.webp',
  '/images/home/jakarta-skyline.webp',
  '/images/home/jakarta-business.webp',
];

const cleanCopy = (value) => typeof value === 'string' ? value.replace(/[—–]/g, '-') : value;

const researches = computed(() => {
  const source = props.risetUnggulan?.length ? props.risetUnggulan : defaultRiset;
  return source
    .map((research, index) => ({
      ...research,
      name: cleanCopy(research.name),
      headline: cleanCopy(research.headline || research.name),
      image: research.image || fallbackImages[index % fallbackImages.length],
    }))
    .filter((research) => {
      const ticker = String(research.ticker ?? '').trim().toUpperCase();
      return ticker !== '' && ticker !== 'N/A';
    });
});

const filteredResearches = computed(() => {
  const all = researches.value;
  if (activeSector.value === 'Semua Sektor') {
    return all;
  }
  const target = activeSector.value.toLowerCase();
  const matched = all.filter((r) => {
    const s = (r.sector || '').toLowerCase();
    const t = (r.ticker || '').toUpperCase();
    if (target.includes('bank') && (s.includes('bank') || s.includes('finan') || t.startsWith('BB') || t.startsWith('BM'))) return true;
    if (target.includes('tele') && (s.includes('tele') || s.includes('telk') || t.startsWith('TL') || t.startsWith('IS') || t.startsWith('EX'))) return true;
    if (target.includes('konsum') && (s.includes('konsum') || s.includes('food') || s.includes('retail') || t.startsWith('IC') || t.startsWith('AS') || t.startsWith('UN'))) return true;
    if (target.includes('energi') && (s.includes('energi') || s.includes('tambang') || t.startsWith('AD') || t.startsWith('MD') || t.startsWith('PT') || t.startsWith('AK'))) return true;
    if (target.includes('tekno') && (s.includes('tekno') || s.includes('tech') || t.startsWith('GO') || t.startsWith('BU') || t.startsWith('DU'))) return true;
    return s.includes(target);
  });
  return matched.length > 0 ? matched : all;
});

const featuredResearch = computed(() => {
  return filteredResearches.value[0] || defaultRiset[0];
});

const displayedResearches = computed(() => {
  const list = filteredResearches.value;
  if (list.length > 1) {
    return list.slice(1, 6);
  }
  return defaultRiset.filter((r) => r.ticker !== featuredResearch.value.ticker).slice(0, 5);
});

const getRatingBadgeClass = (rating) => {
  const r = (rating || '').toUpperCase();
  if (r.includes('BUY')) {
    return 'border border-brand-emerald text-brand-emerald bg-brand-emerald/10 dark:bg-emerald-950/40 dark:border-emerald-500/70 dark:text-emerald-400';
  }
  if (r.includes('SELL')) {
    return 'border border-rose-600 text-rose-600 bg-rose-50 dark:bg-rose-950/40 dark:border-rose-500/70 dark:text-rose-400';
  }
  return 'border border-amber-500/70 text-amber-700 bg-amber-500/10 dark:bg-amber-950/40 dark:border-amber-400/70 dark:text-amber-300';
};

const articles = computed(() => {
  let source = props.insightTerbaru?.length ? [...props.insightTerbaru] : [];
  if (source.length > 0 && source.length < 5) {
    const existingSlugs = new Set(source.map((a) => a.slug));
    for (const item of defaultInsight) {
      if (!existingSlugs.has(item.slug)) {
        source.push(item);
      }
      if (source.length >= 5) break;
    }
  } else if (!source.length) {
    source = defaultInsight;
  }
  return source.slice(0, 5).map((article, index) => ({
    ...article,
    title: cleanCopy(article.title),
    image: article.image && !article.image.toLowerCase().endsWith('.svg') ? article.image : fallbackImages[index % fallbackImages.length],
  }));
});
const headlines = computed(() => {
  const source = props.headlinesPasar?.length ? props.headlinesPasar.slice(0, 5) : defaultHeadlines;
  return source.map((headline, index) => ({
    ...headline,
    text: cleanCopy(headline.text),
    image: headline.cover_image || headline.image || fallbackImages[index % fallbackImages.length],
  }));
});
const leadArticle = computed(() => articles.value[0] ?? defaultInsight[0]);
const supportingArticles = computed(() => articles.value.slice(1, 5));
const auth = computed(() => page.props.auth ?? {});
const user = computed(() => auth.value.user ?? null);
const isPaidSubscriber = computed(() => Boolean(auth.value.isPaidSubscriber));
const isTrial = computed(() => Boolean(auth.value.isTrial));
const hasActivePremium = computed(() => Boolean(auth.value.hasActivePremium));

const openAuth = (tab) => {
  router.visit(tab === 'register' ? '/register' : '/login');
};

const handleActivateTrial = () => {
  activatingTrial.value = true;
  router.post('/langganan/trial', {}, {
    onFinish: () => { activatingTrial.value = false; },
  });
};
</script>

<template>
  <Head>
    <title>Avenir Research | Intelijen Pasar Modal Indonesia</title>
    <meta name="description" content="Artikel, berita pasar, dan riset ekuitas Indonesia untuk membantu investor membaca peluang dengan konteks yang lebih lengkap." />
    <meta property="og:title" content="Avenir Research | Intelijen Pasar Modal Indonesia" />
    <meta property="og:description" content="Artikel, berita pasar, dan riset ekuitas Indonesia dalam satu newsroom." />
    <meta property="og:type" content="website" />
    <meta property="og:image" content="/images/home/jakarta-skyline.webp" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="language" content="id-ID" />
    <component :is="'script'" type="application/ld+json">
      {
        "@context": "https://schema.org",
        "@type": "WebSite",
        "name": "Avenir Research",
        "url": "https://researchavenir.com"
      }
    </component>
  </Head>

  <div class="avenir-v2 min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased selection:bg-brand-emerald selection:text-white">
    <a href="#v2-main" class="fixed left-3 top-3 z-50 -translate-y-24 bg-brand-emerald px-4 py-3 text-sm font-black text-white focus:translate-y-0">
      Lewati ke konten utama
    </a>
    <Navbar :user="user" active="home" @auth-request="openAuth" />

    <main id="v2-main" tabindex="-1" class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-surface">
      <section class="border-b border-brand-border bg-brand-surface" aria-label="Berita pasar terbaru">
        <div class="flex min-h-11 w-full items-stretch px-4 sm:px-6 lg:px-12">
          <div class="flex shrink-0 items-center border-r border-brand-border bg-brand-surface pr-4 text-[10px] font-black uppercase tracking-[0.12em] text-brand-emerald">
            Market Brief
          </div>
          <div class="no-scrollbar flex min-w-0 flex-1 items-stretch overflow-x-auto">
            <Link
              v-for="(headline, index) in headlines.slice(0, 3)"
              :key="`brief-${headline.slug}-${index}`"
              :href="headline.slug ? `/news/${headline.slug}` : '/news'"
              class="flex min-w-[240px] flex-1 items-center gap-2.5 border-r border-brand-border px-4 text-[12px] font-semibold transition-colors hover:bg-brand-soft md:min-w-0"
            >
              <strong class="shrink-0 text-brand-emerald">{{ headline.ticker }}</strong>
              <span class="truncate">{{ headline.text }}</span>
              <time class="shrink-0 font-mono text-[11px] text-brand-muted">{{ headline.time }}</time>
            </Link>
          </div>
        </div>
      </section>

      <section class="border-b border-brand-border px-4 py-7 sm:px-6 sm:py-9 lg:px-12 lg:py-10" aria-labelledby="lead-title">
        <div class="grid grid-cols-1 gap-7 xl:grid-cols-[minmax(0,1.55fr)_minmax(300px,0.62fr)] xl:gap-8">
          <article class="grid min-w-0 grid-cols-1 overflow-hidden border-b-4 border-brand-ink bg-brand-surface lg:grid-cols-2">
            <Link
              :href="leadArticle.slug ? `/artikel/${leadArticle.slug}` : '/artikel'"
              class="group block aspect-[16/10] sm:aspect-[16/11] lg:aspect-auto lg:h-full lg:min-h-[340px] lg:max-h-[460px] overflow-hidden bg-brand-soft"
            >
              <img
                :src="leadArticle.image || fallbackImages[0]"
                width="1600"
                height="901"
                alt="Pemandangan kawasan bisnis Jakarta"
                fetchpriority="high"
                class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.015]"
              >
            </Link>
            <div class="flex flex-col justify-between p-5 sm:p-6 lg:p-7">
              <div>
                <p class="mb-2 text-[11px] font-black uppercase tracking-[0.1em] text-brand-emerald">
                  Insight Pilihan
                </p>
                <h1 id="lead-title" class="m-0 text-[clamp(32px,3.5vw,44px)] font-black leading-[1.12] tracking-[-0.035em]">
                  <Link
                    :href="leadArticle.slug ? `/artikel/${leadArticle.slug}` : '/artikel'"
                    class="transition-colors hover:text-brand-emerald"
                  >
                    {{ $formatEditorialTitle(leadArticle.title) }}
                  </Link>
                </h1>
                <p class="mt-3 max-w-[46ch] text-[15px] leading-relaxed text-brand-muted">
                  Data, konteks makro, dan fundamental untuk membaca arah pasar dengan lebih jernih.
                </p>
              </div>
              <div class="mt-6 flex items-center justify-between gap-4 border-t border-brand-border pt-4 text-[11px] font-mono font-bold uppercase tracking-[0.08em]">
                <span>Avenir Research</span>
                <time class="font-mono text-brand-muted">{{ leadArticle.date }}</time>
              </div>
            </div>
          </article>

          <aside class="min-w-0 border-t-4 border-brand-ink" aria-labelledby="latest-title">
            <div class="flex items-center justify-between border-b border-brand-border py-4">
              <h2 id="latest-title" class="m-0 text-[clamp(24px,2.5vw,32px)] leading-tight font-black tracking-[-0.035em]">Berita Terbaru</h2>
              <Link href="/news" class="inline-flex items-center gap-1 text-[12px] font-black text-brand-emerald hover:underline">
                Semua
                <ChevronRight :size="15" :stroke-width="2.2" aria-hidden="true" />
              </Link>
            </div>
            <div>
              <article
                v-for="(headline, index) in headlines"
                :key="`${headline.slug}-${index}`"
                class="group border-b border-brand-border py-4"
              >
                <div class="grid grid-cols-[112px_minmax(0,1fr)] items-start gap-4">
                  <Link :href="headline.slug ? `/news/${headline.slug}` : '/news'" class="block aspect-[4/3] overflow-hidden bg-brand-soft">
                    <img
                      :src="headline.image"
                      :alt="headline.text"
                      loading="lazy"
                      class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.03]"
                    />
                  </Link>
                  <div class="min-w-0">
                    <div class="mb-2 flex items-start justify-between gap-3 text-[10px] font-black uppercase tracking-[0.08em]">
                      <span class="min-w-0 break-words text-brand-emerald">{{ headline.ticker }}</span>
                      <time class="shrink-0 whitespace-nowrap font-mono text-[11px] font-medium text-brand-muted">{{ headline.time }} WIB</time>
                    </div>
                    <h3 class="m-0 text-[18px] font-bold leading-snug tracking-[-0.015em]">
                      <Link :href="headline.slug ? `/news/${headline.slug}` : '/news'" class="transition-colors group-hover:text-brand-emerald">
                        {{ $formatEditorialTitle(headline.text) }}
                      </Link>
                    </h3>
                  </div>
                </div>
              </article>
            </div>
          </aside>
        </div>
      </section>

      <section class="border-b border-brand-border px-4 py-10 sm:px-6 sm:py-14 lg:px-12" aria-labelledby="articles-title">
        <div class="flex items-end justify-between gap-5 border-b-4 border-brand-ink pb-4">
          <h2 id="articles-title" class="m-0 text-[clamp(24px,2.5vw,32px)] font-black leading-tight tracking-[-0.045em]">Artikel Pilihan</h2>
          <Link href="/artikel" class="inline-flex shrink-0 items-center gap-2 text-[12px] font-black text-brand-emerald hover:underline">
            Semua artikel
            <ArrowRight :size="16" :stroke-width="2" aria-hidden="true" />
          </Link>
        </div>

        <div class="grid grid-cols-1 border-b border-brand-border sm:grid-cols-2 lg:grid-cols-4">
          <article
            v-for="(article, index) in supportingArticles"
            :key="`${article.slug}-${index}`"
            class="group grid min-w-0 grid-cols-[100px_minmax(0,1fr)] gap-4 border-b border-brand-border py-5 last:border-b-0 sm:grid-cols-1 sm:gap-0 sm:border-b-0 sm:py-6 sm:px-4 sm:first:pl-0 sm:last:pr-0 sm:border-r sm:border-brand-border sm:[&:nth-child(2n)]:border-r-0 lg:[&:nth-child(2n)]:border-r lg:last:border-r-0 lg:px-4 lg:first:pl-0 lg:last:pr-0"
          >
            <Link :href="article.slug ? `/artikel/${article.slug}` : '/artikel'" class="block aspect-[4/3] overflow-hidden bg-brand-soft sm:aspect-[16/10]">
              <img
                :src="article.image"
                :alt="article.title"
                width="900"
                height="600"
                loading="lazy"
                class="h-full w-full object-cover transition duration-500 group-hover:scale-[1.015]"
              >
            </Link>
            <div class="sm:pt-4">
              <h3 class="m-0 text-[18px] font-bold leading-snug tracking-[-0.02em]">
                <Link :href="article.slug ? `/artikel/${article.slug}` : '/artikel'" class="transition-colors group-hover:text-brand-emerald">
                  {{ $formatEditorialTitle(article.title) }}
                </Link>
              </h3>
              <time class="mt-2.5 block font-mono text-[11px] text-brand-muted">{{ article.date }}</time>
            </div>
          </article>
        </div>
      </section>

      <section class="border-b border-brand-border px-4 py-12 sm:px-6 sm:py-14 lg:px-12 lg:py-16" aria-labelledby="research-title">
        <!-- TOP: Header & Interactive Sector Filter Bar -->
        <div class="shrink-0">
          <div class="flex flex-col justify-between gap-5 border-b-2 border-brand-ink pb-5 dark:border-brand-border sm:flex-row sm:items-end">
            <div>
              <h2 id="research-title" class="m-0 text-[clamp(24px,2.5vw,32px)] font-black leading-tight tracking-[-0.045em] text-brand-ink dark:text-white">
                Research Desk
              </h2>
              <p class="mt-3 max-w-[58ch] text-[15px] leading-7 text-brand-muted dark:text-[#9ca3af]">
                Laporan fundamental dengan target harga, estimasi kinerja, dan thesis investasi yang dapat ditelusuri.
              </p>
            </div>
            <Link
              href="/katalog"
              class="inline-flex shrink-0 items-center gap-2 text-[12px] font-black text-brand-emerald hover:underline dark:text-emerald-400"
            >
              Buka Katalog Lengkap
              <ArrowRight :size="16" :stroke-width="2" aria-hidden="true" />
            </Link>
          </div>

          <!-- Sector Filter Tabs -->
          <div class="mt-2 flex items-center justify-between border-b border-brand-border">
            <div class="no-scrollbar flex items-center gap-0 overflow-x-auto">
              <button
                v-for="sector in sectorTabs"
                :key="sector"
                type="button"
                @click="activeSector = sector"
                :class="[
                  activeSector === sector
                    ? 'border-b-2 border-brand-emerald font-bold text-brand-emerald'
                    : 'border-b-2 border-transparent font-medium text-brand-muted hover:text-brand-ink dark:text-[#9ca3af] dark:hover:text-white',
                  'shrink-0 px-3 py-3 text-[11px] font-mono uppercase tracking-[0.04em] transition-colors -mb-px sm:px-4'
                ]"
              >
                {{ sector }}
              </button>
            </div>
            <div class="hidden xl:flex items-center gap-3 font-mono text-[11px] text-brand-muted dark:text-[#8e9893] py-2">
              <span>COVERAGE: <strong class="text-brand-ink dark:text-white">IDX80</strong></span>
              <span aria-hidden="true">/</span>
              <span>UPDATE: <strong class="text-brand-ink dark:text-white">HARIAN</strong></span>
            </div>
          </div>
        </div>

        <!-- MAIN 2-PANEL BRUTALIST CONTENT (Zero overlap, fills height) -->
        <div class="my-8 grid grid-cols-1 gap-0 border border-brand-border bg-brand-surface dark:border-[#202723] dark:bg-[#121614] lg:grid-cols-12">

          <!-- LEFT PANEL: Spotlight Research Deep Dive (5 cols) -->
          <div class="flex flex-col justify-between border-b border-brand-border bg-brand-soft/40 p-5 dark:border-[#202723] dark:bg-[#141916] sm:p-7 lg:col-span-5 lg:border-b-0 lg:border-r lg:p-8">
            <div>
              <div class="flex items-center justify-between gap-3 border-b border-brand-border/60 pb-3 text-[11px] font-mono uppercase tracking-wider dark:border-[#202723]">
                <span class="font-bold text-brand-emerald dark:text-emerald-400">Spotlight Emiten</span>
                <time class="text-brand-muted dark:text-[#8e9893]">{{ featuredResearch.date }}</time>
              </div>

              <div class="mt-5 aspect-[16/7] overflow-hidden bg-brand-soft dark:bg-[#18201b]">
                <img
                  :src="featuredResearch.image"
                  :alt="`Riset ${featuredResearch.ticker}`"
                  width="900"
                  height="400"
                  loading="lazy"
                  class="h-full w-full object-cover grayscale-[0.15] transition duration-500 ease-[cubic-bezier(0.32,0.72,0,1)] hover:scale-[1.02]"
                >
              </div>

              <div class="mt-4 flex items-baseline justify-between gap-3">
                <div class="flex min-w-0 items-center gap-2.5">
                  <span class="shrink-0 font-mono text-[24px] lg:text-[28px] font-black tracking-tight text-brand-ink dark:text-white">
                    {{ featuredResearch.ticker }}
                  </span>
                  <span class="max-w-[130px] truncate font-mono text-[10px] font-black px-2 py-0.5" :class="getRatingBadgeClass(featuredResearch.rating)" :title="featuredResearch.rating">
                    {{ featuredResearch.rating }}
                  </span>
                </div>
                <div class="text-right font-mono">
                  <span class="text-[10px] uppercase text-brand-muted block">Target Harga</span>
                  <span class="text-[16px] font-black text-brand-ink dark:text-white">{{ featuredResearch.targetPrice }}</span>
                </div>
              </div>

              <h3 class="mt-4 text-[18px] lg:text-[22px] font-bold leading-snug tracking-[-0.02em] text-brand-ink dark:text-white">
                <Link :href="featuredResearch.slug ? `/katalog/${featuredResearch.slug}` : '/katalog'" class="hover:text-brand-emerald transition-colors">
                  {{ featuredResearch.headline }}
                </Link>
              </h3>

              <!-- Institutional Metrics Hairline Grid -->
              <div class="mt-5 grid grid-cols-2 gap-x-5 gap-y-4 border-y border-brand-border py-4 dark:border-[#202723]">
                <div>
                  <span class="block font-mono text-[10px] uppercase text-brand-muted dark:text-[#8e9893]">Estimasi Upside</span>
                  <strong class="font-mono text-[16px] font-black text-brand-emerald dark:text-emerald-400">{{ featuredResearch.upside }}</strong>
                </div>
                <div>
                  <span class="block font-mono text-[10px] uppercase text-brand-muted dark:text-[#8e9893]">Sektor</span>
                  <strong class="font-mono text-[13px] font-bold text-brand-ink dark:text-neutral-200 truncate block">{{ featuredResearch.sector }}</strong>
                </div>
                <div>
                  <span class="block font-mono text-[10px] uppercase text-brand-muted dark:text-[#8e9893]">Metodologi</span>
                  <strong class="font-mono text-[12px] font-bold text-brand-ink dark:text-neutral-300">DCF & Multiples</strong>
                </div>
                <div>
                  <span class="block font-mono text-[10px] uppercase text-brand-muted dark:text-[#8e9893]">Akses Laporan</span>
                  <strong class="font-mono text-[12px] font-bold text-brand-emerald dark:text-emerald-400">Excel + PDF</strong>
                </div>
              </div>
            </div>

            <div class="mt-6 pt-5 border-t border-brand-border/60 dark:border-[#202723] flex items-center justify-between gap-4">
              <Link
                :href="featuredResearch.slug ? `/katalog/${featuredResearch.slug}` : '/katalog'"
                class="inline-flex items-center gap-2 text-[12px] font-mono font-bold text-brand-emerald hover:underline dark:text-emerald-400"
              >
                Baca Thesis Lengkap
                <ArrowRight :size="14" />
              </Link>
              <span class="font-mono text-[11px] text-brand-muted uppercase">Research note</span>
            </div>
          </div>

          <!-- RIGHT PANEL: Research Feed Table (7 cols) -->
          <div class="flex flex-col divide-y divide-brand-border dark:divide-[#202723] lg:col-span-7">

            <!-- Table Column Labels -->
            <div class="hidden grid-cols-[115px_1fr_125px] items-center border-b border-brand-border bg-brand-soft/50 px-6 py-3 font-mono text-[11px] uppercase tracking-wider text-brand-muted dark:border-[#202723] dark:bg-[#161d19] dark:text-[#8e9893] sm:grid">
              <div>Emiten</div>
              <div>Thesis & Headline Riset</div>
              <div class="text-right">Target</div>
            </div>

            <!-- Feed Rows -->
            <div class="divide-y divide-brand-border/70 dark:divide-[#1a211e]">
              <Link
                v-for="(item, idx) in displayedResearches"
                :key="`${item.ticker}-${idx}`"
                :href="item.slug ? `/katalog/${item.slug}` : '/katalog'"
                class="group flex flex-col sm:grid sm:grid-cols-[115px_1fr_125px] items-start sm:items-center gap-2 sm:gap-4 px-5 sm:px-6 py-3.5 lg:py-3 transition-colors hover:bg-brand-soft dark:hover:bg-[#161d19]"
              >
                <!-- Col 1: Ticker & Rating -->
                <div class="flex min-w-0 max-w-full sm:flex-col items-center sm:items-start gap-2 sm:gap-1 shrink-0">
                  <strong class="font-mono text-[13px] font-black text-brand-ink dark:text-white group-hover:text-brand-emerald transition-colors whitespace-nowrap">
                    {{ item.ticker }}
                  </strong>
                  <div class="flex min-w-0 max-w-full items-center gap-1.5">
                    <span class="min-w-0 max-w-full truncate font-mono text-[9px] font-bold px-1.5 py-px" :class="getRatingBadgeClass(item.rating)" :title="item.rating">
                      {{ item.rating }}
                    </span>

                  </div>
                </div>

                <!-- Col 2: Headline -->
                <div class="min-w-0 pr-2">
                  <p class="m-0 text-[13.5px] lg:text-[14px] font-semibold leading-snug tracking-[-0.01em] text-brand-ink group-hover:text-brand-emerald dark:text-neutral-100 dark:group-hover:text-emerald-400 line-clamp-2 transition-colors">
                    {{ item.headline || item.name }}
                  </p>
                  <time class="mt-1 block font-mono text-[11px] text-brand-muted dark:text-[#8e9893]">{{ item.date }}</time>
                </div>

                <!-- Col 3: Target & Upside -->
                <div class="flex sm:flex-col justify-between sm:justify-center items-end w-full sm:w-auto shrink-0 text-right">
                  <span class="font-mono text-[13px] font-bold text-brand-ink dark:text-neutral-200">{{ item.targetPrice }}</span>
                  <span class="font-mono text-[11px] font-bold text-brand-emerald dark:text-emerald-400">{{ item.upside }}</span>
                </div>
              </Link>
            </div>

          </div>

        </div>

        <!-- BOTTOM: Brutalist Subscription Value Hook & Katalog Link Bar -->
        <div class="flex flex-col items-stretch justify-between gap-5 border-t-2 border-brand-ink pt-5 dark:border-brand-border sm:flex-row sm:items-center">
          <div class="flex items-center gap-3">
            <div class="h-2 w-2 bg-brand-emerald shrink-0"></div>
            <p class="m-0 text-[13px] font-medium text-brand-muted dark:text-[#9ca3af]">
              <strong class="font-bold text-brand-ink dark:text-white">120+ Laporan Fundamental & Model Valuasi Excel</strong> - diperbarui tiap rilis lapkeu & aksi korporasi.
            </p>
          </div>

          <div class="flex items-center gap-3">
            <Link
              :href="isPaidSubscriber ? '/profile' : '/langganan'"
              class="inline-flex items-center justify-center gap-2 bg-brand-ink dark:bg-white text-white dark:text-black px-5 py-2.5 text-[12px] font-mono font-black uppercase tracking-wider hover:bg-brand-emerald dark:hover:bg-brand-emerald dark:hover:text-white transition-colors"
            >
              <span>{{ isPaidSubscriber ? 'Akses Premium Aktif' : (isTrial ? 'Upgrade Langganan' : 'Langganan') }}</span>
              <ArrowRight :size="13" />
            </Link>
          </div>
        </div>
      </section>

      <section class="border-b border-brand-border px-4 py-12 sm:px-6 sm:py-14 lg:px-12 lg:py-16" aria-labelledby="intelligence-title">
        <div class="flex flex-col justify-between gap-5 border-b-2 border-brand-ink pb-5 dark:border-brand-border sm:flex-row sm:items-end">
          <div>
            <p class="mb-3 font-mono text-[10px] font-bold uppercase tracking-[0.18em] text-brand-emerald dark:text-emerald-400">Market intelligence</p>
            <h2 id="intelligence-title" class="m-0 max-w-[18ch] text-[clamp(24px,2.5vw,32px)] font-black leading-tight tracking-[-0.045em]">Alat untuk membaca pasar sebelum mengambil posisi</h2>
          </div>
          <Link
            href="/langganan"
            class="inline-flex shrink-0 items-center gap-2 text-[12px] font-black text-brand-emerald hover:underline dark:text-emerald-400"
          >
            Lihat akses lengkap
            <ArrowRight :size="16" :stroke-width="2" aria-hidden="true" />
          </Link>
        </div>

        <div class="mt-8 grid grid-cols-1 gap-px border border-brand-border bg-brand-border dark:border-[#202723] dark:bg-[#202723] sm:grid-cols-2 lg:grid-cols-12">
          <article class="group flex min-w-0 flex-col justify-between overflow-hidden bg-brand-surface dark:bg-[#121614] sm:min-h-[360px] lg:col-span-7">
            <div class="grid flex-1 grid-cols-1 sm:grid-cols-[1.05fr_0.95fr]">
              <div class="flex flex-col justify-between p-6 sm:p-8">
                <div>
                  <span class="font-mono text-[10px] uppercase tracking-[0.16em] text-brand-emerald dark:text-emerald-400">Makro harian</span>
                  <h3 class="mt-5 text-[24px] font-black leading-[1.02] tracking-[-0.035em] text-brand-ink dark:text-white">Desk Brief</h3>
                  <p class="mt-4 max-w-[34ch] text-[14px] leading-6 text-brand-muted dark:text-[#9ca3af]">
                    Regime makro, rotasi sektor, dan arus modal yang perlu dibaca sebelum pasar dibuka.
                  </p>
                </div>
                <Link href="/desk-brief" class="mt-8 inline-flex items-center gap-2 text-[12px] font-mono font-bold text-brand-emerald hover:underline dark:text-emerald-400">
                  Baca briefing pagi
                  <ArrowRight :size="14" aria-hidden="true" />
                </Link>
              </div>
              <div class="relative aspect-[16/9] overflow-hidden bg-brand-soft dark:bg-[#18201b] sm:aspect-auto sm:min-h-[190px]">
                <img src="https://images.unsplash.com/photo-1559526324-593bc073d938?auto=format&fit=crop&w=900&q=80" alt="Tampilan meja kerja dan grafik pasar untuk Desk Brief" width="900" height="700" loading="lazy" class="h-full w-full object-cover grayscale-[0.1] transition duration-500 ease-[cubic-bezier(0.32,0.72,0,1)] group-hover:scale-[1.025]" />
              </div>
            </div>
          </article>

          <article class="group flex min-w-0 flex-col justify-between overflow-hidden bg-[#101512] text-white dark:bg-[#101512] sm:min-h-[360px] lg:col-span-5">
            <div class="relative aspect-[16/9] overflow-hidden bg-[#18241e] sm:aspect-auto sm:h-44">
              <img src="https://images.unsplash.com/photo-1611974789855-9c2a0a7236a3?auto=format&fit=crop&w=900&q=80" alt="Layar data pasar untuk Watchlist BEI" width="900" height="500" loading="lazy" class="h-full w-full object-cover opacity-80 transition duration-500 ease-[cubic-bezier(0.32,0.72,0,1)] group-hover:scale-[1.025] group-hover:opacity-100" />
            </div>
            <div class="flex flex-1 flex-col justify-between p-6 sm:p-8">
              <div>
                <h3 class="text-[24px] font-black leading-[1.02] tracking-[-0.035em]">Watchlist BEI</h3>
                <p class="mt-4 max-w-[35ch] text-[14px] leading-6 text-neutral-400">Screener harian untuk menghubungkan momentum harga dengan margin of safety fundamental.</p>
              </div>
              <Link href="/desk-brief/watchlist" class="mt-8 inline-flex items-center gap-2 text-[12px] font-mono font-bold text-emerald-300 hover:underline">
                Buka watchlist
                <ArrowRight :size="14" aria-hidden="true" />
              </Link>
            </div>
          </article>

          <article class="group flex min-w-0 flex-col justify-between overflow-hidden bg-brand-surface dark:bg-[#121614] sm:min-h-[330px] lg:col-span-5">
            <div class="flex flex-1 flex-col justify-between p-6 sm:p-8">
              <div>
                <span class="font-mono text-[10px] uppercase tracking-[0.16em] text-brand-emerald dark:text-emerald-400">Struktur emiten</span>
                <h3 class="mt-5 text-[24px] font-black leading-[1.02] tracking-[-0.035em] text-brand-ink dark:text-white">Ownership Intelligence</h3>
                <p class="mt-4 max-w-[35ch] text-[14px] leading-6 text-brand-muted dark:text-[#9ca3af]">Peta pengendali, relasi usaha, dan transaksi kepemilikan untuk membaca siapa yang bergerak di balik emiten.</p>
              </div>
              <Link href="/desk-brief/ownership-intelligence" class="mt-8 inline-flex items-center gap-2 text-[12px] font-mono font-bold text-brand-emerald hover:underline dark:text-emerald-400">
                Lihat ownership map
                <ArrowRight :size="14" aria-hidden="true" />
              </Link>
            </div>
            <div class="relative aspect-[16/9] overflow-hidden border-t border-brand-border bg-brand-soft dark:border-[#202723] dark:bg-[#18201b] sm:aspect-auto sm:h-36">
              <img src="https://images.unsplash.com/photo-1556761175-b413da4baf72?auto=format&fit=crop&w=900&q=80" alt="Tim korporasi yang merepresentasikan struktur kepemilikan perusahaan" width="900" height="500" loading="lazy" class="h-full w-full object-cover opacity-80 transition duration-500 ease-[cubic-bezier(0.32,0.72,0,1)] group-hover:scale-[1.025] group-hover:opacity-100" />
            </div>
          </article>

          <article class="group flex min-w-0 flex-col justify-between overflow-hidden bg-brand-surface dark:bg-[#121614] sm:min-h-[330px] lg:col-span-7">
            <div class="grid flex-1 grid-cols-1 sm:grid-cols-[0.9fr_1.1fr]">
              <div class="relative aspect-[16/9] min-w-0 overflow-hidden bg-brand-soft dark:bg-[#18201b] sm:aspect-auto sm:min-h-[190px]">
                <img src="https://images.unsplash.com/photo-1460925895917-afdab827c52f?auto=format&fit=crop&w=900&q=80" alt="Dashboard analitik untuk Avenir Terminal" width="900" height="700" loading="lazy" class="h-full w-full object-cover transition duration-500 ease-[cubic-bezier(0.32,0.72,0,1)] group-hover:scale-[1.025]" />
              </div>
              <div class="flex flex-col justify-between p-6 sm:p-8">
                <div>
                  <span class="font-mono text-[10px] uppercase tracking-[0.16em] text-brand-emerald dark:text-emerald-400">Workstation emiten</span>
                  <h3 class="mt-5 text-[24px] font-black leading-[1.02] tracking-[-0.035em] text-brand-ink dark:text-white">Avenir Terminal</h3>
                  <p class="mt-4 max-w-[35ch] text-[14px] leading-6 text-brand-muted dark:text-[#9ca3af]">Finansial historis, valuasi peers, dan model DCF, PBV, serta PE dalam satu ruang kerja.</p>
                </div>
                <Link href="/avenir-terminal" rel="nofollow" class="mt-8 inline-flex items-center gap-2 text-[12px] font-mono font-bold text-brand-emerald hover:underline dark:text-emerald-400">
                  Buka terminal
                  <ArrowRight :size="14" aria-hidden="true" />
                </Link>
              </div>
            </div>
          </article>
        </div>

        <div class="mt-4 flex items-center justify-between gap-4 text-[11px] font-mono uppercase tracking-[0.14em] text-brand-muted dark:text-[#8e9893]">
          <span>Avenir Intelligence Suite</span>
          <span class="text-right">Data, konteks, keputusan</span>
        </div>
      </section>

      <!-- Clean Minimalist High-Conversion CTA Section -->
      <section class="px-4 py-12 sm:px-6 sm:py-16 lg:px-12" aria-labelledby="subscription-title">
        <div class="relative overflow-hidden border border-brand-ink bg-brand-ink p-7 text-white sm:p-10 lg:p-14 dark:border-[#2b3830] dark:bg-[#111713]">
          <div class="absolute right-0 top-0 h-full w-1/3 border-l border-white/10 bg-emerald-950/20" aria-hidden="true"></div>
          <div class="relative grid grid-cols-1 gap-10 lg:grid-cols-[1.25fr_0.75fr] lg:items-center lg:gap-16">
            <div>
              <p class="font-mono text-[10px] font-bold uppercase tracking-[0.18em] text-emerald-300">Akses penuh</p>
              <h2 id="subscription-title" class="mt-4 max-w-[15ch] text-[clamp(2rem,3.8vw,3.4rem)] font-black leading-[0.98] tracking-[-0.045em] text-white">
                Baca lebih dalam sebelum mengambil posisi.
              </h2>
              <p class="mt-5 max-w-[52ch] text-[15px] leading-7 text-slate-300">
                Satu akses untuk Research Desk, Desk Brief, Avenir Terminal, dan seluruh artikel premium Avenir Research.
              </p>

              <div class="mt-7 grid max-w-[560px] grid-cols-1 gap-3 text-[11px] font-mono uppercase tracking-[0.08em] text-slate-400 sm:grid-cols-3 sm:gap-5">
                <span class="border-l border-emerald-400/70 pl-3">Thesis fundamental</span>
                <span class="border-l border-emerald-400/70 pl-3">Data emiten</span>
                <span class="border-l border-emerald-400/70 pl-3">Model valuasi</span>
              </div>
            </div>

            <div class="relative flex flex-col gap-4 lg:items-start">
              <button
                v-if="user && props.isEligibleForTrial"
                type="button"
                :disabled="activatingTrial"
                class="v2-cta-button group inline-flex min-h-12 w-full sm:w-auto items-center justify-center gap-3 bg-brand-emerald px-6 text-[13px] font-bold text-white transition duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:bg-emerald-400 hover:text-[#07110b] active:scale-[0.99] disabled:cursor-wait disabled:opacity-65"
                @click="handleActivateTrial"
              >
                <span>{{ activatingTrial ? 'Memproses...' : 'Aktifkan 7-Hari Trial Gratis' }}</span>
                <ArrowRight :size="15" class="transition-transform duration-300 group-hover:translate-x-1" />
              </button>

              <Link
                v-else
                href="/langganan"
                class="v2-cta-button group inline-flex min-h-12 w-full sm:w-auto items-center justify-center gap-3 bg-brand-emerald px-6 text-[13px] font-bold text-white transition duration-300 ease-[cubic-bezier(0.32,0.72,0,1)] hover:bg-emerald-400 hover:text-[#07110b] active:scale-[0.99]"
              >
                <span>Lihat Paket Langganan</span>
                <ArrowRight :size="15" class="transition-transform duration-300 group-hover:translate-x-1" />
              </Link>

              <div v-if="!user" class="flex flex-wrap items-center gap-x-2 pt-1 text-xs text-slate-400">
                <span>Belum punya akun?</span>
                <button
                  type="button"
                  class="font-semibold text-slate-200 underline underline-offset-4 transition-colors hover:text-emerald-400"
                  @click="openAuth('register')"
                >
                  Daftar gratis
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>
    </main>

    <Footer />
  </div>
</template>
