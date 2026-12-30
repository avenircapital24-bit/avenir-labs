<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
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

const tickerPaused = ref(false);
const tickerDuration = ref('42s');
const tickerWindowRef = ref(null);
const tickerItemsRef = ref(null);
let tickerObserver = null;

const updateTickerDuration = () => {
  const el = tickerItemsRef.value;
  if (!el) return;
  const seconds = Math.max(35, Math.round(el.scrollWidth / 31));
  tickerDuration.value = `${seconds}s`;
};

const toggleTicker = () => {
  tickerPaused.value = !tickerPaused.value;
  if (!tickerPaused.value && tickerWindowRef.value) {
    tickerWindowRef.value.scrollLeft = 0;
  }
};

onMounted(() => {
  updateTickerDuration();
  if (typeof ResizeObserver !== 'undefined' && tickerItemsRef.value) {
    tickerObserver = new ResizeObserver(updateTickerDuration);
    tickerObserver.observe(tickerItemsRef.value);
  }
});

onBeforeUnmount(() => {
  if (tickerObserver) {
    tickerObserver.disconnect();
    tickerObserver = null;
  }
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
  { ticker: 'BBCA IJ', name: 'Bank Central Asia Tbk', headline: 'BBCA: Ekspansi Margin dan Efisiensi Operasional Topang Kinerja Kuartal I', sector: 'Perbankan', targetPrice: 'Rp 11.600', upside: '+18,7%', rating: 'BUY', date: '14 Mei 2026', slug: 'bbca', image: '/images/home/jakarta-skyline.webp', has_pdf: true },
  { ticker: 'BBRI IJ', name: 'Bank Rakyat Indonesia Tbk', headline: 'BBRI: Pertumbuhan Kredit Ultra Mikro Mengakselerasi Return on Equity', sector: 'Perbankan', targetPrice: 'Rp 5.900', upside: '+14,6%', rating: 'BUY', date: '8 Mei 2026', slug: 'bbri', image: '/images/home/jakarta-business.webp', has_pdf: true },
  { ticker: 'BMRI IJ', name: 'Bank Mandiri Tbk', headline: 'BMRI: Digital Banking Livin Perkuat Struktur Pendanaan Murah CASA', sector: 'Perbankan', targetPrice: 'Rp 7.800', upside: '+15,2%', rating: 'BUY', date: '5 Mei 2026', slug: 'bmri', image: '/images/home/jakarta-towers.webp', has_pdf: true },
  { ticker: 'BBNI IJ', name: 'Bank Negara Indonesia Tbk', headline: 'BBNI: Transformasi Kualitas Aset & Perluasan Segmen Korporasi Blue Chip', sector: 'Perbankan', targetPrice: 'Rp 6.200', upside: '+16,8%', rating: 'BUY', date: '2 Mei 2026', slug: 'bbni', image: '/images/home/jakarta-skyline.webp', has_pdf: true },
  { ticker: 'TLKM IJ', name: 'Telkom Indonesia Tbk', headline: 'TLKM: Monetisasi Infra Data Center & Sinergi Fixed-Mobile Convergence', sector: 'Telekomunikasi', targetPrice: 'Rp 4.250', upside: '+16,2%', rating: 'BUY', date: '12 Mei 2026', slug: 'tlkm', image: '/images/home/jakarta-towers.webp', has_pdf: true },
  { ticker: 'ICBP IJ', name: 'Indofood CBP Sukses Makmur Tbk', headline: 'ICBP: Permintaan Mi Instan Global dan Daya Beli Domestik Tetap Resilien', sector: 'Konsumer', targetPrice: 'Rp 12.100', upside: '+11,4%', rating: 'BUY', date: '7 Mei 2026', slug: 'icbp', image: '/images/home/jakarta-business.webp', has_pdf: true },
];

const defaultInsight = [
  { title: 'Outlook IHSG: Menguji Resistance 7.400, Apa Sinyalnya?', date: '15 Mei 2026', image: '/images/home/jakarta-skyline.webp', slug: 'outlook-ihsg', excerpt: 'Data, konteks makro, dan fundamental untuk membaca arah pasar dengan lebih jernih.' },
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

const cleanCopy = (value) => (typeof value === 'string' ? value.replace(/[—–]/g, '-') : value);

const researches = computed(() => {
  const source = props.risetUnggulan?.length ? props.risetUnggulan : defaultRiset;
  return source.map((research, index) => ({
    ...research,
    name: cleanCopy(research.name),
    headline: cleanCopy(research.headline || research.name),
    image: research.image || fallbackImages[index % fallbackImages.length],
    rating: String(research.rating || '').trim().toUpperCase(),
  }));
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
    if (target.includes('konsum') && (s.includes('konsum') || s.includes('consumer') || s.includes('food') || s.includes('retail') || t.startsWith('IC') || t.startsWith('AS') || t.startsWith('AM') || t.startsWith('CM') || t.startsWith('UN'))) return true;
    if (target.includes('energi') && (s.includes('energi') || s.includes('energy') || s.includes('tambang') || t.startsWith('AD') || t.startsWith('MD') || t.startsWith('PT') || t.startsWith('AK'))) return true;
    if (target.includes('tekno') && (s.includes('tekno') || s.includes('tech') || t.startsWith('MU') || t.startsWith('AV') || t.startsWith('GO') || t.startsWith('BU') || t.startsWith('DU'))) return true;
    return s.includes(target);
  });
  return matched.length > 0 ? matched : all;
});

