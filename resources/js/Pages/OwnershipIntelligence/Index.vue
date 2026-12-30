<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppLoader from '@/Components/AppLoader.vue';

import {
  loadOwnershipData,
  dataLoaded,
  loadError,
  dataEmpty,
  rawOwnershipData,
  entities,
  masterStocks,
  selectedKey,
  setSelected,
} from '@/Composables/useOwnershipLogic';
import { bacaAlamat, kunciPemegang } from '@/Composables/pemegangDariAlamat.mjs';
import { OI_COLORS, fmtNum, fmtPct, parseDateSortable } from '@/Composables/useOwnershipV2Helpers';

import SelectorPanel from './Components/SelectorPanel.vue';
import PemegangSahamPane from './Components/PemegangSahamPane.vue';
import GroupPaneV2 from './Components/GroupPaneV2.vue';
import SmartMoneyPane from './Components/SmartMoneyPane.vue';
import InsiderPaneV2 from './Components/InsiderPaneV2.vue';
import Perubahan1PctPane from './Components/Perubahan1PctPane.vue';
import Perubahan5PctPane from './Components/Perubahan5PctPane.vue';
import RadarKepemilikanGlobal from './Components/RadarKepemilikanGlobal.vue';
import OwnershipDetailModal from './Components/OwnershipDetailModal.vue';

const props = defineProps({
  dataUrl: String,
  historyUrl: String,
  lbreUrl: String,
  eodUrl: String,
  kongloUrl: String,
  bare: { type: Boolean, default: false },
});

const currentTab = ref('shPane'); // 'shPane' | 'groupPane' | 'insPane' | 'ch1Pane' | 'ch5Pane'
const shPaneRef = ref(null);
const groupPaneRef = ref(null);
const searchInputRef = ref(null);
const searchQuery = ref('');
const searchFocused = ref(false);
const loadProgress = ref(15);
const showSumberModal = ref(false);
const isMobileNavOpen = ref(false);
let progressInterval = null;
let searchBlurTimer = null;
let mobileNavMediaQuery = null;
let previousBodyOverflow = '';
let masonryFrame = 0;
let masonryResizeObserver = null;
let masonryMutationObserver = null;
let masonryMediaQuery = null;
const observedMasonryContainers = new Set();
const masonrySelector = '.oi-root .ovCharts, .oi-root .grpGrid, .oi-root .insGrid, .oi-root .oi-masonry';

function layoutOwnershipMasonry() {
  const containers = Array.from(document.querySelectorAll(masonrySelector));
  const activeContainers = new Set(containers);
  const desktop = window.matchMedia('(min-width: 860px)').matches;

  observedMasonryContainers.forEach((container) => {
    if (activeContainers.has(container)) return;
    masonryResizeObserver?.unobserve(container);
    observedMasonryContainers.delete(container);
  });

  containers.forEach((container) => {
    const items = Array.from(container.children).filter((item) => getComputedStyle(item).display !== 'none');

    if (masonryResizeObserver && !observedMasonryContainers.has(container)) {
      masonryResizeObserver.observe(container);
      observedMasonryContainers.add(container);
    }

    if (!desktop || !container.getClientRects().length) {
      container.classList.remove('oi-masonry-ready');
      items.forEach((item) => item.style.removeProperty('grid-row-end'));
      return;
    }

    container.classList.remove('oi-masonry-ready');
    items.forEach((item) => item.style.removeProperty('grid-row-end'));

    const styles = getComputedStyle(container);
    const rowSize = Number.parseFloat(styles.getPropertyValue('--oi-masonry-row-size')) || 8;
    const rowGap = Number.parseFloat(styles.rowGap) || 0;

    items.forEach((item) => {
      const itemStyles = getComputedStyle(item);
      const margins = (Number.parseFloat(itemStyles.marginTop) || 0) + (Number.parseFloat(itemStyles.marginBottom) || 0);
      const height = Math.max(item.getBoundingClientRect().height, item.scrollHeight) + margins;
      const span = Math.max(1, Math.ceil((height + rowGap) / (rowSize + rowGap)));
      item.style.setProperty('grid-row-end', `span ${span}`, 'important');
    });

    container.classList.add('oi-masonry-ready');
  });
}

function scheduleOwnershipMasonry() {
  if (masonryFrame) return;
  masonryFrame = window.requestAnimationFrame(() => {
    masonryFrame = 0;
    layoutOwnershipMasonry();
  });
}

function observeOwnershipMasonry() {
  const root = document.querySelector('.oi-root');
  if (!root) return;

  masonryResizeObserver = typeof ResizeObserver === 'undefined'
    ? null
    : new ResizeObserver(scheduleOwnershipMasonry);
  masonryMutationObserver = typeof MutationObserver === 'undefined'
    ? null
    : new MutationObserver(scheduleOwnershipMasonry);
  masonryMutationObserver?.observe(root, { childList: true, subtree: true });

  masonryMediaQuery = window.matchMedia('(min-width: 860px)');
  if (typeof masonryMediaQuery.addEventListener === 'function') {
    masonryMediaQuery.addEventListener('change', scheduleOwnershipMasonry);
  } else {
    masonryMediaQuery.addListener(scheduleOwnershipMasonry);
  }

  window.addEventListener('resize', scheduleOwnershipMasonry, { passive: true });
  scheduleOwnershipMasonry();
}

