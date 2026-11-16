<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import Swal from 'sweetalert2';

const isTabLoading = ref(true);

let bootListener = null;
let switchListener = null;
let switchedListener = null;
let finLoadingListener = null;
let finLoadedListener = null;
let fbodyObserver = null;

function checkFbodyReady() {
  const fbody = document.getElementById('fbody');
  if (fbody && fbody.children && fbody.children.length > 0 && fbody.textContent.trim().length > 20) {
    isTabLoading.value = false;
  }
}

onMounted(() => {
  // Check if fbody is already populated
  checkFbodyReady();

  bootListener = () => {
    checkFbodyReady();
    setTimeout(checkFbodyReady, 200);
  };
  switchListener = (e) => {
    const view = e.detail?.view || '';
    if (!view || view === 'financial') {
      const fbody = document.getElementById('fbody');
      if (!fbody || !fbody.children || fbody.children.length === 0) {
        isTabLoading.value = true;
      } else {
        isTabLoading.value = false;
      }
    }
  };
  switchedListener = (e) => {
    const view = e.detail?.view || '';
    if (!view || view === 'financial') {
      checkFbodyReady();
      setTimeout(checkFbodyReady, 150);
    }
  };
  finLoadingListener = () => {
    isTabLoading.value = true;
  };
  finLoadedListener = () => {
    checkFbodyReady();
    setTimeout(() => { isTabLoading.value = false; }, 150);
  };

  window.addEventListener('terminal-booted', bootListener);
  window.addEventListener('terminal-tab-switching', switchListener);
  window.addEventListener('terminal-tab-switched', switchedListener);
  window.addEventListener('emiten-financials-loading', finLoadingListener);
  window.addEventListener('emiten-financials-loaded', finLoadedListener);

  // MutationObserver on #fbody so as soon as engine populates fundamental cards, loader turns off
  const fbody = document.getElementById('fbody');
  if (fbody) {
    fbodyObserver = new MutationObserver(() => {
      checkFbodyReady();
    });
    fbodyObserver.observe(fbody, { childList: true, subtree: true });
  }

  // Safety fallback timeout
  setTimeout(() => {
    isTabLoading.value = false;
  }, 2500);
});

onUnmounted(() => {
  if (bootListener) window.removeEventListener('terminal-booted', bootListener);
  if (switchListener) window.removeEventListener('terminal-tab-switching', switchListener);
  if (switchedListener) window.removeEventListener('terminal-tab-switched', switchedListener);
  if (finLoadingListener) window.removeEventListener('emiten-financials-loading', finLoadingListener);
  if (finLoadedListener) window.removeEventListener('emiten-financials-loaded', finLoadedListener);
  if (fbodyObserver) fbodyObserver.disconnect();
});

function scrollCard(targetId, direction) {
  const table = document.getElementById(targetId);
  if (!table) return;
  const wrapper = table.closest('.table-scroll-wrapper, .qt-scroll') || table.parentElement;
  if (wrapper) {
    const distance = direction === 'left' ? -240 : 240;
    wrapper.scrollBy({ left: distance, behavior: 'smooth' });
  }
}

function shiftFinChart(chartId, direction) {
  if (typeof window !== 'undefined' && typeof window.shiftTerminalChart === 'function') {
    window.shiftTerminalChart(chartId, direction);
  }
}

function getThemePalette() {
  const isLightTheme = document.documentElement.dataset.theme === 'light';

  if (isLightTheme) {
    return {
      popupBg: '#ffffff',
      text: '#0f172a',
      muted: '#475569',
      border: 'rgba(15, 23, 42, 0.12)',
      accent: '#0f766e',
      accentSoft: 'rgba(15, 118, 110, 0.12)'
    };
  }

  return {
    popupBg: '#0d111a',
    text: '#f8fafc',
    muted: '#cbd5e1',
    border: 'rgba(148, 163, 184, 0.28)',
    accent: '#10b981',
    accentSoft: 'rgba(16, 185, 129, 0.22)'
  };
}

