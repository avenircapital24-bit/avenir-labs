<script setup>
import Keterangan from './Keterangan.vue';
import { ref, onMounted, onUnmounted, watch, nextTick } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const isTrial = page.props.auth?.isTrial || false;

// Satu daftar menu untuk navigasi desktop, bilah bawah, dan lembar menu HP,
// supaya modul yang tampil selalu sama di semua ukuran layar.
const NAV_GROUPS = [
  {
    label: 'Emiten',
    items: [
      { v: 'financial', label: 'Fundamental', pendek: 'Fundamental', d: 'M4 4v16h16M8 16v-4m4 4V8m4 8v-6' },
      { v: 'fs', label: 'Finansial', pendek: 'Finansial', d: 'M6 3h12a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM8 7h8v3H8zM8 14h2m4 0h2M8 17h2m4 0h2' },
      { v: 'risk', label: 'Technical & Risk', pendek: 'Tech & Risk', premium: true, d: 'M3 12h4l3-6 4 12 3-6h4' },
      { v: 'trx', label: 'Transaksi', pendek: 'Transaksi', premium: true, d: 'M5 8h14m-4-4 4 4-4 4M19 16H5m4-4-4 4 4 4' },
      { v: 'flow', label: 'Flow', pendek: 'Flow', premium: true, d: 'M6 3v18M6 16c0-7 12-3 12-12m-4 2 4-3 3 4' },
      { v: 'content', label: 'Riset & Artikel', pendek: 'Riset & Artikel', d: 'M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20' },
      { v: 'profile', label: 'Profile', pendek: 'Profile', d: 'M4 20h16M7 20V5l10-2v17M10 8h1m2 0h1m-4 4h1m2 0h1m-4 4h1m2 0h1' },
    ],
  },
  {
    label: 'Riset',
    items: [
      { v: 'pola', label: 'Pola', pendek: 'Pola', premium: true, d: 'm3 17 5-8 4 5 5-9 4 4M3 21h18' },
      { v: 'algo', label: 'Algo', pendek: 'Algo', premium: true, d: 'm8 7-5 5 5 5m8-10 5 5-5 5m-3-13-2 16' },
      { v: 'quant', label: 'Quant', pendek: 'Quant', premium: true, d: 'M18 5H6l7 7-7 7h12' },
    ],
  },
];
const SEMUA_MENU = NAV_GROUPS.flatMap((g) => g.items);
const MENU_BAWAH = ['financial', 'risk', 'flow'].map((v) => SEMUA_MENU.find((m) => m.v === v));
const terkunci = (m) => isTrial && !!m.premium;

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

const sheetRef = ref(null);
const menuBtnRef = ref(null);

function openMobileNav() {
  isMobileNavOpen.value = true;
  document.body.style.overflow = 'hidden';
  nextTick(() => sheetRef.value?.querySelector('[aria-current="page"], button')?.focus());
}

function closeMobileNav() {
  if (!isMobileNavOpen.value) return;
  isMobileNavOpen.value = false;
  document.body.style.overflow = '';
  menuBtnRef.value?.focus();
}

function onSheetKeydown(e) {
  if (e.key === 'Escape') { closeMobileNav(); return; }
  if (e.key !== 'Tab' || !sheetRef.value) return;
  const f = [...sheetRef.value.querySelectorAll('button:not(:disabled)')];
  if (!f.length) return;
  if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
  else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
}

