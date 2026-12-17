<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
  ArrowLeft,
  ArrowRight,
  ChevronDown,
  LockKeyhole,
  Search,
} from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({
  researches: { type: Array, default: () => [] },
  hasResearchAccess: { type: Boolean, default: false },
  unlockedTickers: { type: Array, default: () => [] },
  trialResearchIds: { type: Array, default: () => [] },
});

const page = usePage();
const auth = computed(() => page.props.auth ?? {});
const user = computed(() => auth.value.user ?? null);
const isTrial = computed(() => Boolean(auth.value.isTrial));

const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');

const searchQuery = ref('');
const selectedSector = ref('Semua');
const selectedRec = ref('Semua');
const selectedType = ref('Semua');
const selectedAnalyst = ref('Semua');
const selectedYear = ref('Semua');
const sortOrder = ref('Terbaru');
const viewMode = ref('grid');
const filterOpen = ref(false);
const currentPage = ref(1);
const itemsPerPage = 12;

const cleanCopy = (value) => (typeof value === 'string' ? value.replace(/[—–]/g, '-') : value);

const displayTicker = (item) => {
  const ticker = String(item?.ticker ?? '').trim();
  if (!ticker || ticker.toUpperCase() === 'N/A' || ticker === '-') return 'Tematik';
  return ticker;
};

const reportKindLabel = (item) => {
  const explicit = String(item?.report_type ?? '').trim();
  if (explicit) return explicit;
  return displayTicker(item) === 'Tematik' ? 'Thematic Research' : 'Equity Research';
};

const reportOverline = (item) => `${displayTicker(item)} · ${reportKindLabel(item)}`;

const ratingLabel = (item) => {
  const rec = String(item?.recommendation ?? '').trim().toUpperCase();
  return rec || 'Tanpa rekomendasi';
};

const authorName = (item) => String(item?.author?.name ?? '').trim() || 'Tim Avenir Research';

const reportSummary = (item) => {
  const subtitle = cleanCopy(String(item?.subtitle ?? '').trim());
  if (subtitle) return subtitle;
  const company = cleanCopy(String(item?.company_name ?? '').trim());
  const sector = cleanCopy(String(item?.sector ?? '').trim());
  if (company && sector) return `${company} · ${sector}.`;
  return sector || 'Analisis fundamental dan valuasi dari tim Avenir Research.';
};

const parseTargetNumber = (raw) => {
  let clean = String(raw ?? '').replace(/[^\d.,-]/g, '').trim();
  if (!clean || clean === '-') return null;
  if (/^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(clean)) {
    clean = clean.replace(/\./g, '').replace(',', '.');
  } else if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(clean)) {
    clean = clean.replace(/,/g, '');
  } else {
    clean = clean.replace(',', '.');
  }
  const num = Number(clean);
  return Number.isFinite(num) ? num : null;
};

const formatTargetDisplay = (raw) => {
  const val = String(raw ?? '').trim();
  if (!val || val === '-' || /^n\/a$/i.test(val) || /^tanpa target$/i.test(val)) return 'Tanpa target';
  const usdMatch = val.match(/^(US\$|\$|USD)\s*(.+)$/i);
  if (usdMatch) {
    const num = parseTargetNumber(usdMatch[2]);
    if (num === null || num <= 0) return 'Tanpa target';
    return `US$${num.toLocaleString('id-ID', { maximumFractionDigits: 2 })}`;
  }
  const fxMatch = val.match(/^(S\$|SGD|EUR|RM)\s*(.+)$/i);
  if (fxMatch) {
    const num = parseTargetNumber(fxMatch[2]);
    if (num === null || num <= 0) return 'Tanpa target';
    return `${fxMatch[1].toUpperCase()} ${num.toLocaleString('id-ID', { maximumFractionDigits: 2 })}`;
  }
  const stripped = val.replace(/^Rp\.?\s*/i, '');
  const num = parseTargetNumber(stripped);
  if (num === null || num <= 0) return 'Tanpa target';
  return `Rp ${num.toLocaleString('id-ID', { maximumFractionDigits: 2 })}`;
};

const isNoTarget = (raw) => formatTargetDisplay(raw) === 'Tanpa target';

