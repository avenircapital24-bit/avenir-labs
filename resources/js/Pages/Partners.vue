<script setup>
import { Head, Link, usePage, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
  contributors: {
    type: Array,
    default: () => []
  }
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const menuOpen = ref(false);

const openAuth = (tab = 'login') => {
  menuOpen.value = false;
  router.visit(tab === 'register' ? '/register' : '/login');
};
</script>

<template>
  <Head>
    <title>Contributor Research | Avenir Research</title>
    <meta name="description" content="Terbitkan riset ekuitas dan ulasan pasar modal di Avenir Research. Distribusi langsung ke investor berbayar dengan skema Avenir Mitra Pool." />
    <meta property="og:title" content="Contributor Research | Avenir Research" />
    <meta property="og:description" content="Terbitkan riset ekuitas dan bangun reputasi analis pasar modal Anda bersama ekosistem Avenir Research." />
    <meta property="og:type" content="website" />
    <meta property="og:image" content="/images/avenir-editorial-desk.webp" />
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="language" content="id-ID" />
  </Head>

  <div class="contributor-home">
    <!-- Header -->
    <header class="site-header">
      <div class="masthead shell">
        <Link href="/" class="wordmark" aria-label="Avenir Research, halaman utama">
          <span>AVENIR</span><small>RESEARCH</small>
        </Link>

        <nav class="corporate-nav" aria-label="Navigasi perusahaan">
          <Link href="/tentang">Tentang Kami</Link>
          <Link href="/langganan">Paket Langganan</Link>
          <Link href="/mitra" aria-current="page">Contributor</Link>
        </nav>

        <div class="header-actions">
          <button v-if="!user" class="login-link" type="button" @click="openAuth('login')">Masuk</button>
          <Link v-else href="/dashboard" class="login-link">Akun</Link>
          <Link href="/langganan" class="subscribe-button">SUBSCRIBE</Link>
          <button class="menu-toggle" type="button" :aria-expanded="menuOpen" aria-controls="mobile-menu" @click="menuOpen = !menuOpen">
            {{ menuOpen ? 'TUTUP' : 'MENU' }}
          </button>
        </div>
      </div>

      <div class="section-nav-wrap">
        <nav class="section-nav shell" aria-label="Navigasi utama">
          <div class="primary-links">
            <Link href="/artikel">Artikel</Link>
            <Link href="/news">Berita</Link>
            <Link href="/katalog">Research Desk</Link>
          </div>
          <div class="tool-links">
            <span>TOOLS</span>
            <Link href="/desk-brief">Desk Brief</Link>
            <Link href="/avenir-terminal">Terminal</Link>
          </div>
        </nav>
      </div>

      <nav v-if="menuOpen" id="mobile-menu" class="mobile-menu" aria-label="Menu mobile">
        <Link href="/artikel" @click="menuOpen = false">Artikel</Link>
        <Link href="/news" @click="menuOpen = false">Berita</Link>
        <Link href="/katalog" @click="menuOpen = false">Research Desk</Link>
        <Link href="/desk-brief" @click="menuOpen = false">Desk Brief</Link>
        <Link href="/avenir-terminal" @click="menuOpen = false">Terminal</Link>
        <Link href="/tentang" @click="menuOpen = false">Tentang Kami</Link>
        <Link href="/langganan" @click="menuOpen = false">Paket Langganan</Link>
        <Link href="/mitra" aria-current="page" @click="menuOpen = false">Contributor</Link>
        <button v-if="!user" type="button" @click="openAuth('login')">Masuk</button>
      </nav>
    </header>

    <main id="main-content">
      <!-- Briefing Strip -->
      <section class="briefing-strip" aria-label="Informasi contributor">
        <div class="shell briefing-inner">
          <strong>AVENIR CONTRIBUTOR DESK</strong>
          <span>Untuk analis independen, periset sektor, dan penulis investasi.</span>
          <a href="#alur-kerja">Lihat alur →</a>
        </div>
      </section>

      <!-- Hero Section -->
      <section class="lead-section shell" aria-labelledby="contributor-title">
        <div class="lead-copy-col">
          <p class="content-label">AVENIR CONTRIBUTOR</p>
          <h1 id="contributor-title">Tempat riset yang baik menemukan pembacanya.</h1>
          <p class="hero-desc">
            Terbitkan analisis berbasis data dengan dukungan editorial, atribusi yang jelas, dan distribusi kepada pembaca Avenir.
          </p>
          <div class="hero-cta-group">
            <Link :href="route('mitra.register')" class="btn-primary">
              AJUKAN PROFIL
            </Link>
            <a href="#katalog-format" class="btn-outline">
              LIHAT FORMAT PUBLIKASI ↓
            </a>
          </div>
          <div class="hero-cred-bar">
            <span>Profil ditinjau</span>
            <span>Karya tetap atas nama Anda</span>
            <span>Bagi hasil bulanan</span>
          </div>
        </div>

        <aside class="lead-preview-col" aria-label="Contoh publikasi riset Avenir">
          <div class="preview-card">
            <div class="preview-header">
              <span class="preview-badge">CONTOH FORMAT RISET</span>
              <span class="preview-code">EQ-COVERAGE · 2026</span>
            </div>
            <div class="preview-emiten">
              <strong>BBCA · PT Bank Central Asia Tbk</strong>
              <div class="emiten-callout">
                <span class="rating-tag">OVERWEIGHT</span>
                <span class="target-txt">Target: <strong>Rp 11.200</strong></span>
                <span class="upside-txt">+13.7% Upside</span>
              </div>
            </div>
            <div class="metrics-row">
              <div class="metric-item">
                <small>HARGA</small>
                <strong>Rp 9.850</strong>
              </div>
              <div class="metric-item">
                <small>P/E 24F</small>
                <strong>21.4x</strong>
              </div>
              <div class="metric-item">
                <small>PBV</small>
                <strong>4.8x</strong>
              </div>
              <div class="metric-item">
                <small>ROE</small>
                <strong>22.8%</strong>
              </div>
            </div>
            <div class="preview-thesis">
              <small>RINGKASAN TESIS INVESTASI</small>
              <p>
                Rasio CASA yang kuat (81,2%) menjaga marjin bunga bersih di tengah siklus suku bunga tinggi. Pertumbuhan kredit korporasi dan konsumer solid dengan NPL terkendali di level 1,8%.
              </p>
            </div>
            <div class="preview-byline">
              <div class="byline-avatar">MR</div>
              <div class="byline-info">
                <strong>M. Raditya, CFA</strong>
                <small>Contributor Research · Banking & Financials</small>
              </div>
              <span class="verified-tag">✓ TERVERIFIKASI</span>
            </div>
          </div>
        </aside>
      </section>

      <!-- 4 Pillars Strip -->
      <section class="pillars-strip shell" aria-label="Keunggulan contributor">
        <div class="pillar-item">
          <span class="pillar-num">01</span>
          <h4>Katalog Riset</h4>
            <p>Laporan ekuitas dengan valuasi, tesis, dan risiko yang dapat ditelusuri.</p>
        </div>
        <div class="pillar-item">
          <span class="pillar-num">02</span>
          <h4>Artikel Analisis</h4>
            <p>Ulasan tematik dari keterbukaan informasi, kinerja, dan tren makro.</p>
        </div>
        <div class="pillar-item">
          <span class="pillar-num">03</span>
          <h4>Avenir Mitra Pool</h4>
            <p>Apresiasi dari langganan berdasarkan keterlibatan pembaca.</p>
        </div>
        <div class="pillar-item">
          <span class="pillar-num">04</span>
          <h4>Audiens Tertarget</h4>
            <p>Distribusi kepada pelanggan yang aktif membaca riset pasar modal.</p>
        </div>
      </section>

      <!-- Channels Section -->
      <section id="katalog-format" class="content-section shell" aria-labelledby="channels-title">
        <div class="section-heading">
          <div>
            <h2 id="channels-title">Dua format, satu standar editorial.</h2>
            <p class="section-subtitle">Pilih bentuk yang paling sesuai dengan kedalaman analisis Anda.</p>
          </div>
          <Link href="/katalog">Buka Katalog Riset →</Link>
        </div>

        <div class="channels-grid">
          <article class="channel-card">
            <div class="channel-head">
              <span class="format-badge">FORMAT 01 · UTAMA</span>
              <h3>Katalog Riset (Research Desk)</h3>
              <p>Riset ekuitas mendalam dengan lampiran pemodelan keuangan dan target harga terukur.</p>
            </div>
            <table class="specs-table">
              <tbody>
                <tr>
                  <th scope="row">Format Deliverable</th>
                  <td>PDF Dossier Riset Resmi + Ringkasan Web</td>
                </tr>
                <tr>
                  <th scope="row">Panjang Naskah</th>
                  <td>1.500 – 3.500+ kata</td>
                </tr>
                <tr>
                  <th scope="row">Standar Wajib</th>
                  <td>Valuasi (DCF / PE Band / PBV Band) & Risiko</td>
                </tr>
                <tr>
                  <th scope="row">Target Pembaca</th>
                  <td>Subscriber Avenir Pro & Platinum</td>
                </tr>
                <tr>
                  <th scope="row">Topik Umum</th>
                  <td>Initiating Coverage, Deep Dive Sektor, Earnings Preview</td>
                </tr>
              </tbody>
            </table>
            <div class="channel-foot">
              <Link href="/katalog" class="text-link">Jelajahi contoh Katalog Riset →</Link>
            </div>
          </article>

          <article class="channel-card highlight-card">
            <div class="channel-head">
              <span class="format-badge accent">FORMAT 02 · TEMATIK</span>
              <h3>Artikel Analisis</h3>
              <p>Ulasan berkala berbobot seputar aksi korporasi, evaluasi kinerja kuartalan, dan catatan pasar.</p>
            </div>
            <table class="specs-table">
              <tbody>
                <tr>
                  <th scope="row">Format Deliverable</th>
                  <td>Web Editorial Paper + Grafik Data Pendukung</td>
                </tr>
                <tr>
                  <th scope="row">Panjang Naskah</th>
                  <td>700 – 1.500 kata</td>
                </tr>
                <tr>
                  <th scope="row">Standar Wajib</th>
                  <td>Sitasi Laporan Keuangan & Keterbukaan Resmi</td>
                </tr>
                <tr>
                  <th scope="row">Target Pembaca</th>
                  <td>Seluruh Pembaca & Subscriber Avenir</td>
                </tr>
                <tr>
                  <th scope="row">Topik Umum</th>
                  <td>Ulasan Public Expose, Kebijakan Moneter, RUPS & Dividen</td>
                </tr>
              </tbody>
            </table>
            <div class="channel-foot">
              <Link href="/artikel" class="text-link">Jelajahi contoh Artikel Analisis →</Link>
            </div>
          </article>
        </div>
      </section>

      <!-- Workflow Section -->
      <section id="alur-kerja" class="content-section shell" aria-labelledby="workflow-title">
        <div class="section-heading">
          <div>
            <h2 id="workflow-title">Dari pengajuan hingga terbit.</h2>
            <p class="section-subtitle">Tiga tahap dengan tanggung jawab yang jelas.</p>
          </div>
          <Link :href="route('mitra.register')">Daftar sekarang →</Link>
        </div>

        <div class="workflow-grid">
          <div class="workflow-step">
            <div class="step-num">TAHAP 01</div>
            <h3>Pendaftaran & Profil</h3>
            <p>Isi identitas diri, latar belakang analisis pasar modal, dan tautan portofolio riset Anda.</p>
            <ul class="step-points">
              <li>Formulir daring cepat & aman</li>
              <li>Lampiran sertifikasi (CFA/WMI/analis) bila ada</li>
              <li>Verifikasi berkas maksimal 2×24 jam</li>
            </ul>
          </div>

          <div class="workflow-step">
            <div class="step-num">TAHAP 02</div>
            <h3>Penyusunan & Editorial</h3>
            <p>Susun naskah melalui dashboard kontributor dengan template standar editorial Avenir.</p>
            <ul class="step-points">
              <li>Pemeriksaan akurasi data & sitasi fakta</li>
              <li>Kewajiban pengungkapan posisi (disclosure)</li>
              <li>Feedback konstruktif dari tim redaksi</li>
            </ul>
          </div>

          <div class="workflow-step">
            <div class="step-num">TAHAP 03</div>
            <h3>Publikasi & Bagi Hasil</h3>
            <p>Karya Anda terbit ke ribuan pelanggan berbayar dan otomatis masuk perhitungan Mitra Pool.</p>
            <ul class="step-points">
              <li>Distribusi eksklusif di dashboard subscriber</li>
              <li>Laporan performa baca & bookmark transparan</li>
              <li>Penyaluran apresiasi bulanan ke rekening bank</li>
            </ul>
          </div>
        </div>
      </section>

      <!-- Mitra Pool Section -->
      <section class="content-section shell" aria-labelledby="pool-title">
        <div class="section-heading">
          <div>
            <h2 id="pool-title">Apresiasi untuk karya yang dibaca.</h2>
            <p class="section-subtitle">Mitra Pool menghubungkan pendapatan langganan dengan keterlibatan pembaca.</p>
          </div>
        </div>

        <div class="pool-layout">
          <div class="pool-manifesto">
            <p class="lead-p">
              Analisis yang baik membutuhkan waktu dan disiplin. Avenir mengalokasikan sebagian pendapatan langganan ke dalam <strong>Avenir Mitra Pool</strong>.
            </p>
            <p>
              Distribusi mempertimbangkan <strong>durasi membaca aktif</strong> dan <strong>penyimpanan karya</strong> oleh pelanggan. Statistiknya tersedia di dashboard kontributor.
            </p>
            <div class="callout-box">
              <strong>PRINSIP KEPATUHAN & TRANSPARANSI</strong>
              <p>Mitra Pool bukan komisi transaksi saham atau fee penasihat perorangan. Ini adalah skema bagi hasil konten intelektual berstandar OJK dan kode etik pasar modal.</p>
            </div>
          </div>

          <div class="pool-metrics">
            <div class="metric-box">
              <span class="box-num">01</span>
              <h4>Durasi Baca Aktif</h4>
              <p>Hanya waktu membaca nyata dari subscriber berbayar yang dihitung, menyaring klik palsu atau scrolling cepat.</p>
            </div>
            <div class="metric-box">
              <span class="box-num">02</span>
              <h4>Bookmark & Referensi</h4>
              <p>Riset yang disimpan sebagai acuan jangka panjang mendapat bobot perhitungan lebih tinggi.</p>
            </div>
            <div class="metric-box">
              <span class="box-num">03</span>
              <h4>Kelengkapan Model</h4>
              <p>Naskah dengan kertas kerja finansial terverifikasi mendapatkan pengali apresiasi khusus.</p>
            </div>
            <div class="metric-box">
              <span class="box-num">04</span>
              <h4>Rekonsiliasi Bulanan</h4>
              <p>Statistik performa dapat dipantau langsung di dashboard dengan tanggal transfer yang pasti setiap bulan.</p>
            </div>
          </div>
        </div>
      </section>

      <!-- Registered Contributors Section -->
      <section id="registered-contributors" class="content-section shell" aria-labelledby="contributors-title">
        <div class="section-heading">
          <div>
            <h2 id="contributors-title">Kontributor Avenir.</h2>
            <p class="section-subtitle">Periset dan praktisi yang menerbitkan analisis di Avenir.</p>
          </div>
          <Link :href="route('mitra.register')">Gabung sebagai kontributor →</Link>
        </div>

        <div v-if="props.contributors && props.contributors.length > 0" class="contributors-grid">
          <article v-for="contributor in props.contributors" :key="contributor.id" class="contributor-card">
            <div class="contributor-header">
              <img
                :src="contributor.avatar"
                :alt="contributor.name"
                class="contributor-img"
                onerror="this.src='https://ui-avatars.com/api/?name=A&background=111713&color=ffffff'"
              />
              <div>
                <span class="role-badge">Contributor Research</span>
                <h4>{{ contributor.name }}</h4>
              </div>
            </div>

            <div class="specialization-tag">
              <span v-if="Array.isArray(contributor.specializations) && contributor.specializations.length">
                {{ contributor.specializations.join(' · ') }}
              </span>
              <span v-else-if="contributor.specializations">
                {{ contributor.specializations }}
              </span>
              <span v-else>Equity Research · Indonesia Market</span>
            </div>

            <div class="contributor-stats">
              <div>
                <small>KONTEN TERBIT</small>
                <strong>{{ contributor.konten_terbit || 0 }} Karya</strong>
              </div>
              <div>
                <small>KANAL</small>
                <strong>{{ contributor.kanal || 'Riset & Artikel' }}</strong>
              </div>
            </div>

            <Link :href="route('mitra.register')" class="btn-card">
              LIHAT PROFIL & RISET →
            </Link>
          </article>
        </div>

        <div v-else class="empty-box">
          <strong>Belum ada Contributor Research terdaftar.</strong>
          <p>Jadilah analis pertama yang mempublikasikan riset ekuitas terkurasi bersama ekosistem Avenir.</p>
          <Link :href="route('mitra.register')" class="btn-primary" style="display: inline-block; margin-top: 14px;">
            DAFTAR SEBAGAI CONTRIBUTOR PERTAMA
          </Link>
        </div>
      </section>

      <!-- Signature CTA Section (Matching Home.vue subscription-section) -->
      <section class="subscription-section shell" aria-labelledby="cta-title">
        <div class="subscription-copy">
          <h2 id="cta-title">Bawa riset Anda ke ruang redaksi.</h2>
          <span>Kirim profil dan contoh karya. Tim editorial kami akan meninjau keduanya.</span>
        </div>
        <div class="subscription-actions">
          <Link :href="route('mitra.register')">AJUKAN PROFIL</Link>
          <Link href="/katalog" class="btn-sub-outline">LIHAT KATALOG RISET</Link>
          <small>Sudah punya akun analis? <Link href="/login">Masuk di sini</Link></small>
        </div>
      </section>

      <!-- Standards Strip -->
      <section class="standards-strip shell" aria-label="Standar riset">
        <div class="standard-cell">✓ Tesis Berbasis Data</div>
        <div class="standard-cell">✓ Sumber Primer Terverifikasi</div>
        <div class="standard-cell">✓ Wajib Disclosure Posisi</div>
        <div class="standard-cell">✓ Metodologi Terbuka</div>
        <div class="standard-cell">✓ Tanpa Konflik Kepentingan</div>
      </section>

      <!-- Legal Disclaimer -->
      <section class="disclaimer-strip shell" aria-label="Disclaimer hukum">
        <p>
          <strong>DISCLAIMER & KEPATUHAN HUKUM:</strong>
          <br>Seluruh laporan riset dan artikel yang diterbitkan oleh Contributor Research ditujukan untuk tujuan edukasi dan penyediaan informasi independen. Materi bukan merupakan nasihat investasi individual, ajakan, atau paksaan untuk membeli atau menjual efek tertentu. Avenir Research mewajibkan seluruh kontributor untuk mematuhi prinsip independensi dan pengungkapan potensi benturan kepentingan.
        </p>
      </section>
    </main>

    <!-- Footer -->
    <footer class="site-footer">
      <div class="shell footer-grid">
        <div>
          <div class="footer-wordmark">AVENIR RESEARCH</div>
          <p>Riset dan intelijen pasar modal Indonesia.</p>
        </div>
        <nav aria-label="Navigasi footer">
          <Link href="/tentang">Tentang Kami</Link>
          <Link href="/langganan">Paket Langganan</Link>
          <Link href="/mitra">Contributor</Link>
          <Link href="/privacy-policy">Kebijakan Privasi</Link>
          <Link href="/syarat-penggunaan">Syarat Penggunaan</Link>
        </nav>
        <p class="copyright">© 2026 Avenir Research</p>
      </div>
    </footer>
  </div>
</template>

<style scoped>
:global(html), :global(body) {
  background: #ffffff !important;
}
:global(body) {
  margin: 0;
}

.contributor-home {
  --emerald: #008f5a;
  --ink: #111713;
  --paper: #ffffff;
  --muted: #667069;
  min-height: 100dvh;
  overflow-x: clip;
  background: var(--paper);
  color: var(--ink);
  font-family: 'Roboto', Arial, sans-serif;
  font-size: 16px;
  line-height: 1.5;
  -webkit-font-smoothing: antialiased;
}

.contributor-home *, .contributor-home *::before, .contributor-home *::after {
  box-sizing: border-box;
  border-radius: 0 !important;
}

.contributor-home a, .contributor-home button {
  color: inherit;
}
.contributor-home button {
  font-family: inherit;
}
.contributor-home a:focus-visible, .contributor-home button:focus-visible {
  outline: 3px solid var(--emerald);
  outline-offset: 3px;
}

.shell {
  width: min(100% - 48px, 1440px);
  margin-inline: auto;
}

/* Site Header */
.site-header {
  position: relative;
  z-index: 20;
  background: var(--paper);
  border-bottom: 1px solid var(--ink);
}
.masthead {
  min-height: 72px;
  display: grid;
  grid-template-columns: 240px minmax(0, 1fr) auto;
  align-items: center;
  gap: 32px;
}
.wordmark {
  display: inline-flex;
  align-items: baseline;
  gap: 9px;
  width: fit-content;
  text-decoration: none;
  letter-spacing: -.05em;
}
.wordmark span {
  font-size: 27px;
  font-weight: 900;
  line-height: 1;
}
.wordmark small {
  color: var(--emerald);
  font-size: 9px;
  font-weight: 800;
  letter-spacing: .14em;
}

.corporate-nav, .header-actions, .section-nav, .primary-links, .tool-links {
  display: flex;
  align-items: center;
}
.corporate-nav {
  gap: clamp(18px, 2vw, 34px);
}
.corporate-nav a, .login-link {
  border: 0;
  background: transparent;
  font: inherit;
  font-size: 13px;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
}
.corporate-nav a:hover, .login-link:hover, .section-nav a:hover, .site-footer a:hover {
  color: var(--emerald);
  text-decoration: underline;
  text-underline-offset: 4px;
}
.corporate-nav a[aria-current='page'] {
  color: var(--emerald);
  text-decoration: underline;
  text-underline-offset: 5px;
}

.header-actions {
  gap: 18px;
}
.subscribe-button {
  display: inline-flex;
  min-height: 40px;
  align-items: center;
  justify-content: center;
  padding: 0 18px;
  background: var(--emerald);
  color: var(--paper) !important;
  font-size: 12px;
  font-weight: 900;
  letter-spacing: .08em;
  text-decoration: none;
  transition: background-color 160ms ease, transform 160ms ease;
}
.subscribe-button:hover {
  background: var(--ink);
}
.subscribe-button:active {
  transform: translateY(1px);
}

.menu-toggle {
  display: none;
  border: 0;
  background: transparent;
  font-size: 12px;
  font-weight: 900;
  letter-spacing: .08em;
  cursor: pointer;
}

.section-nav-wrap {
  border-top: 1px solid var(--ink);
}
.section-nav {
  min-height: 46px;
  justify-content: space-between;
}
.primary-links, .tool-links {
  gap: 28px;
}
.section-nav a {
  font-size: 14px;
  font-weight: 800;
  text-decoration: none;
}
.tool-links > span {
  color: var(--emerald);
  font-size: 10px;
  font-weight: 900;
  letter-spacing: .12em;
}
.mobile-menu {
  display: none;
}

/* Briefing Strip */
.briefing-strip {
  background: var(--ink);
  color: var(--paper);
}
.briefing-inner {
  min-height: 42px;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 20px;
  font-size: 12px;
}
.briefing-inner > strong {
  color: var(--emerald);
  letter-spacing: .1em;
}
.briefing-inner a {
  color: var(--emerald);
  font-weight: 800;
  text-decoration: none;
}
.briefing-inner a:hover {
  text-decoration: underline;
}

/* Lead Hero Section */
.lead-section {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(360px, 1fr);
  border-inline: 1px solid var(--ink);
  border-bottom: 1px solid var(--ink);
}
.lead-copy-col {
  padding: clamp(36px, 4.5vw, 60px);
  border-right: 1px solid var(--ink);
  display: flex;
  flex-direction: column;
  justify-content: space-between;
}
.content-label {
  margin: 0 0 16px;
  color: var(--emerald);
  font-size: 11px;
  font-weight: 900;
  letter-spacing: .12em;
  text-transform: uppercase;
}
.lead-copy-col h1 {
  margin: 0 0 20px;
  font-size: clamp(34px, 4vw, 56px);
  font-weight: 900;
  letter-spacing: -.045em;
  line-height: 1.02;
  text-wrap: balance;
}
.hero-desc {
  max-width: 54ch;
  margin: 0 0 32px;
  font-size: 17px;
  line-height: 1.6;
  color: #2b352e;
}
.hero-cta-group {
  display: flex;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
  margin-bottom: 32px;
}
.btn-primary {
  min-height: 48px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0 22px;
  background: var(--emerald);
  color: var(--paper) !important;
  font-size: 12px;
  font-weight: 900;
  letter-spacing: .08em;
  text-decoration: none;
  cursor: pointer;
  transition: background-color 160ms ease, transform 160ms ease;
}
.btn-primary:hover {
  background: var(--ink);
}
.btn-primary:active {
  transform: translateY(1px);
}
.btn-outline {
  min-height: 48px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0 20px;
  border: 1px solid var(--ink);
  background: transparent;
  color: var(--ink);
  font-size: 12px;
  font-weight: 900;
  letter-spacing: .08em;
  text-decoration: none;
  cursor: pointer;
  transition: background-color 160ms ease;
}
.btn-outline:hover {
  background: #f0f4f1;
}

.hero-cred-bar {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding-top: 20px;
  border-top: 1px solid rgba(17, 23, 19, 0.15);
  font-size: 12px;
  font-weight: 700;
  color: var(--muted);
}
.hero-cred-bar span {
  color: var(--ink);
}

/* Lead Preview Column */
.lead-preview-col {
  padding: clamp(28px, 3.5vw, 48px);
  background: #f7faf8;
  display: flex;
  flex-direction: column;
  justify-content: center;
}
.preview-card {
  background: var(--paper);
  border: 1px solid var(--ink);
  display: flex;
  flex-direction: column;
}
.preview-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 14px 18px;
  border-bottom: 1px solid var(--ink);
  background: #f0f4f1;
  font-size: 10px;
  font-weight: 900;
  letter-spacing: .08em;
}
.preview-badge {
  color: var(--emerald);
}
.preview-code {
  color: var(--muted);
  font-variant-numeric: tabular-nums;
}
.preview-emiten {
  padding: 18px 20px;
  border-bottom: 1px solid var(--ink);
}
.preview-emiten strong {
  display: block;
  font-size: 18px;
  font-weight: 900;
  letter-spacing: -.03em;
  margin-bottom: 10px;
}
.emiten-callout {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  font-size: 12px;
}
.rating-tag {
  padding: 3px 6px;
  background: var(--emerald);
  color: var(--paper);
  font-size: 9px;
  font-weight: 900;
  letter-spacing: .06em;
}
.target-txt strong {
  display: inline;
  color: var(--emerald);
}
.upside-txt {
  color: var(--emerald);
  font-weight: 900;
  font-variant-numeric: tabular-nums;
}
.metrics-row {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  border-bottom: 1px solid var(--ink);
  background: #ffffff;
}
.metric-item {
  padding: 10px 14px;
  border-right: 1px solid var(--ink);
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.metric-item:last-child {
  border-right: 0;
}
.metric-item small {
  font-size: 9px;
  font-weight: 900;
  color: var(--muted);
}
.metric-item strong {
  font-size: 13px;
  font-weight: 900;
  font-variant-numeric: tabular-nums;
}
.preview-thesis {
  padding: 16px 20px;
  border-bottom: 1px solid var(--ink);
}
.preview-thesis small {
  display: block;
  color: var(--emerald);
  font-size: 9px;
  font-weight: 900;
  letter-spacing: .08em;
  margin-bottom: 6px;
}
.preview-thesis p {
  margin: 0;
  font-size: 13px;
  line-height: 1.6;
  color: #333d36;
}
.preview-byline {
  padding: 14px 20px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  background: #fafbfa;
}
.byline-avatar {
  width: 32px;
  height: 32px;
  background: var(--ink);
  color: var(--paper);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 11px;
  font-weight: 900;
}
.byline-info {
  flex: 1;
  display: flex;
  flex-direction: column;
}
.byline-info strong {
  font-size: 13px;
  font-weight: 900;
}
.byline-info small {
  font-size: 11px;
  color: var(--muted);
}
.verified-tag {
  font-size: 10px;
  font-weight: 900;
  color: var(--emerald);
  letter-spacing: .04em;
}

/* 4 Pillars Strip */
.pillars-strip {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  border-inline: 1px solid var(--ink);
  border-bottom: 1px solid var(--ink);
  background: var(--paper);
}
.pillar-item {
  padding: clamp(24px, 3vw, 36px);
  border-right: 1px solid var(--ink);
  display: flex;
  flex-direction: column;
}
.pillar-item:last-child {
  border-right: 0;
}
.pillar-num {
  color: var(--emerald);
  font-size: 12px;
  font-weight: 900;
  letter-spacing: .08em;
  margin-bottom: 12px;
  font-variant-numeric: tabular-nums;
}
.pillar-item h4 {
  margin: 0 0 8px;
  font-size: 18px;
  font-weight: 900;
  letter-spacing: -.025em;
}
.pillar-item p {
  margin: 0;
  font-size: 14px;
  line-height: 1.55;
  color: var(--muted);
}

/* General Content Section & Section Heading (Exact match with Home.vue) */
.content-section {
  padding-block: clamp(64px, 7vw, 92px);
  border-inline: 1px solid var(--ink);
  border-bottom: 1px solid var(--ink);
}
.section-heading {
  display: flex;
  align-items: end;
  justify-content: space-between;
  gap: 24px;
  padding-bottom: 18px;
  border-bottom: 4px solid var(--ink);
  margin-bottom: 36px;
}
.section-heading h2 {
  margin: 0;
  font-size: clamp(28px, 3vw, 44px);
  font-weight: 900;
  letter-spacing: -.045em;
  line-height: 1;
}
.section-subtitle {
  margin: 8px 0 0;
  color: var(--muted);
  font-size: 15px;
}
.section-heading > a, .section-heading > div + a {
  flex: none;
  color: var(--emerald);
  font-size: 12px;
  font-weight: 800;
  text-decoration: none;
}
.section-heading > a:hover, .section-heading > div + a:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}

