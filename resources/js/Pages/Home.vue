<script setup>
import { computed, ref } from 'vue';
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

const defaultRiset = [
  { ticker: 'BBCA IJ', name: 'Bank Central Asia Tbk', sector: 'Perbankan', targetPrice: 'Rp 11.600', upside: '+18,7%', rating: 'BUY', date: '14 Mei 2026', slug: 'bbca' },
  { ticker: 'TLKM IJ', name: 'Telkom Indonesia Tbk', sector: 'Telekomunikasi', targetPrice: 'Rp 4.250', upside: '+16,2%', rating: 'BUY', date: '12 Mei 2026', slug: 'tlkm' },
  { ticker: 'ASII IJ', name: 'Astra International Tbk', sector: 'Otomotif', targetPrice: 'Rp 5.850', upside: '+8,3%', rating: 'HOLD', date: '9 Mei 2026', slug: 'asii' },
  { ticker: 'BBRI IJ', name: 'Bank Rakyat Indonesia Tbk', sector: 'Perbankan', targetPrice: 'Rp 5.900', upside: '+14,6%', rating: 'BUY', date: '8 Mei 2026', slug: 'bbri' },
  { ticker: 'ICBP IJ', name: 'Indofood CBP Sukses Makmur Tbk', sector: 'Konsumer', targetPrice: 'Rp 12.100', upside: '+11,4%', rating: 'BUY', date: '7 Mei 2026', slug: 'icbp' },
];

const defaultInsight = [
  { title: 'Outlook IHSG: Menguji Resistance 7.400, Apa Sinyalnya?', date: '15 Mei 2026', image: '/images/articles/outlook_ihsg.png', slug: 'outlook-ihsg' },
  { title: 'BI Tahan Suku Bunga, Stabilitas Rupiah Jadi Kunci', date: '14 Mei 2026', image: '/images/articles/rupiah_chart.png', slug: 'bi-tahan-suku-bunga' },
  { title: 'Banking Sector: Kredit Tumbuh, NIM Masih Terjaga', date: '13 Mei 2026', image: '/images/articles/banking_sector.png', slug: 'banking-sector-kredit' },
  { title: 'Konsumsi Domestik Menguat, Peluang Sektor Ritel Terbuka', date: '11 Mei 2026', image: '/images/articles/outlook_ihsg.png', slug: 'konsumsi-domestik-retail' },
  { title: 'Transisi Energi & Nikel: Menakar Margin Smelter 2026', date: '10 Mei 2026', image: '/images/articles/rupiah_chart.png', slug: 'transisi-energi-nikel' },
];

const defaultHeadlines = [
  { ticker: 'BBRI', text: 'BBRI Catat Laba Kuartal Pertama Naik 12% YoY', time: '09:12', slug: 'bbri-catat-laba' },
  { ticker: 'BMRI', text: 'BMRI Salurkan Kredit Rp 620 Triliun pada Kuartal Pertama', time: '08:48', slug: 'bmri-salurkan-kredit' },
  { ticker: 'TLKM', text: 'TLKM Siapkan Spin-off Bisnis Data Center', time: '08:31', slug: 'tlkm-spinoff' },
  { ticker: 'MDKA', text: 'MDKA Melanjutkan Akuisisi Tambang Emas Baru', time: '08:05', slug: 'mdka-akuisisi' },
  { ticker: 'IHSG', text: 'IHSG Menguat 1,35% ke Level 7.275', time: '07:45', slug: 'ihsg-menguat' },
];