const formatBadge = (item) => (item?.format_type === 'html' && !item?.pdf_path ? 'Web Brief' : 'PDF');

const cleanValues = (values) => ['Semua', ...new Set(values.filter(Boolean).map((value) => String(value).trim()))];
const uniqueSectors = computed(() => cleanValues(props.researches.map((item) => item.sector)));
const uniqueRecs = computed(() => {
  const recs = props.researches.map((item) => ratingLabel(item));
  return ['Semua', ...new Set(recs)];
});
const uniqueTypes = computed(() => cleanValues(props.researches.map((item) => reportKindLabel(item))));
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
      const searchable = `${item.title || ''} ${item.ticker || ''} ${item.company_name || ''} ${item.sector || ''} ${item.subtitle || ''} ${item.author?.name || ''}`.toLowerCase();
      if (query && !searchable.includes(query)) return false;
      if (selectedSector.value !== 'Semua' && item.sector !== selectedSector.value) return false;
      if (selectedRec.value !== 'Semua' && ratingLabel(item) !== selectedRec.value) return false;
      if (selectedType.value !== 'Semua' && reportKindLabel(item) !== selectedType.value) return false;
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
const totalPages = computed(() => Math.max(1, Math.ceil(filteredResearches.value.length / itemsPerPage)));
const paginatedReports = computed(() => {
  const start = (currentPage.value - 1) * itemsPerPage;
  return filteredResearches.value.slice(start, start + itemsPerPage);
});

const activeSelectFilterCount = computed(() => [
  selectedSector.value !== 'Semua',
  selectedRec.value !== 'Semua',
  selectedType.value !== 'Semua',
  selectedAnalyst.value !== 'Semua',
  selectedYear.value !== 'Semua',
].filter(Boolean).length);

const isFiltering = computed(() => Boolean(searchQuery.value.trim()) || activeSelectFilterCount.value > 0);

const reportHref = (item) => (item?.slug ? `/katalog/${item.slug}` : `/katalog/${item?.id}`);
const reportImage = (item) => item?.image || '/images/avenir-editorial-desk.webp';