/* Channels Grid */
.channels-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  border: 1px solid var(--ink);
}
.channel-card {
  padding: clamp(28px, 3.6vw, 44px);
  border-right: 1px solid var(--ink);
  display: flex;
  flex-direction: column;
}
.channel-card:last-child {
  border-right: 0;
}
.highlight-card {
  background: #f7faf8;
}
.format-badge {
  display: inline-block;
  margin-bottom: 12px;
  padding: 3px 6px;
  background: var(--ink);
  color: var(--paper);
  font-size: 9px;
  font-weight: 900;
  letter-spacing: .08em;
}
.format-badge.accent {
  background: var(--emerald);
}
.channel-head h3 {
  margin: 0 0 10px;
  font-size: clamp(22px, 2.2vw, 30px);
  font-weight: 900;
  letter-spacing: -.03em;
}
.channel-head p {
  margin: 0 0 24px;
  color: var(--muted);
  font-size: 15px;
  line-height: 1.55;
}

.specs-table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 28px;
  font-size: 13px;
}
.specs-table th, .specs-table td {
  padding: 12px 14px;
  border-bottom: 1px solid rgba(17, 23, 19, 0.15);
  text-align: left;
}
.specs-table th {
  width: 38%;
  color: var(--muted);
  font-weight: 700;
  background: transparent;
}
.specs-table td {
  font-weight: 800;
  color: var(--ink);
}