const featuredResearch = computed(() => filteredResearches.value[0] || defaultRiset[0]);

const displayedResearches = computed(() => {
  const list = filteredResearches.value;
  if (list.length > 1) {
    return list.slice(1, 6);
  }
  return list;
});

const researchTickerLabel = (item) => {
  const ticker = String(item?.ticker ?? '').trim();
  if (!ticker || ticker.toUpperCase() === 'N/A' || ticker === '-') return 'Tematik';
  return ticker;
};

const researchRatingLabel = (item) => {
  const rating = String(item?.rating ?? '').trim().toUpperCase();
  return rating || 'Tanpa rekomendasi';
};

const isNoTarget = (price) => {
  const val = String(price ?? '').trim();
  return !val || val === '-' || val === '—' || /tidak ada target|tanpa target/i.test(val);
};

const upsideClass = (upside) => {
  const val = String(upside ?? '').trim();
  if (!val || val === '—' || val === '-') return 'text-brand-muted';
  if (val.includes('-')) return 'text-status-down';
  return 'text-status-up';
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
const leadArticleDek = computed(() => {
  const excerpt = cleanCopy(String(leadArticle.value?.excerpt ?? '').trim());
  return excerpt || 'Data, konteks makro, dan fundamental untuk membaca arah pasar dengan lebih jernih.';
});
const supportingArticles = computed(() => articles.value.slice(1, 5));

const auth = computed(() => page.props.auth ?? {});
const user = computed(() => auth.value.user ?? null);
const isPaidSubscriber = computed(() => Boolean(auth.value.isPaidSubscriber));
const isTrial = computed(() => Boolean(auth.value.isTrial));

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
    <meta property="og:image" content="/images/og-avenirlabs.png" />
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

  <div class="avenir-v2 editorial-bg-theme min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased selection:bg-brand-primary selection:text-brand-primary-ink">
    <a href="#v2-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="home" @auth-request="openAuth" />

    <main id="v2-main" tabindex="-1" class="home-main">
      <!-- Market Brief Marquee Strip -->
      <section
        class="ticker"
        :data-running="!tickerPaused ? '' : null"
        :data-paused="tickerPaused ? 'true' : 'false'"
        :style="{ '--ticker-time': tickerDuration }"
        aria-label="Market Brief"
      >
        <div class="home-wrap tickrow">
          <div class="ticker-heading">
            <strong>Market Brief</strong>
            <button
              class="ticker-toggle"
              type="button"
              :aria-label="tickerPaused ? 'Putar Market Brief' : 'Jeda Market Brief'"
              :aria-pressed="tickerPaused"
              @click="toggleTicker"
            >
              <span aria-hidden="true">{{ tickerPaused ? '▶' : 'Ⅱ' }}</span>
            </button>
          </div>

          <div ref="tickerWindowRef" class="ticker-window">
            <div class="ticker-track">
              <div ref="tickerItemsRef" class="ticker-items">
                <Link
                  v-for="(headline, index) in headlines"
                  :key="`brief-${headline.slug}-${index}`"
                  :href="headline.slug ? `/news/${headline.slug}` : '/news'"
                >
                  <span>{{ $formatEditorialTitle(headline.text) }}</span>
                  <time>{{ headline.time }}</time>
                </Link>
              </div>
              <div v-if="!tickerPaused" class="ticker-items ticker-copy" aria-hidden="true">
                <Link
                  v-for="(headline, index) in headlines"
                  :key="`brief-copy-${headline.slug}-${index}`"
                  :href="headline.slug ? `/news/${headline.slug}` : '/news'"
                  tabindex="-1"
                >
                  <span>{{ $formatEditorialTitle(headline.text) }}</span>
                  <time>{{ headline.time }}</time>
                </Link>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Lead Section: Main Story + Berita Terbaru -->
      <section class="home-lead" aria-labelledby="lead-title">
        <div class="home-wrap columns">
          <article class="mainstory">
            <Link :href="leadArticle.slug ? `/artikel/${leadArticle.slug}` : '/artikel'" class="mainstory-cover">
              <img
                :src="leadArticle.image || fallbackImages[0]"
                width="1600"
                height="901"
                :alt="leadArticle.title"
                fetchpriority="high"
              >
            </Link>
            <div class="mainstory-body">
              <p class="tag">Insight Pilihan</p>
              <h1 id="lead-title">
                <Link :href="leadArticle.slug ? `/artikel/${leadArticle.slug}` : '/artikel'">
                  {{ $formatEditorialTitle(leadArticle.title) }}
                </Link>
              </h1>
              <p class="dek">{{ leadArticleDek }}</p>
              <p class="meta">
                <strong>Avenir Research</strong>
                <time>{{ leadArticle.date }}</time>
              </p>
            </div>
          </article>

          <aside class="latest" aria-labelledby="latest-title">
            <div class="sectionhead">
              <h2 id="latest-title">Berita Terbaru</h2>
              <Link href="/news">Semua</Link>
            </div>
            <div>
              <article v-for="(headline, index) in headlines" :key="`${headline.slug}-${index}`">
                <Link :href="headline.slug ? `/news/${headline.slug}` : '/news'">
                  <img
                    :src="headline.image"
                    :alt="headline.text"
                    loading="lazy"
                  />
                  <div>
                    <p class="meta"><time>{{ headline.time }} WIB</time></p>
                    <h3>{{ $formatEditorialTitle(headline.text) }}</h3>
                  </div>
                </Link>
              </article>
            </div>
          </aside>
        </div>
      </section>

      <!-- Artikel Pilihan -->
      <section class="homepage-section" aria-labelledby="articles-title">
        <div class="home-wrap">
          <div class="sectionhead">
            <h2 id="articles-title">Artikel Pilihan</h2>
            <Link href="/artikel">Semua artikel</Link>
          </div>

          <div class="article-grid">
            <article v-for="(article, index) in supportingArticles" :key="`${article.slug}-${index}`">
              <Link :href="article.slug ? `/artikel/${article.slug}` : '/artikel'">
                <img
                  :src="article.image"
                  :alt="article.title"
                  width="900"
                  height="600"
                  loading="lazy"
                >
                <h3>{{ $formatEditorialTitle(article.title) }}</h3>
                <time>{{ article.date }}</time>
              </Link>
            </article>
          </div>
        </div>
      </section>

      <!-- Research Desk -->
      <section class="homepage-section research-s" aria-labelledby="research-title">
        <div class="home-wrap">
          <div class="sectionhead">
            <div>
              <h2 id="research-title">Research Desk</h2>
              <p class="dek">Laporan fundamental dengan target harga, estimasi kinerja, dan thesis investasi yang dapat ditelusuri.</p>
            </div>
            <Link href="/katalog">Buka Katalog Lengkap</Link>
          </div>

          <div class="filters">
            <button
              v-for="sector in sectorTabs"
              :key="sector"
              type="button"
              :aria-pressed="activeSector === sector"
              @click="activeSector = sector"
            >
              {{ sector }}
            </button>
            <span>Cakupan: Indonesia &amp; AS · Update harian</span>
          </div>

          <div class="researchgrid">
            <!-- Spotlight Emiten -->
            <article class="spot">
              <p class="meta">
                <span>Spotlight Emiten</span>
                <time>{{ featuredResearch.date }}</time>
              </p>

              <Link :href="featuredResearch.slug ? `/katalog/${featuredResearch.slug}` : '/katalog'" class="spot-cover">
                <img
                  :src="featuredResearch.image"
                  :alt="`Riset ${researchTickerLabel(featuredResearch)}`"
                  width="900"
                  height="400"
                  loading="lazy"
                >
              </Link>

              <p class="spotkey">
                <span>{{ researchTickerLabel(featuredResearch) }} · {{ researchRatingLabel(featuredResearch) }}</span>
                <span>
                  TARGET HARGA
                  <b :class="{ 'is-muted': isNoTarget(featuredResearch.targetPrice) }">
                    {{ isNoTarget(featuredResearch.targetPrice) ? 'Tanpa target' : featuredResearch.targetPrice }}
                  </b>
                </span>
              </p>

              <h3>
                <Link :href="featuredResearch.slug ? `/katalog/${featuredResearch.slug}` : '/katalog'">
                  {{ $formatEditorialTitle(featuredResearch.headline) }}
                </Link>
              </h3>

              <dl>
                <div>
                  <dt>ESTIMASI UPSIDE</dt>
                  <dd :class="upsideClass(featuredResearch.upside)">{{ featuredResearch.upside || '—' }}</dd>
                </div>
                <div>
                  <dt>SEKTOR</dt>
                  <dd>{{ featuredResearch.sector || 'Umum' }}</dd>
                </div>
                <div>
                  <dt>METODOLOGI</dt>
                  <dd>DCF &amp; Multiples</dd>
                </div>
                <div>
                  <dt>AKSES LAPORAN</dt>
                  <dd>{{ featuredResearch.has_pdf === false ? 'PDF & Ringkasan' : 'PDF' }}</dd>
                </div>
              </dl>

              <div class="sectionhead spot-foot">
                <Link :href="featuredResearch.slug ? `/katalog/${featuredResearch.slug}` : '/katalog'">Baca Thesis Lengkap</Link>
                <span class="tag">RESEARCH NOTE</span>
              </div>
            </article>

            <!-- Feed Table -->
            <div class="report-list">
              <div class="report-label">
                <span>EMITEN</span>
                <span>THESIS &amp; HEADLINE RISET</span>
                <span>TARGET</span>
              </div>

              <Link
                v-for="(item, idx) in displayedResearches"
                :key="`${researchTickerLabel(item)}-${item.slug || idx}`"
                :href="item.slug ? `/katalog/${item.slug}` : '/katalog'"
              >
                <span>
                  <b>{{ researchTickerLabel(item) }}</b>
                  <small :class="{ 'no-rating': !item.rating }">{{ researchRatingLabel(item) }}</small>
                </span>
                <span>
                  <strong>{{ $formatEditorialTitle(item.headline || item.name) }}</strong>
                  <small>{{ item.date }}</small>
                </span>
                <span>
                  <b :class="{ 'no-target': isNoTarget(item.targetPrice) }">
                    {{ isNoTarget(item.targetPrice) ? '—' : item.targetPrice }}
                  </b>
                  <small :class="isNoTarget(item.targetPrice) ? '' : upsideClass(item.upside)">
                    {{ isNoTarget(item.targetPrice) ? 'Tanpa target' : (item.upside || '—') }}
                  </small>
                </span>
              </Link>
            </div>
          </div>

          <div class="researchfoot">
            <p>Laporan riset fundamental dalam format PDF, diperbarui mengikuti rilis laporan keuangan dan aksi korporasi.</p>
            <Link :href="isPaidSubscriber ? '/profile' : '/langganan'">
              {{ isPaidSubscriber ? 'AKSES PREMIUM AKTIF' : (isTrial ? 'UPGRADE LANGGANAN' : 'LIHAT PAKET LANGGANAN') }}
            </Link>
          </div>
        </div>
      </section>

      <!-- Market Intelligence -->
      <section class="homepage-section" aria-labelledby="intelligence-title">
        <div class="home-wrap">
          <p class="tag">Market Intelligence</p>
          <div class="sectionhead">
            <h2 id="intelligence-title">Alat untuk membaca pasar sebelum mengambil posisi</h2>
            <Link href="/langganan">Lihat akses lengkap</Link>
          </div>

          <div class="product-grid">
            <article>
              <img src="https://images.unsplash.com/photo-1559526324-593bc073d938?auto=format&fit=crop&w=900&q=80" alt="Desk Brief" width="900" height="500" loading="lazy" />
              <div>
                <p class="tag">MAKRO HARIAN</p>
                <h3>Desk Brief</h3>
                <p>Regime makro, rotasi sektor, dan arus modal yang perlu dibaca sebelum pasar dibuka.</p>
                <Link href="/desk-brief" rel="nofollow">Baca briefing pagi</Link>
              </div>
            </article>

            <article>
              <img src="https://images.unsplash.com/photo-1611974789855-9c2a0a7236a3?auto=format&fit=crop&w=900&q=80" alt="Technical Labs" width="900" height="500" loading="lazy" />
              <div>
                <p class="tag">SCREENER HARIAN</p>
                <h3>Technical Labs</h3>
                <p>Screener harian untuk menghubungkan momentum harga dengan margin of safety fundamental.</p>
                <Link href="/desk-brief/watchlist" rel="nofollow">Buka Technical Labs</Link>
              </div>
            </article>

            <article>
              <img src="https://images.unsplash.com/photo-1556761175-b413da4baf72?auto=format&fit=crop&w=900&q=80" alt="Ownership Intelligence" width="900" height="500" loading="lazy" />
              <div>
                <p class="tag">STRUKTUR EMITEN</p>
                <h3>Ownership Intelligence</h3>
                <p>Peta pengendali, relasi usaha, dan transaksi kepemilikan untuk membaca siapa yang bergerak di balik emiten.</p>
                <Link href="/desk-brief/ownership-intelligence" rel="nofollow">Lihat ownership map</Link>
              </div>
            </article>

            <article>
              <img src="https://images.unsplash.com/photo-1460925895917-afdab827c52f?auto=format&fit=crop&w=900&q=80" alt="Avenir Terminal" width="900" height="500" loading="lazy" />
              <div>
                <p class="tag">WORKSTATION EMITEN</p>
                <h3>Avenir Terminal</h3>
                <p>Finansial historis, valuasi peers, dan model DCF, PBV, serta PE dalam satu ruang kerja.</p>
                <Link href="/avenir-terminal" rel="nofollow">Buka terminal</Link>
              </div>
            </article>
          </div>
        </div>
      </section>

      <!-- Akses Penuh CTA Band -->
      <section class="home-wrap access" aria-labelledby="subscription-title">
        <div class="accesscard">
          <div>
            <p class="tag">Akses Penuh</p>
            <h2 id="subscription-title">Baca lebih dalam sebelum mengambil posisi.</h2>
            <p>Satu akses untuk Research Desk, Desk Brief, Avenir Terminal, dan seluruh artikel premium Avenir Research.</p>
          </div>
          <div class="access-cta">
            <button
              v-if="user && props.isEligibleForTrial"
              type="button"
              :disabled="activatingTrial"
              class="primary"
              @click="handleActivateTrial"
            >
              {{ activatingTrial ? 'Memproses...' : 'Aktifkan 7-Hari Trial Gratis' }}
            </button>
            <Link v-else href="/langganan" class="primary">
              Lihat Paket Langganan
            </Link>
          </div>
        </div>
      </section>
    </main>

    <Footer />
  </div>
</template>

<style scoped>
.home-main {
  width: 100%;
  background: var(--brand-paper);
}

.home-wrap {
  width: calc(100% - 32px);
  margin-inline: auto;
}

@media (min-width: 640px) {
  .home-wrap {
    width: calc(100% - 48px);
  }
}

@media (min-width: 1024px) {
  .home-wrap {
    width: min(1190px, calc(100% - 68px));
  }
}

/* Market Brief Ticker */
.ticker {
  border-bottom: 1px solid var(--brand-border);
  background: var(--brand-surface);
}

.tickrow {
  display: flex;
  align-items: center;
  gap: 16px;
  padding-block: 10px;
}

.ticker-heading {
  display: flex;
  align-items: center;
  gap: 8px;
  flex: none;
  color: var(--brand-accent);
  font-size: 13px;
  white-space: nowrap;
}

.ticker-toggle {
  border: 0;
  background: transparent;
  color: var(--brand-accent);
  padding: 0;
  min-width: 26px;
  min-height: 28px;
  line-height: 1;
  border-radius: 4px;
  font-size: 15px;
  cursor: pointer;
}

.ticker-toggle:hover {
  background: var(--brand-soft);
}

.ticker-toggle:focus-visible,
.home-main a:focus-visible,
.filters button:focus-visible,
.access .primary:focus-visible {
  outline: 2px solid var(--brand-focus);
  outline-offset: 2px;
}

.ticker-window {
  min-width: 0;
  flex: 1;
  overflow: auto;
  scrollbar-width: thin;
}

.ticker[data-running] .ticker-window {
  overflow: hidden;
}

.ticker-track,
.ticker-items {
  display: flex;
  width: max-content;
  overflow: visible;
  flex: none;
  gap: 0;
}

.ticker-items a {
  flex: none;
  display: flex;
  align-items: baseline;
  gap: 9px;
  padding: 4px 15px;
  border-left: 1px solid var(--brand-border);
}

.ticker-items a span {
  font-size: 13px;
  font-weight: 600;
  color: var(--brand-ink);
  white-space: nowrap;
}

.ticker-items a:hover span {
  color: var(--brand-accent);
  text-decoration: underline;
  text-underline-offset: 3px;
}

.ticker-items time {
  font-size: 11px;
  color: var(--brand-muted);
  white-space: nowrap;
}

.ticker[data-running] .ticker-track {
  animation: market-brief-cycle var(--ticker-time, 42s) linear infinite;
}

.ticker[data-running] .ticker-window:hover .ticker-track {
  animation-play-state: paused;
}

.ticker[data-paused='true'] .ticker-track,
.ticker .ticker-window:focus-within .ticker-track {
  animation: none;
}

.ticker[data-paused='true'] .ticker-window,
.ticker .ticker-window:focus-within {
  overflow: auto;
}

.ticker[data-paused='true'] .ticker-copy,
.ticker .ticker-window:focus-within .ticker-copy {
  display: none;
}

@keyframes market-brief-cycle {
  to {
    transform: translateX(-50%);
  }
}

@media (prefers-reduced-motion: reduce) {
  .ticker[data-running] .ticker-track {
    animation: none;
  }
  .ticker[data-running] .ticker-window {
    overflow: auto;
  }
  .ticker .ticker-copy,
  .ticker-toggle {
    display: none;
  }
}

/* Lead Section */
.home-lead {
  padding-block: 32px;
  border-bottom: 1px solid var(--brand-border);
}

.columns {
  display: grid;
  grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr);
  gap: 32px;
  align-items: start;
}

