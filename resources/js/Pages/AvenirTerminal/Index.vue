<script setup>
import { onMounted, onUnmounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import WatchlistFootnote from '@/Pages/Watchlist/Components/WatchlistFootnote.vue';

onMounted(() => {
    // 1. Inject scoped Avenir Terminal stylesheet (idempotent)
    if (!document.getElementById('avenir-terminal-css')) {
        const cssLink = document.createElement('link');
        cssLink.rel = 'stylesheet';
        cssLink.href = '/css/avenir-terminal.css?v=20260814_3';
        cssLink.id = 'avenir-terminal-css';
        document.head.appendChild(cssLink);
    }
    if (!document.getElementById('select2-css')) {
        const s2Css = document.createElement('link');
        s2Css.rel = 'stylesheet';
        s2Css.href = 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css';
        s2Css.id = 'select2-css';
        document.head.appendChild(s2Css);
    }

    // 2. Load jQuery, Select2 JS, Chart.js, then initialize terminal
    const loadJQuery = () => {
        if (!window.jQuery) {
            const jq = document.createElement('script');
            jq.src = 'https://code.jquery.com/jquery-3.7.1.min.js';
            jq.id = 'jquery-script';
            jq.onload = loadSelect2;
            document.head.appendChild(jq);
        } else {
            loadSelect2();
        }
    };

    const loadSelect2 = () => {
        if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) {
            const s2Js = document.createElement('script');
            s2Js.src = 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js';
            s2Js.id = 'select2-js';
            s2Js.onload = loadChartJs;
            document.head.appendChild(s2Js);
        } else {
            loadChartJs();
        }
    };

    const loadChartJs = () => {
        if (!window.Chart) {
            const chartScript = document.createElement('script');
            chartScript.src = 'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.5.0/chart.umd.min.js';
            chartScript.id = 'chartjs-script';
            chartScript.onload = () => initTerminalApp();
            document.head.appendChild(chartScript);
        } else {
            initTerminalApp();
        }
    };

    loadJQuery();
});

onUnmounted(() => {
    // Only remove CSS — NEVER remove the engine script or reset __terminalInitialized.
    const cssLink = document.getElementById('avenir-terminal-css');
    if (cssLink) cssLink.remove();
});

function initTerminalApp() {
    if (!document.getElementById('emSel')) return;

    if (!window.__terminalInitialized) {
        window.__terminalInitialized = true;
        const loadEngineScript = () => {
            const termScript = document.createElement('script');
            termScript.src = '/js/avenir-terminal-engine.js?v=' + Date.now();
            termScript.id = 'avenir-terminal-engine-script';
            document.body.appendChild(termScript);
        };

        const dataScript = document.createElement('script');
        dataScript.src = '/js/avenir-terminal-data.js?v=' + Date.now();
        dataScript.id = 'avenir-terminal-data-script';
        dataScript.onload = loadEngineScript;
        dataScript.onerror = loadEngineScript;
        document.body.appendChild(dataScript);
    } else {
        // SPA remount: load fresh terminal data script to ensure newly synced emitens are loaded
        const freshDataScript = document.createElement('script');
        freshDataScript.src = '/js/avenir-terminal-data.js?v=' + Date.now();
        freshDataScript.onload = () => {
            if (typeof FINDATA !== 'undefined' && typeof FINDATA.sync === 'function') {
                FINDATA.sync();
            }
            requestAnimationFrame(() => {
                const api = window.__terminalAPI;
                const sel = document.getElementById('emSel');
                if (api && api.EMLIST && sel) {
                    const par = new URLSearchParams(location.search).get('s');
                    const codeFromUrl = par ? par.toUpperCase() : null;
                    const validActiveCode = (codeFromUrl && api.EMLIST.some(e => e.c === codeFromUrl))
                        ? codeFromUrl
                        : (api.getActive && api.getActive() ? api.getActive() : (api.EMLIST[0] ? api.EMLIST[0].c : 'AALI'));

                    sel.innerHTML = api.EMLIST.map(e => `<option value="${e.c}">${e.c} · ${e.n}</option>`).join('');
                    sel.value = validActiveCode;

                    if (window.jQuery && window.jQuery.fn && window.jQuery.fn.select2) {
                        const $sel = window.jQuery(sel);
                        if (!$sel.data('select2')) {
                            $sel.select2({
                                width: '280px',
                                dropdownCssClass: 'terminal-select2-dropdown',
                                placeholder: 'Cari ticker / nama emiten...'
                            }).val(validActiveCode).trigger('change.select2').on('change', function() {
                                if (typeof api.setEmiten === 'function' && this.value && api.getActive && api.getActive() !== this.value) {
                                    api.setEmiten(this.value);
                                }
                            });
                        } else {
                            $sel.val(validActiveCode).trigger('change.select2');
                        }
                    }

                    if (typeof api.setEmiten === 'function') {
                        api.setEmiten(validActiveCode);
                    }
                }
                if (api && api.getActive) {
                    const cur = api.getActive();
                    if (typeof api.go === 'function') {
                        api.go((typeof api.hasFund === 'function' && api.hasFund(cur)) ? 'financial' : 'risk');
                    }
                }
            });
        };
        document.body.appendChild(freshDataScript);
    }
}
</script>