const isUnlocked = (item) => {
  if (!item?.is_premium) return true;
  if (props.hasResearchAccess) return true;
  if (isTrial.value) return props.trialResearchIds.includes(Number(item?.id));
  if (props.unlockedTickers.includes(item?.ticker)) return true;
  return false;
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

watch([searchQuery, selectedSector, selectedRec, selectedType, selectedAnalyst, selectedYear, sortOrder], () => {
  currentPage.value = 1;
});
</script>

<template>
  <Head>
    <title>Katalog Riset | Avenir Research</title>
    <meta name="description" content="Riset fundamental Indonesia dan AS, dengan tesis, valuasi, risiko, dan laporan PDF dari Avenir Research." />
    <meta property="og:title" content="Katalog Riset | Avenir Research" />
    <meta property="og:description" content="Riset fundamental Indonesia dan AS, dengan tesis, valuasi, risiko, dan laporan PDF." />
    <meta property="og:type" content="website" />
    <meta property="og:image" content="/images/avenir-editorial-desk.webp" />
    <meta name="twitter:card" content="summary_large_image" />
  </Head>

  <div class="avenir-v2 editorial-bg-theme min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#research-catalog" class="public-skip-link">Lewati ke katalog</a>
    <Navbar :user="user" active="research" @auth-request="openAuth" />

    <main id="research-catalog" tabindex="-1" class="desk wrap" :class="{ 'desk-results-active': isFiltering }">
      <header class="desk-title">
        <div>
          <h1>Katalog Riset</h1>
          <p>Riset fundamental Indonesia dan AS, dengan tesis, valuasi, risiko, dan laporan PDF.</p>
        </div>
      </header>

      <!-- Search & Collapsible Filter Panel -->
      <section class="desk-tools" aria-label="Pencarian dan filter">
        <div class="desk-tools-bar">
          <label class="qsearch">
            <span>Cari riset</span>
            <span class="qsearch-field">
              <Search :size="15" class="qsearch-icon" aria-hidden="true" />
              <input
                v-model="searchQuery"
                type="search"
                placeholder="Ticker, perusahaan, atau topik"
              />
            </span>
          </label>

          <button
            type="button"
            class="query-toggle"
            :class="{ 'is-open': filterOpen }"
            :aria-expanded="filterOpen"
            aria-controls="research-filter-panel"
            @click="filterOpen = !filterOpen"
          >
            <span>Filter</span>
            <span v-if="activeSelectFilterCount" class="query-toggle-badge">{{ activeSelectFilterCount }}</span>
          </button>
        </div>

        <div v-show="filterOpen" id="research-filter-panel" class="query-panel">
          <div class="query-grid">
            <label class="query-field">
              <span>Sektor</span>
              <span class="select-wrap">
                <select v-model="selectedSector">
                  <option v-for="option in uniqueSectors" :key="option" :value="option">{{ option }}</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>

            <label class="query-field">
              <span>Rekomendasi</span>
              <span class="select-wrap">
                <select v-model="selectedRec">
                  <option v-for="option in uniqueRecs" :key="option" :value="option">{{ option }}</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>

            <label class="query-field">
              <span>Jenis laporan</span>
              <span class="select-wrap">
                <select v-model="selectedType">
                  <option v-for="option in uniqueTypes" :key="option" :value="option">{{ option }}</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>

            <label class="query-field">
              <span>Analis</span>
              <span class="select-wrap">
                <select v-model="selectedAnalyst">
                  <option v-for="option in uniqueAnalysts" :key="option" :value="option">{{ option }}</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>

            <label class="query-field">
              <span>Tahun</span>
              <span class="select-wrap">
                <select v-model="selectedYear">
                  <option v-for="option in uniqueYears" :key="option" :value="option">{{ option }}</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>

            <label class="query-field">
              <span>Urutan</span>
              <span class="select-wrap">
                <select v-model="sortOrder">
                  <option value="Terbaru">Terbaru</option>
                  <option value="Terlama">Terlama</option>
                </select>
                <ChevronDown :size="15" class="select-chevron" aria-hidden="true" />
              </span>
            </label>
          </div>

          <div class="filter-footer">
            <button type="button" class="query-reset" @click="resetFilters">
              Atur ulang
            </button>
          </div>
        </div>
      </section>

      <!-- Riset Pilihan (Featured Research Card) -->
      <section v-if="featuredReport && !isFiltering" class="desk-band desk-feature" aria-labelledby="featured-research-title">
        <div class="sectionhead">
          <h2 id="featured-research-title">Riset Pilihan</h2>
        </div>

        <div class="desk-board">
          <article class="desk-card research-card">
            <Link :href="reportHref(featuredReport)" class="desk-card-link">
              <img :src="reportImage(featuredReport)" :alt="featuredReport.title" width="640" height="360" loading="eager" />
              <div class="desk-card-body">
                <p class="desk-overline">{{ reportOverline(featuredReport) }}</p>
                <h3 :title="$formatEditorialTitle(featuredReport.title)">
                  {{ $formatEditorialTitle(featuredReport.title) }}
                </h3>
                <div class="research-foot">
                  <div class="research-footline">
                    <span class="research-analyst" :title="authorName(featuredReport)">{{ authorName(featuredReport) }}</span>
                    <strong class="research-target" :class="{ 'is-muted': isNoTarget(featuredReport.target_price) }">
                      {{ formatTargetDisplay(featuredReport.target_price) }}
                    </strong>
                  </div>
                  <div class="research-footnote">
                    <span>{{ ratingLabel(featuredReport) }}</span>
                    <span class="inline-flex items-center gap-1">
                      <LockKeyhole v-if="!isUnlocked(featuredReport)" :size="11" class="text-brand-accent" aria-hidden="true" />
                      {{ formatBadge(featuredReport) }}
                    </span>
                  </div>
                </div>
              </div>
            </Link>
          </article>
        </div>
      </section>

      <!-- Semua Laporan -->
      <section id="research-results" class="desk-band scroll-mt-24" aria-labelledby="all-reports-title">
        <div class="sectionhead">
          <h2 id="all-reports-title">Semua Laporan</h2>
          <div class="view-switch" role="group" aria-label="Mode tampilan">
            <button type="button" :aria-pressed="viewMode === 'grid'" @click="viewMode = 'grid'">Grid</button>
            <button type="button" :aria-pressed="viewMode === 'list'" @click="viewMode = 'list'">Daftar</button>
          </div>
        </div>

        <p class="desk-meta desk-count-line" aria-live="polite">
          {{ filteredResearches.length }} laporan tersedia
        </p>

        <div v-if="paginatedReports.length" class="catalog-grid" :class="{ 'layout-list': viewMode === 'list' }">
          <article v-for="report in paginatedReports" :key="report.id" class="desk-card research-card">
            <Link :href="reportHref(report)" class="desk-card-link">
              <img :src="reportImage(report)" :alt="report.title" width="640" height="360" loading="lazy" />
              <div class="desk-card-body">
                <p class="desk-overline">{{ reportOverline(report) }}</p>
                <h3 :title="$formatEditorialTitle(report.title)">
                  {{ $formatEditorialTitle(report.title) }}
                </h3>
                <p class="research-card-summary">
                  {{ reportSummary(report) }}
                </p>
                <div class="research-foot">
                  <div class="research-footline">
                    <span class="research-analyst" :title="authorName(report)">{{ authorName(report) }}</span>
                    <strong class="research-target" :class="{ 'is-muted': isNoTarget(report.target_price) }">
                      {{ formatTargetDisplay(report.target_price) }}
                    </strong>
                  </div>
                  <div class="research-footnote">
                    <span>{{ ratingLabel(report) }}</span>
                    <span class="inline-flex items-center gap-1">
                      <LockKeyhole v-if="!isUnlocked(report)" :size="11" class="text-brand-accent" aria-hidden="true" />
                      {{ formatBadge(report) }}
                    </span>
                  </div>
                </div>
              </div>
            </Link>
          </article>
        </div>

        <div v-else class="desk-empty-box">
          <p class="desk-meta">Tidak ada laporan untuk filter ini.</p>
          <button type="button" class="query-reset mt-3" @click="resetFilters">
            Atur ulang
          </button>
        </div>

        <!-- Pagination -->
        <nav v-if="totalPages > 1" class="mt-8 flex items-center justify-between border-t border-brand-border pt-5" aria-label="Paginasi laporan">
          <button
            type="button"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-muted transition hover:text-brand-accent disabled:opacity-35"
            :disabled="currentPage === 1"
            @click="changePage(currentPage - 1)"
          >
            <ArrowLeft :size="14" aria-hidden="true" /> Sebelumnya
          </button>
          <span class="text-xs font-medium text-brand-muted">{{ currentPage }} / {{ totalPages }}</span>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-muted transition hover:text-brand-accent disabled:opacity-35"
            :disabled="currentPage === totalPages"
            @click="changePage(currentPage + 1)"
          >
            Berikutnya <ArrowRight :size="14" aria-hidden="true" />
          </button>
        </nav>

        <p class="mt-8 border-t border-brand-border pt-4 text-xs leading-5 text-brand-muted">
          Materi riset disediakan sebagai informasi dan bukan rekomendasi personal untuk membeli atau menjual efek.
        </p>
      </section>
    </main>

    <Footer />
  </div>
</template>

<style scoped>
.desk.wrap {
  width: calc(100% - 32px);
  margin-inline: auto;
  padding: 20px 0 40px;
}

@media (min-width: 640px) {
  .desk.wrap {
    width: calc(100% - 48px);
    padding: 26px 0 44px;
  }
}

@media (min-width: 1024px) {
  .desk.wrap {
    width: min(1190px, calc(100% - 68px));
    padding: 28px 0 48px;
  }
}

.desk-title {
  padding: 2px 0 14px;
  border-bottom: 1px solid var(--brand-border);
}

.desk-title h1 {
  margin: 0 0 6px;
  font-size: clamp(32px, 4.2vw, 52px);
  font-weight: 760;
  line-height: 1.15;
  letter-spacing: -0.047em;
  color: var(--brand-ink);
  text-wrap: balance;
}

.desk-title p {
  margin: 0;
  max-width: 60ch;
  color: var(--brand-muted);
  font-size: 15px;
  line-height: 1.58;
}

/* Discovery Tools */
.desk-tools {
  margin-top: 12px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--brand-border);
}