.mainstory {
  display: block;
  min-width: 0;
}

.mainstory-cover {
  display: block;
  overflow: hidden;
  border-radius: 10px;
  background: var(--brand-soft);
}

.mainstory-cover img {
  display: block;
  width: 100%;
  height: auto;
  aspect-ratio: 16 / 9;
  max-height: 290px;
  object-fit: cover;
  object-position: center;
  transition: transform 0.35s ease;
}

.mainstory-cover:hover img {
  transform: scale(1.015);
}

.mainstory-body {
  padding-top: 15px;
}

.tag {
  margin: 0;
  font-size: 13px;
  font-weight: 700;
  color: var(--brand-accent);
  line-height: 1.3;
}

.mainstory h1 {
  margin: 5px 0 7px;
  font-family: var(--font-sans);
  font-size: clamp(28px, 3.15vw, 43px);
  font-weight: 750;
  line-height: 1.1;
  letter-spacing: -0.045em;
  color: var(--brand-ink);
  text-wrap: balance;
}

.mainstory h1 a:hover {
  color: var(--brand-accent);
}

.dek {
  margin: 0;
  color: var(--brand-muted);
  font-size: 15px;
  line-height: 1.5;
}

.meta {
  display: flex;
  align-items: center;
  gap: 9px;
  color: var(--brand-muted);
  font-size: 12px;
  margin-top: 10px;
}

