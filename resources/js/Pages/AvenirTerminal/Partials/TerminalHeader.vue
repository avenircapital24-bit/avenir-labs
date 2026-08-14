<script setup>
// Header navigation component for search box and tab buttons
</script>

<template>
  <div class="topline" style="margin-bottom:12px">
    <span class="dot"></span> LIVE DATASET
    <span class="sp">·</span> DAILY OHLCV + FUNDAMENTAL KUARTALAN
    <span class="sp">·</span> IDX: <span id="tlTicker">AALI</span> <span id="tlDemo"></span>
  </div>

  <div class="top" style="display:flex;justify-content:space-between;align-items:center;padding:16px 20px;background:var(--panel);border:1px solid var(--border);border-radius:8px;margin-bottom:16px;flex-wrap:wrap;gap:16px">
    <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;flex:1;min-width:280px">
      <div style="width:280px">
        <select id="emSel" style="width:100%"></select>
      </div>
      <div>
        <div class="hdr-tit" id="emTitle" style="font-size:18px;font-weight:700;color:var(--text)">—</div>
        <div class="hdr-sub" id="emSub" style="font-size:12px;color:var(--text-dim)">—</div>
      </div>
    </div>
    <div style="text-align:right">
      <div style="font-size:10px;color:var(--text-dimmer);letter-spacing:.06em;text-transform:uppercase;font-family:var(--mono)">HARGA TERAKHIR</div>
      <div class="hdr-px num" id="emPx" style="font-size:22px;font-weight:700;color:var(--text)">—</div>
      <div class="hdr-chg num" id="emChg" style="font-size:12px;font-weight:600">—</div>
    </div>
  </div>

  <!-- Interactive Stock Price Chart Card (ABOVE TABS) -->
  <div class="card tvcard" style="margin-bottom:16px">
    <div class="ch-bar">
      <span class="ch-sym" id="chSym">—</span>
      <span class="ch-sep"></span>
      <span class="ch-grp" id="chInterval"><button data-tf="D" class="on">D</button><button data-tf="W">W</button><button data-tf="M">M</button></span>
      <span class="ch-sep"></span>
      <span class="ch-grp" id="chType"><button data-t="candle" class="on" title="Candlestick">▮</button><button data-t="line" title="Garis">∿</button></span>
      <span class="ch-sep"></span>
      <button class="ch-fx" id="chFx" title="Indikator"><i>ƒ</i><sub>x</sub></button>
      <span class="ch-sep"></span>
      <span class="ch-grp" id="chRange"><button data-r="3B">3B</button><button data-r="6B">6B</button><button data-r="1T" class="on">1T</button><button data-r="3T">3T</button><button data-r="ALL">ALL</button></span>
      <button class="ch-plain" id="chLog" title="Skala logaritmik">Log</button>
      <button class="ch-plain" id="chReset" title="Setel ulang">⟲</button>
      <div class="ch-fxpanel" id="chFxPanel"></div>
    </div>
    <div class="ch-legend"><div class="ch-row0" id="chLegend"></div><div class="ch-inds" id="chInds"></div></div>
    <div id="chWrap"><canvas id="avChart"></canvas></div>
    <div class="srcline">Seret untuk menggeser · roda mouse atau pinch untuk zoom · seret sumbu harga/waktu untuk mengubah skala · klik ganda untuk skala otomatis</div>
  </div>

  <div class="tabnav view-tabs" id="mainTabs" style="margin-bottom:20px">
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
</template>

