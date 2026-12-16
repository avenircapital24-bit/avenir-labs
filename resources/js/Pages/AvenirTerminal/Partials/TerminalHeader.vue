<script setup>
import { ref, onMounted, onUnmounted, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const isTrial = page.props.auth?.isTrial || false;

// ================= MOBILE NAV STATE =================
const isMobileNavOpen = ref(false);
const currentView = ref('financial'); // ← STATE BARU

// Baca dari state Vue (bukan window.active yang salah)
function getCurrentView() {
  return currentView.value;
}

function isTabActive(view) {
  return currentView.value === view;
}

function openMobileNav() {
  isMobileNavOpen.value = true;
  document.body.style.overflow = 'hidden';
}

function closeMobileNav() {
  isMobileNavOpen.value = false;
  document.body.style.overflow = '';
}

function handleNavClick(view) {
  if (isTrial && ['risk', 'trx', 'flow', 'pola', 'algo', 'quant'].includes(view)) return;
  
  closeMobileNav();
  
  if (typeof window !== 'undefined' && typeof window.go === 'function') {
    window.go(view);
  }
}

function isMenuActive() {
  const v = currentView.value;
  // Menu aktif jika tab yang tampil BUKAN 3 tab di bottom nav
  return v !== 'financial' && v !== 'risk' && v !== 'flow';
}

// ================= LISTEN EVENT DARI ENGINE =================
let tabSwitchingHandler = null;
let tabSwitchedHandler = null;

function initCurrentViewFromDOM() {
  // Inisialisasi dari DOM saat pertama mount (jaga-jaga event terlewat)
  const activeBtn = document.querySelector('.fk.on');
  if (activeBtn && activeBtn.dataset.v) {
    currentView.value = activeBtn.dataset.v;
  }
}
// =================================================================

const tabnavRef = ref(null);
const currentTicker = ref('—');

function initHeaderLogo(symbol) {
  const code = (symbol && symbol !== '—')
    ? symbol
    : ((currentTicker.value && currentTicker.value !== '—')
      ? currentTicker.value
      : (typeof window !== 'undefined' && window.active ? window.active : null));

  if (!code || code === '—') return;

  const primaryLogo = `https://assets.stockbit.com/logos/companies/${code}.png`;
  const backupLogo = `https://sectors.app/logo/${code}.png`;

  ['heroLogo', 'mHeroLogo'].forEach((id) => {
    const img = document.getElementById(id);
    const fallId = id === 'heroLogo' ? 'heroLogoFallback' : 'mHeroLogoFallback';
    const fall = document.getElementById(fallId);
    if (img) {
      img.style.display = 'block';
      if (fall) fall.style.display = 'none';
      img.src = primaryLogo;
      img.onerror = function () {
        if (this.src !== backupLogo) {
          this.src = backupLogo;
        } else {
          this.style.display = 'none';
          if (fall) {
            fall.textContent = code.substring(0, 2);
            fall.style.display = 'flex';
          }
        }
      };
    }
  });
}

function updateTickerFromEvent(e) {
  const symbol = e.detail?.code || e.detail?.active;
  if (symbol) {
    currentTicker.value = symbol.toUpperCase();
    initHeaderLogo(symbol.toUpperCase());
  }
}

function updateTickerFromDOM() {
  const el = document.getElementById('tlTicker');
  if (el && el.innerText.trim() && el.innerText.trim() !== '—' && el.innerText.trim() !== currentTicker.value) {
    const symbol = el.innerText.trim().toUpperCase();
    currentTicker.value = symbol;
    initHeaderLogo(symbol);
  }
}

watch(currentTicker, (newVal) => {
  if (newVal && newVal !== '—') {
    initHeaderLogo(newVal);
  }
});

let bootedHandler = null;
let finLoadingHandler = null;
let observer = null;

onMounted(() => {
  if (typeof window !== 'undefined' && window.active) {
    currentTicker.value = window.active.toUpperCase();
  } else {
    updateTickerFromDOM();
  }

  initHeaderLogo(currentTicker.value);

  
  initCurrentViewFromDOM();

  bootedHandler = (e) => {
    updateTickerFromEvent(e);
    
    initCurrentViewFromDOM();
  };
  finLoadingHandler = (e) => updateTickerFromEvent(e);

  window.addEventListener('terminal-booted', bootedHandler);
  window.addEventListener('emiten-financials-loading', finLoadingHandler);

  
  tabSwitchingHandler = (e) => {
    const v = e.detail?.view;
    if (v) currentView.value = v;
  };

  tabSwitchedHandler = (e) => {
    const v = e.detail?.view;
    if (v) currentView.value = v;
  };

  window.addEventListener('terminal-tab-switching', tabSwitchingHandler);
  window.addEventListener('terminal-tab-switched', tabSwitchedHandler);

  const tickerEl = document.getElementById('tlTicker');
  if (tickerEl) {
    observer = new MutationObserver(() => {
      updateTickerFromDOM();
    });
    observer.observe(tickerEl, { childList: true, characterData: true, subtree: true });
  }
});

onUnmounted(() => {
  if (bootedHandler) window.removeEventListener('terminal-booted', bootedHandler);
  if (finLoadingHandler) window.removeEventListener('emiten-financials-loading', finLoadingHandler);
  if (observer) observer.disconnect();
  if (tabSwitchingHandler) window.removeEventListener('terminal-tab-switching', tabSwitchingHandler);
  if (tabSwitchedHandler) window.removeEventListener('terminal-tab-switched', tabSwitchedHandler);
});

function scrollTabNav(direction) {
  const el = tabnavRef.value || document.getElementById('mainTabs');
  if (el) {
    el.scrollBy({ left: direction === 'left' ? -180 : 180, behavior: 'smooth' });
  }
}

function handleOpenTvModal() {
  const code = (currentTicker.value && currentTicker.value !== '—')
    ? currentTicker.value
    : (typeof window !== 'undefined' ? window.active : null);

  if (typeof window !== 'undefined' && typeof window.openTradingViewModal === 'function') {
    window.openTradingViewModal(code);
  } else {
    const modal = document.getElementById('tvModalOverlay');
    if (modal) {
      modal.style.display = 'flex';
      modal.classList.add('is-active');
      document.body.style.overflow = 'hidden';
    }
  }
}

function handleCloseTvModal() {
  if (typeof window !== 'undefined' && typeof window.closeTradingViewModal === 'function') {
    window.closeTradingViewModal();
  } else {
    const modal = document.getElementById('tvModalOverlay');
    if (modal) {
      modal.style.display = 'none';
      modal.classList.remove('is-active');
      document.body.style.overflow = '';
    }
  }
}
</script>

<template>
  <!-- ================= DESKTOP HEADER COMPONENT (md:block) ================= -->
  <div class="hidden md:block">
    <span id="tlTicker" style="display:none">{{ currentTicker }}</span>
    <span id="tlDemo" style="display:none"></span>

    <header class="hero">
      <div class="hero-left flex items-center gap-3.5">
        <div>
          <!-- LOGO DIPINDAH KE DALAM H1 -->
          <h1 class="flex items-center justify-start gap-2 flex-wrap">
            <span id="heroTk">—</span>
            <div
              class="w-10 h-10 rounded-none overflow-hidden flex items-center justify-center shrink-0 shadow-md p-1 relative"
              id="heroLogoWrap">
              <img id="heroLogo" src="" alt="" class="w-full h-full object-contain rounded-none" />
              <div id="heroLogoFallback"
                class="w-full h-full rounded-none bg-emerald-900/80 text-emerald-300 font-bold text-sm items-center justify-center font-mono uppercase hidden">
                {{ currentTicker !== '—' ? currentTicker.substring(0, 2) : 'EM' }}
              </div>
            </div>
            <!-- <span id="heroTkBadge"></span>  -->
            <span class="name" id="heroName">—</span>
          </h1>

          <div class="price-row">
            <span class="price-now" id="heroPx">—</span>
            <span class="price-chg" id="heroChg">—</span>
          </div>
          <div class="hero-meta" id="heroMeta"></div>
          <div class="hero-right">
            <div class="hero-em-wrapper" v-once>
              <select id="emSel" style="width:100%"></select>
            </div>
          </div>
        </div>
      </div>
    </header>
  </div>

  <!-- ================= MOBILE STOCKBIT HEADER COMPONENT (md:hidden) ================= -->
  <div class="block md:hidden pb-2 px-1">
    <!-- Header Top Row (Ticker, Badges & Logo) -->
    <div class="flex items-start justify-between gap-2">
      <div>
        <div class="flex items-center gap-1.5 flex-wrap">
          <h1 class="text-xl font-bold text-slate-900 dark:text-white font-mono tracking-tight" id="mHeroTk">{{ currentTicker }}</h1>
          <span id="mHeroTkBadge"></span>
          <span
            class="px-1.5 py-0.5 text-[9.5px] bg-indigo-500/15 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-500/30 rounded-none font-mono font-bold">4x</span>
          <span
            class="px-1.5 py-0.5 text-[9.5px] bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 rounded-none font-mono font-bold">TL</span>
          <span class="p-0.5 rounded-none bg-emerald-500/15 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-400">
            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
              <path d="M17.293 13.293A8 8 0 016.707 2.707a8.001 8.001 0 1010.586 10.586z" />
            </svg>
          </span>
        </div>
        <p class="text-[11px] text-slate-600 dark:text-gray-400 mt-0.5 leading-tight" id="mHeroName">—</p>
      </div>

      <div
        class="w-9 h-9 rounded-none bg-emerald-500/10 dark:bg-emerald-950/80 border border-emerald-500/30 overflow-hidden flex items-center justify-center shrink-0 shadow-md p-1 relative"
        id="mHeroLogoWrap">
        <img id="mHeroLogo" src="" alt="" class="w-full h-full object-contain rounded-none" />
        <div id="mHeroLogoFallback"
          class="w-full h-full rounded-none bg-emerald-500/15 dark:bg-emerald-900/80 text-emerald-700 dark:text-emerald-300 font-bold text-[10px] items-center justify-center font-mono uppercase hidden">
          {{ currentTicker !== '—' ? currentTicker.substring(0, 2) : 'EM' }}
        </div>
      </div>
    </div>

    <!-- Big Price & Change Row (Stockbit 1:1) -->
    <div class="mt-1.5 flex items-baseline gap-2">
      <div class="text-2xl font-bold text-slate-900 dark:text-white font-mono tracking-tight leading-none" id="mHeroPx">—</div>
      <div class="flex items-center gap-1 text-xs font-bold text-red-400" id="mHeroChg">
        <span>—</span>
      </div>
    </div>

    <!-- Category Pills (Stockbit 1:1) -->
    <div class="flex items-center gap-1.5 mt-2 overflow-x-auto no-scrollbar py-0.5" id="mHeroMeta"></div>

  </div>

  <!-- Mobile Ticker Selector -->
  <div class="mobile-ticker-search md:hidden">
    <div class="hero-em-wrapper w-full" v-once>
      <select id="emSelMobile" style="width:100%"></select>
    </div>
  </div>


  <!-- Stockbit 1:1 Notasi Khusus Popover Modal -->
  <!-- <div id="notasiModalOverlay" class="fixed inset-0 z-[9999] bg-black/75 backdrop-blur-sm flex items-center justify-center p-4 transition-all duration-200" style="display:none">
    <div class="bg-[#121824] border border-amber-500/40 rounded-none p-5 max-w-md w-full shadow-2xl relative">
      <button onclick="document.getElementById('notasiModalOverlay').style.display='none'" class="absolute top-4 right-4 text-gray-400 hover:text-white p-1 rounded-none transition-colors" title="Tutup">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
      </button>

      <div class="flex items-center gap-2 mb-1">
        <h3 class="text-xl font-mono font-black text-white" id="notasiModalTicker">—</h3>
        <span class="px-2 py-0.5 text-xs bg-amber-500/20 text-amber-300 border border-amber-500/40 rounded-none font-mono font-bold">⚠️ Notasi Khusus</span>
      </div>
      <p class="text-xs text-gray-400 mb-4" id="notasiModalName">—</p>

      <p class="text-xs font-semibold text-gray-300 mb-3 pb-2 border-b border-gray-800">Perusahaan memiliki Notasi Khusus sebagai berikut:</p>

      <div class="space-y-3 max-h-[60vh] overflow-y-auto pr-1" id="notasiModalList"> -->
  <!-- Notasi Khusus items rendered dynamically -->
  <!-- </div>

      <div class="mt-5 pt-3 border-t border-gray-800 flex justify-end">
        <button onclick="document.getElementById('notasiModalOverlay').style.display='none'" class="px-4 py-2 text-xs font-bold bg-amber-500/20 text-amber-300 hover:bg-amber-500/30 border border-amber-500/40 rounded-none transition-all cursor-pointer">
          Tutup
        </button>
      </div>
    </div>
  </div> -->

  <!-- Fullscreen TradingView Modal Container -->
  <div id="tvModalOverlay" class="tv-modal-overlay" style="display:none">
    <div class="tv-modal-content">
      <div class="tv-modal-header">
        <div class="tv-modal-title flex items-center gap-3">
          <div class="flex items-center gap-2">
            <span id="tvModalSymbol" class="font-mono text-lg font-extrabold text-emerald-400">{{ currentTicker
              }}</span>
            <span
              class="text-xs px-2 py-0.5 bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 rounded font-mono font-bold">IDX</span>
          </div>
          <span class="text-gray-400 text-xs sm:text-sm hidden sm:inline">• TradingView Interactive Chart</span>
        </div>
        <div class="flex items-center gap-3">
          <button id="btnTvClose" @click="handleCloseTvModal" class="tv-modal-close" title="Tutup Modal (ESC)">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
      </div>
      <div class="tv-modal-body">
        <div id="tv_chart_container" class="w-full h-full"></div>
      </div>
    </div>
  </div>

  <!-- Sticky Subnav Bar -->
  <div class="tabnav-wrapper">
    <button type="button" @click="scrollTabNav('left')" class="tabnav-arrow-btn left-arrow" title="Geser Tab Kiri"
      aria-label="Geser Tab Kiri">
      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
      </svg>
    </button>

    <div ref="tabnavRef" class="tabnav view-tabs" id="mainTabs">
      <div class="tab-group">
        <span class="tab-group-label">Emiten</span>
        <div class="tab-group-items">
          <!-- Fundamental -->
          <button class="fk on inline-flex items-center gap-2" data-v="financial">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 4v16h16M8 16v-4m4 4V8m4 8v-6"/>
            </svg>
            Fundamental
          </button>

          <!-- Finansial -->
          <button class="fk inline-flex items-center gap-2" data-v="fs">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round">
              <rect x="5" y="3" width="14" height="18" rx="1.5"/>
              <path d="M8 7h8v3H8z"/>
              <path d="M8 14h2m4 0h2M8 17h2m4 0h2"/>
            </svg>
            Finansial
          </button>

          <!-- Technical & Risk -->
          <button class="fk inline-flex items-center gap-2" data-v="risk" :disabled="isTrial"
            :class="{ 'opacity-50 cursor-not-allowed': isTrial }" :title="isTrial ? 'Khusus akun Premium/Pro' : ''">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="M3 12h4l3-6 4 12 3-6h4"></path>
            </svg>
            Technical &amp; Risk
            <span v-if="isTrial" class="ml-1 text-amber-500/80 text-[10px]">🔒</span>
          </button>

          <!-- Transaksi -->
          <button class="fk inline-flex items-center gap-2" data-v="trx" :disabled="isTrial"
            :class="{ 'opacity-50 cursor-not-allowed': isTrial }" :title="isTrial ? 'Khusus akun Premium/Pro' : ''">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="M5 8h14m-4-4 4 4-4 4M19 16H5m4-4-4 4 4 4"></path>
            </svg>
            Transaksi
            <span v-if="isTrial" class="ml-1 text-amber-500/80 text-[10px]">🔒</span>
          </button>

          <!-- Flow -->
          <button class="fk inline-flex items-center gap-2" data-v="flow" :disabled="isTrial"
            :class="{ 'opacity-50 cursor-not-allowed': isTrial }" :title="isTrial ? 'Khusus akun Premium/Pro' : ''">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round"> 
              <path d="M6 3v18M6 16c0-7 12-3 12-12m-4 2 4-3 3 4"/>
            </svg>
            Flow
            <span v-if="isTrial" class="ml-1 text-amber-500/80 text-[10px]">🔒</span>
          </button>

          <!-- Riset & Artikel -->
          <button class="fk inline-flex items-center gap-2" data-v="content">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/>
            </svg>
            Riset &amp; Artikel
          </button>

          <!-- Profile -->
          <button class="fk inline-flex items-center gap-2" data-v="profile">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 20h16M7 20V5l10-2v17M10 8h1m2 0h1m-4 4h1m2 0h1m-4 4h1m2 0h1"/>
            </svg>
            Profile
          </button>
        </div>
      </div>


      <div class="tab-group">
        <span class="tab-group-label">Riset</span>
        <div class="tab-group-items">
          <!-- Pola -->
          <button class="fk inline-flex items-center gap-2" data-v="pola" :disabled="isTrial"
            :class="{ 'opacity-50 cursor-not-allowed': isTrial }" :title="isTrial ? 'Khusus akun Premium/Pro' : ''">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="m3 17 5-8 4 5 5-9 4 4M3 21h18"></path>
            </svg>
            Pola
            <span v-if="isTrial" class="ml-1 text-amber-500/80 text-[10px]">🔒</span>
          </button>

          <!-- Algo -->
          <button class="fk inline-flex items-center gap-2" data-v="algo" :disabled="isTrial"
            :class="{ 'opacity-50 cursor-not-allowed': isTrial }" :title="isTrial ? 'Khusus akun Premium/Pro' : ''">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="m8 7-5 5 5 5m8-10 5 5-5 5m-3-13-2 16"></path>
            </svg>
            Algo
            <span v-if="isTrial" class="ml-1 text-amber-500/80 text-[10px]">🔒</span>
          </button>

          <!-- Quant -->
          <button class="fk inline-flex items-center gap-2" data-v="quant" :disabled="isTrial"
            :class="{ 'opacity-50 cursor-not-allowed': isTrial }" :title="isTrial ? 'Khusus akun Premium/Pro' : ''">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"
              stroke-linecap="round" stroke-linejoin="round">
              <path d="M18 5H6l7 7-7 7h12"/>
            </svg>
            Quant
            <span v-if="isTrial" class="ml-1 text-amber-500/80 text-[10px]">🔒</span>
          </button>
        </div>
      </div>




    </div>

    <button type="button" @click="scrollTabNav('right')" class="tabnav-arrow-btn right-arrow" title="Geser Tab Kanan"
      aria-label="Geser Tab Kanan">
      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
      </svg>
    </button>
  </div>

  <div class="nav" style="display:none">
    <span class="nv on" data-v="financial"></span><span class="nv" data-v="fs"></span><span class="nv"
      data-v="risk"></span><span class="nv" data-v="trx"></span><span class="nv" data-v="pola"></span><span class="nv"
      data-v="algo"></span><span class="nv" data-v="quant"></span><span class="nv" data-v="flow"></span><span class="nv" data-v="content"></span><span class="nv"
      data-v="profile"></span>
  </div>

  <!-- ================= MOBILE BOTTOM NAVIGATION BAR ================= -->
  <nav class="mobile-bottom-nav md:hidden">
    <!-- Tab 1: Fundamental -->
    <button 
      type="button" 
      class="nav-item" 
      :class="{ 'nav-active': currentView === 'financial' }"
      @click="handleNavClick('financial')"
    >
      <svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
      </svg>
      <span class="nav-label">Fundamental</span>
    </button>

    <!-- Tab 2: Tech & Risk (Locked for Trial) -->
    <button 
      type="button" 
      class="nav-item" 
      :class="{ 'nav-active': currentView === 'risk', 'nav-disabled': isTrial }"
      @click="handleNavClick('risk')"
      :disabled="isTrial"
    >
      <svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
      </svg>
      <span class="nav-label">Tech & Risk</span>
      <span v-if="isTrial" class="nav-lock">🔒</span>
    </button>

    <!-- Tab 3: Flow (Locked for Trial) -->
    <button 
      type="button" 
      class="nav-item" 
      :class="{ 'nav-active': currentView === 'flow', 'nav-disabled': isTrial }"
      @click="handleNavClick('flow')"
      :disabled="isTrial"
    >
      <svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/>
      </svg>
      <span class="nav-label">Flow</span>
      <span v-if="isTrial" class="nav-lock">🔒</span>
    </button>

    <!-- Tab 4: Menu (Opens Bottom Sheet) -->
    <button 
      type="button" 
      class="nav-item" 
      :class="{ 'nav-active': isMenuActive() }"
      @click="openMobileNav"
    >
      <svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
      </svg>
      <span class="nav-label">Menu</span>
    </button>
  </nav>

  <!-- ================= MOBILE BOTTOM SHEET (MENU) ================= -->
  <div 
    v-if="isMobileNavOpen" 
    class="mobile-nav-overlay md:hidden" 
    @click.self="closeMobileNav"
  >
    <div class="mobile-nav-sheet">
      <!-- Grab Handle -->
      <div class="mobile-nav-handle"></div>
      
      <!-- Header -->
      <div class="mobile-nav-header">
        <h3 class="mobile-nav-title">Panel Analisis</h3>
        <button type="button" class="mobile-nav-close" @click="closeMobileNav" aria-label="Tutup">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
      </div>

      <!-- Content Scrollable -->
      <div class="mobile-nav-content">
        <!-- Grup Emiten -->
        <div class="nav-group">
          <span class="nav-group-label">Emiten</span>
          <div class="nav-grid">
            <button type="button" class="nav-tab-item" :class="{ 'nav-tab-active': currentView === 'financial' }" @click="handleNavClick('financial')">
              <svg class="nav-tab-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
              <span>Fundamental</span>
            </button>
            
            <button type="button" class="nav-tab-item" :class="{ 'nav-tab-active': currentView === 'risk', 'nav-tab-disabled': isTrial }" :disabled="isTrial" @click="handleNavClick('risk')">
              <svg class="nav-tab-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
              <span>Tech & Risk</span>
              <span v-if="isTrial" class="nav-tab-lock">🔒</span>
            </button>

            <button type="button" class="nav-tab-item" :class="{ 'nav-tab-active': currentView === 'trx', 'nav-tab-disabled': isTrial }" :disabled="isTrial" @click="handleNavClick('trx')">
              <svg class="nav-tab-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
              <span>Transaksi</span>
              <span v-if="isTrial" class="nav-tab-lock">🔒</span>
            </button>

            <button type="button" class="nav-tab-item" :class="{ 'nav-tab-active': currentView === 'flow', 'nav-tab-disabled': isTrial }" :disabled="isTrial" @click="handleNavClick('flow')">
              <svg class="nav-tab-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
              <span>Flow</span>
              <span v-if="isTrial" class="nav-tab-lock">🔒</span>
            </button>

            <button type="button" class="nav-tab-item" :class="{ 'nav-tab-active': currentView === 'content' }" @click="handleNavClick('content')">
              <svg class="nav-tab-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
              <span>Riset &amp; Artikel</span>
            </button>

            <button type="button" class="nav-tab-item" :class="{ 'nav-tab-active': currentView === 'profile' }" @click="handleNavClick('profile')">
              <svg class="nav-tab-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
              <span>Profile</span>
            </button>
          </div>
        </div>

        <!-- Grup Riset -->
        <div class="nav-group">
          <span class="nav-group-label">Riset</span>
          <div class="nav-grid">
            <button type="button" class="nav-tab-item" :class="{ 'nav-tab-active': currentView === 'pola', 'nav-tab-disabled': isTrial }" :disabled="isTrial" @click="handleNavClick('pola')">
              <svg class="nav-tab-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/></svg>
              <span>Pola</span>
              <span v-if="isTrial" class="nav-tab-lock">🔒</span>
            </button>

            <button type="button" class="nav-tab-item" :class="{ 'nav-tab-active': currentView === 'algo', 'nav-tab-disabled': isTrial }" :disabled="isTrial" @click="handleNavClick('algo')">
              <svg class="nav-tab-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/></svg>
              <span>Algo</span>
              <span v-if="isTrial" class="nav-tab-lock">🔒</span>
            </button>

            <button type="button" class="nav-tab-item"
              :class="{ 'nav-tab-active': currentView === 'quant', 'nav-tab-disabled': isTrial }" :disabled="isTrial"
              @click="handleNavClick('quant')">
              <svg class="nav-tab-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24">
              <path d="M18 5H6l7 7-7 7h12"/>
              </svg>
              <span>Quant</span>
              <span v-if="isTrial" class="nav-tab-lock">🔒</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