.meta strong {
  color: var(--brand-accent);
  font-weight: 700;
}

/* Latest News Sidebar */
.latest {
  border-left: 1px solid var(--brand-border);
  padding-inline-start: 24px;
  min-width: 0;
}

.sectionhead {
  display: flex;
  align-items: end;
  justify-content: space-between;
  gap: 13px;
}

.sectionhead > a {
  font-size: 14px;
  color: var(--brand-link);
  font-weight: 700;
  white-space: nowrap;
}

.sectionhead > a:hover {
  color: var(--brand-link-hover);
  text-decoration: underline;
  text-underline-offset: 4px;
}

.latest .sectionhead {
  align-items: center;
  padding-bottom: 12px;
}

.latest h2 {
  margin: 0;
  font-size: 24px;
  font-weight: 760;
  line-height: 1.15;
  letter-spacing: -0.025em;
  color: var(--brand-ink);
}

.latest article {
  border-top: 1px solid var(--brand-border);
  padding-block: 11px;
}

.latest article > a {
  display: grid;
  grid-template-columns: 96px minmax(0, 1fr);
  gap: 12px;
  align-items: center;
}

.latest img {
  width: 100%;
  height: auto;
  aspect-ratio: 16 / 10;
  object-fit: cover;
  border-radius: 4px;
  background: var(--brand-soft);
}