.desk-tools-bar {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: end;
  gap: 8px;
}

.qsearch {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.qsearch > span:first-child,
.query-field > span:first-child {
  font-size: 13px;
  font-weight: 650;
  color: var(--brand-muted);
}

.qsearch-field {
  position: relative;
  display: block;
}

.qsearch-icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--brand-muted);
  pointer-events: none;
}

.qsearch input {
  width: 100%;
  min-width: 0;
  min-height: 42px;
  padding: 6px 12px 6px 36px;
  border: 1px solid var(--brand-border);
  border-radius: 6px;
  background: var(--brand-surface);
  color: var(--brand-ink);
  font-size: 14px;
  outline: none;
  transition: border-color 0.16s ease, box-shadow 0.16s ease;
}

.qsearch input::placeholder {
  color: var(--brand-muted);
}

.qsearch input:focus-visible,
.query-field select:focus-visible,
.query-toggle:focus-visible,
.query-reset:focus-visible,
.view-switch button:focus-visible {
  outline: 2px solid var(--brand-focus);
  outline-offset: 2px;
}

.query-toggle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-width: 84px;
  min-height: 42px;
  padding: 0 12px;
  border: 1px solid var(--brand-border);
  border-radius: 6px;
  background: var(--brand-surface);
  color: var(--brand-accent);
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: background-color 0.16s ease, border-color 0.16s ease;
}