<template>
  <Head>
    <title>Avenir Terminal — IDX Emiten Multi-Module Analytics</title>
    <meta name="description" content="Terminal analisis per-emiten pasar saham Indonesia (IDX): fundamental, risiko, mikrostruktur transaksi, pola chart, algo backtest, quant GARCH, broker flow, dan profil kepemilikan." />
  </Head>

  <AppLayout title="Avenir Terminal — IDX Emiten Multi-Module Analytics">
    <div class="terminal-wrapper" style="background:var(--bg,#0a0b0d); color:var(--text,#e8eaed); min-height:100vh;">
      <div class="shell" style="max-width:1360px; margin:0 auto; padding:24px 20px 60px;">
        <div class="topline">
          <span class="dot"></span> LIVE DATASET
          <span class="sp">·</span> DAILY OHLCV + FUNDAMENTAL KUARTALAN
          <span class="sp">·</span> IDX: <span id="tlTicker">—</span> <span id="tlDemo"></span>
        </div>

        <header class="hero">
          <div class="hero-left">
            <h1><span id="heroTk">—</span> <span class="name" id="heroName">—</span></h1>
            <div class="price-row">
        <span class="price-now" id="heroPx">—</span>
        <span class="price-chg" id="heroChg">—</span>
      </div>
      <div class="hero-meta" id="heroMeta"></div>
    </div>
    <div class="hero-right">
      <select id="emSel" class="rsk-sel"></select>
      <div class="hero-search">
        <input id="q" placeholder="cari ticker / nama emiten…" autocomplete="off">
        <div class="sg" id="sg"></div>
      </div>
    </div>
  </header>

  <div class="card tvcard">
    <div class="ch-bar">
      <span class="ch-sym" id="chSym">—</span>
      <select class="ch-idxsel" id="chIdxSel" title="Tampilkan indeks"></select>
      <span class="ch-sep"></span>
      <span class="ch-grp" id="chInterval"><button data-tf="D" class="on">D</button><button data-tf="W">W</button><button data-tf="M">M</button></span>
      <span class="ch-sep"></span>
      <span class="ch-grp" id="chType"><button data-t="candle" class="on" title="Candlestick">▮</button><button data-t="line" title="Garis">∿</button></span>
      <span class="ch-sep"></span>
      <button class="ch-fx" id="chFx" title="Indikator"><i>ƒ</i><sub>x</sub><span class="ch-fxlbl">Indikator</span></button>
      <span class="ch-sep"></span>
      <span class="ch-grp" id="chRange"><button data-r="3B">3B</button><button data-r="6B">6B</button><button data-r="1T" class="on">1T</button><button data-r="3T">3T</button><button data-r="ALL">ALL</button></span>
      <button class="ch-plain" id="chLog" title="Skala logaritmik">Log</button>
      <button class="ch-plain" id="chGrpBtn" title="Grup saham">Grup</button>
      <button class="ch-plain" id="chIndBtn" title="Kelola indikator">☰</button>
      <button class="ch-plain" id="chReset" title="Setel ulang">⟲</button>
      <div class="ch-fxpanel" id="chFxPanel"></div>
      <div class="ch-fxpanel ind-mgr" id="chIndMgr"></div>
      <div class="ch-fxpanel grp-mgr" id="chGrpPanel"></div>
    </div>
    <div class="ch-legend"><div class="ch-row0" id="chLegend"></div></div>
    <div id="chWrap"><canvas id="avChart"></canvas></div>
    <div class="srcline">Seret untuk menggeser · roda mouse atau pinch untuk zoom · seret sumbu harga/waktu untuk mengubah skala · klik ganda untuk skala otomatis</div>
  </div>

  <div class="tabnav">
    <button class="fk on" data-v="financial">Fundamental <span class="tag">FA</span></button>
    <button class="fk" data-v="risk">Technical &amp; Risk <span class="tag">TA</span></button>
    <button class="fk" data-v="trx">Transaksi <span class="tag">TX</span></button>
    <button class="fk" data-v="pola">Pola <span class="tag">PT</span></button>
    <button class="fk" data-v="algo">Algo <span class="tag">AL</span></button>
    <button class="fk" data-v="quant">Quant <span class="tag">QT</span></button>
    <button class="fk" data-v="flow">Flow <span class="tag">FL</span></button>
    <button class="fk" data-v="profile">Profile <span class="tag">PF</span></button>
  </div>
  <div class="nav" style="display:none">
    <span class="nv on" data-v="financial"></span><span class="nv" data-v="risk"></span><span class="nv" data-v="trx"></span><span class="nv" data-v="pola"></span><span class="nv" data-v="algo"></span><span class="nv" data-v="quant"></span><span class="nv" data-v="flow"></span><span class="nv" data-v="profile"></span>
  </div>

  <div class="page">