.latest .meta {
  margin-top: 0;
  margin-bottom: 3px;
  justify-content: space-between;
  gap: 6px;
}

.latest h3 {
  margin: 0;
  font-size: 15px;
  font-weight: 680;
  line-height: 1.29;
  letter-spacing: -0.01em;
  color: var(--brand-ink);
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  min-block-size: 2lh;
  max-block-size: 2lh;
}

.latest article a:hover h3,
.article-grid a:hover h3 {
  color: var(--brand-accent);
}

/* Editorial Sections */
.homepage-section {
  padding-block: 30px;
  border-bottom: 1px solid var(--brand-border);
}

.homepage-section .sectionhead h2,
.access h2 {
  margin: 4px 0 0;
  font-family: var(--font-sans);
  font-size: clamp(23px, 3vw, 35px);
  font-weight: 760;
  line-height: 1.16;
  letter-spacing: -0.045em;
  color: var(--brand-ink);
}

.sectionhead .dek {
  margin-top: 5px;
}

/* Artikel Pilihan & Product Grid */
.article-grid,
.product-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 16px;
  margin-top: 16px;
}

.article-grid article,
.product-grid article {
  background: var(--brand-surface);
  border: 1px solid var(--brand-border);
  border-radius: 8px;
  overflow: hidden;
  min-width: 0;
}