function openCardInfo(title, content) {
  let cleanContent = content || '';
  if (typeof cleanContent === 'string') {
    cleanContent = cleanContent.replace(/\(undefined\)/g, '(Periode Terbaru)').replace(/undefined/g, 'terbaru');
  }

  const palette = getThemePalette();

  Swal.fire({
    title: title || 'Penjelasan Analisis',
    html: `<div style="text-align:left; font-size:13px; line-height:1.7; color:${palette.muted};">${cleanContent}</div>`,
    background: palette.popupBg,
    color: palette.text,
    confirmButtonColor: palette.accent,
    confirmButtonText: 'Tutup',
    customClass: {
      popup: 'border shadow-2xl rounded-xl text-left'
    },
    didOpen: () => {
      const popup = document.querySelector('.swal2-popup');
      if (popup) {
        popup.style.borderColor = palette.border;
      }
    }
  });
}

function showFullSummaryModal() {
  const el = document.getElementById('faSummary');
  let content = el ? el.innerHTML : 'Data analisis fundamental sedang dimuat...';
  if (!content || content.trim() === '') {
    content = '<p>Data analisis fundamental sedang disiapkan dari laporan keuangan IDX.</p>';
  }
  openCardInfo('Ringkasan Analisis Fundamental', content);
}
</script>