.query-toggle:hover,
.query-toggle.is-open {
  background: var(--brand-soft);
}

.query-toggle-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: 999px;
  background: var(--brand-primary);
  color: var(--brand-primary-ink);
  font-size: 11px;
  font-weight: 700;
  line-height: 1;
}

.query-panel {
  margin-top: 10px;
  border: 1px solid var(--brand-border);
  border-radius: 8px;
  background: var(--brand-surface);
  overflow: hidden;
}

.query-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
  padding: 12px;
}

@media (min-width: 721px) {
  .query-grid {
    grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
  }
}

.query-field {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.select-wrap {
  position: relative;
  display: block;
}

.query-field select {
  width: 100%;
  min-width: 0;
  min-height: 40px;
  appearance: none;
  padding: 6px 32px 6px 10px;
  border: 1px solid var(--brand-border);
  border-radius: 6px;
  background: var(--brand-paper);
  color: var(--brand-ink);
  font-size: 13.5px;
  outline: none;
}

.select-chevron {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--brand-muted);
  pointer-events: none;
}

.filter-footer {
  display: flex;
  justify-content: flex-end;
  padding: 8px 12px 10px;
  border-top: 1px solid var(--brand-border);
  background: var(--brand-soft);
}

.query-reset,
.view-switch button {
  font-family: var(--font-sans);
  font-size: 13px;
  font-weight: 650;
  border: 1px solid var(--brand-border);
  border-radius: 6px;
  background: var(--brand-surface);
  color: var(--brand-accent);
  padding: 7px 11px;
  cursor: pointer;
  transition: background-color 0.16s ease;
}

.query-reset {
  min-height: 36px;
}

.query-reset:hover,
.view-switch button:hover {
  background: var(--brand-soft);
}

.view-switch {
  display: flex;
  gap: 6px;
  flex-shrink: 0;
}

.view-switch button[aria-pressed='true'] {
  background: var(--brand-soft);
  font-weight: 760;
}

/* Editorial Bands */
.desk-band {
  padding: 20px 0 16px;
}

.sectionhead {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 12px;
}

.sectionhead h2 {
  margin: 0;
  font-size: clamp(22px, 2.8vw, 31px);
  font-weight: 760;
  line-height: 1.24;
  letter-spacing: -0.035em;
  color: var(--brand-ink);
}

.desk-meta {
  font-size: 13px;
  line-height: 1.45;
  color: var(--brand-muted);
}

.desk-count-line {
  margin: 0 0 10px;
}

/* Research Cards */
.desk-card {
  border: 1px solid var(--brand-border);
  background: var(--brand-surface);
  border-radius: 9px;
  overflow: hidden;
  min-width: 0;
}

.desk-card-link {
  display: flex;
  flex-direction: column;
  height: 100%;
  color: inherit;
  text-decoration: none;
}

.desk-card-body {
  flex: 1;
  display: flex;
  flex-direction: column;
  padding: 13px 15px 15px;
  min-width: 0;
}

