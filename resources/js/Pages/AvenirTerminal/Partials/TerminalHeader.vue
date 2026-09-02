<script setup>
import { ref, onMounted, onUnmounted, watch } from 'vue';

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
      img.onerror = function() {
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

  bootedHandler = (e) => updateTickerFromEvent(e);
  finLoadingHandler = (e) => updateTickerFromEvent(e);

  window.addEventListener('terminal-booted', bootedHandler);
  window.addEventListener('emiten-financials-loading', finLoadingHandler);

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
});

function scrollTabNav(direction) {
  const el = tabnavRef.value || document.getElementById('mainTabs');
  if (el) {
    el.scrollBy({ left: direction === 'left' ? -220 : 220, behavior: 'smooth' });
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
    <div class="topline" style="margin-bottom:12px">
      <span class="dot"></span> LIVE DATASET
      <span class="sp">·</span> DAILY OHLCV + FUNDAMENTAL KUARTALAN
      <span class="sp">·</span> IDX: <span id="tlTicker">{{ currentTicker }}</span> <span id="tlDemo"></span>
    </div>

    <header class="hero" style="margin-bottom:16px">
      <div class="hero-left flex items-center gap-3.5">
        <div class="w-12 h-12 rounded-full bg-emerald-950/80 border border-emerald-500/30 overflow-hidden flex items-center justify-center shrink-0 shadow-md p-1 relative" id="heroLogoWrap">
          <img id="heroLogo" src="" alt="" class="w-full h-full object-contain rounded-full" />
          <div id="heroLogoFallback" class="w-full h-full rounded-full bg-emerald-900/80 text-emerald-300 font-bold text-sm items-center justify-center font-mono uppercase hidden">
            {{ currentTicker !== '—' ? currentTicker.substring(0, 2) : 'EM' }}
          </div>
        </div>
        <div>
          <h1 class="flex items-center gap-2 flex-wrap"><span id="heroTk">—</span> <span id="heroTkBadge"></span> <span class="name" id="heroName">—</span></h1>
          <div class="price-row">
            <span class="price-now" id="heroPx">—</span>
            <span class="price-chg" id="heroChg">—</span>
          </div>
          <div class="hero-meta" id="heroMeta"></div>
        </div>
      </div>
      <div class="hero-right">
        <div class="hero-em-wrapper">
          <select id="emSel" style="width:100%"></select>
        </div>
        <div class="hero-search">
          <input id="q" placeholder="cari ticker / nama emiten…" autocomplete="off">
          <div class="sg" id="sg"></div>
        </div>
      </div>
    </header>
  </div>

  <!-- ================= MOBILE STOCKBIT HEADER COMPONENT (md:hidden) ================= -->
  <div class="block md:hidden pb-3 px-1">
    <!-- Header Top Row (Ticker, Badges & Logo) -->
    <div class="flex items-start justify-between gap-2">
      <div>
        <div class="flex items-center gap-2 flex-wrap">
          <h1 class="text-2xl font-black text-white font-mono tracking-tight" id="mHeroTk">{{ currentTicker }}</h1>
          <span id="mHeroTkBadge"></span>
          <span class="px-1.5 py-0.5 text-[10px] bg-indigo-500/20 text-indigo-300 border border-indigo-500/30 rounded font-mono font-bold">4x</span>
          <span class="px-1.5 py-0.5 text-[10px] bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 rounded font-mono font-bold">TL</span>
          <span class="p-1 rounded-full bg-emerald-500/20 text-emerald-400">
            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path d="M17.293 13.293A8 8 0 016.707 2.707a8.001 8.001 0 1010.586 10.586z"/></svg>
          </span>
        </div>
        <p class="text-xs text-gray-400 mt-0.5" id="mHeroName">—</p>
      </div>

      <div class="w-11 h-11 rounded-full bg-emerald-950/80 border border-emerald-500/30 overflow-hidden flex items-center justify-center shrink-0 shadow-md p-1 relative" id="mHeroLogoWrap">
        <img id="mHeroLogo" src="" alt="" class="w-full h-full object-contain rounded-full" />
        <div id="mHeroLogoFallback" class="w-full h-full rounded-full bg-emerald-900/80 text-emerald-300 font-bold text-xs items-center justify-center font-mono uppercase hidden">
          {{ currentTicker !== '—' ? currentTicker.substring(0, 2) : 'EM' }}
        </div>
      </div>
    </div>

    <!-- Big Price & Change Row (Stockbit 1:1) -->
    <div class="mt-2.5">
      <div class="text-3xl font-black text-white font-mono tracking-tight" id="mHeroPx">—</div>
      <div class="flex items-center gap-1.5 mt-0.5 text-xs font-bold text-red-400" id="mHeroChg">
        <span>—</span>
      </div>
    </div>

    <!-- Category Pills (Stockbit 1:1) -->
    <div class="flex items-center gap-2 mt-3 overflow-x-auto no-scrollbar py-0.5" id="mHeroMeta"></div>

    <!-- Mobile Ticker Selector -->
    <div class="mt-3 flex flex-col gap-2">
      <div class="hero-em-wrapper w-full">
        <select id="emSelMobile" style="width:100%"></select>
      </div>
    </div>
  </div>

  <!-- Interactive Stock Price Chart Card (DESKTOP & MOBILE RESPONSIVE) -->
  <div class="card tvcard" style="margin-bottom:16px">
    <!-- Desktop Top Toolbar (hidden on mobile) -->
    <div class="ch-bar hidden md:flex items-center justify-between gap-2">
      <div class="flex items-center gap-2 overflow-x-auto no-scrollbar py-0.5">
        <span class="ch-grp shrink-0" id="chRange"><button data-r="1D" class="on">1D</button><button data-r="1W">1W</button><button data-r="1M">1M</button><button data-r="3M">3M</button><button data-r="YTD">YTD</button><button data-r="1Y">1Y</button><button data-r="3Y">3Y</button><button data-r="5Y">5Y</button><button data-r="ALL">ALL</button></span>
        <span class="ch-sep shrink-0"></span>
        <span class="ch-grp shrink-0" id="chInterval"><button data-tf="D" class="on">D</button><button data-tf="W">W</button><button data-tf="M">M</button></span>
        <span class="ch-sep shrink-0"></span>
        <!-- Candle vs Line Mode Toggle -->
        <span class="ch-grp shrink-0" id="chType">
          <button data-t="candle" title="Candlestick Chart" class="on">
            <svg class="w-3.5 h-3.5 inline-block" viewBox="0 0 24 24" fill="currentColor">
              <path d="M9 4h2v2h2v10h-2v4H9v-4H7V6h2V4zm-1 4v6h4V8H8zm8-6h2v4h2v6h-2v8h-2v-8h-2V6h2V2zm-1 6v2h4V8h-4z"/>
            </svg>
          </button>
          <button data-t="area" title="Line Chart">
            <svg class="w-3.5 h-3.5 inline-block" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M3 17l6-6 4 4 8-8"/>
            </svg>
          </button>
        </span>
      </div>

      <div class="flex items-center gap-2 ml-auto shrink-0">
        <!-- Stockbit-Style TradingView Fullscreen Action Icon Button -->
        <button type="button" id="btnFullTv" @click="handleOpenTvModal" title="TradingView Interactive Fullscreen Chart" class="tv-fullscreen-btn flex items-center justify-center p-2 bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 border border-emerald-500/40 rounded-lg transition-all cursor-pointer shadow-sm">
          <svg class="w-4 h-4 text-emerald-400" viewBox="0 0 24 24" fill="currentColor">
            <path d="M4 4h6v2H6v4H4V4zm16 0h-6v2h4v4h2V4zM4 20h6v-2H6v-4H4v6zm16 0h-6v-2h4v-4h2v6z"/>
          </svg>
        </button>
      </div>

      <div class="ch-fxpanel" id="chFxPanel"></div>
      <div class="ch-fxpanel ind-mgr" id="chIndMgr"></div>
      <div class="ch-fxpanel grp-mgr" id="chGrpPanel"></div>
    </div>
    <div class="ch-legend"><div class="ch-row0" id="chLegend"></div></div>
    
    <!-- Chart Canvas Container (CLICKABLE TO OPEN TRADINGVIEW FULLSCREEN ON DESKTOP & MOBILE) -->
    <div id="chWrap" @click="handleOpenTvModal" class="cursor-pointer relative group" title="Klik grafik untuk membuka TradingView Fullscreen">
      <div class="ch-tools" id="chTools"></div>
      <canvas id="avChart"></canvas>
      <!-- Subtle hover overlay hint on desktop -->
      <div class="hidden md:flex absolute top-2 right-2 opacity-0 group-hover:opacity-100 transition-opacity bg-black/70 backdrop-blur text-emerald-400 text-[10px] font-mono font-bold px-2.5 py-1 rounded-lg border border-emerald-500/30 pointer-events-none items-center gap-1.5 shadow-lg">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
          <path d="M4 4h6v2H6v4H4V4zm16 0h-6v2h4v4h2V4zM4 20h6v-2H6v-4H4v6zm16 0h-6v-2h4v-4h2v6z"/>
        </svg>
        <span>Klik untuk Fullscreen TradingView</span>
      </div>
    </div>

    <!-- Stockbit Mobile Bottom Range & Tools Bar (block md:hidden - 1:1 Gambar 3) -->
    <div class="flex md:hidden items-center justify-between gap-2 mt-2 pt-2 border-t border-gray-800/60 px-1" id="mChBar">
      <div class="flex items-center gap-1 overflow-x-auto no-scrollbar py-1 shrink min-w-0" id="chRangeMobile" style="-webkit-overflow-scrolling: touch;">
        <span class="ch-grp shrink-0 flex items-center gap-1">
          <button type="button" data-r="1D" class="on text-xs font-bold px-2.5 py-1 text-gray-300 hover:text-emerald-400 transition-all shrink-0 active:scale-95">1D</button>
          <button type="button" data-r="1W" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">1W</button>
          <button type="button" data-r="1M" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">1M</button>
          <button type="button" data-r="3M" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">3M</button>
          <button type="button" data-r="YTD" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">YTD</button>
          <button type="button" data-r="1Y" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">1Y</button>
          <button type="button" data-r="3Y" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">3Y</button>
          <button type="button" data-r="5Y" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">5Y</button>
          <button type="button" data-r="ALL" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">ALL</button>
        </span>
      </div>

      <div class="flex items-center gap-1.5 shrink-0 ml-auto">
        <!-- Floating Pill Chart Mode Toggle (Stockbit 1:1) -->
        <span class="flex items-center p-0.5 bg-gray-900 border border-gray-700/80 rounded-full" id="chTypeMobile">
          <button type="button" data-t="candle" title="Candlestick Mode" class="p-1.5 rounded-full text-gray-400 hover:text-emerald-400 transition-all active:scale-95">
            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
              <path d="M9 4h2v2h2v10h-2v4H9v-4H7V6h2V4zm-1 4v6h4V8H8zm8-6h2v4h2v6h-2v8h-2v-8h-2V6h2V2zm-1 6v2h4V8h-4z"/>
            </svg>
          </button>
          <button type="button" data-t="area" title="Line Mode" class="p-1.5 rounded-full text-emerald-400 bg-emerald-500/20 transition-all active:scale-95">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M3 17l6-6 4 4 8-8"/>
            </svg>
          </button>
        </span>

        <!-- Stockbit Fullscreen Icon Button -->
        <button type="button" @click="handleOpenTvModal" title="TradingView Fullscreen" class="p-1.5 bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-400 border border-emerald-500/40 rounded-xl cursor-pointer transition-all active:scale-95 shadow-md">
          <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
            <path d="M4 4h6v2H6v4H4V4zm16 0h-6v2h4v4h2V4zM4 20h6v-2H6v-4H4v6zm16 0h-6v-2h4v-4h2v6z"/>
          </svg>
        </button>
      </div>
    </div>
  </div>

  <!-- Stockbit 1:1 Notasi Khusus Popover Modal -->
  <div id="notasiModalOverlay" class="fixed inset-0 z-[9999] bg-black/75 backdrop-blur-sm flex items-center justify-center p-4 transition-all duration-200" style="display:none">
    <div class="bg-[#121824] border border-amber-500/40 rounded-2xl p-5 max-w-md w-full shadow-2xl relative">
      <button onclick="document.getElementById('notasiModalOverlay').style.display='none'" class="absolute top-4 right-4 text-gray-400 hover:text-white p-1 rounded-lg transition-colors" title="Tutup">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
      </button>

      <div class="flex items-center gap-2 mb-1">
        <h3 class="text-xl font-mono font-black text-white" id="notasiModalTicker">—</h3>
        <span class="px-2 py-0.5 text-xs bg-amber-500/20 text-amber-300 border border-amber-500/40 rounded-full font-mono font-bold">⚠️ Notasi Khusus</span>
      </div>
      <p class="text-xs text-gray-400 mb-4" id="notasiModalName">—</p>

      <p class="text-xs font-semibold text-gray-300 mb-3 pb-2 border-b border-gray-800">Perusahaan memiliki Notasi Khusus sebagai berikut:</p>

      <div class="space-y-3 max-h-[60vh] overflow-y-auto pr-1" id="notasiModalList">
        <!-- Notasi Khusus items rendered dynamically -->
      </div>

      <div class="mt-5 pt-3 border-t border-gray-800 flex justify-end">
        <button onclick="document.getElementById('notasiModalOverlay').style.display='none'" class="px-4 py-2 text-xs font-bold bg-amber-500/20 text-amber-300 hover:bg-amber-500/30 border border-amber-500/40 rounded-xl transition-all cursor-pointer">
          Tutup
        </button>
      </div>
    </div>
  </div>

  <!-- Fullscreen TradingView Modal Container -->
  <div id="tvModalOverlay" class="tv-modal-overlay" style="display:none">
    <div class="tv-modal-content">
      <div class="tv-modal-header">
        <div class="tv-modal-title flex items-center gap-3">
          <div class="flex items-center gap-2">
            <span id="tvModalSymbol" class="font-mono text-lg font-extrabold text-emerald-400">{{ currentTicker }}</span>
            <span class="text-xs px-2 py-0.5 bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 rounded font-mono font-bold">IDX</span>
          </div>
          <span class="text-gray-400 text-xs sm:text-sm hidden sm:inline">• TradingView Interactive Chart</span>
        </div>
        <div class="flex items-center gap-3">
          <button id="btnTvClose" @click="handleCloseTvModal" class="tv-modal-close" title="Tutup Modal (ESC)">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>
      </div>
      <div class="tv-modal-body">
        <div id="tv_chart_container" class="w-full h-full"></div>
      </div>
    </div>
  </div>

  <!-- Sticky Subnav Bar with Navigation Arrows -->
  <div class="tabnav-wrapper">
    <button @click="scrollTabNav('left')" class="tabnav-scroll-btn left-0" title="Geser Kiri" aria-label="Geser Tab Kiri">
      ‹
    </button>
    <div ref="tabnavRef" class="tabnav view-tabs" id="mainTabs">
      <button class="fk on" data-v="financial">Fundamental <span class="tag">FA</span></button>
      <button class="fk" data-v="fs">Finansial <span class="tag">FS</span></button>
      <button class="fk" data-v="risk">Technical &amp; Risk <span class="tag">TA</span></button>
      <button class="fk" data-v="trx">Transaksi <span class="tag">TX</span></button>
      <button class="fk" data-v="pola">Pola <span class="tag">PT</span></button>
      <button class="fk" data-v="algo">Algo <span class="tag">AL</span></button>
      <button class="fk" data-v="quant">Quant <span class="tag">QT</span></button>
      <button class="fk" data-v="flow">Flow <span class="tag">FL</span></button>
      <button class="fk" data-v="profile">Profile <span class="tag">PF</span></button>
    </div>
    <button @click="scrollTabNav('right')" class="tabnav-scroll-btn right-0" title="Geser Kanan" aria-label="Geser Tab Kanan">
      ›
    </button>
  </div>
  
  <div class="nav" style="display:none">
    <span class="nv on" data-v="financial"></span><span class="nv" data-v="fs"></span><span class="nv" data-v="risk"></span><span class="nv" data-v="trx"></span><span class="nv" data-v="pola"></span><span class="nv" data-v="algo"></span><span class="nv" data-v="quant"></span><span class="nv" data-v="flow"></span><span class="nv" data-v="profile"></span>
  </div>
</template>