<div class="view on" id="v-financial"><div id="fbody"></div>


  <div class="card">
    <div class="chd"><div class="t">Income Statement</div><div class="h">kuartalan &middot; miliar IDR &middot; sumber IDX</div></div>
    <span class="ch-grp ft-tabs" id="isTabs"><button data-m="rev_q" class="on">Pendapatan</button><button data-m="ebt_q">Laba sebelum pajak</button><button data-m="ni_q">Laba bersih</button><button data-m="po_q">Laba pemilik induk</button></span>
    <span class="ch-grp ft-tabs" id="isBasis"><button data-b="ttm" class="on">TTM</button><button data-b="q">Per kuartal</button></span>
    <div class="ft-head" id="isHead"></div>
    <div class="rsk-cw h280"><canvas id="isChart"></canvas></div>
    <div class="srcline" id="isNote"></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Balance Sheet</div><div class="h">kuartalan &middot; miliar IDR &middot; sumber IDX</div></div>
    <span class="ch-grp ft-tabs" id="bsTabs"><button data-m="comp" class="on">Aset vs Liabilitas</button><button data-m="eq">Ekuitas</button><button data-m="der">Rasio D/E</button></span>
    <div class="ft-head" id="bsHead"></div>
    <div class="rsk-cw h280"><canvas id="bsChart"></canvas></div>
    <div class="srcline" id="bsNote"></div>
  </div>


  <div class="card">
    <div class="chd"><div class="t">Cash Flow</div><div class="h">kuartalan &middot; miliar IDR &middot; sumber Sectors</div></div>
    <span class="ch-grp ft-tabs" id="cfTabs"><button data-m="all" class="on">Operasi / Investasi / Pendanaan</button><button data-m="cfo">Arus kas operasi</button><button data-m="fcf">Operasi &minus; Investasi</button></span>
    <span class="ch-grp ft-tabs" id="cfBasis"><button data-b="ttm" class="on">TTM</button><button data-b="q">Per kuartal</button></span>
    <div class="ft-head" id="cfHead"></div>
    <div class="rsk-cw h280"><canvas id="cfChart"></canvas></div>
    <div class="srcline" id="cfNote"></div>
  </div>


  <div class="card">
    <div class="chd"><div class="t">Pasar, Sektor &amp; Sub-Sektor</div><div class="h">rasio agregat IDX &middot; kuartalan</div></div>
    <span class="ch-grp ft-tabs" id="ixTabs"><button data-m="pe" class="on">P/E</button><button data-m="pbv">P/BV</button><button data-m="der">D/E</button><button data-m="eps">EPS</button><button data-m="bv">Book Value</button></span>
    <div class="ft-head" id="ixHead"></div>
    <div class="rsk-cw h280"><canvas id="ixChart"></canvas></div>
    <div class="srcline" id="ixNote"></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Financial Indicators</div><div class="h">basis TTM &middot; sumber IDX</div></div>
    <span class="ch-grp ft-tabs" id="ftTabs"><button data-m="eps" class="on">EPS</button><button data-m="roe">ROE</button><button data-m="roa">ROA</button><button data-m="npm_ttm">Net Margin</button><button data-m="pe">P/E</button><button data-m="pbv">P/BV</button></span>
    <div class="ft-head" id="ftHead"></div>
    <div class="rsk-cw h280"><canvas id="ftChart"></canvas></div>
    <div class="srcline" id="ftNote"></div>
  </div>

  <div id="vlWarn"></div>
  <div id="vlBody">
    <div class="card">
      <div class="chd"><div class="t">Valuasi</div><div class="h">posisi terhadap riwayatnya sendiri &amp; industri</div></div>
      <span class="ch-grp ft-tabs" id="vlTabs"><button data-m="pe" class="on">P/E</button><button data-m="pb">P/BV</button><button data-m="ps">P/S</button></span>
      <div class="vl-kpis" id="vlHead"></div>
      <div class="rsk-cw h300"><canvas id="vlChart"></canvas></div>
      <div class="srcline" id="vlNote"></div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Distribusi Industri</div><div class="h">posisi di sub-industri</div></div>
      <span class="ch-grp ft-tabs" id="vlIndTabs"><button data-m="pe" class="on">P/E</button><button data-m="pb">P/BV</button><button data-m="ps">P/S</button></span>
      <div class="vl-kpis" id="vlRank"></div>
      <div class="rsk-cw h300"><canvas id="vlScatter"></canvas></div>
      <div class="srcline" id="vlScatterNote"></div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Laba vs Harga</div><div class="h">apakah kenaikan harga ditopang laba</div></div>
      <div class="vl-kpis" id="vlGrowth"></div>
      <div class="rsk-cw h260"><canvas id="vlGrowthChart"></canvas></div>
    </div>
  </div>

  <div class="chd" style="margin:26px 0 8px"><div class="t" style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:var(--text-dimmer)">Analisis Fundamental</div></div>
  <div id="faWarn"></div>
  <div id="faBody">
    <div class="card">
      <div class="chd"><div class="t">Pertumbuhan</div><div class="h" id="faGrowthNote">&mdash;</div></div>
      <div class="qt-scroll"><table class="rsk-stat qt-table" id="faGrowth"></table></div>
    </div>
    <div class="rsk-grid2">
      <div class="card"><div class="chd"><div class="t">Dekomposisi DuPont</div><div class="h">dari mana ROE berasal</div></div>
        <table class="rsk-stat" id="faDupont"></table><div class="srcline" id="faDupontNote"></div></div>
      <div class="card"><div class="chd"><div class="t">Posisi vs Peer Sub-Industri</div><div class="h">median seluruh emiten IDX</div></div>
        <table class="rsk-stat" id="faPeer"></table><div class="srcline" id="faPeerNote"></div></div>
    </div>
    <div class="card">
      <div class="chd"><div class="t">Kualitas Laba &amp; Kesehatan Neraca</div><div class="h">konsistensi, struktur modal, kepemilikan laba</div></div>
      <table class="rsk-stat" id="faQuality"></table>
    </div>
    <div class="card"><div class="chd"><div class="t">Ringkasan Fundamental</div><div class="h">pembacaan angka</div></div><div id="faSummary"></div></div>
  </div>