const researches = computed(() => props.risetUnggulan?.length ? props.risetUnggulan.slice(0, 5) : defaultRiset);
const articles = computed(() => props.insightTerbaru?.length ? props.insightTerbaru.slice(0, 4) : defaultInsight.slice(0, 4));
const headlines = computed(() => props.headlinesPasar?.length ? props.headlinesPasar.slice(0, 5) : defaultHeadlines);
const leadArticle = computed(() => articles.value[0] ?? defaultInsight[0]);
const user = computed(() => page.props.auth?.user);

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
    <meta property="og:image" content="/images/avenir-editorial-desk.webp" />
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

  <div class="newsroom-home">
    <Navbar :user="user" @auth-request="openAuth" />

    <main>
      <section class="briefing-strip" aria-label="Briefing pasar terbaru">
        <div class="shell briefing-inner">
          <strong>MARKET BRIEF</strong>
          <Link v-if="headlines[0]" :href="headlines[0].slug ? `/news/${headlines[0].slug}` : '/news'">
            <span>{{ headlines[0].ticker }}</span>{{ headlines[0].text }}
          </Link>
          <time v-if="headlines[0]">{{ headlines[0].time }} WIB</time>
        </div>
      </section>
<!--
      <section class="lead-section shell">
        <article class="lead-story">
          <Link :href="leadArticle.slug ? `/artikel/${leadArticle.slug}` : '/artikel'" class="lead-image-link">
            <img src="/images/avenir-editorial-desk.webp" width="1672" height="941" alt="Analis menelaah laporan pasar modal di meja riset" fetchpriority="high" />
          </Link>
          <div class="lead-copy">
            <p class="content-label">ANALISIS UTAMA</p>
            <h1><Link :href="leadArticle.slug ? `/artikel/${leadArticle.slug}` : '/artikel'">{{ leadArticle.title }}</Link></h1>
            <p>Memahami pergerakan pasar melalui data, konteks makro, dan pembacaan fundamental yang relevan.</p>
            <div class="article-meta"><span>AVENIR RESEARCH</span><time>{{ leadArticle.date }}</time></div>
          </div>
        </article>

        <aside class="latest-news" aria-labelledby="latest-news-title">
          <div class="section-heading compact-heading">
            <h2 id="latest-news-title">Berita Terbaru</h2>
            <Link href="/news">Lihat semua</Link>
          </div>
          <div class="headline-list">
            <article v-for="(headline, index) in headlines" :key="`${headline.slug}-${index}`" class="headline-item">
              <div class="headline-meta"><span>{{ headline.ticker }}</span><time>{{ headline.time }} WIB</time></div>
              <h3><Link :href="headline.slug ? `/news/${headline.slug}` : '/news'">{{ headline.text }}</Link></h3>
            </article>
          </div>
        </aside>
      </section> -->

      <section class="border-b border-brand-border px-4 py-7 sm:px-6 sm:py-9 lg:px-12 lg:py-10" aria-labelledby="lead-title">
        <div class="grid grid-cols-1 gap-7 xl:grid-cols-[minmax(0,1.55fr)_minmax(300px,0.62fr)] xl:gap-8">
          <article class="grid min-w-0 grid-cols-1 overflow-hidden border-b-4 border-brand-ink bg-brand-surface lg:grid-cols-[minmax(0,1.08fr)_minmax(330px,0.92fr)]">
            <Link
              :href="leadArticle.slug ? `/artikel/${leadArticle.slug}` : '/artikel'"
              class="group block min-h-[270px] overflow-hidden bg-brand-soft sm:min-h-[390px] lg:min-h-[500px]"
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
            <div class="flex flex-col justify-between p-5 sm:p-7 lg:p-9">
              <div class="py-8 lg:py-12">
                <h1 id="lead-title" class="m-0 text-[clamp(2rem,4.4vw,4.5rem)] font-black leading-[0.98] tracking-[-0.055em]">
                  <Link
                    :href="leadArticle.slug ? `/artikel/${leadArticle.slug}` : '/artikel'"
                    class="transition-colors hover:text-brand-emerald"
                  >
                    {{ leadArticle.title }}
                  </Link>
                </h1>
                <p class="mt-5 max-w-[38ch] text-[15px] leading-relaxed text-brand-muted">
                  Data, konteks makro, dan fundamental untuk membaca arah pasar dengan lebih jernih.
                </p>
              </div>
              <div class="flex items-center justify-between gap-4 border-t border-brand-border pt-4 text-[10px] font-bold uppercase tracking-[0.08em]">
                <span>Avenir Research</span>
                <time class="font-mono text-brand-muted">{{ leadArticle.date }}</time>
              </div>
            </div>
          </article>

          <aside class="min-w-0 border-t-4 border-brand-ink" aria-labelledby="latest-title">
            <div class="flex items-center justify-between border-b border-brand-border py-4">
              <h2 id="latest-title" class="m-0 text-[24px] font-black tracking-[-0.035em]">Berita Terbaru</h2>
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
                <div class="mb-2 flex items-center justify-between gap-3 text-[10px] font-black uppercase tracking-[0.08em]">
                  <span class="text-brand-emerald">{{ headline.ticker }}</span>
                  <time class="font-mono font-medium text-brand-muted">{{ headline.time }} WIB</time>
                </div>
                <h3 class="m-0 text-[16px] font-bold leading-snug tracking-[-0.015em]">
                  <Link :href="headline.slug ? `/news/${headline.slug}` : '/news'" class="transition-colors group-hover:text-brand-emerald">
                    {{ headline.text }}
                  </Link>
                </h3>
              </article>
            </div>
          </aside>
        </div>
      </section>


      <section class="articles-section shell" aria-labelledby="articles-title">
        <div class="section-heading">
          <h2 id="articles-title">Artikel Pilihan</h2>
          <Link href="/artikel">Semua artikel</Link>
        </div>
        <div class="article-grid">
          <article v-for="(article, index) in articles" :key="`${article.slug}-${index}`" class="article-card">
            <Link :href="article.slug ? `/artikel/${article.slug}` : '/artikel'" class="article-image-link">
              <img :src="article.image || '/images/articles/outlook_ihsg.png'" :alt="article.title" width="720" height="440" loading="lazy" />
            </Link>
            <div class="article-card-copy">
              <h3><Link :href="article.slug ? `/artikel/${article.slug}` : '/artikel'">{{ article.title }}</Link></h3>
              <time>{{ article.date }}</time>
            </div>
          </article>
        </div>
      </section>

      <section class="research-section" aria-labelledby="research-title">
        <div class="shell">
          <div class="section-heading research-heading">
            <div>
              <h2 id="research-title">Research Desk</h2>
              <p>Laporan ekuitas terbaru dengan target harga, rekomendasi, dan potensi pergerakan.</p>
            </div>
            <Link href="/katalog">Buka katalog riset</Link>
          </div>

          <div class="research-table" role="table" aria-label="Riset saham terbaru">
            <div class="research-row research-labels" role="row">
              <span role="columnheader">Emiten</span><span role="columnheader">Sektor</span>
              <span role="columnheader">Rekomendasi</span><span role="columnheader">Target</span>
              <span role="columnheader">Upside</span><span role="columnheader">Tanggal</span>
            </div>
            <Link v-for="(research, index) in researches" :key="`${research.slug}-${index}`" :href="`/katalog/${research.slug}`" class="research-row research-data" role="row">
              <span class="company-cell" role="cell"><strong>{{ research.ticker }}</strong><small>{{ research.name }}</small></span>
              <span role="cell">{{ research.sector }}</span><span class="rating-cell" role="cell">{{ research.rating }}</span>
              <span role="cell">{{ research.targetPrice }}</span><span class="upside-cell" role="cell">{{ research.upside }}</span>
              <span role="cell">{{ research.date }}</span>
            </Link>
          </div>
        </div>
      </section>

      <section class="tools-section shell" aria-labelledby="tools-title">
        <div class="section-heading tools-heading">
          <div>
            <p class="content-label">MARKET INTELLIGENCE</p>
            <h2 id="tools-title">Satu ruang untuk membaca pasar lebih utuh.</h2>
          </div>
          <Link :href="user ? '/dashboard' : '/langganan'">{{ user ? 'Buka workspace' : 'Lihat akses' }}</Link>
        </div>
        <div class="intelligence-grid">
          <article class="intelligence-feature brief-feature">
            <div class="feature-index">01 / DAILY VIEW</div>
            <div class="feature-copy">
              <h3>Desk Brief</h3>
              <p>Ringkasan harian untuk melihat regime pasar, arus dana, rotasi sektor, dan risiko utama tanpa membuka banyak sumber.</p>
              <Link href="/desk-brief">Baca briefing terbaru →</Link>
            </div>
            <dl class="brief-preview" aria-label="Cakupan Desk Brief">
              <div><dt>Market regime</dt><dd>Konteks harian</dd></div>
              <div><dt>Foreign flow</dt><dd>Arah pergerakan</dd></div>
              <div><dt>Risk monitor</dt><dd>Prioritas risiko</dd></div>
            </dl>
          </article>

          <article class="intelligence-feature watchlist-feature">
            <div class="feature-index">02 / DAILY SCREEN</div>
            <div class="feature-copy">
              <h3>Watchlist BEI</h3>
              <p>Screener harian berbasis konfirmasi teknikal dan fundamental.</p>
            </div>
            <div class="ticker-preview" aria-label="Contoh emiten dalam Watchlist BEI">
              <div v-for="research in researches.slice(0, 3)" :key="`tool-${research.ticker}`">
                <strong>{{ research.ticker.replace(' IJ', '') }}</strong>
                <span>{{ research.rating }}</span>
              </div>
            </div>
            <Link href="/desk-brief/watchlist">Jelajahi screener →</Link>
          </article>

          <article class="intelligence-feature ownership-feature">
            <div class="feature-index">03 / OWNERSHIP MAP</div>
            <div class="ownership-preview" aria-hidden="true">
              <span class="ownership-node node-main">AR</span>
              <span class="ownership-node node-one">01</span>
              <span class="ownership-node node-two">02</span>
              <span class="ownership-node node-three">03</span>
            </div>
            <div class="feature-copy">
              <h3>Ownership Intelligence</h3>
              <p>Telusuri jaringan pemegang saham, grup usaha, investor institusi, dan perubahan kepemilikan emiten.</p>
              <Link href="/desk-brief/ownership-intelligence">Buka ownership map →</Link>
            </div>
          </article>

          <article class="intelligence-feature terminal-feature">
            <div class="feature-index">04 / COMPANY WORKSPACE</div>
            <div class="terminal-ticker">
              <strong>{{ researches[0]?.ticker?.replace(' IJ', '') || 'BBCA' }}</strong>
              <span>{{ researches[0]?.name || 'Bank Central Asia Tbk' }}</span>
            </div>
            <div class="terminal-metrics">
              <span>Fundamental</span><span>Technical risk</span><span>Flow</span><span>Ownership</span>
            </div>
            <div class="feature-copy">
              <h3>Avenir Terminal</h3>
              <p>Analisis satu emiten dari laporan keuangan hingga perilaku transaksi dalam satu workspace.</p>
              <Link href="/avenir-terminal">Analisis emiten →</Link>
            </div>
          </article>
        </div>
      </section>

      <section class="subscription-section shell" aria-labelledby="subscription-title">
        <div class="subscription-copy">
          <h2 id="subscription-title">Satu akses untuk membaca pasar lebih utuh.</h2>
          <span>Dapatkan Research Desk, Desk Brief, Terminal, dan seluruh artikel premium.</span>
        </div>
        <div class="subscription-actions">
          <button v-if="user && props.isEligibleForTrial" type="button" :disabled="activatingTrial" @click="handleActivateTrial">
            {{ activatingTrial ? 'MEMPROSES' : 'AKTIFKAN TRIAL' }}
          </button>
          <Link v-else href="/langganan">LIHAT PAKET</Link>
          <small v-if="!user">Belum punya akun? <button type="button" @click="openAuth('register')">Daftar gratis</button></small>
        </div>
      </section>
    </main>

    <Footer />

  </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; scroll-padding-top: 96px; background: #ffffff; }
