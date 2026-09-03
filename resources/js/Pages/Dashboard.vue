<script setup>
import { Head, usePage, Link } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AuthModal from '@/Components/AuthModal.vue';
import ResearchCard from '@/Components/ResearchCard.vue';
import { authStore } from '@/Stores/authStore';
import Multiselect from '@vueform/multiselect';
import '@vueform/multiselect/themes/default.css';

const props = defineProps({
    researches: {
        type: Array,
        default: () => []
    },
    unlockedTickers: {
        type: Array,
        default: () => []
    }
});

const page = usePage();
const user = computed(() => page.props.auth?.user);

// --- Filters State ---
const searchQuery = ref('');
const selectedSector = ref('Semua');
const selectedRec = ref('Semua');
const selectedType = ref('Semua');
const selectedAnalyst = ref('Semua');
const selectedYear = ref('Semua');
const sortOrder = ref('Terbaru');
const viewMode = ref('grid'); // grid or list
const menuOpen = ref(false);

const currentPage = ref(1);
const itemsPerPage = 18;

// --- Options for Dropdowns ---
const uniqueSectors = computed(() => {
    const sectors = props.researches.map(r => r.sector).filter(Boolean).map(s => s.trim());
    return ['Semua', ...new Set(sectors)];
});
const uniqueRecs = computed(() => {
    const recs = props.researches.map(r => r.recommendation).filter(Boolean).map(s => s.trim().toUpperCase());
    return ['Semua', ...new Set(recs)];
});
const uniqueTypes = computed(() => {
    const types = props.researches.map(r => r.report_type).filter(Boolean).map(s => s.trim());
    return ['Semua', ...new Set(types)];
});
const uniqueAnalysts = computed(() => {
    const analysts = props.researches.map(r => r.author?.name).filter(Boolean);
    return ['Semua', ...new Set(analysts)];
});
const uniqueYears = computed(() => {
    const years = props.researches.map(r => {
        if(!r.date) return null;
        const match = r.date.match(/\d{4}/);
        return match ? match[0] : null;
    }).filter(Boolean);
    return ['Semua', ...new Set(years)].sort((a,b) => b-a);
});

// --- Filtering Logic ---
const filteredResearches = computed(() => {
    return props.researches.filter(r => {
        // Search
        if (searchQuery.value) {
            const q = searchQuery.value.toLowerCase();
            const matchTitle = r.title?.toLowerCase().includes(q);
            const matchTicker = r.ticker?.toLowerCase().includes(q);
            const matchCompany = r.sector?.toLowerCase().includes(q);
            if (!matchTitle && !matchTicker && !matchCompany) return false;
        }
        // Sector
        if (selectedSector.value !== 'Semua' && r.sector !== selectedSector.value) return false;
        // Recommendation
        if (selectedRec.value !== 'Semua' && r.recommendation?.toUpperCase() !== selectedRec.value) return false;
        // Type
        if (selectedType.value !== 'Semua' && r.report_type !== selectedType.value) return false;
        // Analyst
        if (selectedAnalyst.value !== 'Semua' && r.author?.name !== selectedAnalyst.value) return false;
        // Year
        if (selectedYear.value !== 'Semua') {
            if (!r.date || !r.date.includes(selectedYear.value)) return false;
        }
        return true;
    }).sort((a, b) => {
        if (sortOrder.value === 'Terbaru') {
            return new Date(b.created_at || 0) - new Date(a.created_at || 0);
        } else {
            return new Date(a.created_at || 0) - new Date(b.created_at || 0);
        }
    });
});

// --- Featured & Pagination ---
const featuredReport = computed(() => {
    // Return first premium report from the filtered list, or just the first report
    const premium = filteredResearches.value.find(r => r.is_premium);
    return premium || filteredResearches.value[0];
});

const reportsForGrid = computed(() => filteredResearches.value.filter(r => r.id !== featuredReport.value?.id));

const paginatedReports = computed(() => {
    const start = (currentPage.value - 1) * itemsPerPage;
    return reportsForGrid.value.slice(start, start + itemsPerPage);
});

const totalPages = computed(() => Math.max(1, Math.ceil(reportsForGrid.value.length / itemsPerPage)));

watch([searchQuery, selectedSector, selectedRec, selectedType, selectedAnalyst, selectedYear, sortOrder], () => {
    currentPage.value = 1;
});