</div>
<div class="view" id="v-risk"><div id="riskWarn"></div><div id="riskBody">

  <div class="srcline">Sumber: harga penutupan harian · metrik diannualisasi √252 · Rf 5,75%</div>

  <div class="rsk-badges" id="badgeStrip"></div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Drawdown dari Puncak · Underwater</div><span class="cr" data-chart="ddChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">max DD merah tua</div></div><div class="rsk-cw h260"><canvas id="ddChart"></canvas></div></div>
    <div class="card"><div class="chd"><div class="t">Distribusi Return Harian</div><div class="h" id="histNote"></div></div><div class="rsk-cw h260"><canvas id="histChart"></canvas></div></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Rolling Volatility · 20h Annualized</div><span class="cr" data-chart="volRollChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">σ harian × √252</div></div><div class="rsk-cw h260"><canvas id="volRollChart"></canvas></div></div>
    <div class="card"><div class="chd"><div class="t">Rolling Sharpe · 60h</div><span class="cr" data-chart="sharpeRollChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span>
      <div class="rsk-rf"><span>Rf</span><input type="range" id="rfSlider" min="0" max="12" step="0.25" value="5.75"><b id="rfVal">5.75%</b></div></div>
      <div class="rsk-cw h260"><canvas id="sharpeRollChart"></canvas></div></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Perbandingan Return Kumulatif</div><span class="cr" data-chart="hCmpChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">rebase 0% dari awal · emiten aktif tebal</div></div><div class="rsk-cw h300"><canvas id="hCmpChart"></canvas></div></div>
    <div class="card"><div class="chd"><div class="t">Autokorelasi Return · ACF</div><div class="h">lag 1–10 · momentum vs reversal</div></div><div class="rsk-cw h300"><canvas id="hAcfChart"></canvas></div></div>
  </div>



  <div class="card">
    <div class="chd"><div class="t">Uji Sinyal Teknikal</div><div class="h">selisih return vs baseline · t-stat terkoreksi overlap · * = |t| ≥ 2</div></div>
    <div class="qt-scroll"><table class="rsk-stat qt-table" id="qtEvent"></table></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Return 5 Hari per Level RSI</div><div class="h">rata-rata forward return</div></div><div class="rsk-cw h260"><canvas id="qtRsiBucket"></canvas></div></div>
    <div class="card"><div class="chd"><div class="t">Return 5 Hari per %B Bollinger</div><div class="h">posisi dalam band</div></div><div class="rsk-cw h260"><canvas id="qtPbBucket"></canvas></div></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Return 5 Hari per Kekuatan Tren</div><div class="h">bucket ADX</div></div><div class="rsk-cw h260"><canvas id="qtAdxBucket"></canvas></div></div>
    <div class="card"><div class="chd"><div class="t">Return 5 Hari per Rezim Volatilitas</div><div class="h">bucket volatilitas rolling</div></div><div class="rsk-cw h260"><canvas id="qtVolBucket"></canvas></div></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Variance Ratio Multi-Horizon</div><div class="h">uji Lo–MacKinlay · * = |z| ≥ 1,96</div></div><table class="rsk-stat" id="qtVR"></table></div>
    <div class="card"><div class="chd"><div class="t">Struktur Pergerakan</div><div class="h">persistensi &amp; efisiensi tren</div></div><table class="rsk-stat" id="qtStruct"></table></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Peta Parameter MA Crossover</div><div class="h">Sharpe strategi long-only · sinyal T−1</div></div>
    <div class="qt-scroll"><table class="rsk-stat qt-heat" id="qtGrid"></table></div>
    <div class="srcline" id="qtGridNote"></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Ringkasan Kuantitatif</div><div class="h">apa yang lolos uji, apa yang tidak</div></div>
    <div id="qtSummary"></div>
  </div>

    <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Support &amp; Resistance</div><div class="h">swing pivot &amp; pivot klasik</div></div><table class="rsk-stat" id="taLevels"></table></div>
    <div class="card"><div class="chd"><div class="t">Diagnostik Struktur Pasar</div><div class="h">trending vs mean-reverting</div></div><table class="rsk-stat" id="taDiag"></table></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Ringkasan Teknikal</div><div class="h">skor berbasis aturan</div></div>
    <div id="taVerdict"></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Peta Musiman · Return Bulanan</div><div class="h">hijau positif · merah negatif</div></div>
    <div class="rsk-hm-scroll"><table class="rsk-hm" id="heatmapTable"></table></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Risk / Return Summary</div></div><table class="rsk-stat" id="statTable1"></table></div>
    <div class="card"><div class="chd"><div class="t">Distribusi &amp; Tail Risk</div></div><table class="rsk-stat" id="statTable2"></table></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Trailing Returns</div><div class="h">per periode · anualisasi √252 · periode di luar rentang data ditandai —</div></div>
    <table class="rsk-stat" id="trailTable"></table>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Drawdown Episodes</div><div class="h">5 koreksi terdalam</div></div>
    <table class="rsk-stat" id="drawdownTable"></table>
  </div>

  <div class="rsk-tooltip" id="hmTooltip"></div>