.channel-foot {
  margin-top: auto;
}
.text-link {
  font-size: 12px;
  font-weight: 900;
  color: var(--emerald);
  text-decoration: none;
}
.text-link:hover {
  text-decoration: underline;
}

/* Workflow Grid */
.workflow-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  border: 1px solid var(--ink);
}
.workflow-step {
  padding: clamp(28px, 3.2vw, 40px);
  border-right: 1px solid var(--ink);
  display: flex;
  flex-direction: column;
}
.workflow-step:last-child {
  border-right: 0;
}
.step-num {
  font-size: 11px;
  font-weight: 900;
  color: var(--emerald);
  letter-spacing: .12em;
  margin-bottom: 12px;
  font-variant-numeric: tabular-nums;
}
.workflow-step h3 {
  margin: 0 0 12px;
  font-size: 20px;
  font-weight: 900;
  letter-spacing: -.025em;
}
.workflow-step > p {
  margin: 0 0 20px;
  color: var(--muted);
  font-size: 14px;
  line-height: 1.6;
}
.step-points {
  margin: 0;
  padding: 0;
  list-style: none;
  display: grid;
  gap: 10px;
  font-size: 13px;
  font-weight: 600;
  color: var(--ink);
  border-top: 1px solid rgba(17, 23, 19, 0.15);
  padding-top: 16px;
}
.step-points li::before {
  content: "— ";
  color: var(--emerald);
  font-weight: 900;
}