:global(body) { margin: 0; background: #ffffff !important; }

.newsroom-home {
  --emerald: #008f5a;
  --ink: #111713;
  --paper: #ffffff;
  min-height: 100dvh;
  overflow-x: clip;
  background: var(--paper);
  color: var(--ink);
  font-family: 'Roboto', Arial, sans-serif;
  font-size: 16px;
  line-height: 1.5;
  -webkit-font-smoothing: antialiased;
}
.newsroom-home *, .newsroom-home *::before, .newsroom-home *::after { box-sizing: border-box; border-radius: 0 !important; }
.newsroom-home a, .newsroom-home button { color: inherit; }
.newsroom-home a:focus-visible, .newsroom-home button:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.shell { width: min(100% - 48px, 1440px); margin-inline: auto; }

.briefing-strip { background: var(--ink); color: var(--paper); }
.briefing-inner { min-height: 42px; display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 20px; font-size: 12px; }
.briefing-inner > strong { color: var(--emerald); letter-spacing: .1em; }
.briefing-inner a { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-decoration: none; }
.briefing-inner a:hover { text-decoration: underline; }
.briefing-inner a span { margin-right: 12px; color: var(--emerald); font-weight: 900; }
.briefing-inner time, .article-meta, .headline-meta, .article-card time, .research-labels, .research-data > span:not(.company-cell) { font-variant-numeric: tabular-nums; }

.lead-section { display: grid; grid-template-columns: minmax(0, 1.9fr) minmax(300px, .8fr); border-inline: 1px solid var(--ink); }
.lead-story { min-width: 0; border-right: 1px solid var(--ink); }
.lead-image-link { display: block; aspect-ratio: 16 / 8.4; overflow: hidden; background: var(--ink); }
.lead-image-link img, .article-image-link img {
  width: 100%; height: 100%; display: block; object-fit: cover; transition: transform 400ms ease, filter 250ms ease;
}
.lead-image-link:hover img, .article-image-link:hover img { transform: scale(1.015); }
.lead-copy { display: grid; grid-template-columns: minmax(0, 1fr) minmax(230px, .44fr); gap: 22px 42px; padding: 28px 32px 32px; }
.content-label { margin: 0; color: var(--emerald); font-size: 11px; font-weight: 900; letter-spacing: .1em; }
.content-label { grid-column: 1 / -1; }
.lead-copy h1 { margin: 0; font-size: clamp(34px, 4vw, 64px); font-weight: 900; letter-spacing: -.045em; line-height: .99; text-wrap: balance; }
.lead-copy h1 a, .article-card h3 a, .headline-item h3 a { text-decoration: none; }
.lead-copy h1 a:hover, .article-card h3 a:hover, .headline-item h3 a:hover {
  color: var(--emerald); text-decoration: underline; text-decoration-thickness: 2px; text-underline-offset: 4px;
}
.lead-copy > p:not(.content-label) { max-width: 36ch; margin: 3px 0 0; font-size: 16px; line-height: 1.6; }
.article-meta { grid-column: 1 / -1; display: flex; gap: 20px; padding-top: 14px; border-top: 1px solid var(--ink); font-size: 11px; font-weight: 700; }
.article-meta span { color: var(--emerald); }

.latest-news { min-width: 0; padding: 26px 24px 0; }
.section-heading { display: flex; align-items: end; justify-content: space-between; gap: 24px; padding-bottom: 18px; border-bottom: 4px solid var(--ink); }
.section-heading h2 { margin: 0; font-size: clamp(28px, 3vw, 44px); font-weight: 900; letter-spacing: -.045em; line-height: 1; }
.section-heading > a, .section-heading > div + a { flex: none; color: var(--emerald); font-size: 12px; font-weight: 800; text-decoration: none; }
.section-heading > a:hover, .section-heading > div + a:hover { text-decoration: underline; text-underline-offset: 4px; }
.compact-heading { align-items: center; padding-bottom: 14px; border-bottom-width: 2px; }
.compact-heading h2 { font-size: 24px; }
.headline-item { padding: 18px 0; border-bottom: 1px solid var(--ink); }
.headline-meta { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 8px; color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .06em; }
.headline-meta time { color: var(--ink); font-weight: 500; }
.headline-item h3 { margin: 0; font-size: 16px; font-weight: 800; line-height: 1.28; }

.articles-section { padding-top: 76px; padding-bottom: 84px; }
.article-grid { display: grid; grid-template-columns: repeat(4, 1fr); }
.article-card { position: relative; min-width: 0; padding: 20px; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); }
.article-card:first-child { padding-left: 0; }
.article-card:last-child { padding-right: 0; border-right: 0; }
.article-image-link { display: block; aspect-ratio: 16 / 10; overflow: hidden; background: var(--ink); }
.article-image-link img { transition: transform 0.4s ease; }
.article-image-link:hover img { transform: scale(1.02); }
.article-card h3 { margin: 16px 0 12px; font-size: clamp(16px, 1.35vw, 20px); font-weight: 900; letter-spacing: -.025em; line-height: 1.2; text-wrap: balance; }
.article-card time { font-size: 11px; font-weight: 500; color: var(--muted); }