</div></div>
<div class="view" id="v-trx"><div id="trxWarn"></div><div id="trxBody">

  <div class="srcline">Sumber: OHLCV harian · turnover = close × volume · VWAP = typical price tertimbang volume</div>

  <div class="rsk-badges" id="trxBadges"></div>

  <div class="card">
    <div class="chd"><div class="t">Nilai Transaksi Harian (Turnover)</div><span class="cr" data-chart="trxTurnoverChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">miliar IDR · garis = rata-rata bergerak volume 20h</div></div>
    <div class="rsk-cw h300"><canvas id="trxTurnoverChart"></canvas></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Volume vs Rata-rata 20 Hari</div><span class="cr" data-chart="trxVolRatioChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">rasio &gt;1 = volume di atas normal</div></div><div class="rsk-cw h260"><canvas id="trxVolRatioChart"></canvas></div></div>
    <div class="card"><div class="chd"><div class="t">On-Balance Volume (OBV)</div><span class="cr" data-chart="trxObvChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">juta lembar kumulatif</div></div><div class="rsk-cw h260"><canvas id="trxObvChart"></canvas></div></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Accumulation / Distribution Line</div><span class="cr" data-chart="trxAdlChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">posisi close dalam rentang H-L × volume</div></div><div class="rsk-cw h260"><canvas id="trxAdlChart"></canvas></div></div>
    <div class="card"><div class="chd"><div class="t">Rentang Harian (High−Low)</div><span class="cr" data-chart="trxRangeChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">% terhadap close · proxy volatilitas intraday</div></div><div class="rsk-cw h260"><canvas id="trxRangeChart"></canvas></div></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Gap Pembukaan</div><span class="cr" data-chart="trxGapChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">open vs close hari sebelumnya</div></div>
    <div class="rsk-cw h260"><canvas id="trxGapChart"></canvas></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Statistik Likuiditas</div></div><table class="rsk-stat" id="trxStat1"></table></div>
    <div class="card"><div class="chd"><div class="t">Perilaku Perdagangan</div></div><table class="rsk-stat" id="trxStat2"></table></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">10 Hari Volume Terbesar</div><div class="h">indikasi hari distribusi/akumulasi besar</div></div>
    <table class="rsk-stat" id="trxTopVol"></table>
  </div>