/* Mitra Pool Layout */
.pool-layout {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) minmax(0, 1.9fr);
  gap: clamp(32px, 5vw, 60px);
  align-items: start;
}
.pool-manifesto .lead-p {
  margin: 0 0 18px;
  font-size: 17px;
  line-height: 1.65;
  color: var(--ink);
}
.pool-manifesto p {
  margin: 0 0 20px;
  font-size: 15px;
  line-height: 1.65;
  color: #333d36;
}
.callout-box {
  padding: 16px 20px;
  background: #f7faf8;
  border-left: 3px solid var(--emerald);
  border-block: 1px solid var(--ink);
  border-right: 1px solid var(--ink);
}
.callout-box strong {
  display: block;
  font-size: 11px;
  letter-spacing: .08em;
  margin-bottom: 6px;
}
.callout-box p {
  margin: 0;
  font-size: 12px;
  line-height: 1.55;
  color: var(--muted);
}

.pool-metrics {
  display: grid;
  grid-template-columns: 1fr 1fr;
  border: 1px solid var(--ink);
}
.metric-box {
  padding: clamp(20px, 2.5vw, 30px);
  border-right: 1px solid var(--ink);
  border-bottom: 1px solid var(--ink);
  display: flex;
  flex-direction: column;
}
.metric-box:nth-child(2n) {
  border-right: 0;
}
.metric-box:nth-child(3), .metric-box:nth-child(4) {
  border-bottom: 0;
}
.box-num {
  font-size: 11px;
  font-weight: 900;
  color: var(--emerald);
  letter-spacing: .1em;
  margin-bottom: 8px;
  font-variant-numeric: tabular-nums;
}
.metric-box h4 {
  margin: 0 0 8px;
  font-size: 16px;
  font-weight: 900;
  letter-spacing: -.02em;
}
.metric-box p {
  margin: 0;
  color: var(--muted);
  font-size: 13px;
  line-height: 1.55;
}