<template>
  <div class="tab-fundamental-theme view relative min-h-[400px]" id="v-financial">
    <div class="!grid grid-cols-1 lg:grid-cols-3 gap-4">
      <!-- Fundamental Tab Skeleton Loader (Document Ready & Tab Load Overlay) -->
      <Transition name="fade">
        <div v-if="isTabLoading" class="fa-loader-wrapper absolute inset-0 z-30 p-5 space-y-5 rounded-none backdrop-blur-lg shadow-2xl overflow-hidden min-h-[500px]">
          <!-- Top Banner Skeleton -->
          <div class="fa-loader-panel p-6 rounded-none animate-pulse space-y-4">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-3">
                <div class="h-7 w-7 rounded-none fa-loader-bar"></div>
                <div class="h-6 w-60 fa-loader-soft rounded-none"></div>
              </div>
              <div class="h-5 w-28 fa-loader-soft rounded-none"></div>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 pt-2">
              <div class="fa-loader-stat h-20 rounded-none p-3 flex flex-col justify-between">
                <div class="h-3 w-16 fa-loader-soft rounded-none"></div>
                <div class="h-6 w-24 fa-loader-bar rounded-none"></div>
              </div>
              <div class="fa-loader-stat h-20 rounded-none p-3 flex flex-col justify-between">
                <div class="h-3 w-16 fa-loader-soft rounded-none"></div>
                <div class="h-6 w-24 fa-loader-bar rounded-none"></div>
              </div>
              <div class="fa-loader-stat h-20 rounded-none p-3 flex flex-col justify-between">
                <div class="h-3 w-16 fa-loader-soft rounded-none"></div>
                <div class="h-6 w-24 fa-loader-bar rounded-none"></div>
              </div>
              <div class="fa-loader-stat h-20 rounded-none p-3 flex flex-col justify-between">
                <div class="h-3 w-16 fa-loader-soft rounded-none"></div>
                <div class="h-6 w-24 fa-loader-bar rounded-none"></div>
              </div>
            </div>
          </div>
          <!-- Cards Grid Skeleton -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="fa-loader-card h-64 rounded-none p-5 animate-pulse flex flex-col justify-between">
              <div class="flex items-center justify-between">
                <div class="h-5 w-44 fa-loader-soft rounded-none"></div>
                <div class="h-4 w-20 fa-loader-soft rounded-none"></div>
              </div>
              <div class="fa-loader-soft h-44 rounded-none flex items-center justify-center border border-transparent">
                <div class="flex items-center gap-2">
                  <svg class="animate-spin w-4 h-4 fa-loader-spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                  </svg>
                  <span class="text-xs font-mono fa-loader-copy">Menyiapkan Income Statement...</span>
                </div>
              </div>
            </div>
            <div class="fa-loader-card h-64 rounded-none p-5 animate-pulse flex flex-col justify-between">
              <div class="flex items-center justify-between">
                <div class="h-5 w-44 fa-loader-soft rounded-none"></div>
                <div class="h-4 w-20 fa-loader-soft rounded-none"></div>
              </div>
              <div class="fa-loader-soft h-44 rounded-none flex items-center justify-center border border-transparent">
                <div class="flex items-center gap-2">
                  <svg class="animate-spin w-4 h-4 fa-loader-spinner" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                  </svg>
                  <span class="text-xs font-mono fa-loader-copy">Menyiapkan Balance Sheet...</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </Transition>

      <div id="fbody" :class="{ 'hidden': isTabLoading }" class="lg:col-span-3"></div>

        <!-- Ringkasan Fundamental -->
        <div class="card lg:col-span-3">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Ringkasan Fundamental</div>
              <div class="h">pembacaan angka kuartalan</div>
            </div>
            <button @click="showFullSummaryModal" class="theme-accent-button px-3 py-1 text-xs font-semibold rounded border transition">
              📄 Pop-up Rincian Analisis
            </button>
          </div>
          <div id="faSummary" class="fa-summary-text text-xs leading-relaxed max-h-36 overflow-y-auto"></div>
        </div>
        
      <!-- ROW 1: Income Statement & Balance Sheet -->
        <!-- Income Statement -->
        <div class="card">
        <div class="h-[160px]">
          <div class="chd">
            <div class="chd-left">
              <div class="t">
                Income Statement
                <button class="info-btn" @click="openCardInfo('Income Statement', 'Laporan Laba Rugi kuartalan berbasis Miliar IDR langsung dari rilis publikasi resmi IDX.')" data-tooltip="Laporan Laba Rugi kuartalan berbasis Miliar IDR langsung dari rilis publikasi resmi IDX." aria-label="Laporan Laba Rugi kuartalan berbasis Miliar IDR langsung dari rilis publikasi resmi IDX.">ⓘ</button>
              </div>
              <div class="h">kuartalan &middot; miliar IDR &middot; sumber IDX</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" @click="shiftFinChart('isChart', 'left')" class="card-arrow-btn" title="Geser Kuartal Sebelumnya" aria-label="Geser Kiri">‹</button>
              <button type="button" @click="shiftFinChart('isChart', 'right')" class="card-arrow-btn" title="Geser Kuartal Berikutnya" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-2 mb-3 max-w-full overflow-x-auto">
            <span class="ch-grp ft-tabs" id="isTabs"><button data-m="rev_q" class="on">Revenue</button><button data-m="gp_q">Gross Profit</button><button data-m="ni_q">Net Profit</button><button data-m="ebitda_q">EBITDA</button></span>
            <span class="ch-grp ft-tabs" id="isBasis"><button data-b="ttm">TTM</button><button data-b="q" class="on">Per kuartal</button></span>
            <div class="ft-head" id="isHead"></div>
          </div>
        </div>  
          <div class="rsk-cw h-[280px]"><canvas id="isChart"></canvas></div>
          <div class="srcline" id="isNote"></div>
        </div>

        <!-- Balance Sheet -->
        <div class="card">
          <div class="h-[160px]">
            <div class="chd">
              <div class="chd-left">
                <div class="t">
                  Balance Sheet
                  <button class="info-btn" @click="openCardInfo('Balance Sheet', 'Grafik perkembangan Aset, Liabilitas, Ekuitas, dan Rasio Utang terhadap Ekuitas (D/E) per kuartal.')" data-tooltip="Grafik perkembangan Aset, Liabilitas, Ekuitas, dan Rasio Utang terhadap Ekuitas (D/E) per kuartal." aria-label="Grafik perkembangan Aset, Liabilitas, Ekuitas, dan Rasio Utang terhadap Ekuitas (D/E) per kuartal.">ⓘ</button>
                </div>
                <div class="h">kuartalan &middot; miliar IDR &middot; sumber IDX</div>
              </div>
              <div class="chd-scroll-arrows">
                <button type="button" @click="shiftFinChart('bsChart', 'left')" class="card-arrow-btn" title="Geser Kuartal Sebelumnya" aria-label="Geser Kiri">‹</button>
                <button type="button" @click="shiftFinChart('bsChart', 'right')" class="card-arrow-btn" title="Geser Kuartal Berikutnya" aria-label="Geser Kanan">›</button>
              </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 mb-3 max-w-full overflow-x-auto">
              <span class="ch-grp ft-tabs" id="bsTabs"><button data-m="comp" class="on">Aset vs Liabilitas</button><button data-m="eq">Ekuitas</button><button data-m="der">Rasio D/E</button></span>
            </div>
            <div class="ft-head" id="bsHead"></div>
          </div>
          <div class="rsk-cw h-[280px]"><canvas id="bsChart"></canvas></div>
          <div class="srcline" id="bsNote"></div>
        </div>

      <!-- ROW 2: Cash Flow & Financial Indicators -->

      <!-- Financial Indicators -->
      <div class="card">
        <div class="h-[160px]">
          <div class="chd">
            <div class="chd-left">
              <div class="t">
                Financial Indicators
                <button class="info-btn" @click="openCardInfo('Financial Indicators', 'Metrik utama kinerja keuangan emiten meliputi EPS, ROE, ROA, Net Margin, P/E, dan P/BV berbasis TTM.')" data-tooltip="Metrik utama kinerja keuangan emiten meliputi EPS, ROE, ROA, Net Margin, P/E, dan P/BV berbasis TTM." aria-label="Metrik utama kinerja keuangan emiten meliputi EPS, ROE, ROA, Net Margin, P/E, dan P/BV berbasis TTM.">ⓘ</button>
              </div>
              <div class="h">basis TTM &middot; sumber IDX</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" @click="shiftFinChart('ftChart', 'left')" class="card-arrow-btn" title="Geser Kuartal Sebelumnya" aria-label="Geser Kiri">‹</button>
              <button type="button" @click="shiftFinChart('ftChart', 'right')" class="card-arrow-btn" title="Geser Kuartal Berikutnya" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-2 mb-3 max-w-full overflow-x-auto">
            <span class="ch-grp ft-tabs" id="ftTabs"><button data-m="eps" class="on">EPS</button><button data-m="roe">ROE</button><button data-m="roa">ROA</button><button data-m="npm_ttm">Net Margin</button><button data-m="pe">P/E</button><button data-m="pbv">P/BV</button></span>
          </div>
          <div class="ft-head" id="ftHead"></div>
        </div>
        <div class="rsk-cw h-[280px]"><canvas id="ftChart"></canvas></div>
        <div class="srcline" id="ftNote"></div>
      </div>
      <!-- Pasar, Sektor & Sub-Sektor -->
      <div class="card lg:col-span-2">
        <div class="chd">
          <div class="chd-left">
            <div class="t">
              Pasar, Sektor &amp; Sub-Sektor
              <button class="info-btn" @click="openCardInfo('Pasar, Sektor & Sub-Sektor', 'Perbandingan rasio agregat emiten terhadap rata-rata industri dan pasar secara keseluruhan.')" data-tooltip="Perbandingan rasio agregat emiten terhadap rata-rata industri dan pasar secara keseluruhan." aria-label="Perbandingan rasio agregat emiten terhadap rata-rata industri dan pasar secara keseluruhan.">ⓘ</button>
            </div>
            <div class="h">rasio agregat IDX &middot; kuartalan</div>
          </div>
          <div class="chd-scroll-arrows">
            <button type="button" @click="shiftFinChart('ixChart', 'left')" class="card-arrow-btn" title="Geser Kuartal Sebelumnya" aria-label="Geser Kiri">‹</button>
            <button type="button" @click="shiftFinChart('ixChart', 'right')" class="card-arrow-btn" title="Geser Kuartal Berikutnya" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 mb-3 max-w-full overflow-x-auto">
          <span class="ch-grp ft-tabs" id="ixTabs"><button data-m="pe" class="on">P/E</button><button data-m="pbv">P/BV</button><button data-m="der">D/E</button><button data-m="eps">EPS</button><button data-m="bv">Book Value</button></span>
        </div>
        <div class="ft-head" id="ixHead"></div>
        <div class="rsk-cw h-[300px]"><canvas id="ixChart"></canvas></div>
        <div class="srcline" id="ixNote"></div>
      </div>
      
      <!-- Cash Flow -->
      <div class="card lg:col-span-1">
        <div class="chd">
          <div class="chd-left">
            <div class="t">
              Cash Flow
              <button class="info-btn" @click="openCardInfo('Cash Flow', 'Rincian Arus Kas Operasi (CFO), Investasi (CFI), Pendanaan (CFF), serta Free Cash Flow (FCF).')" data-tooltip="Rincian Arus Kas Operasi (CFO), Investasi (CFI), Pendanaan (CFF), serta Free Cash Flow (FCF)." aria-label="Rincian Arus Kas Operasi (CFO), Investasi (CFI), Pendanaan (CFF), serta Free Cash Flow (FCF).">ⓘ</button>
            </div>
            <div class="h">kuartalan &middot; miliar IDR &middot; sumber IDX</div>
          </div>
          <div class="chd-scroll-arrows">
            <button type="button" @click="shiftFinChart('cfChart', 'left')" class="card-arrow-btn" title="Geser Kuartal Sebelumnya" aria-label="Geser Kiri">‹</button>
            <button type="button" @click="shiftFinChart('cfChart', 'right')" class="card-arrow-btn" title="Geser Kuartal Berikutnya" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 mb-3 max-w-full overflow-x-auto">
          <span class="ch-grp ft-tabs" id="cfTabs"><button data-m="all" class="on">Operasi/Investasi/Pendanaan</button><button data-m="cfo">Arus Kas Operasi</button><button data-m="fcf">FCF</button></span>
          <span class="ch-grp ft-tabs" id="cfBasis"><button data-b="ttm">TTM</button><button data-b="q" class="on">Per kuartal</button></span>
          <div class="ft-head" id="cfHead"></div>
        </div>
        <div class="rsk-cw h-[300px]"><canvas id="cfChart"></canvas></div>
        <div class="srcline" id="cfNote"></div>
      </div>

      <!-- Valuasi & Nilai Intrinsik -->
      <div class="chd lg:col-span-3"><div class="t" style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:var(--text-dimmer)">Valuasi &amp; Nilai Intrinsik</div></div>
      <!-- <div id="vlWarn" class="lg:col-span-3"></div> -->
      <div id="vlBody" class="contents">
        
        <!-- Nilai Intrinsik -->
        <div class="card lg:col-span-1">
          <div class="chd">
            <div class="chd-left">
              <div class="t">
                Nilai Intrinsik
                <button class="info-btn" @click="openCardInfo('Nilai Intrinsik', 'Perkiraan nilai wajar emiten menggunakan metode Discounted Cash Flow (DCF), Relative Valuation, dan Dividend Discount Model (DDM).')" data-tooltip="Perkiraan nilai wajar emiten menggunakan metode Discounted Cash Flow (DCF), Relative Valuation, dan Dividend Discount Model (DDM)." aria-label="Perkiraan nilai wajar emiten menggunakan metode Discounted Cash Flow (DCF), Relative Valuation, dan Dividend Discount Model (DDM).">ⓘ</button>
              </div>
              <div class="h">perkiraan nilai wajar &middot; ubah asumsinya sendiri</div>
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-2 mb-3 max-w-full overflow-x-auto">
            <span class="ch-grp ft-tabs" id="ivTabs"><button data-m="dcf" class="on">Diskonto</button><button data-m="rel">Pembanding Industri</button><button data-m="ddm">Diskonto Dividen</button></span>
          </div>        
          <div style="overflow-x: auto; overflow-y: hidden;">
            <div id="ivBody"></div>
          </div>
          <div class="srcline" id="ivNote"></div>
        </div>

        <!-- Valuasi -->
        <div class="card lg:col-span-2">
          <div class="chd">
            <div class="chd-left">
              <div class="t">
                Valuasi
                <button class="info-btn" @click="openCardInfo('Valuasi', 'Posisi rasio harga saham (P/E, P/BV, P/S) dibandingkan dengan pita historis sendiri dan rata-rata industri.')" data-tooltip="Posisi rasio harga saham (P/E, P/BV, P/S) dibandingkan dengan pita historis sendiri dan rata-rata industri." aria-label="Posisi rasio harga saham (P/E, P/BV, P/S) dibandingkan dengan pita historis sendiri dan rata-rata industri.">ⓘ</button>
              </div>
              <div class="h">posisi terhadap riwayatnya sendiri &amp; industri</div>
            </div>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3 max-w-full">
            <span class="ch-grp ft-tabs" id="vlTabs"><button data-m="pe" class="on">P/E</button><button data-m="pb">P/BV</button><button data-m="ps">P/S</button></span>
            <span class="ch-grp ft-tabs" id="vlPeriodTabs"><button data-p="1y">1Y</button><button data-p="3y">3Y</button><button data-p="5y">5Y</button><button data-p="all" class="on">Semua</button></span>
          </div>
          <div class="vl-kpis" id="vlHead"></div>
          <div class="rsk-cw h300 scroll-wrapper" style="overflow-x: auto; overflow-y: hidden;">
            <div id="vlChartContainer" style="height: 100%; min-width: 100%;">
              <canvas id="vlChart"></canvas>
            </div>
          </div>
          <div class="srcline" id="vlNote"></div>
        </div>

        <div class="lg:col-span-3 grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- Distribusi & Laba vs Harga -->
        <div class="lg:col-span-3 grid grid-cols-1 md:grid-cols-2 gap-4">
          
          <!-- Distribusi Sektor -->
          <div class="card">
            <div class="chd">
              <div class="chd-left">
                <div class="t">
                  Distribusi Sektor
                  <button class="info-btn" @click="openCardInfo('Distribusi Sektor', 'Sebaran rasio emiten di antara seluruh kompetitor dalam sub-sektor yang sama.')" data-tooltip="Sebaran rasio emiten di antara seluruh kompetitor dalam sub-sektor yang sama." aria-label="Sebaran rasio emiten di antara seluruh kompetitor dalam sub-sektor yang sama.">ⓘ</button>
                </div>
                <div class="h">posisi kompetitif</div>
              </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3 max-w-full overflow-x-auto">
              <span class="ch-grp ft-tabs" id="vlIndTabs"><button data-m="pe" class="on">P/E</button><button data-m="pb">P/BV</button><button data-m="ps">P/S</button></span>
              <span class="ch-grp ft-tabs" id="vlIndLevelTabs"><button data-lvl="sub" class="on">Sub Sektor</button><button data-lvl="sec">Sektor</button></span>
            </div>
            <div class="vl-kpis" id="vlRank" style="grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));"></div>
            <div class="rsk-cw h300"><canvas id="vlScatter"></canvas></div>
            <div class="srcline" id="vlScatterNote"></div>
          </div>

          <!-- Laba vs Harga -->
          <div class="card">
            <div class="chd">
              <div class="chd-left">
                <div class="t">
                  Laba vs Harga
                  <button class="info-btn" @click="openCardInfo('Laba vs Harga', 'Menganalisis apakah tren kenaikan harga saham ditopang oleh pertumbuhan laba riil perusahaan.')" data-tooltip="Menganalisis apakah tren kenaikan harga saham ditopang oleh pertumbuhan laba riil perusahaan." aria-label="Menganalisis apakah tren kenaikan harga saham ditopang oleh pertumbuhan laba riil perusahaan.">ⓘ</button>
                </div>
                <div class="h">apakah kenaikan harga ditopang laba</div>
              </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3 max-w-full">
              <span class="ch-grp ft-tabs" id="vlGrowthPeriodTabs"><button data-p="1y">1Y</button><button data-p="3y">3Y</button><button data-p="5y">5Y</button><button data-p="all" class="on">Semua</button></span>
            </div>
            <div class="vl-kpis" id="vlGrowth" style="grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));"></div>
            <div class="rsk-cw h280"><canvas id="vlGrowthChart"></canvas></div>
          </div>

        </div>
        </div>

        <!-- Sankey Diagram Laba Rugi -->
        <div class="card lg:col-span-3" id="sankeyCard">
          <div class="chd">
            <div class="chd-left">
              <div class="t">
                Alur Laba Rugi (Sankey Diagram)
                <button class="info-btn" @click="openCardInfo('Alur Laba Rugi', 'Visualisasi diagram Sankey yang menampilkan alur Pendapatan (Revenue) hingga menjadi Laba Bersih (Net Profit) setelah dikurangi Beban Pokok (COGS), Beban Usaha, dan Pajak.')" data-tooltip="Visualisasi diagram Sankey yang menampilkan alur Pendapatan (Revenue) hingga menjadi Laba Bersih (Net Profit) setelah dikurangi Beban Pokok (COGS), Beban Usaha, dan Pajak." aria-label="Visualisasi diagram Sankey yang menampilkan alur Pendapatan (Revenue) hingga menjadi Laba Bersih (Net Profit) setelah dikurangi Beban Pokok (COGS), Beban Usaha, dan Pajak.">ⓘ</button>
              </div>
              <div class="h">alur pendapatan hingga laba bersih &middot; struktur biaya perusahaan</div>
            </div>
          </div>
          <div class="flex items-center justify-between gap-2 mb-3 max-w-full">
            <span class="ch-grp ft-tabs" id="snkBasis"><button data-b="ttm" class="on">TTM</button><button data-b="q">Per kuartal</button></span>
            
            <div class="flex items-center gap-2">
              <!-- Zoom Controls -->
              <div class="flex items-center gap-1 bg-[#0b130f] px-1.5 py-0.5 rounded-md border border-[#1f2923]">
                <button type="button" class="fl-skbtn !w-6 !h-6" id="snkZoomOut" title="Zoom Out (-)">
                  <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                </button>
                <span id="snkZoomVal" class="text-[11px] font-mono px-1 text-emerald-400 select-none min-w-[36px] text-center">100%</span>
                <button type="button" class="fl-skbtn !w-6 !h-6" id="snkZoomIn" title="Zoom In (+)">
                  <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                </button>
                <button type="button" class="fl-skbtn !w-6 !h-6" id="snkZoomReset" title="Reset Zoom (Fit to Screen)">
                  <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><polyline points="3 3 3 8 8 8"></polyline></svg>
                </button>
              </div>

              <!-- Panning Controls -->
              <button class="fl-skbtn" title="Geser Kiri" onclick="document.getElementById('sankeyChartContainer')?.scrollBy({left:-300,behavior:'smooth'})">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
              </button>
              <button class="fl-skbtn" title="Geser Kanan" onclick="document.getElementById('sankeyChartContainer')?.scrollBy({left:300,behavior:'smooth'})">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
              </button>
            </div>
          </div>
          <div id="snkHead" class="vl-kpis"></div>
          <div id="sankeyChartContainer" class="w-full min-h-[260px] overflow-x-hidden pb-2 select-none">
            <div id="sankeyChart" class="w-full min-h-[260px] transition-all duration-200"></div>
          </div>
          <div class="srcline" id="snkNote"></div>
        </div>
      </div>

      <!-- Analisis Fundamental -->
      <div class="chd lg:col-span-3"><div class="t" style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:var(--text-dimmer)">Analisis Fundamental</div></div>
      <div id="faWarn" class="lg:col-span-3"></div>
      <div id="faBody" class="contents">
        
        <!-- Grid Analisis Fundamental -->
        <div class="lg:col-span-3 grid grid-cols-1 md:grid-cols-2 gap-4">

          <!-- Pertumbuhan -->
          <div class="card">
            <div class="chd">
              <div class="chd-left">
                <div class="t">Pertumbuhan</div>
                <div class="h" id="faGrowthNote">&mdash;</div>
              </div>
              <div class="chd-scroll-arrows">
                <button @click="scrollCard('faGrowth', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
                <button @click="scrollCard('faGrowth', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
              </div>
            </div>
            <div class="table-scroll-wrapper qt-scroll">
              <table class="rsk-stat qt-table" id="faGrowth"></table>
            </div>
          </div>

          <!-- Dekomposisi DuPont -->
          <div class="card">
            <div class="chd">
              <div class="chd-left">
                <div class="t">Dekomposisi DuPont</div>
                <div class="h">dari mana ROE berasal</div>
              </div>
              <div class="chd-scroll-arrows">
                <button @click="scrollCard('faDupont', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
                <button @click="scrollCard('faDupont', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
              </div>
            </div>
            <div class="table-scroll-wrapper">
              <table class="rsk-stat" id="faDupont"></table>
            </div>
            <div class="srcline" id="faDupontNote"></div>
          </div>

          <!-- Posisi vs Peer Sub-Industri -->
          <div class="card">
            <div class="chd">
              <div class="chd-left">
                <div class="t">Posisi vs Peer Sub-Industri</div>
                <div class="h">median seluruh emiten IDX</div>
              </div>
              <div class="chd-scroll-arrows">
                <button @click="scrollCard('faPeer', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
                <button @click="scrollCard('faPeer', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
              </div>
            </div>
            <div class="table-scroll-wrapper">
              <table class="rsk-stat" id="faPeer"></table>
            </div>
            <div class="srcline" id="faPeerNote"></div>
          </div>

          <!-- Kualitas Laba & Kesehatan Neraca -->
          <div class="card">
            <div class="chd">
              <div class="chd-left">
                <div class="t">Kualitas Laba &amp; Kesehatan Neraca</div>
                <div class="h">konsistensi, struktur modal, kepemilikan laba</div>
              </div>
              <div class="chd-scroll-arrows">
                <button @click="scrollCard('faQuality', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
                <button @click="scrollCard('faQuality', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
              </div>
            </div>
            <div class="table-scroll-wrapper">
              <table class="rsk-stat" id="faQuality"></table>
            </div>
          </div>

        </div>


      </div>
    </div>
  </div>