.research-section { padding: 74px 0 86px; background: var(--ink); color: var(--paper); }
.research-heading { align-items: end; border-bottom-color: var(--paper); }
.research-heading p { max-width: 62ch; margin: 14px 0 0; font-size: 16px; }
.research-table { width: 100%; }
.research-row {
  display: grid; grid-template-columns: minmax(250px, 2fr) minmax(130px, 1fr) .8fr 1fr .75fr .9fr;
  align-items: center; gap: 20px;
}
.research-labels { padding: 18px 16px 10px; color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
.research-data {
  min-height: 78px; padding: 14px 16px; border-top: 1px solid var(--paper); color: var(--paper) !important;
  text-decoration: none; transition: background-color 160ms ease, color 160ms ease;
}
.research-data:hover { background: var(--emerald); color: var(--paper) !important; }
.research-data > span:not(.company-cell) { font-size: 13px; font-weight: 600; }
.company-cell { display: flex; flex-direction: column; min-width: 0; }
.company-cell strong { font-size: 17px; font-weight: 900; }
.company-cell small { overflow: hidden; font-size: 12px; text-overflow: ellipsis; white-space: nowrap; }
.rating-cell, .upside-cell { color: var(--emerald); font-weight: 900 !important; }
.research-data:hover .rating-cell, .research-data:hover .upside-cell { color: var(--paper); }

.tools-section { padding-top: 80px; padding-bottom: 86px; }
.tools-heading { width: 100%; max-width: none; }
.tools-heading .content-label { margin-bottom: 12px; }
.tools-heading h2 { max-width: 17ch; }
.intelligence-grid { display: grid; grid-template-columns: 1.25fr .75fr; margin-top: 30px; border: 1px solid var(--ink); }
.intelligence-feature { min-width: 0; min-height: 360px; display: flex; flex-direction: column; padding: clamp(26px, 3.5vw, 48px); border-bottom: 1px solid var(--ink); }
.intelligence-feature:nth-child(odd) { border-right: 1px solid var(--ink); }
.intelligence-feature:nth-last-child(-n + 2) { border-bottom: 0; }
.feature-index { margin-bottom: 48px; color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .1em; }
.feature-copy { margin-top: auto; }
.feature-copy h3 { margin: 0; font-size: clamp(30px, 3.5vw, 52px); font-weight: 900; letter-spacing: -.045em; line-height: 1; }
.feature-copy p { max-width: 52ch; margin: 18px 0 26px; font-size: 15px; line-height: 1.6; }
.feature-copy a, .intelligence-feature > a { width: fit-content; display: inline-block; border-bottom: 2px solid currentColor; font-size: 12px; font-weight: 900; text-decoration: none; }
.feature-copy a:hover, .intelligence-feature > a:hover { color: var(--emerald); border-bottom-width: 4px; }
.brief-feature { display: grid; grid-template-columns: minmax(0, 1fr) minmax(180px, .55fr); gap: 34px; background: var(--ink); color: var(--paper); }
.brief-feature .feature-index { grid-column: 1 / -1; }
.brief-preview { align-self: end; margin: 0; border-top: 1px solid var(--paper); }
.brief-preview div { display: flex; justify-content: space-between; gap: 12px; padding: 11px 0; border-bottom: 1px solid rgba(255,255,255,.35); font-size: 11px; }
.brief-preview dt { font-weight: 900; }
.brief-preview dd { margin: 0; text-align: right; }
.ticker-preview { margin: auto 0 28px; border-top: 2px solid var(--ink); }
.ticker-preview div { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid var(--ink); font-size: 12px; }
.ticker-preview strong { font-weight: 900; }
.ticker-preview span { color: var(--emerald); font-weight: 900; }
.ownership-feature { background: var(--emerald); color: var(--paper); }
.ownership-feature .feature-index { color: var(--paper); }
.ownership-preview { position: relative; min-height: 130px; margin: -12px 0 36px; }
.ownership-preview::before, .ownership-preview::after { content: ''; position: absolute; left: 23%; top: 50%; width: 55%; height: 1px; background: var(--paper); transform-origin: left; }
.ownership-preview::before { transform: rotate(-18deg); }
.ownership-preview::after { transform: rotate(20deg); }
.ownership-node { position: absolute; z-index: 1; width: 42px; height: 42px; display: grid; place-items: center; border: 1px solid var(--paper); background: var(--emerald); font-size: 10px; font-weight: 900; }
.node-main { left: 14%; top: 43%; width: 54px; height: 54px; }
.node-one { right: 12%; top: 2%; }
.node-two { right: 2%; top: 48%; }
.node-three { right: 27%; bottom: 0; }
.ownership-feature .feature-copy a:hover { color: var(--paper); }
.terminal-ticker { display: flex; align-items: baseline; gap: 12px; margin-bottom: 18px; }
.terminal-ticker strong { font-size: clamp(32px, 4vw, 52px); font-weight: 900; letter-spacing: -.04em; }
.terminal-ticker span { font-size: 11px; }
.terminal-metrics { display: grid; grid-template-columns: 1fr 1fr; margin-bottom: 38px; border-top: 1px solid var(--ink); border-left: 1px solid var(--ink); }
.terminal-metrics span { padding: 10px; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); font-size: 10px; font-weight: 800; text-transform: uppercase; }