</div></div>
<!-- ===== POLA ===== -->
<div class="view" id="v-pola">
  <div id="paWarn"></div>
  <div id="paBody">
    <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">Pola dideteksi dari pivot zigzag &middot; dinilai sejak bar konfirmasi &middot; * = |t| &ge; 2</div>
    <div class="card">
      <div class="chd"><div class="t">Uji Daya Prediksi Pola</div><div class="h">agregat lintas emiten berdata asli</div></div>
      <div class="qt-scroll"><table class="rsk-stat qt-table" id="paStats"></table></div>
    </div>
    <div class="card">
      <div class="chd"><div class="t">Pola pada Emiten Aktif</div><div class="h" id="paListHd">&mdash;</div></div>
      <div class="qt-scroll"><table class="rsk-stat qt-table" id="paList"></table></div>
      <div class="srcline" id="paListNote"></div>
    </div>
    <div class="card"><div class="chd"><div class="t">Ringkasan</div><div class="h">pembacaan hasil uji pola</div></div><div id="paSummary"></div></div>
  </div>
</div>

<!-- ===== ALGO ===== -->
<div class="view" id="v-algo">
  <div id="algWarn"></div>
  <div id="algBody">
    <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">Backtest 5 tahun &middot; parameter dipilih in-sample, dinilai out-of-sample &middot; biaya 0,15% beli + 0,25% jual</div>

    <div class="card"><div class="chd"><div class="t">Putusan Validasi</div><div class="h">strategi vs pembanding acak</div></div><div id="algVerdict"></div></div>

    <div class="card">
      <div class="chd"><div class="t">Papan Skor Strategi</div><div class="h">agregat lintas emiten &middot; median out-of-sample</div></div>
      <div class="qt-scroll"><table class="rsk-stat qt-table" id="algBoard"></table></div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Status Aturan yang Lolos</div><div class="h">posisi terkini per emiten</div></div>
      <div id="algSignalNote"></div>
      <div class="qt-scroll"><table class="rsk-stat qt-table" id="algSignals"></table></div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Kurva Ekuitas</div><div class="h">strategi terbaik vs buy &amp; hold</div></div>
      <div class="rsk-cw h300"><canvas id="algEquity"></canvas></div>
      <div class="srcline" id="algEquityNote"></div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Rincian Emiten Aktif</div><div class="h" id="algDetailHd">&mdash;</div></div>
      <div class="qt-scroll"><table class="rsk-stat qt-table" id="algDetail"></table></div>
    </div>

    <div class="card"><div class="chd"><div class="t">Ringkasan</div><div class="h">pembacaan hasil uji</div></div><div id="algSummary"></div></div>
  </div>
</div>