.desk-card img {
  display: block;
  width: 100%;
  height: auto;
  aspect-ratio: 16 / 9;
  object-fit: cover;
  background: var(--brand-soft);
}

.desk-overline {
  margin: 0;
  color: var(--brand-accent);
  font-weight: 700;
  font-size: 13px;
  line-height: 1.35;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.desk-card h3 {
  margin: 4px 0 6px;
  font-size: clamp(18px, 2.05vw, 27px);
  font-weight: 700;
  line-height: 1.28;
  letter-spacing: -0.025em;
  color: var(--brand-ink);
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  overflow-wrap: anywhere;
  transition: color 0.16s ease;
}

.desk-card-link:hover h3 {
  color: var(--brand-accent);
}

/* Featured Card (Desktop Horizontal Split) */
.desk-feature .research-card .desk-card-link {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr);
  align-items: center;
}

.desk-feature .research-card img {
  max-height: 226px;
}

.desk-feature .research-card .desk-card-body {
  padding: 18px;
}

.desk-feature .research-card h3 {
  min-block-size: 2lh;
  max-block-size: 2lh;
}

/* Catalog Grid & List Mode */
.catalog-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
  margin-top: 9px;
}

.catalog-grid .research-card h3 {
  font-size: 18px;
  min-block-size: 2lh;
  max-block-size: 2lh;
  word-break: normal;
}

.research-card-summary {
  display: -webkit-box;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  overflow: hidden;
  min-block-size: 2lh;
  max-block-size: 2lh;
  margin: 2px 0 10px;
  color: var(--brand-muted);
  font-size: 0.8125rem;
  line-height: 1.4;
}

.catalog-grid.layout-list {
  grid-template-columns: 1fr;
}

.catalog-grid.layout-list .research-card .desk-card-link {
  display: grid;
  grid-template-columns: 110px minmax(0, 1fr);
  align-items: center;
}

.catalog-grid.layout-list .research-card img {
  height: 100%;
  min-height: 93px;
}

/* Card Footer Metrics */
.research-foot {
  margin-top: auto;
  border-top: 1px solid var(--brand-border);
  padding-top: 9px;
}

.research-footline,
.research-footnote {
  display: grid;
  grid-template-columns: minmax(0, 1fr) max-content;
  gap: 6px;
  align-items: center;
  min-width: 0;
}

.research-footline {
  font-size: 13px;
  color: var(--brand-muted);
}

.research-analyst {
  min-width: 0;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.research-target {
  text-align: right;
  color: var(--brand-accent);
  font-weight: 700;
  white-space: nowrap;
  line-height: 1.22;
}

.research-target.is-muted {
  color: var(--brand-muted);
  font-weight: 600;
}

.research-footnote {
  font-size: 11px;
  color: var(--brand-muted);
  margin-top: 4px;
  line-height: 1.27;
}

.research-footnote > span:first-child {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.desk-empty-box {
  border: 1px solid var(--brand-border);
  border-radius: 8px;
  background: var(--brand-surface);
  padding: 28px 16px;
  text-align: center;
}

@media (max-width: 720px) {
  .desk-title {
    padding-bottom: 10px;
  }
  .desk-title p {
    font-size: 14px;
  }
  .desk-tools {
    margin-top: 8px;
  }
  .desk-feature .research-card .desk-card-link {
    display: block;
  }
  .desk-feature .research-card img {
    max-height: none;
  }
  .desk-feature .research-card .desk-card-body {
    padding: 12px;
  }
  .catalog-grid {
    gap: 8px;
  }
  .catalog-grid .research-card .desk-card-body {
    padding: 10px;
  }
  .catalog-grid .desk-overline {
    font-size: 11px;
  }
  .catalog-grid:not(.layout-list) .research-card h3 {
    font-size: 15.5px;
    line-height: 1.38;
    letter-spacing: -0.014em;
  }
  .research-footline {
    font-size: 12px;
  }
}

@media (max-width: 410px) {
  .catalog-grid:not(.layout-list) {
    grid-template-columns: minmax(0, 1fr);
  }
  .catalog-grid:not(.layout-list) .research-card img {
    aspect-ratio: 2 / 1;
  }
  .catalog-grid:not(.layout-list) .research-card h3 {
    font-size: 17px;
    line-height: 1.34;
  }
}
</style>