.subscription-section {
  display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 60px;
  margin-bottom: 80px; padding: clamp(32px, 5vw, 72px); background: var(--ink); color: var(--paper);
}
.subscription-copy h2 { max-width: 16ch; margin: 14px 0 16px; font-size: clamp(36px, 5vw, 68px); font-weight: 900; letter-spacing: -.05em; line-height: .98; text-wrap: balance; }
.subscription-copy > span { display: block; max-width: 60ch; font-size: 16px; }
.subscription-actions { min-width: 190px; display: flex; flex-direction: column; align-items: stretch; gap: 14px; }
.subscription-actions > a, .subscription-actions > button {
  min-height: 52px; display: inline-flex; align-items: center; justify-content: center; padding: 0 25px;
  border: 1px solid var(--paper); background: var(--emerald); color: var(--paper) !important;
  font: inherit; font-size: 12px; font-weight: 900; letter-spacing: .08em; text-decoration: none; cursor: pointer;
}
.subscription-actions > a:hover, .subscription-actions > button:hover { background: var(--paper); color: var(--ink) !important; }
.subscription-actions > button:disabled { cursor: wait; opacity: .7; }
.subscription-actions small { font-size: 11px; text-align: center; }
.subscription-actions small button { padding: 0; border: 0; border-bottom: 1px solid currentColor; background: transparent; color: var(--paper); font: inherit; cursor: pointer; }

