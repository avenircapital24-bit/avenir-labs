<script setup>
import { ref } from 'vue';

const tabnavRef = ref(null);

function scrollTabNav(direction) {
  const el = tabnavRef.value || document.getElementById('mainTabs');
  if (el) {
    el.scrollBy({ left: direction === 'left' ? -220 : 220, behavior: 'smooth' });
  }
}
</script>

<template>
  <div class="topline" style="margin-bottom:12px">
    <span class="dot"></span> LIVE DATASET
    <span class="sp">·</span> DAILY OHLCV + FUNDAMENTAL KUARTALAN
    <span class="sp">·</span> IDX: <span id="tlTicker">AALI</span> <span id="tlDemo"></span>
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
    <div class="ch-bar">
      <span class="ch-sym" id="chSym">—</span>
      <select class="ch-idxsel" id="chIdxSel" title="Tampilkan indeks"></select>
      <span class="ch-sep"></span>
      <span class="ch-grp" id="chInterval"><button data-tf="D" class="on">D</button><button data-tf="W">W</button><button data-tf="M">M</button></span>
      <span class="ch-sep"></span>
      <button class="ch-plain ch-typebtn" id="chTypeBtn" title="Jenis chart"><span id="chTypeIco">▮</span> <span class="ch-cara">▾</span></button>
      <div class="ch-menu" id="chTypeMenu"></div>
      <span class="ch-sep"></span>
      <button class="ch-fx" id="chFx" title="Indikator"><i>ƒ</i><sub>x</sub><span class="ch-fxlbl">Indikator</span></button>
      <span class="ch-sep"></span>
      <span class="ch-grp" id="chRange"><button data-r="3B">3B</button><button data-r="6B">6B</button><button data-r="1T" class="on">1T</button><button data-r="3T">3T</button><button data-r="5T">5T</button><button data-r="ALL">ALL</button></span>
      <button class="ch-plain" id="chLog" title="Skala logaritmik">Log</button>
      <button class="ch-plain" id="chDrawBtn" title="Alat gambar">🖌</button>
      <button class="ch-plain" id="chGrpBtn" title="Grup saham">Grup</button>
      <button class="ch-plain" id="chIndBtn" title="Kelola indikator">☰</button>
      <button class="ch-plain" id="chReset" title="Setel ulang">⟲</button>
      <div class="ch-fxpanel" id="chFxPanel"></div>
      <div class="ch-fxpanel ind-mgr" id="chIndMgr"></div>
      <div class="ch-fxpanel grp-mgr" id="chGrpPanel"></div>
    </div>
    <div class="ch-legend"><div class="ch-row0" id="chLegend"></div></div>
    <div id="chWrap"><div class="ch-tools" id="chTools"></div><canvas id="avChart"></canvas></div>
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