.article-grid img,
.product-grid img {
  display: block;
  width: 100%;
  aspect-ratio: 16 / 9;
  object-fit: cover;
  background: var(--brand-soft);
}

.article-grid article > a {
  display: flex;
  flex-direction: column;
  height: 100%;
}

.article-grid h3 {
  margin: 10px 0 4px;
  padding-inline: 12px;
  font-size: 16px;
  font-weight: 700;
  line-height: 1.27;
  color: var(--brand-ink);
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  min-block-size: 2lh;
  max-block-size: 2lh;
}

.article-grid time {
  display: block;
  margin-top: auto;
  padding: 6px 12px 12px;
  color: var(--brand-muted);
  font-size: 12px;
}

/* Research Desk */
.filters {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 14px 0;
}

.filters button {
  border: 1px solid var(--brand-border);
  border-radius: 6px;
  background: var(--brand-surface);
  padding: 5px 10px;
  color: var(--brand-muted);
  font-size: 12px;
  font-weight: 500;
  min-height: 33px;
  cursor: pointer;
  transition: background-color 0.16s ease, color 0.16s ease;
}

.filters button:hover {
  color: var(--brand-ink);
}

.filters button[aria-pressed='true'] {
  background: var(--brand-soft);
  border-color: var(--brand-accent);
  color: var(--brand-accent);
  font-weight: 700;
}