@media (max-width: 1100px) {
  .lead-section { grid-template-columns: minmax(0, 1.6fr) minmax(280px, .8fr); }
  .lead-copy { grid-template-columns: 1fr; }
  .lead-copy > *, .content-label, .article-meta { grid-column: 1; }
  .research-row { grid-template-columns: minmax(220px, 1.8fr) 1fr .8fr 1fr .75fr; }
  .research-row > span:last-child { display: none; }
}

@media (max-width: 820px) {
  .shell { width: min(100% - 32px, 1440px); }
  .lead-section { width: 100%; grid-template-columns: 1fr; border-inline: 0; }
  .lead-story { border-right: 0; }
  .lead-copy { padding-inline: 16px; }
  .latest-news { padding: 44px 16px 20px; border-top: 1px solid var(--ink); }
  .article-grid { grid-template-columns: 1fr 1fr; }
  .article-card:first-child { grid-column: 1 / -1; padding-right: 0; border-right: 0; }
  .article-card:nth-child(2) { padding-left: 0; }
  .research-table { overflow-x: auto; }
  .research-row { min-width: 830px; }
  .research-row > span:last-child { display: block; }
  .intelligence-grid, .subscription-section { grid-template-columns: 1fr; }
  .intelligence-feature, .intelligence-feature:nth-child(odd), .intelligence-feature:nth-last-child(-n + 2) { border-right: 0; border-bottom: 1px solid var(--ink); }
  .intelligence-feature:last-child { border-bottom: 0; }
  .subscription-actions { width: 100%; }
}