/* Contributors Grid */
.contributors-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 310px), 1fr));
  border-left: 1px solid var(--ink);
  border-top: 1px solid var(--ink);
}
.contributor-card {
  padding: 26px;
  border-right: 1px solid var(--ink);
  border-bottom: 1px solid var(--ink);
  background: var(--paper);
  display: flex;
  flex-direction: column;
}
.contributor-header {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 16px;
}
.contributor-img {
  width: 48px;
  height: 48px;
  object-fit: cover;
  border: 1px solid var(--ink);
}
.role-badge {
  display: block;
  color: var(--emerald);
  font-size: 9px;
  font-weight: 900;
  letter-spacing: .08em;
  text-transform: uppercase;
  margin-bottom: 2px;
}
.contributor-header h4 {
  margin: 0;
  font-size: 16px;
  font-weight: 900;
  letter-spacing: -.02em;
}
.specialization-tag {
  min-height: 40px;
  margin-bottom: 16px;
  font-size: 12px;
  font-weight: 600;
  color: var(--muted);
}
.contributor-stats {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  padding-block: 12px;
  margin-bottom: 20px;
  border-block: 1px solid rgba(17, 23, 19, 0.15);
}
.contributor-stats small {
  display: block;
  color: var(--muted);
  font-size: 9px;
  font-weight: 900;
  letter-spacing: .06em;
}
.contributor-stats strong {
  font-size: 13px;
  font-weight: 900;
  font-variant-numeric: tabular-nums;
}
.btn-card {
  width: 100%;
  min-height: 42px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-top: auto;
  border: 1px solid var(--ink);
  background: transparent;
  color: var(--ink);
  font-size: 11px;
  font-weight: 900;
  letter-spacing: .08em;
  text-decoration: none;
  cursor: pointer;
  transition: background-color 160ms ease, color 160ms ease;
}
.btn-card:hover {
  background: var(--ink);
  color: var(--paper) !important;
}