.filters > span {
  font-size: 11px;
  font-weight: 600;
  align-self: center;
  margin-left: auto;
  color: var(--brand-muted);
}

.researchgrid {
  display: grid;
  grid-template-columns: minmax(0, 0.98fr) minmax(0, 1.25fr);
  gap: 13px;
}

.spot,
.report-list {
  border: 1px solid var(--brand-border);
  background: var(--brand-surface);
  border-radius: 9px;
  overflow: hidden;
  min-width: 0;
}

.spot {
  display: flex;
  flex-direction: column;
  padding: 14px;
}

.spot > .meta,
.spotkey {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 8px;
  margin-top: 0;
}

.spot-cover {
  display: block;
  margin: 9px 0 11px;
  overflow: hidden;
  border-radius: 7px;
  background: var(--brand-soft);
}

.spot-cover img {
  display: block;
  width: 100%;
  height: auto;
  aspect-ratio: 16 / 9;
  object-fit: cover;
}

.spotkey {
  margin-top: 4px;
  color: var(--brand-muted);
  font-size: 12px;
  font-weight: 600;
}

.spotkey b {
  color: var(--brand-accent);
}

.spotkey b.is-muted {
  color: var(--brand-muted);
  font-weight: 600;
}

.spot h3 {
  margin: 7px 0 0;
  font-size: 20px;
  font-weight: 700;
  line-height: 1.25;
  letter-spacing: -0.02em;
  color: var(--brand-ink);
}

.spot h3 a:hover {
  color: var(--brand-accent);
}

.spot dl {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px 12px;
  margin: 12px 0;
}

.spot dl div {
  border-top: 1px solid var(--brand-border);
  padding-top: 6px;
}

.spot dt,
.spot dd {
  margin: 0;
}

.spot dt {
  color: var(--brand-muted);
  font-size: 10px;
  font-weight: 600;
  letter-spacing: 0.04em;
}

.spot dd {
  margin-top: 2px;
  font-size: 14px;
  font-weight: 660;
}

.spot-foot {
  margin-top: auto;
  padding-top: 8px;
  border-top: 1px solid var(--brand-border);
}

.spot-foot .tag {
  font-size: 11px;
  color: var(--brand-muted);
}

.report-list .report-label,
.report-list > a {
  display: grid;
  grid-template-columns: minmax(76px, 0.84fr) minmax(0, 3.15fr) minmax(65px, 0.92fr);
  gap: 9px;
  padding: 9px 11px;
  align-items: start;
}

.report-label {
  background: var(--brand-soft);
  font-size: 10px;
  color: var(--brand-muted);
  font-weight: 700;
  letter-spacing: 0.04em;
}

.report-list > a {
  font-size: 13px;
  border-top: 1px solid var(--brand-border);
  line-height: 1.3;
  transition: background-color 0.14s ease;
}

.report-list > a:hover {
  background: var(--brand-soft);
}

.report-list > a > span {
  min-width: 0;
  overflow-wrap: anywhere;
}

.report-list > a > span:last-child,
.report-list .report-label > span:last-child {
  text-align: right;
}

