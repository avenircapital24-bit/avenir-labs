<script setup>
import { Head, usePage, Link } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AuthModal from '@/Components/AuthModal.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';
import NewNavbar from '@/Components/NewNavbar.vue';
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

const currentPage = ref(1);
const itemsPerPage = 10;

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

const firstPageGridLimit = computed(() => featuredReport.value ? itemsPerPage - 1 : itemsPerPage);

const paginatedReports = computed(() => {
    if (currentPage.value === 1) {
        return reportsForGrid.value.slice(0, firstPageGridLimit.value);
    }

    const start = firstPageGridLimit.value + ((currentPage.value - 2) * itemsPerPage);
    return reportsForGrid.value.slice(start, start + itemsPerPage);
});

const totalPages = computed(() => Math.max(1, Math.ceil(filteredResearches.value.length / itemsPerPage)));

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
    <NewNavbar :user="user" active="research" @auth-request="openAuth" />
    <NewMarketStrip />

    <main id="research-content" class="katalog-dashboard">
      <!-- Glow Backdrops -->
      <div class="radial-glow glow-top-left"></div>
      <div class="radial-glow glow-bottom-right"></div>

      <div class="dashboard-container">
        <header class="research-hero">
          <p class="eyebrow">RESEARCH DESK</p>
          <div>
            <h1>Laporan ekuitas untuk membaca nilai secara disiplin.</h1>
            <p>Laporan emiten, valuasi, dan tesis investasi yang mengubah data audited menjadi keputusan yang dapat diuji.</p>
          </div>
        </header>

        <!-- Search & Filter Bar -->
        <section class="filter-box" aria-label="Filter katalog riset">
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
        </section>

        <div class="research-layout">
          <!-- ==================== LEFT COLUMN ==================== -->
          <section class="main-column" aria-labelledby="reports-title">
          
          <!-- Featured Report -->
          <div v-if="featuredReport && currentPage === 1" class="featured-section">
            <ResearchCard :data="featuredReport" :isFeatured="true" />
          </div>

          <!-- Grid Header -->
          <div class="grid-header">
            <div class="grid-title">
              <h2 id="reports-title">Semua Laporan</h2>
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

        </section>

        <!-- ==================== RIGHT COLUMN (SIDEBAR) ==================== -->
        <aside class="sidebar-column" aria-label="Ringkasan Research Desk">
          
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

        </aside>
        </div>
      </div>
    </main>
    <footer class="site-footer"><div class="shell footer-grid"><div><div class="footer-wordmark">AVENIR RESEARCH</div><p>Riset dan intelijen pasar modal Indonesia.</p></div><nav aria-label="Navigasi footer"><Link href="/tentang">Tentang Kami</Link><Link href="/mitra">Contributor</Link><Link href="/privacy-policy">Privasi</Link><Link href="/syarat-penggunaan">Ketentuan</Link></nav><p class="copyright">© 2026 Avenir Research.</p></div></footer>
    <AuthModal />
  </div>
</template>