.empty-box {
  padding: 48px 24px;
  text-align: center;
  border: 1px solid var(--ink);
  background: #f7faf8;
}
.empty-box strong {
  display: block;
  font-size: 20px;
  font-weight: 900;
  margin-bottom: 8px;
}
.empty-box p {
  margin: 0;
  color: var(--muted);
  font-size: 14px;
}

/* Signature CTA Section (Home.vue style) */
.subscription-section {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 60px;
  margin-bottom: 80px;
  padding: clamp(32px, 5vw, 72px);
  background: var(--ink);
  color: var(--paper);
}
.subscription-copy h2 {
  max-width: 16ch;
  margin: 0 0 16px;
  font-size: clamp(36px, 5vw, 64px);
  font-weight: 900;
  letter-spacing: -.05em;
  line-height: .98;
  text-wrap: balance;
}
.subscription-copy > span {
  display: block;
  max-width: 58ch;
  font-size: 16px;
  line-height: 1.6;
  color: #d1dad3;
}
.subscription-actions {
  min-width: 220px;
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 12px;
}
.subscription-actions > a {
  min-height: 52px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0 25px;
  border: 1px solid var(--paper);
  background: var(--emerald);
  color: var(--paper) !important;
  font: inherit;
  font-size: 12px;
  font-weight: 900;
  letter-spacing: .08em;
  text-decoration: none;
  cursor: pointer;
  transition: background-color 160ms ease, color 160ms ease;
}
.subscription-actions > a:hover {
  background: var(--paper);
  color: var(--ink) !important;
}
.subscription-actions > a:active {
  transform: translateY(1px);
}
.btn-sub-outline {
  background: transparent !important;
  border: 1px solid var(--paper) !important;
}
.btn-sub-outline:hover {
  background: var(--paper) !important;
  color: var(--ink) !important;
}
.subscription-actions small {
  font-size: 11px;
  text-align: center;
  color: #9aa59e;
}
.subscription-actions small a {
  color: var(--paper);
  text-decoration: underline;
}