.report-list small {
  display: block;
  color: var(--brand-muted);
  font-size: 11px;
  margin-top: 2px;
}

.report-list b {
  color: var(--brand-accent);
  font-weight: 700;
}

.report-list .no-rating,
.report-list .no-target {
  color: var(--brand-muted);
  font-weight: 500;
}

.researchfoot {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 13px;
  font-size: 13px;
  color: var(--brand-muted);
  margin-top: 14px;
}

.researchfoot a {
  color: var(--brand-link);
  font-weight: 700;
  font-size: 13px;
  white-space: nowrap;
}

.researchfoot a:hover {
  text-decoration: underline;
  text-underline-offset: 3px;
}

/* Market Intelligence Product Grid */
.product-grid article {
  display: flex;
  flex-direction: column;
}

.product-grid article > div {
  display: flex;
  flex-direction: column;
  flex: 1;
  padding: 13px;
}

.product-grid .tag {
  font-size: 11px;
  letter-spacing: 0.04em;
}

.product-grid h3 {
  margin: 4px 0 0;
  font-size: 18px;
  font-weight: 700;
  color: var(--brand-ink);
}

.product-grid article p:not(.tag) {
  color: var(--brand-muted);
  font-size: 14px;
  line-height: 1.48;
  margin: 6px 0 10px;
}

.product-grid article a {
  margin-top: auto;
  color: var(--brand-link);
  font-weight: 700;
  font-size: 13px;
}

.product-grid article a:hover {
  text-decoration: underline;
  text-underline-offset: 3px;
}

/* Akses Penuh CTA Band */
.access {
  margin-block: 26px;
}

.accesscard {
  border: 1px solid var(--brand-border);
  background: var(--brand-soft);
  border-radius: 11px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  padding: 20px 22px;
}

.accesscard p:not(.tag) {
  margin: 6px 0 0;
  color: var(--brand-muted);
  font-size: 14px;
  line-height: 1.5;
}

.access-cta {
  flex-shrink: 0;
}

.access .primary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 46px;
  padding: 8px 18px;
  border-radius: 8px;
  background: var(--brand-primary);
  color: var(--brand-primary-ink);
  border: 1px solid var(--brand-primary);
  font-weight: 700;
  font-size: 14px;
  white-space: nowrap;
  cursor: pointer;
  transition: background-color 0.16s ease;
}

.access .primary:hover {
  background: var(--brand-primary-hover);
}

.access .primary:disabled {
  cursor: wait;
  opacity: 0.65;
}

@media (max-width: 900px) {
  .columns {
    gap: 20px;
  }
  .latest {
    padding-inline-start: 16px;
  }
  .latest article > a {
    grid-template-columns: 76px minmax(0, 1fr);
  }
  .article-grid,
  .product-grid {
    gap: 10px;
  }
}

@media (max-width: 720px) {
  .tickrow {
    gap: 8px;
  }
  .ticker-heading {
    gap: 4px;
  }
  .ticker-items a {
    padding-inline: 10px;
  }
  .home-lead {
    padding-block: 16px 22px;
  }
  .columns,
  .researchgrid {
    grid-template-columns: minmax(0, 1fr);
    gap: 21px;
  }
  .mainstory-body {
    padding-top: 11px;
  }
  .mainstory h1 {
    font-size: clamp(25px, 7vw, 32px);
    text-wrap: pretty;
  }
  .mainstory .meta {
    margin-top: 8px;
  }
  .latest {
    border-left: 0;
    border-top: 1px solid var(--brand-border);
    padding: 16px 0 0;
  }
  .latest .sectionhead {
    padding-bottom: 10px;
  }
  .latest article > a {
    grid-template-columns: 84px minmax(0, 1fr);
  }
  .homepage-section {
    padding-block: 23px;
  }
  .sectionhead > a {
    white-space: normal;
    text-align: right;
  }
  .article-grid,
  .product-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
  }
  .article-grid h3 {
    padding-inline: 10px;
    font-size: 14px;
  }
  .article-grid time {
    padding-inline: 10px;
  }
  .product-grid article p:not(.tag) {
    font-size: 13px;
  }
  .filters > span {
    margin-left: 0;
  }
  .report-list .report-label,
  .report-list > a {
    grid-template-columns: minmax(76px, 0.95fr) minmax(0, 2.65fr) minmax(65px, 0.86fr);
    gap: 8px;
  }
  .report-list small {
    font-size: 11px;
    line-height: 1.25;
  }
  .researchfoot,
  .accesscard {
    align-items: start;
    flex-direction: column;
  }
  .accesscard {
    padding: 16px;
  }
}
</style>