<style scoped>
:global(html), :global(body) { background: #fff !important; }
:global(body) { margin: 0; }
.research-desk-page {
  --paper: #fff;
  --paper-soft: #f7faf8;
  --paper-deep: #eef2ef;
  --ink: #111713;
  --muted: #657068;
  --emerald: #008f5a;
  min-height: 100dvh;
  overflow-x: clip;
  background: var(--paper);
  color: var(--ink);
  font-family: 'Roboto', Arial, sans-serif;
  font-size: 16px;
  line-height: 1.56;
  -webkit-font-smoothing: antialiased;
}
.research-desk-page *, .research-desk-page *::before, .research-desk-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.research-desk-page a { color: inherit; text-decoration: none; }
.research-desk-page button, .research-desk-page input, .research-desk-page select { font: inherit; }
.research-desk-page button:focus-visible, .research-desk-page a:focus-visible, .research-desk-page input:focus-visible, .research-desk-page select:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.skip-link { position: fixed; top: 8px; left: 8px; z-index: 50; transform: translateY(-160%); background: var(--ink); color: #fff; padding: 10px 14px; font-size: 12px; font-weight: 800; transition: transform 160ms ease; }
.skip-link:focus { transform: translateY(0); }

.katalog-dashboard { min-height: auto; position: relative; overflow-x: clip; padding: 0 24px clamp(72px, 8vw, 112px); background: var(--paper); color: var(--ink); }
.radial-glow { display: none; }
.dashboard-container { width: min(100%, 1440px); margin-inline: auto; position: relative; z-index: 10; }
.research-hero { display: grid; grid-template-columns: .46fr 1.54fr; gap: clamp(40px, 8vw, 140px); padding: clamp(72px, 9vw, 128px) clamp(24px, 5vw, 72px); border-inline: 1px solid var(--ink); border-bottom: 1px solid var(--ink); }
.eyebrow { margin: 0; color: var(--emerald); font-size: 11px; font-weight: 900; letter-spacing: .13em; }
.research-hero h1 { max-width: 14ch; margin: 0; color: var(--ink); font-size: clamp(48px, 6.6vw, 96px); font-weight: 900; letter-spacing: -.06em; line-height: .92; text-wrap: balance; }
.research-hero div > p { max-width: 58ch; margin: 28px 0 0; color: var(--ink); font-size: clamp(17px, 1.4vw, 20px); line-height: 1.65; }
.research-layout { display: grid; grid-template-columns: minmax(0, 1fr) 330px; gap: clamp(44px, 6vw, 84px); padding-top: clamp(58px, 8vw, 100px); }
.main-column { min-width: 0; }
.sidebar-column { min-width: 0; }

.filter-box { margin: 0; padding-block: 20px; border-bottom: 4px solid var(--ink); }
.search-input-wrapper { position: relative; margin-bottom: 20px; }
.search-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--muted); }
.search-input { width: 100%; min-height: 46px; padding: 0 14px 0 42px; border: 1px solid var(--ink); background: var(--paper); color: var(--ink); font-size: 14px; transition: border-color 180ms ease, background-color 180ms ease; }
.search-input:focus { outline: none; border-color: var(--emerald); background: var(--paper-soft); }
.filters-row { display: flex; flex-wrap: wrap; gap: 16px 18px; align-items: flex-end; }
.filter-group { flex: 1 1 148px; display: grid; gap: 8px; --ms-bg: #fff; --ms-border-color: #111713; --ms-dropdown-bg: #fff; --ms-dropdown-border-color: #111713; --ms-option-color-pointed: #111713; --ms-option-bg-pointed: #eef5f1; --ms-option-color-selected: #fff; --ms-option-bg-selected: #008f5a; --ms-option-color-selected-pointed: #fff; --ms-option-bg-selected-pointed: #006f46; --ms-font-size: 13px; --ms-radius: 0px; --ms-ring-color: rgba(0, 143, 90, .3); }
.filter-group label { color: var(--muted); font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
.filter-group :deep(.multiselect) { min-height: 44px; color: var(--ink); }
.filter-group :deep(.multiselect-dropdown) { box-shadow: none; }
.reset-btn { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; gap: 7px; padding: 0 16px; border: 1px solid var(--ink); background: var(--ink); color: var(--paper); font-size: 12px; font-weight: 800; cursor: pointer; transition: background-color 180ms ease, color 180ms ease, transform 180ms ease; }
.reset-btn:hover { background: var(--emerald); color: var(--paper); }
.reset-btn:active { transform: translateY(1px); }

.featured-section { margin-bottom: clamp(54px, 7vw, 84px); }
.featured-section :deep(.rcard) { min-height: 420px; }
.featured-section :deep(.rcard-featured) { background: var(--paper); border: 1px solid var(--ink); box-shadow: none; }
.featured-section :deep(.rcard-featured:hover) { border-color: var(--ink); transform: none; background: var(--paper-soft); }
.featured-section :deep(.rcard-featured .ticker), .featured-section :deep(.rcard-featured .rcard-title), .featured-section :deep(.rcard-featured .meta-val), .featured-section :deep(.rcard-featured .text-white), .featured-section :deep(.rcard-featured .text-slate-300) { color: var(--ink) !important; }
.featured-section :deep(.rcard-featured .meta-lbl), .featured-section :deep(.rcard-featured .text-slate-400), .featured-section :deep(.rcard-featured .text-slate-500) { color: var(--muted) !important; }
.featured-section :deep(.rcard-featured .rcard-cover) { width: 40%; min-width: 280px; }
.featured-section :deep(.rcard-featured .rcard-body) { padding: clamp(30px, 4vw, 54px); }
.featured-section :deep(.rcard-featured .rcard-title) { max-width: 19ch; font-size: clamp(30px, 3.2vw, 46px) !important; letter-spacing: -.045em; line-height: 1.03; text-wrap: balance; }

.grid-header { display: flex; align-items: end; justify-content: space-between; gap: 24px; margin-bottom: 0; padding-bottom: 15px; border-bottom: 4px solid var(--ink); }
.grid-title { display: flex; align-items: baseline; gap: 14px; flex-wrap: wrap; }
.grid-title h2 { margin: 0; color: var(--ink); font-size: clamp(30px, 3vw, 44px); font-weight: 900; letter-spacing: -.04em; line-height: 1; }
.count-badge { color: var(--muted); font-size: 12px; }
.grid-actions { display: flex; align-items: center; gap: 16px; }
.sort-group { display: flex; align-items: center; gap: 8px; color: var(--muted); font-size: 12px; }
.sort-group label { color: var(--muted); }
.sort-group select { border: 0; background: transparent; color: var(--ink); font-size: 12px; font-weight: 700; cursor: pointer; }
.sort-group select:focus { outline: none; }
.view-toggles { display: flex; border: 1px solid var(--ink); background: var(--paper); }
.toggle-btn { width: 34px; height: 34px; display: grid; place-items: center; border: 0; border-right: 1px solid var(--ink); background: transparent; color: var(--muted); cursor: pointer; transition: background-color 180ms ease, color 180ms ease; }
.toggle-btn:last-child { border-right: 0; }
.toggle-btn:hover, .toggle-btn.active { background: var(--ink); color: var(--paper); }
.reports-grid { display: grid; gap: 0; border-top: 1px solid var(--ink); border-left: 1px solid var(--ink); }
.reports-grid.is-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.reports-grid.is-list { grid-template-columns: 1fr; }
.reports-grid :deep(.rcard) { border: 0; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); box-shadow: none; }
.reports-grid :deep(.rcard:hover) { border-color: var(--ink); transform: none; background: var(--paper-soft); box-shadow: none; }
.reports-grid :deep(.rcard-cover) { background: var(--ink); }

.empty-state { padding: 48px 20px; border: 1px solid var(--ink); color: var(--muted); text-align: center; }
.empty-icon { margin-bottom: 16px; color: var(--emerald); font-size: 38px; font-weight: 900; letter-spacing: -.05em; opacity: .55; }
.empty-state h3 { margin: 0 0 8px; color: var(--ink); font-size: 20px; font-weight: 900; letter-spacing: -.02em; }
.empty-state p { margin: 0 0 22px; color: var(--muted); font-size: 14px; }
.empty-btn { min-height: 44px; padding: 0 18px; border: 1px solid var(--ink); background: var(--ink); color: var(--paper); font-size: 12px; font-weight: 900; cursor: pointer; }
.empty-btn:hover { background: var(--emerald); }
.pagination { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-top: 34px; padding-top: 20px; border-top: 1px solid rgba(17, 23, 19, .25); }
.page-nav { display: inline-flex; align-items: center; gap: 7px; border: 0; background: transparent; color: var(--muted); font-size: 12px; font-weight: 800; cursor: pointer; transition: color 180ms ease; }
.page-nav:hover:not(:disabled) { color: var(--emerald); }
.page-nav:disabled { opacity: .45; cursor: not-allowed; }
.page-numbers { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px; }
.page-num { width: 34px; height: 34px; display: grid; place-items: center; border: 1px solid var(--ink); background: var(--paper); color: var(--ink); font-size: 12px; font-weight: 800; cursor: pointer; transition: background-color 180ms ease, color 180ms ease; }
.page-num:hover, .page-num.active { background: var(--ink); color: var(--paper); }
.disclaimer { color: var(--muted) !important; border-color: rgba(17, 23, 19, .25) !important; }
.disclaimer p { margin: 0; }

.sidebar-box { padding: 24px 0 28px; border: 0; border-top: 4px solid var(--ink); background: var(--paper); }
.sidebar-box + .sidebar-box { margin-top: 30px; }
.stat-icon-wrap { width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; background: var(--paper-deep) !important; color: var(--emerald) !important; }
.sidebar-title { margin: 0; color: var(--ink); font-size: 20px; font-weight: 900; letter-spacing: -.025em; }
.progress-bg { width: 100%; height: 6px; overflow: hidden; background: #dce3de; }
.progress-bar { height: 100%; background: var(--emerald); }
.benefits-list li { display: flex; align-items: flex-start; gap: 9px; color: #566159; font-size: 12.5px; line-height: 1.55; }
.benefits-list svg { flex-shrink: 0; margin-top: 2px; color: var(--emerald); }
.sidebar-column :deep(.text-white), .sidebar-column :deep(.text-slate-300) { color: var(--ink) !important; }
.sidebar-column :deep(.text-slate-400), .sidebar-column :deep(.text-slate-500) { color: var(--muted) !important; }
.sidebar-column :deep(.text-emerald-400) { color: var(--emerald) !important; }
.sidebar-column :deep(.bg-emerald-500) { background: var(--ink) !important; color: var(--paper) !important; }
.sidebar-column :deep(.bg-\[\#111413\]) { background: var(--paper) !important; border-color: var(--ink) !important; color: var(--ink) !important; }

.site-footer { padding: 34px 0; border-top: 1px solid var(--ink); background: var(--paper); }
.footer-grid { display: grid; grid-template-columns: 1fr auto auto; align-items: end; gap: 48px; }
.footer-wordmark { color: var(--ink); font-size: 20px; font-weight: 900; letter-spacing: -.03em; }
.site-footer p { margin: 6px 0 0; color: var(--ink); font-size: 12px; }
.site-footer nav { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px 24px; }
.site-footer nav a { color: var(--ink); font-size: 12px; font-weight: 700; text-decoration: none; }
.site-footer a:hover { color: var(--emerald); text-decoration: underline; text-underline-offset: 4px; }
.copyright { white-space: nowrap; }

@media (max-width: 1100px) {
  .research-layout { grid-template-columns: 1fr; }
  .sidebar-column { display: grid; grid-template-columns: 1fr 1fr; gap: 32px; }
  .sidebar-box + .sidebar-box { margin-top: 0; }
  .footer-grid { grid-template-columns: 1fr auto; }
  .copyright { grid-column: 1 / -1; }
}
@media (max-width: 820px) {
  .shell { width: min(100% - 32px, 1440px); }
  .research-hero { width: 100%; grid-template-columns: 1fr; gap: 30px; padding: 58px 16px 66px; border-inline: 0; }
  .research-hero h1 { font-size: clamp(42px, 13vw, 60px); }
  .grid-header { align-items: start; flex-direction: column; }
  .footer-grid { grid-template-columns: 1fr; align-items: start; gap: 26px; }
  .site-footer nav { justify-content: start; }
  .copyright { grid-column: auto; }
}
@media (max-width: 680px) {
  .katalog-dashboard { padding-inline: 12px; }
  .filters-row { display: grid; grid-template-columns: 1fr; }
  .reset-btn { width: 100%; }
  .reports-grid.is-grid { grid-template-columns: 1fr; }
  .featured-section :deep(.rcard), .featured-section :deep(.rcard-featured) { min-height: auto; }
  .featured-section :deep(.rcard-featured .rcard-cover) { width: 100%; min-width: 0; }
  .sidebar-column { grid-template-columns: 1fr; }
  .pagination { align-items: stretch; flex-direction: column; }
  .page-nav { justify-content: center; min-height: 38px; border: 1px solid var(--ink); }
}
@media (prefers-reduced-motion: reduce) {
  .research-desk-page * { scroll-behavior: auto !important; transition-duration: .01ms !important; }
}
</style>
