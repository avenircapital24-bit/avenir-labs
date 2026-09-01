<script setup>
import { ref, onMounted, onUnmounted } from 'vue';

const tabnavRef = ref(null);
const currentTicker = ref('—');

function updateTickerFromEvent(e) {
  const symbol = e.detail?.code || e.detail?.active;
  if (symbol) {
    currentTicker.value = symbol.toUpperCase();
  }
}

function updateTickerFromDOM() {
  const el = document.getElementById('tlTicker');
  if (el && el.innerText.trim() && el.innerText.trim() !== '—' && el.innerText.trim() !== currentTicker.value) {
    currentTicker.value = el.innerText.trim().toUpperCase();
  }
}

let bootedHandler = null;
let finLoadingHandler = null;
let observer = null;

onMounted(() => {
  if (typeof window !== 'undefined' && window.active) {
    currentTicker.value = window.active.toUpperCase();
  } else {
    updateTickerFromDOM();
  }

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
  <div class="topline" style="margin-bottom:12px">
    <span class="dot"></span> LIVE DATASET
    <span class="sp">·</span> DAILY OHLCV + FUNDAMENTAL KUARTALAN
    <span class="sp">·</span> IDX: <span id="tlTicker">{{ currentTicker }}</span> <span id="tlDemo"></span>
  </div>

  <header class="hero" style="margin-bottom:16px">
    <div class="hero-left">
      <h1><span id="heroTk">—</span> <span class="name" id="heroName">—</span></h1>
      <div class="price-row">
        <span class="price-now" id="heroPx">—</span>
        <span class="price-chg" id="heroChg">—</span>
      </div>
      <div class="hero-meta" id="heroMeta"></div>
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

  <!-- Interactive Stock Price Chart Card (ABOVE TABS) -->
  <div class="card tvcard" style="margin-bottom:16px">
    <div class="ch-bar flex items-center justify-between gap-2 flex-wrap">
      <div class="flex items-center gap-2.5 flex-wrap">
        <span class="ch-sym" id="chSym">—</span>
        <span class="ch-sep"></span>
        <span class="ch-grp" id="chRange"><button data-r="1D" class="on">1D</button><button data-r="1W">1W</button><button data-r="1M">1M</button><button data-r="3M">3M</button><button data-r="YTD">YTD</button><button data-r="1Y">1Y</button><button data-r="3Y">3Y</button><button data-r="5Y">5Y</button><button data-r="ALL">ALL</button></span>
        <span class="ch-sep"></span>
        <span class="ch-grp" id="chInterval"><button data-tf="D" class="on">D</button><button data-tf="W">W</button><button data-tf="M">M</button></span>
      </div>

      <div class="flex items-center gap-2 ml-auto flex-wrap">
        <select class="ch-idxsel hidden sm:inline-block" id="chIdxSel" title="Tampilkan indeks"></select>
        <button class="ch-plain ch-typebtn" id="chTypeBtn" title="Jenis chart"><span id="chTypeIco">▮</span> <span class="ch-cara">▾</span></button>
        <div class="ch-menu" id="chTypeMenu"></div>
        <button class="ch-fx" id="chFx" title="Indikator"><i>ƒ</i><sub>x</sub><span class="ch-fxlbl">Indikator</span></button>
        <button class="ch-plain" id="chLog" title="Skala logaritmik">Log</button>
        <button class="ch-plain" id="chReset" title="Setel ulang">⟲</button>
        <button class="ch-plain" id="chDrawBtn" style="display:none" title="Alat gambar">🖌</button>
        <button class="ch-plain" id="chGrpBtn" style="display:none" title="Grup saham">Grup</button>
        <button class="ch-plain" id="chIndBtn" style="display:none" title="Kelola indikator">☰</button>

        <!-- Stockbit-Style TradingView Fullscreen Action Button -->
        <button type="button" id="btnFullTv" @click="handleOpenTvModal" class="tv-fullscreen-btn flex items-center gap-1.5 px-3 py-1.5 bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 border border-emerald-500/40 rounded-lg text-xs font-bold transition-all cursor-pointer shadow-sm">
          <svg class="w-4 h-4 text-emerald-400" viewBox="0 0 24 24" fill="currentColor">
            <path d="M4 4h6v2H6v4H4V4zm16 0h-6v2h4v4h2V4zM4 20h6v-2H6v-4H4v6zm16 0h-6v-2h4v-4h2v6z"/>
          </svg>
          <span class="font-mono tracking-wide">TradingView</span>
          <span class="px-1 py-0.5 text-[9px] bg-emerald-500/30 text-emerald-200 rounded font-semibold">FULL</span>
        </button>
      </div>

      <div class="ch-fxpanel" id="chFxPanel"></div>
      <div class="ch-fxpanel ind-mgr" id="chIndMgr"></div>
      <div class="ch-fxpanel grp-mgr" id="chGrpPanel"></div>
    </div>
    <div class="ch-legend"><div class="ch-row0" id="chLegend"></div></div>
    <div id="chWrap"><div class="ch-tools" id="chTools"></div><canvas id="avChart"></canvas></div>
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