<!-- ===== QUANT ===== -->
<div class="view" id="v-quant">
  <div id="qlWarn"></div>
  <div id="qlBody">
    <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">GARCH(1,1) &amp; GJR-GARCH via maximum likelihood · proyeksi Monte Carlo · validasi Kupiec</div>

    <div class="rsk-badges" id="qlBadges"></div>

    <div class="card">
      <div class="chd"><div class="t">Proyeksi Monte Carlo · GARCH</div><div class="h" id="qlFanNote">&mdash;</div></div>
      <div class="rsk-cw h300"><canvas id="qlFanChart"></canvas></div>
    </div>

    <div class="rsk-grid2">
      <div class="card"><div class="chd"><div class="t">Sebaran Harga Akhir</div><div class="h">GARCH-MC vs block bootstrap</div></div><table class="rsk-stat" id="qlDist"></table></div>
      <div class="card"><div class="chd"><div class="t">Prakiraan Volatilitas</div><div class="h">konvergen ke tingkat jangka panjang</div></div><div class="rsk-cw h260"><canvas id="qlVolChart"></canvas></div></div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Volatility Cone</div><div class="h" id="qlConeNote">&mdash;</div></div>
      <div class="rsk-cw h300"><canvas id="qlConeChart"></canvas></div>
    </div>

    <div class="rsk-grid2">
      <div class="card"><div class="chd"><div class="t">Parameter Model</div><div class="h">GARCH vs GJR-GARCH</div></div><table class="rsk-stat" id="qlModel"></table></div>
      <div class="card"><div class="chd"><div class="t">Deteksi Rezim Volatilitas</div><div class="h">tenang vs bergejolak</div></div><table class="rsk-stat" id="qlRegime"></table></div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Validasi Model &mdash; Backtest Kupiec</div><div class="h">proportion of failures · p &gt; 0,05 = terkalibrasi</div></div>
      <table class="rsk-stat" id="qlValid"></table>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Ringkasan Model</div><div class="h">pembacaan hasil estimasi</div></div>
      <div id="qlSummary"></div>
    </div>
  </div>
</div>

<!-- ===== FLOW ANALYSIS ===== -->
<div class="view" id="v-flow">
  <div id="flowWarn"></div>
  <div id="flowBody">

    <div class="flow-gauge-card card">
      <div class="chd"><div class="t">Broker Action</div><div class="h" id="flowRange">—</div></div>
      <div class="fl-gauge"><div class="fl-track"><i id="flGaugeMark"></i></div>
        <div class="fl-scale"><span>Big Dist</span><span>Neutral</span><span>Big Acc</span></div>
      </div>
      <div class="fl-verdict" id="flVerdict"></div>
    </div>

    <div class="rsk-badges" id="flowBadges"></div>

    <div class="card">
      <div class="chd"><div class="t">Broker Summary</div><div class="h">nilai · lot · frekuensi · harga rata-rata</div></div>
      <div class="fl-sumwrap">
        <table class="rsk-stat fl-sum" id="flowSummary"></table>
      </div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Broker Distribution</div><div class="h">pembeli bersih (kiri) vs penjual bersih (kanan) · panjang bar = nilai net</div></div>
      <div id="flowDist"></div>
      <div class="fl-legend">
        <span><i style="background:#b794f6"></i>Domestik</span>
        <span><i style="background:#22c98d"></i>BUMN</span>
        <span><i style="background:#ff5c72"></i>Asing</span>
        <span><i style="background:#7a808c"></i>Tidak terklasifikasi</span>
      </div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Broker Flow · Net Kumulatif</div><div class="h">akumulasi nilai net per broker sepanjang periode</div></div>
      <div class="rsk-cw h300"><canvas id="flowBrokerChart"></canvas></div>
      <div class="fl-chips" id="flowChips"></div>
    </div>

    <div class="rsk-grid2">
      <div class="card"><div class="chd"><div class="t">Foreign Flow Harian</div><div class="h">net beli asing · miliar IDR</div></div><div class="rsk-cw h260"><canvas id="flowForeignChart"></canvas></div></div>
      <div class="card"><div class="chd"><div class="t">Foreign Flow Kumulatif</div><div class="h">akumulasi net asing</div></div><div class="rsk-cw h260"><canvas id="flowForeignCum"></canvas></div></div>
    </div>


    <div class="card">
      <div class="chd"><div class="t">Posisi &amp; P/L Broker</div><div class="h">harga rata-rata vs harga terakhir · lot = 100 lembar</div></div>
      <div class="fl-sumwrap"><table class="rsk-stat fl-sum" id="flPL"></table></div>
    </div>

    <div class="rsk-grid2">
      <div class="card"><div class="chd"><div class="t">Net per Kohort Broker</div><div class="h">institusi · ritel · campuran</div></div><div class="rsk-cw h260"><canvas id="flCohortChart"></canvas></div></div>
      <div class="card"><div class="chd"><div class="t">Asing vs Domestik · Kumulatif</div><div class="h">akumulasi net sepanjang periode</div></div><div class="rsk-cw h260"><canvas id="flOriginChart"></canvas></div></div>
    </div>

    <div class="card">
      <div class="chd"><div class="t">Net Flow vs Harga</div><div class="h">batang = net broker · garis = harga penutupan</div></div>
      <div class="rsk-cw h300"><canvas id="flNetPriceChart"></canvas></div>
    </div>

    <div class="rsk-grid2">
      <div class="card"><div class="chd"><div class="t">Mikrostruktur Aliran</div><div class="h">konsentrasi · momentum · lead-lag</div></div><table class="rsk-stat" id="flMicro"></table></div>
      <div class="card"><div class="chd"><div class="t">Rotasi Broker</div><div class="h">berbalik arah antar paruh periode</div></div><table class="rsk-stat" id="flRotasi"></table></div>
    </div>

    <div class="card" id="flowAnalysisCard">
      <div class="chd"><div class="t">Analisis</div><div class="h">interpretasi otomatis dari data broker &amp; foreign flow</div></div>
      <div id="flowAnalysis"></div>
    </div>

  </div>
