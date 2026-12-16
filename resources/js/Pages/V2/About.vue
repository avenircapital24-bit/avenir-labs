<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Footer from '@/Components/V2/Footer.vue';
import Navbar from '@/Components/V2/Navbar.vue';

const page = usePage();
const user = computed(() => page.props.auth?.user);

const openLogin = () => {
  router.visit('/login');
};
</script>

<template>
  <Head>
    <title>Tentang Kami | Avenir Research</title>
    <meta name="description" content="Avenir Research adalah perusahaan riset independen yang mengolah dokumen emiten dan data pasar menjadi analisis ekuitas yang jelas dan dapat ditelusuri." />
    <meta property="og:title" content="Tentang Kami | Avenir Research" />
    <meta property="og:description" content="Pelajari prinsip, metodologi, dan komitmen independensi Avenir Research." />
    <meta property="og:type" content="website" />
    <meta property="og:image" content="/images/avenir-about-team.webp" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="language" content="id-ID" />
    <component :is="'script'" type="application/ld+json">
      {
        "@context": "https://schema.org",
        "@type": "AboutPage",
        "name": "Tentang Avenir Research",
        "url": "https://researchavenir.com/tentang",
        "isPartOf": {
          "@type": "WebSite",
          "name": "Avenir Research",
          "url": "https://researchavenir.com"
        }
      }
    </component>
  </Head>

  <div class="avenir-v2 about-home">
    <a href="#public-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="about" @auth-request="openLogin" />

    <main id="public-main" tabindex="-1">
      <section class="briefing-strip" aria-label="Informasi Avenir Research">
        <div class="shell briefing-inner">
          <strong>AVENIR RESEARCH DESK</strong>
          <span>Riset independen berbasis dokumen primer, data pasar, dan metodologi yang dapat ditelusuri.</span>
          <a href="#identity-title">Lihat prinsip →</a>
        </div>
      </section>

      <section class="hero shell">
        <div class="hero-copy">
          <p class="eyebrow">TENTANG AVENIR</p>
          <h1>Bukti sebelum opini.</h1>
          <p>Kami mengubah dokumen emiten dan data pasar menjadi analisis yang jelas, teruji, dan dapat ditelusuri.</p>
          <Link href="/katalog" class="primary-button">BUKA RESEARCH DESK</Link>
        </div>
        <figure class="hero-visual">
          <img src="/images/avenir-about-team.webp" width="1672" height="941" alt="Tim riset menelaah laporan keuangan dan data pasar" fetchpriority="high" />
        </figure>
      </section>

      <section class="identity-section shell" aria-labelledby="identity-title">
        <div class="section-title">
          <h2 id="identity-title">Kami bekerja dari bukti.</h2>
        </div>
        <div class="identity-copy">
          <p class="lead-paragraph">Avenir Research adalah divisi riset independen PT Avenir Fortuna Corporindo yang berfokus pada pasar modal Indonesia.</p>
          <div class="identity-columns">
          <p>Kami membaca laporan keuangan, laporan tahunan, keterbukaan informasi, dan data pasar untuk memahami kualitas bisnis di balik pergerakan harga.</p>
            <p>Setiap publikasi disusun agar investor dapat melihat sumber, asumsi, dan alur analisis sebelum membentuk keputusan sendiri.</p>
          </div>
        </div>
      </section>

      <section class="principles-section" aria-labelledby="principles-title">
        <div class="shell">
          <div class="section-title">
            <h2 id="principles-title">Prinsip editorial kami</h2>
          </div>
          <div class="principles-grid">
            <article>
              <h3>Dokumen primer</h3>
              <p>Analisis dimulai dari laporan yang diaudit, dokumen BEI, paparan publik, dan sumber resmi lain yang relevan.</p>
            </article>
            <article>
              <h3>Asumsi terbuka</h3>
              <p>Dasar valuasi dan batas analisis dijelaskan agar pembaca dapat menilai kesimpulannya secara kritis.</p>
            </article>
            <article>
              <h3>Independen</h3>
              <p>Kami tidak menerima bayaran dari emiten yang diteliti. Temuan dan risiko disampaikan untuk kepentingan pembaca.</p>
            </article>
            <article>
              <h3>Bahasa yang jelas</h3>
              <p>Kompleksitas dijelaskan dengan struktur yang rapi tanpa menyederhanakan fakta material.</p>
            </article>
          </div>
        </div>
      </section>

      <section class="method-section shell" aria-labelledby="method-title">
        <div class="method-image">
          <img src="/images/avenir-editorial-desk.webp" width="1672" height="941" alt="Laporan pasar dan data keuangan di meja analis" loading="lazy" />
        </div>
        <div class="method-copy">
          <div class="section-title compact">
            <h2 id="method-title">Cara riset disusun</h2>
          </div>
          <div class="method-list">
            <article>
              <h3>Mulai dari dokumen primer</h3>
              <p>Tim mengumpulkan sumber resmi dan mengidentifikasi informasi yang paling material untuk bisnis.</p>
            </article>
            <article>
              <h3>Uji narasi dengan angka</h3>
              <p>Pernyataan manajemen dibandingkan dengan kinerja historis, struktur industri, dan risiko yang dapat diverifikasi.</p>
            </article>
            <article>
              <h3>Susun skenario dan valuasi</h3>
              <p>Asumsi utama diuji melalui beberapa skenario agar pembaca memahami peluang sekaligus batas ketidakpastian.</p>
            </article>
          </div>
        </div>
      </section>

      <section class="audience-section shell" aria-labelledby="audience-title">
        <div class="audience-intro">
          <h2 id="audience-title">Dibuat untuk pembaca yang ingin memeriksa lebih dalam.</h2>
          <p>Avenir tidak menggantikan keputusan investor. Kami menyediakan konteks dan bukti untuk memperkuat prosesnya.</p>
        </div>
        <div class="audience-list">
          <article>
            <h3>Investor individu</h3>
            <p>Memahami emiten dan tema pasar melalui analisis yang lebih terstruktur.</p>
          </article>
          <article>
            <h3>Profesional investasi</h3>
            <p>Menambah sudut pandang independen dalam proses penyaringan dan penelaahan investasi.</p>
          </article>
          <article>
            <h3>Contributor</h3>
            <p>Menerbitkan gagasan riset dengan standar sumber dan metodologi yang jelas.</p>
            <Link href="/mitra">Pelajari program contributor</Link>
          </article>
        </div>
      </section>

      <section class="cta-section shell" aria-labelledby="cta-title">
        <div>
          <h2 id="cta-title">Mulai dari analisis terbaru.</h2>
          <p>Baca konteks pasar, tema sektoral, dan perkembangan emiten yang sedang kami ikuti.</p>
        </div>
        <Link href="/artikel">BACA ARTIKEL</Link>
      </section>
    </main>

    <Footer />
  </div>