function cleanSearchCorp(s) {
  return String(s || '')
    .toUpperCase()
    .replace(/\((PERSERO|PERSEROAN TERBATAS|PERSEROAN)\)/gi, ' ')
    .replace(/,?\s*\b(PT|TBK|PERSERO|LTD|PTE|INC|CORP|HOLDINGS|HOLDING)\b\.?/gi, ' ')
    .replace(/[^A-Z0-9\s]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

const searchSuggestions = computed(() => {
  const raw = String(searchQuery.value || '').trim();
  if (!raw) return [];
  const parts = raw.split(' - ');
  const qTicker = (parts[0] || raw).trim().toUpperCase().replace(/\.JK$/i, '');
  const qUpper = raw.toUpperCase();
  const qClean = cleanSearchCorp(raw);

  const entMap = entities.value || rawOwnershipData.value?.entities || {};
  const msMap = masterStocks.value || (typeof window !== 'undefined' ? window.MASTER_STOCKS : null) || {};
  const groupsMap = rawOwnershipData.value?.groups || {};

  const exactIssuers = [];
  const prefixIssuers = [];
  const subIssuers = [];
  const groupHits = [];
  const investorHits = [];
  const seenKeys = new Set();

  // 1. Scan all known tickers from entities + masterStocks
  const allTickers = new Set([
    ...Object.keys(msMap).map((c) => c.toUpperCase()),
    ...Object.keys(entMap)
      .filter((k) => k.startsWith('E:'))
      .map((k) => k.slice(2).toUpperCase()),
  ]);

  for (const tkr of allTickers) {
    if (!tkr) continue;
    const key = `E:${tkr}`;
    const entObj = entMap[key] || {};
    const ms = msMap[tkr] || {};
    const compName = ms.name || entObj.companyName || (entObj.label && entObj.label.toUpperCase() !== tkr ? entObj.label : '');
    const compUpper = compName.toUpperCase();
    const compClean = cleanSearchCorp(compName);
    const logo = ms.logo_url || entObj.logo_url || '';

    const item = {
      kind: 'issuer',
      key,
      ticker: tkr,
      title: tkr,
      subtitle: compName || 'Emiten BEI',
      displayLabel: compName ? `${tkr} - ${compName}` : tkr,
      badge: 'Emiten',
      logo,
    };

    if (tkr === qTicker || tkr === qUpper || (compClean && compClean === qClean)) {
      exactIssuers.push(item);
      seenKeys.add(key);
    } else if (tkr.startsWith(qTicker) || (qClean.length >= 2 && compClean.startsWith(qClean))) {
      prefixIssuers.push(item);
      seenKeys.add(key);
    } else if (compUpper.includes(qUpper) || (qClean.length >= 2 && compClean.includes(qClean))) {
      subIssuers.push(item);
      seenKeys.add(key);
    }
  }

  // 2. Scan Conglomerate Groups
  for (const [gName, gObj] of Object.entries(groupsMap)) {
    const label = gObj?.label || gName;
    if (label.toUpperCase().includes(qUpper) || (qClean.length >= 2 && cleanSearchCorp(label).includes(qClean))) {
      const count = Array.isArray(gObj?.issuers) ? gObj.issuers.length : (gObj?.tickers?.length || 0);
      groupHits.push({
        kind: 'group',
        key: `G:${gName}`,
        groupName: gName,
        title: label,
        subtitle: `${count} emiten terafiliasi`,
        displayLabel: label,
        badge: 'Grup',
        logo: '',
      });
    }
  }

  // 3. Scan Investors (I: / UBO:)
  if (raw.length >= 2) {
    for (const [k, e] of Object.entries(entMap)) {
      if (k.startsWith('E:') || seenKeys.has(k)) continue;
      const lbl = e?.label || k.replace(/^[EIUBO]+:/, '');
      const lblUp = lbl.toUpperCase();
      if (lblUp === qUpper || lblUp.startsWith(qUpper) || lblUp.includes(qUpper)) {
        investorHits.push({
          kind: 'investor',
          key: k,
          title: lbl,
          subtitle: k.startsWith('UBO:') ? 'Pemilik Manfaat / Pengendali' : 'Investor',
          displayLabel: lbl,
          badge: 'Investor',
          logo: '',
          exact: lblUp === qUpper ? 0 : (lblUp.startsWith(qUpper) ? 1 : 2),
        });
        if (investorHits.length >= 12) break;
      }
    }
    investorHits.sort((a, b) => a.exact - b.exact);
  }

  prefixIssuers.sort((a, b) => a.ticker.localeCompare(b.ticker));
  subIssuers.sort((a, b) => a.ticker.localeCompare(b.ticker));

  return [
    ...exactIssuers,
    ...prefixIssuers.slice(0, 6),
    ...subIssuers.slice(0, 5),
    ...groupHits.slice(0, 3),
    ...investorHits.slice(0, 5),
  ].slice(0, 10);
});

function handleSearchFocus() {
  if (searchBlurTimer) clearTimeout(searchBlurTimer);
  searchFocused.value = true;
}

function handleSearchBlur() {
  searchBlurTimer = setTimeout(() => {
    searchFocused.value = false;
  }, 180);
}

function selectSearchSuggestion(item) {
  if (!item) return;
  if (searchBlurTimer) clearTimeout(searchBlurTimer);
  searchFocused.value = false;
  if (searchInputRef.value) searchInputRef.value.blur();

  if (item.kind === 'group') {
    searchQuery.value = item.title;
    switchNavTab('groupPane');
    nextTick(() => {
      if (groupPaneRef.value && typeof groupPaneRef.value.focusByGroupName === 'function') {
        groupPaneRef.value.focusByGroupName(item.groupName);
      }
    });
    return;
  }

  searchQuery.value = item.ticker || item.title;
  currentTab.value = 'shPane';
  setSelected(item.key);
  nextTick(() => {
    if (item.kind === 'issuer' && shPaneRef.value && typeof shPaneRef.value.switchSubTab === 'function') {
      // Pertahankan sub-tab aktif (mis. net, sh, lbre), pastikan network di-relayout bila di tab net
      if (typeof window !== 'undefined' && typeof window.renderNetwork === 'function') {
        window.renderNetwork(true);
      }
    }
  });
}

function executeSearch() {
  const raw = String(searchQuery.value || '').trim();
  if (!raw) {
    switchNavTab('shPane');
    return;
  }
  const suggestions = searchSuggestions.value;
  if (suggestions.length > 0) {
    selectSearchSuggestion(suggestions[0]);
    return;
  }
  if (typeof window !== 'undefined' && typeof window.performOwnershipSearch === 'function') {
    const hit = window.performOwnershipSearch(raw);
    if (hit && hit.key) {
      if (searchBlurTimer) clearTimeout(searchBlurTimer);
      searchFocused.value = false;
      if (searchInputRef.value) searchInputRef.value.blur();
      currentTab.value = 'shPane';
      setSelected(hit.key);
      return;
    }
  }

  // Fallback pencarian ticker langsung (contoh: "smma" -> "E:SMMA")
  const cleanTkr = raw.toUpperCase().replace(/[^A-Z0-9]/g, '');
  if (cleanTkr) {
    const entMap = entities.value || rawOwnershipData.value?.entities || {};
    const msMap = masterStocks.value || (typeof window !== 'undefined' ? window.MASTER_STOCKS : null) || {};
    const targetKey = `E:${cleanTkr}`;
    if (entMap[targetKey] || msMap[cleanTkr]) {
      if (searchBlurTimer) clearTimeout(searchBlurTimer);
      searchFocused.value = false;
      if (searchInputRef.value) searchInputRef.value.blur();
      searchQuery.value = cleanTkr;
      currentTab.value = 'shPane';
      setSelected(targetKey);
      nextTick(() => {
        if (typeof window !== 'undefined' && typeof window.renderNetwork === 'function') {
          window.renderNetwork(true);
        }
      });
      return;
    }
  }

  switchNavTab('shPane');
}

function handleExportCsv() {
  if (typeof window !== 'undefined' && typeof window.exportOwnershipCsv === 'function') {
    window.exportOwnershipCsv();
  }
}

const sumberSummary = computed(() => {
  const data = rawOwnershipData.value || {};
  const stats = data.stats || {};
  const auditsObj = data.audits || {};
  const auditList = Object.entries(auditsObj).map(([k, a]) => ({
    ticker: k.replace(/^E:/, ''),
    issuer: (data.entities || {})[k]?.name || k.replace(/^E:/, ''),
    coverage: a?.coverage ?? 0,
    residual: a?.residual ?? 0,
    hhi: a?.hhi ?? 0,
    floatProxy: a?.floatProxy ?? 0,
    controlLabel: a?.controlLabel || '—',
  }));
  const count = auditList.length || 1;
  const avgCoverage = auditList.reduce((s, x) => s + Number(x.coverage || 0), 0) / count;
  const avgResidual = auditList.reduce((s, x) => s + Number(x.residual || 0), 0) / count;
  const avgHhi = auditList.reduce((s, x) => s + Number(x.hhi || 0), 0) / count;
  const highResidualAudits = [...auditList]
    .sort((a, b) => b.residual - a.residual)
    .slice(0, 12);

  const groupsObj = data.groups || {};
  const chainRows = Object.entries(groupsObj)
    .map(([id, g]) => ({
      id,
      label: g.label || id,
      tier: g.tier || 'D',
      jenis: g.jenis || '—',
      jangkar: g.jangkar || (g.tickers || [])[0] || '—',
      emitenCount: (g.tickers || []).length,
      sumberUbo: g.sumberUbo || 'Master Konglomerasi Avenir',
      rantai: g.rantai || g.klaim || '—',
    }))
    .sort((a, b) => a.tier.localeCompare(b.tier) || b.emitenCount - a.emitenCount)
    .slice(0, 25);

  const kseiDate = stats.latestDate || '—';
  let bestDate = kseiDate;
  let bestUrut = parseDateSortable(kseiDate).urut || 0;
  (data.changes || []).forEach((c) => {
    if (!c?.date) return;
    const u = parseDateSortable(c.date);
    if (u.urut > bestUrut) {
      bestUrut = u.urut;
      bestDate = u.label.toUpperCase().replace(/\s+/g, '-');
    }
  });

  return {
    latestDate: bestDate,
    kseiLatestDate: kseiDate,
    prevDate: stats.prevDate || '—',
    issuerCount: stats.issuers || auditList.length || 0,
    investorCount: stats.investors || Object.keys(data.investorSummaries || {}).length || 0,
    edgeCount: (data.edges || []).length,
    changeCount: (data.changes || []).length,
    avgCoverage,
    avgResidual,
    avgHhi,
    highResidualAudits,
    chainRows,
  };
});

const navItems = [
  { id: 'shPane', icon: '◍', label: 'Pemegang Saham', group: 'detail' },
  { id: 'groupPane', icon: '◈', label: 'Grup Konglomerasi', group: 'global' },
  { id: 'smPane', icon: '✦', label: 'Smart Money', group: 'global' },
  { id: 'insPane', icon: '⚡', label: 'Insider Activity', group: 'global' },
  { id: 'ch1Pane', icon: '⇅', label: 'Perubahan 1%', group: 'global' },
  { id: 'ch5Pane', icon: '⇈', label: 'Perubahan 5%', group: 'global' },
  { id: 'lbrePane', icon: '▤', label: 'Radar Kepemilikan', group: 'global' },
];

function switchNavTab(tabId) {
  currentTab.value = tabId;
  nextTick(() => {
    if (tabId === 'shPane' && window.renderNetwork) {
      window.renderNetwork(true);
    }
  });
}

function openMobileNav() {
  previousBodyOverflow = document.body.style.overflow;
  isMobileNavOpen.value = true;
  document.body.style.overflow = 'hidden';
}

function closeMobileNav() {
  isMobileNavOpen.value = false;
  document.body.style.overflow = previousBodyOverflow;
}

function selectMobileNav(tabId) {
  switchNavTab(tabId);
  closeMobileNav();
}

function isMobileMenuActive() {
  return !['shPane', 'groupPane', 'smPane'].includes(currentTab.value);
}

function handleMobileNavKeydown(event) {
  if (event.key === 'Escape' && isMobileNavOpen.value) closeMobileNav();
}

function handleMobileNavBreakpoint() {
  if (mobileNavMediaQuery && !mobileNavMediaQuery.matches && isMobileNavOpen.value) {
    closeMobileNav();
  }
}

function handleNavigateIssuer(payload) {
  switchNavTab('shPane');
  if (payload && typeof payload === 'object' && payload.subTab) {
    nextTick(() => {
      if (shPaneRef.value && typeof shPaneRef.value.switchSubTab === 'function') {
        shPaneRef.value.switchSubTab(payload.subTab);
      }
    });
  }
}

function handleReset() {
  searchQuery.value = '';
  searchFocused.value = false;
  const ents = rawOwnershipData.value?.entities || {};
  const defKey = ents['E:AADI'] ? 'E:AADI' : (ents['E:BREN'] ? 'E:BREN' : (rawOwnershipData.value?.stats?.defaultKey || 'E:BRPT'));
  setSelected(defKey);
  switchNavTab('shPane');
}

/* Dibuka dari nama pemegang di Profil Terminal. Kalau namanya tidak ketemu atau meragukan, yang dibuka daftar pemegang emiten itu. */
function bukaDariAlamat() {
  const { nama, emiten } = bacaAlamat(window.location.search);
  const kunci = nama && kunciPemegang(rawOwnershipData.value || {}, nama, emiten);
  if (kunci?.startsWith('E:')) {
    selectSearchSuggestion({ kind: 'issuer', key: kunci, ticker: kunci.slice(2) });
  } else if (kunci) {
    selectSearchSuggestion({ kind: 'investor', key: kunci, title: entities.value[kunci]?.label || nama });
  } else if (emiten && entities.value[`E:${emiten}`]) {
    selectSearchSuggestion({ kind: 'issuer', key: `E:${emiten}`, ticker: emiten });
    handleNavigateIssuer({ subTab: 'sh' });
  }
}

watch(dataLoaded, (isLoaded) => {
  if (isLoaded) {
    loadProgress.value = 100;
    if (progressInterval) clearInterval(progressInterval);
    nextTick(observeOwnershipMasonry);
    nextTick(bukaDariAlamat);
  }
});

watch(currentTab, () => nextTick(scheduleOwnershipMasonry));

onMounted(() => {
  mobileNavMediaQuery = window.matchMedia('(max-width: 767px)');
  if (typeof mobileNavMediaQuery.addEventListener === 'function') {
    mobileNavMediaQuery.addEventListener('change', handleMobileNavBreakpoint);
  } else {
    mobileNavMediaQuery.addListener(handleMobileNavBreakpoint);
  }
  window.addEventListener('keydown', handleMobileNavKeydown);

  if (dataLoaded.value) {
    nextTick(observeOwnershipMasonry);
    nextTick(bukaDariAlamat);
  }
  loadOwnershipData(props.dataUrl, props.historyUrl, false, props.lbreUrl, props.eodUrl, props.kongloUrl);

  progressInterval = setInterval(() => {
    if (loadProgress.value < 90) {
      loadProgress.value += Math.min(15, (90 - loadProgress.value) * 0.35);
    }
  }, 150);

  const V2_CSS_VER = 'v=20261218theme';
  const existingV2Css = document.getElementById('ownership-v2-css');
  if (existingV2Css && !existingV2Css.href.includes(V2_CSS_VER)) {
    existingV2Css.remove();
  }
  if (!document.getElementById('ownership-v2-css')) {
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = `/css/ownership-v2.css?${V2_CSS_VER}`;
    link.id = 'ownership-v2-css';
    document.head.appendChild(link);
  }

  const LBRE_CSS_VER = 'v=20261218theme';
  const existingLbreCss = document.getElementById('lbre-radar-css');
  if (existingLbreCss && !existingLbreCss.href.includes(LBRE_CSS_VER)) {
    existingLbreCss.remove();
  }
  if (!document.getElementById('lbre-radar-css')) {
    const lbreLink = document.createElement('link');
    lbreLink.rel = 'stylesheet';
    lbreLink.href = `/css/lbre-radar.css?${LBRE_CSS_VER}`;
    lbreLink.id = 'lbre-radar-css';
    document.head.appendChild(lbreLink);
  }

  const existingLbreScript = document.getElementById('lbre-radar-engine-js');
  if (existingLbreScript && !existingLbreScript.src.includes('v=20261126b')) {
    existingLbreScript.remove();
  }
  if (!document.getElementById('lbre-radar-engine-js')) {
    const lbreScript = document.createElement('script');
    lbreScript.src = '/js/lbre-radar-engine.js?v=20261126b';
    lbreScript.id = 'lbre-radar-engine-js';
    lbreScript.onload = () => {
      if (window.LBRE && typeof window.setLbreData === 'function') {
        window.setLbreData(window.LBRE);
      }
    };
    document.body.appendChild(lbreScript);
  }
});

onUnmounted(() => {
  if (progressInterval) clearInterval(progressInterval);
  if (isMobileNavOpen.value) document.body.style.overflow = previousBodyOverflow;
  if (mobileNavMediaQuery) {
    if (typeof mobileNavMediaQuery.removeEventListener === 'function') {
      mobileNavMediaQuery.removeEventListener('change', handleMobileNavBreakpoint);
    } else {
      mobileNavMediaQuery.removeListener(handleMobileNavBreakpoint);
    }
  }
  window.removeEventListener('keydown', handleMobileNavKeydown);
  if (masonryFrame) window.cancelAnimationFrame(masonryFrame);
  masonryResizeObserver?.disconnect();
  masonryMutationObserver?.disconnect();
  if (masonryMediaQuery) {
    if (typeof masonryMediaQuery.removeEventListener === 'function') {
      masonryMediaQuery.removeEventListener('change', scheduleOwnershipMasonry);
    } else {
      masonryMediaQuery.removeListener(scheduleOwnershipMasonry);
    }
  }
  window.removeEventListener('resize', scheduleOwnershipMasonry);
  const link = document.getElementById('ownership-v2-css');
  if (link) document.head.removeChild(link);
  const lbreLink = document.getElementById('lbre-radar-css');
  if (lbreLink) document.head.removeChild(lbreLink);
  const lbreScript = document.getElementById('lbre-radar-engine-js');
  if (lbreScript) document.body.removeChild(lbreScript);
});
</script>

<template>
  <Head title="Ownership Intelligence" />
  <Head>
    <meta
      name="description"
      content="Pemetaan kepemilikan lintas emiten: pemegang saham, grup konglomerasi, insider activity, serta intelijen pergeseran 1% dan 5% KSEI."
    />
    <meta property="og:title" content="Avenir Ownership Intelligence" />
    <meta
      property="og:description"
      content="Pemetaan kepemilikan lintas emiten: pemegang saham, grup konglomerasi, insider activity, serta intelijen pergeseran 1% dan 5% KSEI."
    />
    <meta property="og:type" content="website" />
  </Head>

  <component :is="bare ? 'div' : AppLayout">
    <AppLoader
      :show="!dataLoaded"
      title="Memuat Ownership Intelligence..."
      subtitle="Menghubungkan visualisasi jaringan kepemilikan KSEI & pemetaan grup"
      :progress="loadProgress"
      :error="loadError"
      @retry="loadOwnershipData(props.dataUrl || '/desk-brief/ownership-intelligence/data', props.historyUrl, true, props.lbreUrl, props.eodUrl, props.kongloUrl)"
    />

    <div
      v-if="dataEmpty"
      class="oi-empty-state"
      role="status"
    >
      <h3>Data sedang diproses</h3>
      <p class="oi-empty-state__message">
        Sistem sedang membangun jaringan kepemilikan dari file Excel yang baru diunggah.
      </p>
      <p class="oi-empty-state__hint">
        Silakan refresh halaman dalam beberapa menit. Pastikan <code>php artisan queue:work</code> berjalan di server.
      </p>
    </div>

    <div v-else-if="dataLoaded" class="oi-root">
      <div class="oi-shell">
        <!-- Navigasi samping beralih menjadi tab horizontal pada layar tablet. -->
        <aside class="oi-rail">
          <nav class="subnav nav-oi" aria-label="Menu Ownership Intelligence">
            <div class="grp">Analisis Emiten</div>
            <button
              v-for="item in navItems.filter((n) => n.group === 'detail')"
              :key="item.id"
              type="button"
              class="oi-nav-btn"
              :class="{ active: currentTab === item.id }"
              :aria-pressed="currentTab === item.id"
              @click="switchNavTab(item.id)"
            >
              <span class="ic">{{ item.icon }}</span>
              <span>{{ item.label }}</span>
            </button>

            <div class="sep"></div>
            <div class="grp">Intelijen Bursa</div>
            <button
              v-for="item in navItems.filter((n) => n.group === 'global')"
              :key="item.id"
              type="button"
              class="oi-nav-btn"
              :class="{ active: currentTab === item.id }"
              :aria-pressed="currentTab === item.id"
              @click="switchNavTab(item.id)"
            >
              <span class="ic">{{ item.icon }}</span>
              <span>{{ item.label }}</span>
            </button>
          </nav>
        </aside>

        <!-- Konten Utama -->
        <div class="oi-content">
          <!-- Page Header (Hanya di Tab Pemegang Saham) -->
          <div v-show="currentTab === 'shPane'" class="phead">
            <div>
              <div class="crumb">Desk Brief › <b>Ownership Intelligence</b></div>
              <div class="ptitle">Ownership Intelligence</div>
            </div>
            <div class="right">
              <div class="lastupd">Latest source: <b id="sideDate">{{ sumberSummary.latestDate }}</b></div>
              <div class="pbtns">
                <form @submit.prevent="executeSearch" style="display: flex; align-items: center; gap: 8px;">
                  <div class="oi-search-inline" style="position: relative;">
                    <span style="color: var(--muted); font-size: 12px;">⌕</span>
                    <input
                      id="globalSearch"
                      ref="searchInputRef"
                      v-model="searchQuery"
                      data-vue-managed="1"
                      type="search"
                      enterkeyhint="search"
                      placeholder="Cari emiten, investor, grup…"
                      autocomplete="off"
                      @focus="handleSearchFocus"
                      @blur="handleSearchBlur"
                      @keydown.enter.prevent="executeSearch"
                    />
                    <div
                      v-if="searchFocused && searchSuggestions.length > 0"
                      class="oi-search-dropdown"
                      style="position: absolute; top: calc(100% + 4px); left: 0; right: 0; min-width: min(320px, 90vw); max-height: 310px; overflow-y: auto; background: var(--card); border: 1px solid var(--line2); box-shadow: 0 10px 28px rgba(0,0,0,0.28); z-index: 80;"
                    >
                      <button
                        v-for="item in searchSuggestions"
                        :key="item.key"
                        type="button"
                        style="display: flex; align-items: center; justify-content: space-between; gap: 10px; width: 100%; padding: 8px 11px; background: transparent; border: 0; border-bottom: 1px solid var(--line); color: var(--ink); text-align: left; cursor: pointer;"
                        @pointerdown.prevent="selectSearchSuggestion(item)"
                        @mousedown.prevent="selectSearchSuggestion(item)"
                        @click="selectSearchSuggestion(item)"
                      >
                        <span style="display: flex; align-items: center; gap: 8px; min-width: 0; flex: 1;">
                          <img
                            v-if="item.logo"
                            :src="item.logo"
                            alt=""
                            style="width: 18px; height: 18px; border-radius: 50%; object-fit: contain; flex-shrink: 0; background: var(--card2);"
                          />
                          <span style="min-width: 0; display: flex; flex-direction: column;">
                            <b style="font-size: 12px; color: var(--ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ item.title }}</b>
                            <span style="font-size: 10.5px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ item.subtitle }}</span>
                          </span>
                        </span>
                        <span
                          style="font-size: 9.5px; font-weight: 700; text-transform: uppercase; padding: 2px 6px; border: 1px solid var(--line2); color: var(--green); background: var(--greensoft); flex-shrink: 0;"
                        >{{ item.badge }}</span>
                      </button>
                    </div>
                  </div>
                  <button type="submit" class="btn" id="goSearch" data-vue-managed="1">Cari</button>
                </form>
                <button type="button" class="btn" id="exportCsv" @click="handleExportCsv">Export Changes</button>
                <button type="button" class="btn" id="btnSumber" @click="showSumberModal = true">Sumber IDX</button>
                <button type="button" class="btn green" id="resetBtn" @click="handleReset">Reset</button>
              </div>
            </div>
          </div>

          <!-- Selector Panel (Hanya di Tab Pemegang Saham) -->
          <SelectorPanel v-show="currentTab === 'shPane'" />

          <!-- Area Konten Tab Aktif -->
          <div class="oi-main">
            <div class="oi-pane-body">
              <div v-show="currentTab === 'shPane'">
                <PemegangSahamPane ref="shPaneRef" />
              </div>
              <div v-if="currentTab === 'groupPane'">
                <GroupPaneV2 ref="groupPaneRef" @navigate-issuer="handleNavigateIssuer" />
              </div>
              <div v-if="currentTab === 'smPane'">
                <SmartMoneyPane @navigate-issuer="handleNavigateIssuer" />
              </div>
              <div v-if="currentTab === 'insPane'">
                <InsiderPaneV2 @navigate-issuer="handleNavigateIssuer" />
              </div>
              <div class="p-4" v-if="currentTab === 'ch1Pane'">
                <Perubahan1PctPane />
              </div>
              <div v-if="currentTab === 'ch5Pane'">
                <Perubahan5PctPane />
              </div>
              <div class="p-4" v-if="currentTab === 'lbrePane'">
                <RadarKepemilikanGlobal @navigate-issuer="handleNavigateIssuer" />
              </div>
            </div>

            <div class="oi-footerNote">
              Source: KSEI/BEI ownership disclosure data. Avenir calculations are analytical proxies and should be verified against issuer filings and official free-float data before investment use.
            </div>
          </div>
        </div>
      </div>

      <nav class="oi-mobile-bottom-nav" aria-label="Navigasi Ownership Intelligence">
        <button
          v-for="item in navItems.filter((navItem) => ['shPane', 'groupPane', 'smPane'].includes(navItem.id))"
          :key="item.id"
          type="button"
          class="oi-mobile-nav-item"
          :class="{ 'is-active': currentTab === item.id }"
          :aria-pressed="currentTab === item.id"
          @click="selectMobileNav(item.id)"
        >
          <span class="oi-mobile-nav-icon" aria-hidden="true">{{ item.icon }}</span>
          <span class="oi-mobile-nav-label">{{ item.id === 'shPane' ? 'Pemegang' : item.id === 'groupPane' ? 'Grup' : 'Smart Money' }}</span>
        </button>
        <button
          type="button"
          class="oi-mobile-nav-item"
          :class="{ 'is-active': isMobileMenuActive() }"
          :aria-expanded="isMobileNavOpen"
          aria-controls="oi-mobile-nav-sheet"
          @click="openMobileNav"
        >
          <svg class="oi-mobile-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16" />
          </svg>
          <span class="oi-mobile-nav-label">Menu</span>
        </button>
      </nav>

      <div
        v-if="isMobileNavOpen"
        class="oi-mobile-nav-overlay"
        @click.self="closeMobileNav"
      >
        <section
          id="oi-mobile-nav-sheet"
          class="oi-mobile-nav-sheet"
          role="dialog"
          aria-modal="true"
          aria-labelledby="oi-mobile-nav-title"
        >
          <div class="oi-mobile-nav-handle" aria-hidden="true"></div>
          <header class="oi-mobile-nav-header">
            <h2 id="oi-mobile-nav-title">Panel Ownership</h2>
            <button type="button" class="oi-mobile-nav-close" aria-label="Tutup menu" @click="closeMobileNav">
              <span aria-hidden="true">×</span>
            </button>
          </header>
          <div class="oi-mobile-nav-content">
            <section
              v-for="group in [
                { id: 'detail', label: 'Analisis Emiten' },
                { id: 'global', label: 'Intelijen Bursa' },
              ]"
              :key="group.id"
              class="oi-mobile-nav-group"
            >
              <h3>{{ group.label }}</h3>
              <div class="oi-mobile-nav-grid">
                <button
                  v-for="item in navItems.filter((navItem) => navItem.group === group.id)"
                  :key="item.id"
                  type="button"
                  class="oi-mobile-nav-option"
                  :class="{ 'is-active': currentTab === item.id }"
                  :aria-pressed="currentTab === item.id"
                  @click="selectMobileNav(item.id)"
                >
                  <span aria-hidden="true">{{ item.icon }}</span>
                  <span>{{ item.label }}</span>
                </button>
              </div>
            </section>
          </div>
        </section>
      </div>

      <!-- Modal Sumber Dokumen IDX (PRD v8.0: #btnSumber -> modalSumber) -->
      <OwnershipDetailModal
        :open="showSumberModal"
        title="Sumber dokumen IDX"
        :badge="`Latest ${sumberSummary.latestDate}`"
        badge-class="t-NEW"
        @close="showSumberModal = false"
      >
        <div class="ovModalGrid">
          <div class="ovModalBox">
            <div class="k">Total Emiten</div>
            <div class="v num">{{ fmtNum(sumberSummary.issuerCount) }}</div>
          </div>
          <div class="ovModalBox">
            <div class="k">Pemegang Saham</div>
            <div class="v num">{{ fmtNum(sumberSummary.investorCount) }}</div>
          </div>
          <div class="ovModalBox">
            <div class="k">Relasi Kepemilikan</div>
            <div class="v num">{{ fmtNum(sumberSummary.edgeCount) }}</div>
          </div>
          <div class="ovModalBox">
            <div class="k">Aktivitas Perubahan</div>
            <div class="v num" :style="{ color: OI_COLORS.amber }">{{ fmtNum(sumberSummary.changeCount) }}</div>
          </div>
        </div>

        <div class="ovModalSec">
          <h4>Ringkasan Dokumen</h4>
          <div class="tableWrap">
            <table class="tbl">
              <thead>
                <tr>
                  <th>Sumber Data</th>
                  <th>Cakupan</th>
                  <th>Peran di Terminal</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td><b>KSEI 1%</b></td>
                  <td>Snapshot bulanan investor ≥ 1%</td>
                  <td>Baseline Perubahan 1% &amp; Pemegang Saham ({{ sumberSummary.prevDate }} → {{ sumberSummary.latestDate }})</td>
                </tr>
                <tr>
                  <td><b>KSEI 5%</b></td>
                  <td>Posisi harian ≥ 5% / rekening efek</td>
                  <td>Baseline Perubahan 5% &amp; Insider Activity</td>
                </tr>
                <tr>
                  <td><b>Investor Type &amp; Class</b></td>
                  <td>Tipe &amp; klasifikasi investor</td>
                  <td>Rotasi kelas investor pada Perubahan 1% &amp; tab Institusi</td>
                </tr>
                <tr>
                  <td><b>Kepemilikan IDX</b></td>
                  <td>Keterbukaan transaksi terlapor (PDF)</td>
                  <td>Dibedakan eksplisit dari perubahan saldo KSEI</td>
                </tr>
                <tr>
                  <td><b>Master Groups</b></td>
                  <td>Master Konglomerasi Avenir</td>
                  <td>Afiliasi grup, emiten jangkar, dan tingkat bukti (Tier A–E)</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="ovModalSec">
          <h4>Integritas Data</h4>
          <div class="ovModalGrid">
            <div class="ovModalBox">
              <div class="k">Rata-rata Cakupan Disklosur</div>
              <div class="v num" :style="{ color: OI_COLORS.green }">{{ fmtPct(sumberSummary.avgCoverage) }}</div>
            </div>
            <div class="ovModalBox">
              <div class="k">Rata-rata Residual Proxy</div>
              <div class="v num" :style="{ color: OI_COLORS.amber }">{{ fmtPct(sumberSummary.avgResidual) }}</div>
            </div>
            <div class="ovModalBox">
              <div class="k">Rata-rata HHI Konsentrasi</div>
              <div class="v num">{{ fmtNum(Math.round(sumberSummary.avgHhi)) }}</div>
            </div>
          </div>
        </div>

        <div v-if="sumberSummary.highResidualAudits.length" class="ovModalSec">
          <h4>Temuan Audit (Residual Terbesar)</h4>
          <div class="tableWrap">
            <table class="tbl">
              <thead>
                <tr>
                  <th>Emiten</th>
                  <th style="text-align: right;">Cakupan</th>
                  <th style="text-align: right;">Residual</th>
                  <th style="text-align: right;">HHI</th>
                  <th>Kontrol</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="a in sumberSummary.highResidualAudits" :key="a.ticker">
                  <td><b>{{ a.ticker }}</b></td>
                  <td class="num" style="text-align: right;">{{ fmtPct(a.coverage) }}</td>
                  <td class="num" style="text-align: right;" :style="{ color: a.residual >= 25 ? OI_COLORS.red : OI_COLORS.amber }">{{ fmtPct(a.residual) }}</td>
                  <td class="num" style="text-align: right;">{{ fmtNum(Math.round(a.hhi)) }}</td>
                  <td>{{ a.controlLabel }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-if="sumberSummary.chainRows.length" class="ovModalSec">
          <h4>Chain of Control (Master Grup &amp; UBO)</h4>
          <div class="tableWrap">
            <table class="tbl">
              <thead>
                <tr>
                  <th>Grup</th>
                  <th>Tier</th>
                  <th>Jangkar</th>
                  <th style="text-align: right;">Emiten</th>
                  <th>Sumber &amp; Rantai Kendali</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="c in sumberSummary.chainRows" :key="c.id">
                  <td><b>{{ c.label }}</b></td>
                  <td><span class="ovTag t-NEW">{{ c.tier }}</span></td>
                  <td><b>{{ c.jangkar }}</b></td>
                  <td class="num" style="text-align: right;">{{ c.emitenCount }}</td>
                  <td style="font-size: 11px; color: var(--muted);">{{ c.sumberUbo }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </OwnershipDetailModal>
    </div>
  </component>
</template>