</template>

<style scoped>
.tab-fundamental-theme {
  --fa-loader-bg: rgba(7, 15, 12, 0.92);
  --fa-loader-panel: #0e1c16;
  --fa-loader-card: #0f1d18;
  --fa-loader-stat: #152720;
  --fa-loader-line: rgba(16, 185, 129, 0.2);
  --fa-loader-bar: rgba(16, 185, 129, 0.24);
  --fa-loader-soft: rgba(16, 185, 129, 0.12);
  --fa-loader-copy: #d7fdea;
  --fa-loader-spinner: #34d399;
  --fa-accent: #10b981;
  --fa-accent-soft: rgba(16, 185, 129, 0.16);
  --fa-accent-border: rgba(16, 185, 129, 0.32);
  --fa-summary-text: #cbd5e1;
}

html[data-theme='light'] .tab-fundamental-theme {
  --fa-loader-bg: rgba(255, 255, 255, 0.88);
  --fa-loader-panel: #f4faf6;
  --fa-loader-card: #f1f7f3;
  --fa-loader-stat: #e7f3ee;
  --fa-loader-line: rgba(15, 118, 110, 0.18);
  --fa-loader-bar: rgba(15, 118, 110, 0.16);
  --fa-loader-soft: rgba(15, 118, 110, 0.08);
  --fa-loader-copy: #134e4a;
  --fa-loader-spinner: #0f766e;
  --fa-accent: #0f766e;
  --fa-accent-soft: rgba(15, 118, 110, 0.12);
  --fa-accent-border: rgba(15, 118, 110, 0.22);
  --fa-summary-text: #475569;
}

.fa-loader-wrapper {
  background: var(--fa-loader-bg);
  border: 1px solid var(--fa-loader-line);
  box-shadow: 0 20px 60px rgba(15, 23, 42, 0.12);
}

.fa-loader-panel,
.fa-loader-card,
.fa-loader-stat {
  border: 1px solid var(--fa-loader-line);
}

.fa-loader-panel {
  background: var(--fa-loader-panel);
}

.fa-loader-card {
  background: var(--fa-loader-card);
}

.fa-loader-stat {
  background: var(--fa-loader-stat);
}

.fa-loader-bar {
  background: var(--fa-loader-bar);
}

.fa-loader-soft {
  background: var(--fa-loader-soft);
}

.fa-loader-copy {
  color: var(--fa-loader-copy);
}

.fa-loader-spinner {
  color: var(--fa-loader-spinner);
}

.fa-summary-text {
  color: var(--fa-summary-text);
}

.theme-accent-button {
  background: var(--fa-accent-soft);
  color: var(--fa-accent);
  border-color: var(--fa-accent-border);
}

.theme-accent-button:hover {
  background: var(--fa-accent);
  color: #ffffff;
}
</style>