const changePage = (page) => {
    if (page >= 1 && page <= totalPages.value) {
        currentPage.value = page;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }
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

const openAuth = (tab = 'login') => {
    authStore.open(tab);
    menuOpen.value = false;
};

// --- Sidebar Stats ---
const totalPremium = computed(() => props.researches.filter(r => r.is_premium).length);

const newThisMonth = computed(() => {
    const now = new Date();
    const currentMonth = now.getMonth();
    const currentYear = now.getFullYear();
    return props.researches.filter(r => {
        if (!r.created_at) return false;
        const d = new Date(r.created_at);
        return d.getMonth() === currentMonth && d.getFullYear() === currentYear;
    }).length;
});

const topSectors = computed(() => {
    const counts = {};
    props.researches.forEach(r => {
        if (r.sector) {
            counts[r.sector] = (counts[r.sector] || 0) + 1;
        }
    });
    const sorted = Object.entries(counts).sort((a,b) => b[1] - a[1]).slice(0, 5);
    const max = sorted.length > 0 ? sorted[0][1] : 1;
    return sorted.map(([name, count]) => ({
        name,
        count,
        percent: (count / max) * 100
    }));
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
  <div class="research-desk-page">
    <a class="skip-link" href="#research-content">Lewati ke konten</a>
    <header class="site-header">
      <div class="masthead shell">
        <Link href="/" class="wordmark" aria-label="Avenir Research, halaman utama"><span>AVENIR</span><small>RESEARCH</small></Link>
        <nav class="corporate-nav" aria-label="Navigasi perusahaan">
          <Link href="/tentang">Tentang Kami</Link><Link href="/langganan">Paket Langganan</Link><Link href="/mitra">Contributor</Link>
        </nav>
        <div class="header-actions">
          <button v-if="!user" class="login-link" type="button" @click="openAuth('login')">Masuk</button>
          <Link v-else href="/dashboard" class="login-link">Dashboard</Link>
          <Link href="/langganan" class="subscribe-button">Berlangganan</Link>
          <button class="menu-toggle" type="button" :aria-expanded="menuOpen" aria-controls="research-mobile-menu" @click="menuOpen = !menuOpen">MENU</button>
        </div>
      </div>
      <div class="section-nav-wrap"><nav class="section-nav shell" aria-label="Navigasi utama"><div class="primary-links"><Link href="/artikel">Artikel</Link><Link href="/news">Berita</Link><Link href="/katalog" aria-current="page">Research Desk</Link></div><div class="tool-links"><span>TOOLS</span><Link href="/desk-brief">Desk Brief</Link><Link href="/avenir-terminal">Terminal</Link></div></nav></div>
      <nav v-if="menuOpen" id="research-mobile-menu" class="mobile-menu" aria-label="Menu mobile">
        <Link href="/artikel" @click="menuOpen = false">Artikel</Link><Link href="/news" @click="menuOpen = false">Berita</Link><Link href="/katalog" aria-current="page" @click="menuOpen = false">Research Desk</Link><Link href="/desk-brief" @click="menuOpen = false">Desk Brief</Link><Link href="/avenir-terminal" @click="menuOpen = false">Terminal</Link><Link href="/tentang" @click="menuOpen = false">Tentang Kami</Link><Link href="/langganan" @click="menuOpen = false">Paket Langganan</Link><Link href="/mitra" @click="menuOpen = false">Contributor</Link><button v-if="!user" type="button" @click="openAuth('login')">Masuk</button>
      </nav>
    </header>
    <div class="katalog-dashboard">
      <!-- Glow Backdrops -->
      <div class="radial-glow glow-top-left"></div>
      <div class="radial-glow glow-bottom-right"></div>

      <div id="research-content" class="dashboard-container">
        
        <!-- ==================== LEFT COLUMN ==================== -->
        <div class="main-column">
          
          <!-- Hero Section -->
          <div class="hero-section">
            <p class="hero-kicker">Equity intelligence / Indonesia</p>
            <h1 class="hero-title">Research Desk</h1>
            <p class="hero-desc">
              Laporan ekuitas yang mengubah data audited, konteks industri, dan valuasi menjadi tesis investasi yang dapat diuji.
            </p>
          </div>

          <!-- Search & Filter Bar -->
          <div class="filter-box">
            <div class="search-input-wrapper">
              <svg class="search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
              <input type="text" v-model="searchQuery" placeholder="Cari ticker, perusahaan, atau topik..." class="search-input" />
            </div>
            
            <div class="filters-row">
              <div class="filter-group">
                <label>Sektor</label>
                <Multiselect
                  v-model="selectedSector"
                  :options="uniqueSectors"
                  :searchable="true"
                  :can-clear="false"
                />
              </div>
              <div class="filter-group">
                <label>Rekomendasi</label>
                <Multiselect
                  v-model="selectedRec"
                  :options="uniqueRecs"
                  :searchable="true"
                  :can-clear="false"
                />
              </div>
              <div class="filter-group">
                <label>Tipe Laporan</label>
                <Multiselect
                  v-model="selectedType"
                  :options="uniqueTypes"
                  :searchable="true"
                  :can-clear="false"
                />
              </div>
              <div class="filter-group">
                <label>Analis</label>
                <Multiselect
                  v-model="selectedAnalyst"
                  :options="uniqueAnalysts"
                  :searchable="true"
                  :can-clear="false"
                />
              </div>
              <div class="filter-group">
                <label>Tahun</label>
                <Multiselect
                  v-model="selectedYear"
                  :options="uniqueYears"
                  :searchable="true"
                  :can-clear="false"
                />
              </div>
              <button class="reset-btn ml-auto" @click="resetFilters">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                Reset
              </button>
            </div>
          </div>

          <!-- Featured Report -->
          <div v-if="featuredReport && currentPage === 1" class="featured-section">
            <ResearchCard :data="featuredReport" :isFeatured="true" />
          </div>

          <!-- Grid Header -->
          <div class="grid-header">
            <div class="grid-title">
              <h2>Semua Laporan</h2>
              <span class="count-badge">{{ filteredResearches.length }} laporan</span>
            </div>
            <div class="grid-actions">
              <div class="sort-group">
                <label>Urutkan:</label>
                <select v-model="sortOrder">
                  <option value="Terbaru">Terbaru</option>
                  <option value="Terlama">Terlama</option>
                </select>
              </div>
              <div class="view-toggles">
                <button :class="['toggle-btn', viewMode === 'grid' ? 'active' : '']" @click="viewMode = 'grid'">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                </button>
                <button :class="['toggle-btn', viewMode === 'list' ? 'active' : '']" @click="viewMode = 'list'">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                </button>
              </div>
            </div>
          </div>

          <!-- Reports Grid -->
          <div v-if="paginatedReports.length > 0" :class="['reports-grid', viewMode === 'grid' ? 'is-grid' : 'is-list']">
            <ResearchCard 
              v-for="report in paginatedReports" 
              :key="report.id" 
              :data="report" 
            />
          </div>
          <div v-else class="empty-state">
             <div class="empty-icon" aria-hidden="true">00</div>
             <h3>Laporan Tidak Ditemukan</h3>
             <p>Coba sesuaikan filter atau kata kunci pencarian Anda.</p>
             <button class="empty-btn" @click="resetFilters">Reset Filter</button>
          </div>

          <!-- Pagination -->
          <div v-if="totalPages > 1" class="pagination">
            <button class="page-nav" :disabled="currentPage === 1" @click="changePage(currentPage - 1)">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
              Sebelumnya
            </button>
            
            <div class="page-numbers">
              <button 
                v-for="p in totalPages" 
                :key="p" 
                :class="['page-num', p === currentPage ? 'active' : '']"
                @click="changePage(p)"
              >
                {{ p }}
              </button>
            </div>

            <button class="page-nav" :disabled="currentPage === totalPages" @click="changePage(currentPage + 1)">
              Berikutnya
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
            </button>
          </div>
          
          <div class="disclaimer mt-8 flex items-start gap-2 text-slate-500 text-xs border-t border-white/5 pt-4">
            <svg class="mt-0.5 shrink-0" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
            <p>Laporan ini disusun untuk tujuan informasi dan bukan merupakan rekomendasi jual atau beli saham. Seluruh data bersumber dari pihak terpercaya dan telah melalui proses verifikasi.</p>
          </div>

        </div>

        <!-- ==================== RIGHT COLUMN (SIDEBAR) ==================== -->
        <div class="sidebar-column">
          
          <!-- Stat Box 1 -->
          <div class="sidebar-box flex items-center gap-4">
            <div class="stat-icon-wrap text-emerald-400 bg-emerald-500/10">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
            </div>
            <div>
              <div class="text-xs text-slate-400 font-medium">Total Laporan</div>
              <div class="text-2xl font-bold text-white my-0.5">{{ totalPremium }}</div>
              <div class="text-[10px] text-slate-500">Laporan premium tersedia</div>
            </div>
          </div>

          <!-- Stat Box 2 -->
          <div class="sidebar-box flex items-center gap-4">
            <div class="stat-icon-wrap text-emerald-400 bg-emerald-500/10">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            </div>
            <div>
              <div class="text-xs text-slate-400 font-medium">Baru Bulan Ini</div>
              <div class="text-2xl font-bold text-white my-0.5">{{ newThisMonth }}</div>
              <div class="text-[10px] text-slate-500">Laporan terbaru diterbitkan</div>
            </div>
          </div>

          <!-- Top Sectors -->
          <div class="sidebar-box">
            <h3 class="sidebar-title">Sektor Terpopuler</h3>
            <div class="sectors-list mt-4 flex flex-col gap-3">
              <div v-for="sector in topSectors" :key="sector.name" class="sector-item">
                <div class="flex justify-between text-xs font-medium mb-1.5">
                  <span class="text-slate-300">{{ sector.name }}</span>
                  <span class="text-white">{{ sector.count }}</span>
                </div>
                <div class="progress-bg">
                  <div class="progress-bar" :style="`width: ${sector.percent}%`"></div>
                </div>
              </div>
            </div>
            <div class="mt-4 text-right">
               <button class="text-[10px] text-emerald-400 font-bold hover:text-emerald-300 transition-colors">Lihat semua sektor →</button>
            </div>
          </div>

          <!-- Benefits -->
          <div class="sidebar-box">
            <h3 class="sidebar-title">Manfaat Premium Avenir</h3>
            <ul class="benefits-list mt-4 flex flex-col gap-3">
              <li>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                Akses penuh seluruh laporan riset premium
              </li>
              <li>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                Update harian & insight eksklusif analis
              </li>
              <li>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                Model valuasi & data terverifikasi
              </li>
              <li>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                Metodologi riset berstandar institusi
              </li>
              <li>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                Diskon eksklusif untuk event & webinar
              </li>
            </ul>
            <Link href="/langganan" class="block w-full mt-5 bg-emerald-500 hover:bg-emerald-400 text-white text-center text-xs font-bold py-2.5 rounded-lg transition-colors">
              Lihat Paket Langganan →
            </Link>
          </div>

          <!-- Help Box -->
          <div class="sidebar-box border-none bg-transparent px-0 pb-0">
            <h3 class="sidebar-title text-base">Butuh Bantuan?</h3>
            <p class="text-xs text-slate-400 mt-2 mb-4 leading-relaxed">Hubungi tim kami untuk pertanyaan atau permintaan khusus.</p>
            <button class="w-full bg-[#111413] border border-white/10 hover:border-emerald-500/50 text-slate-300 text-xs font-bold py-2.5 rounded-lg transition-colors flex items-center justify-center gap-2">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
              Hubungi Analis
            </button>
          </div>

        </div>
      </div>
    </div>
    <footer class="site-footer"><div class="shell footer-grid"><div><div class="footer-wordmark">AVENIR RESEARCH</div><p>Riset dan intelijen pasar modal Indonesia.</p></div><nav aria-label="Navigasi footer"><Link href="/tentang">Tentang Kami</Link><Link href="/mitra">Contributor</Link><Link href="/privacy-policy">Privasi</Link><Link href="/syarat-penggunaan">Ketentuan</Link></nav><p class="copyright">© 2026 Avenir Research.</p></div></footer>
    <AuthModal />
  </div>
</template>

<style scoped>
:global(html), :global(body) { background: #ffffff !important; }
:global(body) { margin: 0; }
.research-desk-page {
  --paper: #ffffff;
  --paper-deep: #f3f5f3;
  --ink: #111713;
  --muted: #657068;
  --emerald: #008f5a;
  min-height: 100dvh;
  background: var(--paper);
  color: var(--ink);
  font-family: 'Roboto', Arial, sans-serif;
  font-size: 16px;
  line-height: 1.5;
  -webkit-font-smoothing: antialiased;
}
.research-desk-page *, .research-desk-page *::before, .research-desk-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.skip-link { position: fixed; top: 8px; left: 8px; z-index: 50; transform: translateY(-160%); background: var(--ink); color: #fff; padding: 10px 14px; }
.skip-link:focus { transform: translateY(0); }
.site-header { position: relative; z-index: 30; background: var(--paper); border-bottom: 1px solid var(--ink); }
.masthead { min-height: 72px; display: grid; grid-template-columns: 240px minmax(0, 1fr) auto; gap: 32px; align-items: center; }
.wordmark { display: inline-flex; align-items: baseline; gap: 8px; color: var(--ink); text-decoration: none; }
.wordmark span { font-size: 27px; font-weight: 900; line-height: 1; letter-spacing: -.05em; }
.wordmark small { color: var(--emerald); font-size: 9px; font-weight: 800; letter-spacing: .14em; }
.corporate-nav, .header-actions, .section-nav, .primary-links, .tool-links { display: flex; align-items: center; }
.corporate-nav { gap: clamp(18px, 2vw, 34px); }
.corporate-nav a, .login-link { border: 0; background: transparent; color: var(--ink); font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; }
.header-actions { gap: 18px; }
.subscribe-button { display: inline-flex; min-height: 40px; align-items: center; justify-content: center; padding: 0 18px; background: var(--emerald); color: var(--paper) !important; font-size: 12px; font-weight: 900; letter-spacing: .08em; text-decoration: none; transition: background-color 160ms ease, transform 160ms ease; }
.subscribe-button:hover { background: var(--ink); }
.menu-toggle { display: none; border: 0; background: transparent; color: var(--ink); font-size: 11px; font-weight: 900; letter-spacing: .08em; }
.section-nav-wrap { border-top: 1px solid var(--ink); }
.section-nav { min-height: 46px; justify-content: space-between; }
.primary-links, .tool-links { gap: 28px; }
.section-nav a { color: var(--ink); font-size: 14px; font-weight: 800; text-decoration: none; }
.section-nav a[aria-current='page'] { color: var(--emerald); text-decoration: underline; text-underline-offset: 5px; }
.tool-links > span { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; }
.corporate-nav a:hover, .login-link:hover, .section-nav a:hover, .site-footer a:hover { color: var(--emerald); text-decoration: underline; text-underline-offset: 4px; }
.mobile-menu { display: none; }

.katalog-dashboard {
  background: var(--paper);
  color: var(--ink);
  font-family: Arial, Helvetica, sans-serif;
  min-height: 100vh;
  position: relative;
  overflow-x: hidden;
  padding: 64px 24px 86px;
}

/* Glowing Background Vectors */
.radial-glow {
  display: none;
  border-radius: 50%;
  pointer-events: none;
  filter: blur(140px);
  z-index: 0;
  opacity: 0.6;
}
.glow-top-left {
  top: -100px;
  left: -100px;
  width: 500px;
  height: 500px;
  background: radial-gradient(circle, rgba(16, 185, 129, 0.08) 0%, transparent 80%);
}
.glow-bottom-right {
  bottom: -150px;
  right: -150px;
  width: 600px;
  height: 600px;
  background: radial-gradient(circle, rgba(16, 185, 129, 0.05) 0%, transparent 80%);
}

.dashboard-container {
  max-width: 1440px;
  margin: 0 auto;
  display: grid;
  grid-template-columns: minmax(0, 1fr) 286px;
  gap: clamp(36px, 5vw, 76px);
  position: relative;
  z-index: 10;
}

@media (max-width: 1024px) {
  .dashboard-container {
    grid-template-columns: 1fr;
  }
  .sidebar-column {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 20px;
  }
}

/* --- Left Column --- */
.main-column {
  min-width: 0;
}

.hero-section {
  margin-bottom: 38px;
  padding: 0 0 32px;
  border-bottom: 4px solid var(--ink);
}
.hero-kicker { margin: 0 0 14px; color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .16em; text-transform: uppercase; }
.hero-title {
  font-size: clamp(44px, 6vw, 78px);
  line-height: .96;
  letter-spacing: -.05em;
  font-weight: 900;
  color: var(--ink);
  margin: 0 0 24px;
}
.hero-desc {
  font-size: 17px;
  color: #48534c;
  line-height: 1.65;
  max-width: 650px;
}
.hero-desc br { margin-bottom: 8px; }

/* Filter Box */
.filter-box {
  background: var(--paper-deep);
  border: 1px solid var(--ink);
  border-radius: 0;
  padding: 20px;
  margin-bottom: 46px;
}

.search-input-wrapper {
  position: relative;
  margin-bottom: 16px;
}
.search-icon {
  position: absolute;
  left: 14px;
  top: 50%;
  transform: translateY(-50%);
  color: #64748b;
}
.search-input {
  width: 100%;
  background: var(--paper);
  border: 1px solid var(--ink);
  color: var(--ink);
  padding: 12px 16px 12px 40px;
  border-radius: 0;
  font-size: 13.5px;
  transition: border-color 0.2s;
}
.search-input:focus {
  outline: none;
  border-color: rgba(16, 185, 129, 0.5);
}

.filters-row {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  align-items: flex-end;
}
.filter-group {
  display: flex;
  flex-direction: column;
  gap: 6px;
  --ms-bg: #ffffff;
  --ms-border-color: #111713;
  --ms-dropdown-bg: #ffffff;
  --ms-dropdown-border-color: #111713;
  --ms-option-color-pointed: #15211c;
  --ms-option-bg-pointed: #e7f4ed;
  --ms-option-color-selected: #fff;
  --ms-option-bg-selected: #008f5a;
  --ms-option-color-selected-pointed: #fff;
  --ms-option-bg-selected-pointed: #006f46;
  --ms-font-size: 12px;
  --ms-line-height: 1.2;
  --ms-radius: 0;
  --ms-ring-color: rgba(23, 106, 70, 0.35);
  --ms-placeholder-color: #657068;
  --ms-caret-color: #48534c;
  --ms-clear-color: #94a3b8;
}
.filter-group label {
  font-size: 10.5px;
  color: #48534c;
  font-weight: 800;
  letter-spacing: .06em;
  text-transform: uppercase;
}
.filter-group .multiselect {
  min-width: 140px;
  min-height: 36px;
  color: #cbd5e1;
}
.filter-group .multiselect-dropdown {
  box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.5);
}

.reset-btn {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  color: var(--ink);
  background: transparent;
  border: 1px solid var(--ink);
  padding: 8px 16px;
  border-radius: 0;
  cursor: pointer;
  transition: all 0.2s;
}
.reset-btn:hover {
  background: var(--ink);
  color: #fff;
}

/* Featured Section */
.featured-section {
  margin-bottom: 40px;
}

/* Grid Header */
.grid-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 16px;
  margin-bottom: 24px;
}
.grid-title {
  display: flex;
  align-items: center;
  gap: 12px;
}
.grid-title h2 {
  font-size: 30px;
  font-weight: 900;
  letter-spacing: -.04em;
  color: var(--ink);
}
.count-badge {
  font-size: 11px;
  color: var(--muted);
}

.grid-actions {
  display: flex;
  align-items: center;
  gap: 16px;
}
.sort-group {
  display: flex;
  align-items: center;
  gap: 8px;
}
.sort-group label {
  font-size: 11px;
  color: var(--muted);
}
.sort-group select {
  background: transparent;
  border: none;
  color: var(--ink);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
}
.sort-group select:focus { outline: none; }

.view-toggles {
  display: flex;
  background: #e8ece9;
  border-radius: 0;
  padding: 2px;
}
.toggle-btn {
  background: transparent;
  border: none;
  color: #64748b;
  padding: 6px;
  border-radius: 4px;
  cursor: pointer;
  transition: all 0.2s;
}
.toggle-btn.active {
  background: var(--ink);
  color: #fff;
}

/* Reports Grid */
.reports-grid {
  display: grid;
  gap: 20px;
}
.reports-grid.is-grid {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}
.reports-grid.is-list {
  grid-template-columns: 1fr;
}

@media (max-width: 640px) {
  .reports-grid.is-grid {
    grid-template-columns: 1fr;
  }
}

/* Empty State */
.empty-state {
  text-align: center;
  padding: 60px 20px;
  background: var(--paper-deep);
  border: 1px dashed var(--ink);
  border-radius: 0;
}
.empty-icon { font-size: 40px; font-weight: 900; margin-bottom: 16px; opacity: 0.35; }
.empty-state h3 { font-size: 18px; color: var(--ink); font-weight: 600; margin-bottom: 8px; }
.empty-state p { font-size: 13px; color: #94a3b8; margin-bottom: 20px; }
.empty-btn { background: var(--emerald); color: #fff; border: none; padding: 10px 20px; border-radius: 0; font-weight: 700; font-size: 13px; cursor: pointer; }

/* Pagination */
.pagination {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 40px;
  padding-top: 20px;
  border-top: 1px solid rgba(255, 255, 255, 0.05);
}
.page-nav {
  display: flex;
  align-items: center;
  gap: 6px;
  background: transparent;
  border: none;
  color: #94a3b8;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: color 0.2s;
}
.page-nav:hover:not(:disabled) { color: #fff; }
.page-nav:disabled { opacity: 0.5; cursor: not-allowed; }

.page-numbers {
  display: flex;
  gap: 4px;
}
.page-num {
  width: 32px;
  height: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: transparent;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 6px;
  color: #cbd5e1;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
}
.page-num:hover {
  border-color: rgba(255, 255, 255, 0.2);
}
.page-num.active {
  background: #10b981;
  border-color: #10b981;
  color: #fff;
}


/* --- Right Column (Sidebar) --- */
.sidebar-box {
  background: transparent;
  border: 0;
  border-top: 4px solid var(--ink);
  border-radius: 0;
  padding: 18px 0 4px;
  margin-bottom: 20px;
}

.stat-icon-wrap {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.sidebar-title {
  font-size: 14px;
  font-weight: 700;
  color: var(--ink);
}

.progress-bg {
  width: 100%;
  height: 4px;
  background: #dce3de;
  border-radius: 2px;
  overflow: hidden;
}
.progress-bar {
  height: 100%;
  background: var(--emerald);
  border-radius: 2px;
}

.benefits-list li {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  font-size: 11.5px;
  color: #566159;
  line-height: 1.5;
}
.benefits-list svg {
  color: var(--emerald);
  flex-shrink: 0;
  margin-top: 1px;
}

.sidebar-column :deep(.text-white), .sidebar-column :deep(.text-slate-300) { color: var(--ink) !important; }
.sidebar-column :deep(.text-slate-400), .sidebar-column :deep(.text-slate-500) { color: var(--muted) !important; }
.sidebar-column :deep(.bg-emerald-500\/10) { background: #dce8df !important; }
.sidebar-column :deep(.text-emerald-400) { color: var(--emerald) !important; }
.sidebar-column :deep(.bg-emerald-500) { background: var(--ink) !important; border-radius: 0 !important; }
.sidebar-column :deep(.bg-\[\#111413\]) { background: transparent !important; border-color: var(--ink) !important; border-radius: 0 !important; color: var(--ink) !important; }
.disclaimer { color: var(--muted) !important; border-color: var(--ink) !important; }
.site-footer { padding: 34px 0; border-top: 1px solid var(--ink); background: var(--paper); }
.footer-grid { display: grid; grid-template-columns: 1fr auto auto; align-items: end; gap: 48px; }
.footer-wordmark { color: var(--ink); font-size: 20px; font-weight: 900; letter-spacing: -.03em; }
.site-footer p { margin: 6px 0 0; color: var(--ink); font-size: 12px; }
.site-footer nav { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px 24px; }
.site-footer nav a { color: var(--ink); font-size: 12px; font-weight: 700; text-decoration: none; }
.copyright { white-space: nowrap; }
.research-desk-page button:focus-visible, .research-desk-page a:focus-visible, .research-desk-page input:focus-visible, .research-desk-page select:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }

@media (max-width: 820px) {
  .shell { width: min(100% - 32px, 1440px); }
  .masthead { min-height: 64px; grid-template-columns: 1fr auto; }
  .corporate-nav, .login-link, .section-nav-wrap { display: none; }
  .menu-toggle { display: inline-block; }
  .mobile-menu { display: grid; grid-template-columns: 1fr 1fr; border-top: 1px solid var(--ink); }
  .mobile-menu a, .mobile-menu button { min-height: 50px; display: flex; align-items: center; padding: 0 16px; border: 0; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); background: var(--paper); color: var(--ink); font: inherit; font-size: 13px; font-weight: 800; text-align: left; text-decoration: none; }
  .mobile-menu a[aria-current='page'] { color: var(--emerald); }
  .katalog-dashboard { padding-inline: 16px; padding-top: 44px; }
  .footer-grid { grid-template-columns: 1fr; }
  .site-footer nav { flex-wrap: wrap; }
  .copyright { grid-column: auto; }
}
</style>