function handleNavClick(view) {
  if (terkunci(SEMUA_MENU.find((m) => m.v === view) || {})) return;
  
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
  document.body.style.overflow = '';
  if (bootedHandler) window.removeEventListener('terminal-booted', bootedHandler);
  if (finLoadingHandler) window.removeEventListener('emiten-financials-loading', finLoadingHandler);
  if (observer) observer.disconnect();
  if (tabSwitchingHandler) window.removeEventListener('terminal-tab-switching', tabSwitchingHandler);
  if (tabSwitchedHandler) window.removeEventListener('terminal-tab-switched', tabSwitchedHandler);
});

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
  <!-- ================= KEPALA EMITEN: DESKTOP (≥860px) ================= -->
  <div class="th-desktop">
    <span id="tlTicker" style="display:none">{{ currentTicker }}</span>
    <span id="tlDemo" style="display:none"></span>

    <header class="hero th">
      <div class="th-id">
        <div class="th-logo" id="heroLogoWrap">
          <img id="heroLogo" src="" alt="" />
          <div id="heroLogoFallback" class="th-logo-fb hidden">
            {{ currentTicker !== '—' ? currentTicker.substring(0, 2) : 'EM' }}
          </div>
        </div>
        <div class="th-nama">
          <h1><span id="heroTk">—</span><span id="heroCatatan" class="hero-catatan" hidden><Keterangan nama="catatan data emiten" isi="heroCatatanIsi" /></span></h1>
          <div class="name" id="heroName">—</div>
          <div class="hero-meta" id="heroMeta"></div>
        </div>
      </div>

      <div class="th-harga">
        <span class="price-now" id="heroPx">—</span>
        <span class="price-chg" id="heroChg">—</span>
        <span class="th-per" id="heroPer"></span>
      </div>

      <dl class="th-stat" id="heroStats"></dl>

      <div class="th-cari">
        <span class="th-cari-l" id="emSelLabel">Ganti emiten</span>
        <div class="hero-em-wrapper" v-once>
          <select id="emSel" style="width:100%" aria-labelledby="emSelLabel"></select>
        </div>
      </div>
    </header>
  </div>

  <!-- ================= KEPALA EMITEN: HP DAN TABLET KECIL (<860px) ================= -->
  <div class="th-hp">
    <div class="th-hp-atas">
      <div class="th-logo" id="mHeroLogoWrap">
        <img id="mHeroLogo" src="" alt="" />
        <div id="mHeroLogoFallback" class="th-logo-fb hidden">
          {{ currentTicker !== '—' ? currentTicker.substring(0, 2) : 'EM' }}
        </div>
      </div>
      <div class="th-nama">
        <div class="th-hp-kode">
          <h1 id="mHeroTk">{{ currentTicker }}</h1>
          <span id="mHeroTkBadge"></span>
          <span id="mHeroCatatan" class="hero-catatan" hidden><Keterangan nama="catatan data emiten" isi="mHeroCatatanIsi" /></span>
        </div>
        <p class="name" id="mHeroName">—</p>
      </div>
      <div class="th-hp-harga">
        <div class="price-now" id="mHeroPx">—</div>
        <div class="price-chg" id="mHeroChg"><span>—</span></div>
        <div class="th-per" id="mHeroPer"></div>
      </div>
    </div>
    <div class="hero-meta" id="mHeroMeta"></div>
    <dl class="th-stat" id="mHeroStats"></dl>
  </div>

  <div class="mobile-ticker-search th-hp-cari">
    <div class="hero-em-wrapper w-full" v-once>
      <select id="emSelMobile" style="width:100%" aria-label="Ganti emiten"></select>
    </div>
  </div>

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

  <!-- ================= NAVIGASI MODUL: DESKTOP ================= -->
  <div class="tabnav-wrapper">
    <nav ref="tabnavRef" class="tabnav view-tabs" id="mainTabs" aria-label="Modul Terminal">
      <div v-for="g in NAV_GROUPS" :key="g.label" class="tab-group">
        <span class="tab-group-label">{{ g.label }}</span>
        <div class="tab-group-items">
          <button v-for="m in g.items" :key="m.v" type="button" class="fk" :class="{ on: m.v === 'financial' }"
            :data-v="m.v" :disabled="terkunci(m)" :aria-current="currentView === m.v ? 'page' : null"
            :title="terkunci(m) ? m.label + ' (khusus akun Premium/Pro)' : m.label">
            <svg class="fk-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="m.d" /></svg>
            <span class="fk-l">{{ m.label }}</span>
            <svg v-if="terkunci(m)" class="fk-g" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 11h12v9H6zM9 11V8a3 3 0 0 1 6 0v3" /></svg>
          </button>
        </div>
      </div>
    </nav>
  </div>

  <div class="nav" style="display:none">
    <span class="nv on" data-v="financial"></span><span class="nv" data-v="fs"></span><span class="nv"
      data-v="risk"></span><span class="nv" data-v="trx"></span><span class="nv" data-v="pola"></span><span class="nv"
      data-v="algo"></span><span class="nv" data-v="quant"></span><span class="nv" data-v="flow"></span><span class="nv" data-v="content"></span><span class="nv"
      data-v="profile"></span>
  </div>

  <!-- ================= NAVIGASI MODUL: BILAH BAWAH HP ================= -->
  <nav class="mobile-bottom-nav" aria-label="Modul Terminal">
    <button v-for="m in MENU_BAWAH" :key="m.v" type="button" class="nav-item"
      :class="{ 'nav-active': currentView === m.v, 'nav-disabled': terkunci(m) }" :disabled="terkunci(m)"
      :aria-current="currentView === m.v ? 'page' : null" @click="handleNavClick(m.v)">
      <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="m.d" /></svg>
      <span class="nav-label">{{ m.pendek }}</span>
      <svg v-if="terkunci(m)" class="nav-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 11h12v9H6zM9 11V8a3 3 0 0 1 6 0v3" /></svg>
    </button>
    <button ref="menuBtnRef" type="button" class="nav-item" :class="{ 'nav-active': isMenuActive() }"
      :aria-expanded="isMobileNavOpen" aria-haspopup="dialog" @click="openMobileNav">
      <svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
      <span class="nav-label">Menu</span>
    </button>
  </nav>

  <!-- ================= LEMBAR MENU HP ================= -->
  <div v-if="isMobileNavOpen" class="mobile-nav-overlay" @click.self="closeMobileNav" @keydown="onSheetKeydown">
    <div ref="sheetRef" class="mobile-nav-sheet" role="dialog" aria-modal="true" aria-labelledby="judulMenuTerminal">
      <div class="mobile-nav-handle"></div>
      <div class="mobile-nav-header">
        <h3 class="mobile-nav-title" id="judulMenuTerminal">Panel Analisis</h3>
        <button type="button" class="mobile-nav-close" @click="closeMobileNav" aria-label="Tutup">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
      </div>
      <div class="mobile-nav-content">
        <div v-for="g in NAV_GROUPS" :key="g.label" class="nav-group">
          <span class="nav-group-label">{{ g.label }}</span>
          <div class="nav-grid">
            <button v-for="m in g.items" :key="m.v" type="button" class="nav-tab-item"
              :class="{ 'nav-tab-active': currentView === m.v, 'nav-tab-disabled': terkunci(m) }" :disabled="terkunci(m)"
              :aria-current="currentView === m.v ? 'page' : null" @click="handleNavClick(m.v)">
              <svg class="nav-tab-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="m.d" /></svg>
              <span>{{ m.label }}</span>
              <svg v-if="terkunci(m)" class="nav-tab-lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 11h12v9H6zM9 11V8a3 3 0 0 1 6 0v3" /></svg>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