</div>

<div class="view" id="v-profile"><div id="pfAlertTop"></div><div id="pfBody">

  <div class="tags" id="pfTags" style="margin-bottom:16px"></div>
  <div id="pfAlert"></div>

  <div class="strip" id="pfStrip"></div>

  <div class="callout">
    <div class="col">
      <h3>Identitas &amp; Klasifikasi</h3>
      <div id="pfIdent"></div>
    </div>
    <div class="col">
      <h3>Neraca Ringkas · per FS Date</h3>
      <div id="pfBalance"></div>
    </div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Rasio Kunci</div><div class="h">TTM / kuartal terakhir</div></div><table class="rsk-stat" id="pfRatio"></table></div>
    <div class="card"><div class="chd"><div class="t">Skor Faktor Kuantitatif</div><div class="h">persentil vs universe (0–100)</div></div><div id="pfFactors"></div></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Tren Fundamental Kuartalan</div><div class="h">8 kuartal terakhir · data riil</div></div>
    <div class="rsk-cw h300"><canvas id="pfQChart"></canvas></div>
  </div>


  <div class="card">
    <div class="chd"><div class="t">Profil Perusahaan</div><div class="h" id="pfCoMeta">&mdash;</div></div>
    <div id="pfCoDesc"></div>
  </div>

  <div class="card">
    <div class="chd"><div class="t">Pemegang Saham</div><div class="h" id="pfOwnAsof">&mdash;</div></div>
    <div class="own-toggle" id="pfOwnToggle">
      <button data-mode="1" class="on">&gt; 1%</button><button data-mode="100">100%</button>
    </div>
    <div class="own-bar" id="pfOwnBar"></div>
    <div class="own-legend" id="pfOwnLegend"></div>
    <table class="own-table" id="pfOwnTable"></table>
    <div class="srcline" id="pfOwnSrc"></div>
  </div>

  <div class="rsk-grid2">
    <div class="card"><div class="chd"><div class="t">Peer Sub-Industri</div><div class="h">urut skor komposit</div></div><div class="peerlist" id="pfPeers"></div></div>
    <div class="card"><div class="chd"><div class="t">Posisi di Universe</div></div><table class="rsk-stat" id="pfRank"></table></div>
  </div>
</div></div> <!-- end #pfBody & #v-profile -->
  </div> <!-- end .page -->
</div> <!-- end .shell -->

      <!-- Footer Disclaimer Footnote (Matching Watchlist 1:1) -->
      <WatchlistFootnote
        max-width="1360px"
        note="Terminal ini menyajikan analisis fundamental &amp; teknikal emiten berdasarkan data penutupan terakhir dan disusun untuk mempermudah riset, bukan sebagai rekomendasi beli atau jual. Kinerja masa lalu tidak menjamin hasil di masa mendatang. Keputusan investasi sepenuhnya berada pada masing-masing pemodal."
      />
    </div> <!-- end .terminal-wrapper -->
  </AppLayout>
</template>