/* Standards Strip */
.standards-strip {
  display: flex;
  flex-wrap: wrap;
  border-inline: 1px solid var(--ink);
  border-bottom: 1px solid var(--ink);
  background: #f0f4f1;
}
.standard-cell {
  flex: 1 1 200px;
  min-height: 48px;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 10px 16px;
  border-right: 1px solid var(--ink);
  font-size: 11px;
  font-weight: 800;
  letter-spacing: .04em;
  text-align: center;
}
.standard-cell:last-child {
  border-right: 0;
}

/* Disclaimer Strip */
.disclaimer-strip {
  padding: 36px 0;
  border-inline: 1px solid var(--ink);
  border-bottom: 1px solid var(--ink);
}
.disclaimer-strip p {
  margin: 0;
  font-size: 12px;
  line-height: 1.65;
  color: var(--muted);
}
.disclaimer-strip strong {
  color: var(--ink);
}

/* Site Footer */
.site-footer {
  padding: 34px 0;
  border-top: 1px solid var(--ink);
  background: var(--paper);
}
.footer-grid {
  display: grid;
  grid-template-columns: 1fr auto auto;
  align-items: end;
  gap: 48px;
}
.footer-wordmark {
  font-size: 20px;
  font-weight: 900;
  letter-spacing: -.03em;
}
.site-footer p {
  margin: 6px 0 0;
  font-size: 12px;
  color: var(--muted);
}
.site-footer nav {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 10px 24px;
}
.site-footer nav a {
  font-size: 12px;
  font-weight: 700;
  text-decoration: none;
}
.copyright {
  font-size: 11px;
  color: var(--muted);
  white-space: nowrap;
}

/* Responsive Media Queries matching Home.vue */
@media (max-width: 1100px) {
  .masthead {
    grid-template-columns: 210px minmax(0, 1fr) auto;
    gap: 18px;
  }
  .corporate-nav {
    gap: 16px;
  }
  .corporate-nav a {
    font-size: 12px;
  }
  .lead-section {
    grid-template-columns: 1fr;
  }
  .lead-copy-col {
    border-right: 0;
    border-bottom: 1px solid var(--ink);
  }
  .pillars-strip {
    grid-template-columns: 1fr 1fr;
  }
  .pillar-item:nth-child(2) {
    border-right: 0;
  }
  .pillar-item:nth-child(1), .pillar-item:nth-child(2) {
    border-bottom: 1px solid var(--ink);
  }
  .footer-grid {
    grid-template-columns: 1fr;
    gap: 20px;
  }
  .site-footer nav {
    justify-content: flex-start;
  }
  .copyright {
    text-align: left;
  }
}