</template>

<style scoped>
:global(html) { scroll-behavior: smooth; scroll-padding-top: 96px; background: var(--brand-paper, #F5F8F6); }
:global(body) { margin: 0; background: var(--brand-paper, #F5F8F6); }

.about-home {
  --emerald: var(--brand-accent, #1C3327);
  --primary: var(--brand-primary, #1C3327);
  --primary-ink: var(--brand-primary-ink, #FFFFFF);
  --ink: var(--brand-ink, #111713);
  --paper: var(--brand-paper, #F5F8F6);
  --surface: var(--brand-surface, #FFFFFF);
  min-height: 100dvh;
  overflow-x: clip;
  background: var(--paper);
  color: var(--ink);
  font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
  font-size: 16px;
  line-height: 1.6;
  -webkit-font-smoothing: antialiased;
}
.about-home *, .about-home *::before, .about-home *::after { box-sizing: border-box; border-radius: 0 !important; }
.about-home a, .about-home button { color: inherit; }
.about-home a:focus-visible, .about-home button:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.shell { width: min(100% - 48px, 1440px); margin-inline: auto; }

.primary-button:active, .cta-section > a:active { transform: translateY(1px); }

.briefing-strip {
  background: #0D1913;
  color: #F5F8F6;
}
.briefing-inner {
  min-height: 46px;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 20px;
  font-size: 12px;
}
.briefing-inner > strong {
  color: #5CD69C;
  letter-spacing: .1em;
}
.briefing-inner a {
  color: #5CD69C;
  font-weight: 800;
  text-decoration: none;
}
.briefing-inner a:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}

.hero {
  min-height: calc(100dvh - 119px);
  display: grid;
  grid-template-columns: minmax(370px, .72fr) minmax(0, 1.28fr);
  align-items: stretch;
  border-inline: 1px solid var(--ink);
  border-bottom: 1px solid var(--ink);
}
.hero-copy { display: flex; flex-direction: column; justify-content: center; padding: clamp(40px, 6vw, 88px); border-right: 1px solid var(--ink); }
.eyebrow { margin: 0 0 22px; color: var(--emerald); font-size: 11px; font-weight: 900; letter-spacing: .12em; }
.hero h1 {
  max-width: 12ch; margin: 0; font-size: clamp(44px, 5.7vw, 82px); font-weight: 900;
  letter-spacing: -.055em; line-height: .96; text-wrap: balance;
}
.hero-copy > p:not(.eyebrow) { max-width: 49ch; margin: 28px 0 32px; font-size: 17px; line-height: 1.6; }
.primary-button {
  width: fit-content; min-height: 48px; display: inline-flex; align-items: center; justify-content: center;
  padding: 0 22px; background: var(--primary); color: var(--primary-ink) !important;
  font-size: 12px; font-weight: 900; letter-spacing: .08em; text-decoration: none;
}
.primary-button:hover { background: var(--ink); color: var(--paper) !important; }
.hero-visual { min-width: 0; margin: 0; overflow: hidden; background: var(--ink); }
.hero-visual img, .method-image img { width: 100%; height: 100%; display: block; object-fit: cover; }

.section-title { border-bottom: 4px solid var(--ink); padding-bottom: 20px; }
.section-title h2 {
  max-width: 18ch; margin: 0; font-size: clamp(34px, 4vw, 58px); font-weight: 900;
  letter-spacing: -.05em; line-height: 1; text-wrap: balance;
}
.identity-section { display: grid; grid-template-columns: .72fr 1.28fr; gap: clamp(42px, 8vw, 130px); padding-top: 100px; padding-bottom: 112px; }
.identity-copy { padding-top: 4px; }
.lead-paragraph { max-width: 30ch; margin: 0 0 46px; font-size: clamp(24px, 3vw, 39px); font-weight: 700; letter-spacing: -.025em; line-height: 1.15; }
.identity-columns { display: grid; grid-template-columns: 1fr 1fr; gap: 42px; }
.identity-columns p { max-width: 54ch; margin: 0; font-size: 16px; }

.principles-section { padding: 86px 0 96px; border-block: 1px solid var(--ink); }
.principles-grid { display: grid; grid-template-columns: 1.2fr .8fr; margin-top: 34px; border: 1px solid var(--ink); }
.principles-grid article { min-height: 210px; padding: 32px; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); }
.principles-grid article:nth-child(2n) { border-right: 0; }
.principles-grid article:nth-last-child(-n + 2) { border-bottom: 0; }
.principles-grid article:nth-child(3) { background: var(--primary); color: var(--primary-ink); }
.principles-grid h3, .method-list h3, .audience-list h3 { margin: 0 0 14px; font-size: 22px; font-weight: 900; letter-spacing: -.025em; line-height: 1.1; }
.principles-grid p, .method-list p, .audience-list p { max-width: 54ch; margin: 0; font-size: 16px; line-height: 1.6; }

.method-section { display: grid; grid-template-columns: 1fr 1fr; padding-top: 110px; padding-bottom: 112px; }
.method-image { min-height: 650px; overflow: hidden; background: var(--ink); }
.method-copy { padding: 18px 0 0 clamp(36px, 6vw, 94px); }
.section-title.compact h2 { font-size: clamp(34px, 3.5vw, 52px); }
.method-list { margin-top: 14px; }
.method-list article { padding: 28px 0; border-bottom: 1px solid var(--ink); }
.method-list article:last-child { border-bottom: 0; }

.audience-section { display: grid; grid-template-columns: 1.15fr .85fr; gap: clamp(54px, 9vw, 150px); padding-top: 92px; padding-bottom: 104px; border-top: 1px solid var(--ink); }
.audience-intro h2 {
  max-width: 14ch; margin: 0; font-size: clamp(40px, 5.2vw, 76px); font-weight: 900;
  letter-spacing: -.055em; line-height: .98; text-wrap: balance;
}
.audience-intro p { max-width: 54ch; margin: 28px 0 0; font-size: 17px; }
.audience-list article { padding: 24px 0; border-bottom: 1px solid var(--ink); }
.audience-list article:first-child { padding-top: 0; }
.audience-list a { display: inline-block; margin-top: 18px; color: var(--emerald); font-size: 13px; font-weight: 900; text-underline-offset: 4px; }

.cta-section {
  display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 60px;
  margin-bottom: 80px; padding: clamp(36px, 5vw, 72px); border: 1px solid var(--ink);
}
.cta-section h2 {
  max-width: 20ch; margin: 0; font-size: clamp(34px, 4.5vw, 64px); font-weight: 900;
  letter-spacing: -.05em; line-height: 1; text-wrap: balance;
}
.cta-section p { max-width: 60ch; margin: 22px 0 0; font-size: 16px; }
.cta-section > a {
  min-width: 180px; min-height: 52px; display: inline-flex; align-items: center; justify-content: center;
  padding: 0 24px; background: var(--emerald); color: var(--paper) !important;
  font-size: 12px; font-weight: 900; letter-spacing: .08em; text-decoration: none;
}
.cta-section > a:hover { background: var(--ink); }

@media (max-width: 1100px) {
  .hero { grid-template-columns: minmax(350px, .85fr) 1.15fr; }
  .hero-copy { padding: 42px; }
  .identity-section { gap: 54px; }
  .method-image { min-height: 560px; }
}

@media (max-width: 820px) {
  .shell { width: min(100% - 32px, 1440px); }
  .hero { width: 100%; min-height: 0; grid-template-columns: 1fr; border-inline: 0; }
  .hero-copy { min-height: 520px; border-right: 0; }
  .hero-visual { aspect-ratio: 16 / 10; }
  .identity-section, .method-section, .audience-section { grid-template-columns: 1fr; }
  .identity-section { gap: 46px; }
  .method-section { gap: 48px; }
  .method-copy { padding-left: 0; }
  .method-image { min-height: 0; aspect-ratio: 4 / 3; }
  .audience-section { gap: 54px; }
  .cta-section { grid-template-columns: 1fr; }
  .cta-section > a { width: fit-content; }
}

@media (max-width: 560px) {
  .shell { width: min(100% - 24px, 1440px); }
  .briefing-inner { grid-template-columns: 1fr; gap: 6px; padding: 10px 0; }
  .hero-copy { min-height: 500px; padding: 44px 20px; }
  .hero h1 { font-size: clamp(42px, 13vw, 60px); }
  .hero-copy > p:not(.eyebrow) { font-size: 16px; }
  .identity-section, .method-section, .audience-section { padding-top: 68px; padding-bottom: 74px; }
  .identity-columns, .principles-grid { grid-template-columns: 1fr; }
  .identity-columns { gap: 24px; }
  .principles-section { padding-block: 64px; }
  .principles-grid article, .principles-grid article:nth-child(2n), .principles-grid article:nth-last-child(-n + 2) { min-height: 0; border-right: 0; border-bottom: 1px solid var(--ink); }
  .principles-grid article:last-child { border-bottom: 0; }
  .audience-intro h2 { font-size: 44px; }
  .cta-section { width: 100%; gap: 34px; margin-bottom: 56px; padding: 40px 22px; border-inline: 0; }
  .cta-section > a { width: 100%; }
}

@media (prefers-reduced-motion: reduce) {
  .about-home *, .about-home *::before, .about-home *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
</style>