@media (max-width: 560px) {
  .shell { width: min(100% - 24px, 1440px); }
  .briefing-inner { width: 100%; grid-template-columns: auto minmax(0, 1fr); padding-inline: 12px; }
  .briefing-inner time { display: none; }
  .lead-image-link { aspect-ratio: 4 / 3; }
  .lead-copy { gap: 16px; padding-block: 22px 28px; }
  .lead-copy h1 { font-size: clamp(32px, 10vw, 46px); }
  .articles-section, .tools-section { padding-top: 58px; padding-bottom: 64px; }
  .section-heading { align-items: start; }
  .section-heading h2 { font-size: 30px; }
  .article-grid { grid-template-columns: 1fr; }
  .article-card, .article-card:first-child, .article-card:nth-child(2), .article-card:last-child { grid-column: auto; padding: 22px 0; border-right: 0; }
  .research-section { padding-block: 58px 64px; }
  .research-heading { display: block; }
  .research-heading > div + a { display: inline-block; margin-top: 22px; }
  .intelligence-feature { min-height: 0; padding: 28px 22px 34px; }
  .feature-index { margin-bottom: 38px; }
  .feature-copy h3 { font-size: 38px; }
  .feature-copy p { margin: 20px 0 28px; font-size: 16px; }
  .brief-feature { grid-template-columns: 1fr; }
  .brief-feature .feature-index { grid-column: 1; }
  .subscription-section { width: 100%; gap: 38px; margin-bottom: 54px; padding: 42px 22px; }
  .subscription-copy h2 { font-size: 40px; }
}

@media (prefers-reduced-motion: reduce) {
  .newsroom-home *, .newsroom-home *::before, .newsroom-home *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
:global(html[data-theme='dark']) { background:#111613; }
:global(html[data-theme='dark'] body) { background:#111613 !important; }
:global(html[data-theme='dark']) .newsroom-home { --ink:#e8eee9; --paper:#111613; --emerald:#25a873; }
</style>