@media (max-width: 820px) {
  .shell {
    width: min(100% - 32px, 1440px);
  }
  .masthead {
    min-height: 60px;
    grid-template-columns: 1fr auto;
  }
  .corporate-nav, .login-link, .section-nav-wrap {
    display: none;
  }
  .header-actions {
    gap: 10px;
  }
  .menu-toggle {
    display: inline-flex;
  }
  .mobile-menu {
    display: grid;
    gap: 12px;
    padding: 18px 0;
    border-top: 1px solid var(--ink);
  }
  .mobile-menu a, .mobile-menu button {
    padding: 4px 0;
    border: 0;
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    text-align: left;
    text-decoration: none;
    cursor: pointer;
  }
  .lead-section {
    border-inline: 0;
  }
  .channels-grid {
    grid-template-columns: 1fr;
  }
  .channel-card {
    border-right: 0;
    border-bottom: 1px solid var(--ink);
  }
  .channel-card:last-child {
    border-bottom: 0;
  }
  .workflow-grid {
    grid-template-columns: 1fr;
  }
  .workflow-step {
    border-right: 0;
    border-bottom: 1px solid var(--ink);
  }
  .workflow-step:last-child {
    border-bottom: 0;
  }
  .pool-layout {
    grid-template-columns: 1fr;
  }
  .subscription-section {
    grid-template-columns: 1fr;
    gap: 32px;
  }
}

@media (max-width: 560px) {
  .shell {
    width: min(100% - 24px, 1440px);
  }
  .wordmark span {
    font-size: 23px;
  }
  .subscribe-button {
    min-height: 36px;
    padding-inline: 12px;
    font-size: 10px;
  }
  .briefing-inner {
    grid-template-columns: 1fr;
    gap: 6px;
    padding: 10px 0;
  }
  .lead-copy-col {
    padding: 32px 20px;
  }
  .lead-copy-col h1 {
    font-size: clamp(32px, 9vw, 42px);
  }
  .lead-preview-col {
    padding: 24px 16px;
  }
  .pillars-strip {
    grid-template-columns: 1fr;
  }
  .pillar-item {
    border-right: 0;
    border-bottom: 1px solid var(--ink);
  }
  .pillar-item:last-child {
    border-bottom: 0;
  }
  .pool-metrics {
    grid-template-columns: 1fr;
  }
  .metric-box {
    border-right: 0;
    border-bottom: 1px solid var(--ink);
  }
  .metric-box:last-child {
    border-bottom: 0;
  }
  .metrics-row {
    grid-template-columns: 1fr 1fr;
  }
  .metric-item:nth-child(2) {
    border-right: 0;
  }
  .metric-item:nth-child(1), .metric-item:nth-child(2) {
    border-bottom: 1px solid var(--ink);
  }
  .subscription-copy h2 {
    font-size: clamp(30px, 8vw, 40px);
  }
}

/* Editorial refinement aligned with Home and About. */
.briefing-inner { min-height: 46px; }
.lead-section { grid-template-columns: minmax(0, 1.15fr) minmax(360px, .85fr); }
.lead-copy-col { min-height: 610px; justify-content: center; padding: clamp(48px, 6vw, 88px); }
.lead-copy-col h1 { max-width: 12ch; font-size: clamp(46px, 5.5vw, 78px); line-height: .96; text-wrap: balance; }
.hero-desc { max-width: 51ch; font-size: clamp(16px, 1.25vw, 18px); line-height: 1.65; }
.hero-cta-group { margin-top: 34px; }
.hero-cred-bar { gap: 10px 24px; padding-top: 24px; border-top: 1px solid rgba(17, 23, 19, .18); }
.hero-cred-bar span { font-size: 12px; font-weight: 600; }
.lead-preview-col { padding: clamp(28px, 4vw, 58px); background: #f7faf8; }
.preview-card { box-shadow: none; }
.pillars-strip { margin-top: 0; border-top: 0; }
.pillar-item { min-height: 190px; padding: 28px; }
.pillar-item p { max-width: 34ch; font-size: 14px; line-height: 1.6; }
.content-section { padding-block: clamp(72px, 8vw, 112px); }
.section-heading { margin-bottom: 42px; padding-bottom: 20px; border-bottom-width: 4px; }
.section-heading h2 { max-width: 18ch; font-size: clamp(34px, 4vw, 58px); line-height: 1; text-wrap: balance; }
.section-subtitle { max-width: 56ch; margin-top: 14px; font-size: 16px; line-height: 1.6; }
.channel-card { padding: clamp(30px, 4vw, 54px); }
.channel-head h3 { max-width: 15ch; font-size: clamp(27px, 3vw, 40px); line-height: 1.05; text-wrap: balance; }
.channel-head p { max-width: 50ch; font-size: 16px; line-height: 1.65; }
.workflow-step { min-height: 390px; padding: clamp(30px, 4vw, 52px); }
.workflow-step h3 { max-width: 14ch; font-size: 24px; line-height: 1.1; }
.workflow-step > p { max-width: 42ch; font-size: 16px; line-height: 1.65; }
.step-points { margin-top: auto; padding-top: 22px; font-size: 14px; line-height: 1.5; }
.pool-manifesto .lead-p { max-width: 48ch; font-size: 20px; line-height: 1.6; }
.pool-manifesto p { max-width: 58ch; font-size: 16px; }
.metric-box { min-height: 190px; padding: clamp(24px, 3vw, 38px); }
.metric-box h4 { font-size: 18px; }
.metric-box p { max-width: 38ch; font-size: 14px; line-height: 1.6; }
.contributors-grid { grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); }
.contributor-card { padding: 30px; }
.contributor-header h4 { font-size: 18px; }
.specialization-tag { font-size: 14px; line-height: 1.5; }
.standards-strip { background: var(--paper); }
.standard-cell { min-height: 54px; }
.disclaimer-strip p { max-width: 110ch; font-size: 13px; }

@media (max-width: 1100px) {
  .lead-section { grid-template-columns: 1fr; }
  .lead-copy-col { min-height: auto; }
}

@media (max-width: 560px) {
  .lead-copy-col { padding: 58px 20px 64px; }
  .lead-copy-col h1 { font-size: clamp(39px, 11vw, 52px); }
  .hero-cred-bar { display: grid; }
  .pillar-item { min-height: 0; }
  .content-section { padding-block: 68px; }
  .workflow-step { min-height: 0; }
  .pool-manifesto .lead-p { font-size: 18px; }
}

@media (prefers-reduced-motion: reduce) {
  .contributor-home *, .contributor-home *::before, .contributor-home *::after {
    scroll-behavior: auto !important;
    transition-duration: .01ms !important;
  }
}
</style>
