<script setup>
// Transaction Tab partial component
</script>

<template>
  <div class="view" id="v-trx">
    <div id="trxWarn"></div>
    <div id="trxBody">
      <div class="srcline">Sumber: OHLCV harian &middot; turnover = close &times; volume &middot; VWAP = typical price tertimbang volume</div>

      <div class="trx-hero" style="display:flex;align-items:center;gap:12px;margin-bottom:12px;flex-wrap:wrap">
        <span id="trxTicker" style="font-weight:700;font-size:18px;color:var(--ink)"></span>
        <span id="trxName" style="color:var(--ink2);font-size:13px"></span>
        <span id="trxVwap" style="margin-left:auto;font-size:12px;color:var(--faint)"></span>
        <span id="trxVsVwap" style="font-size:12px;padding:3px 8px;border-radius:6px;font-weight:600"></span>
      </div>

      <div class="rsk-badges" id="trxBadges"></div>


      <div class="card">
        <div class="chd"><div class="t">Nilai Transaksi Harian (Turnover)</div><span class="cr" data-chart="trxTurnoverChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">miliar IDR &middot; garis = rata-rata bergerak volume 20h</div></div>
        <div class="rsk-cw h300"><canvas id="trxTurnoverChart"></canvas></div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Volume vs Rata-rata 20 Hari</div><span class="cr" data-chart="trxVolRatioChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">rasio &gt;1 = volume di atas normal</div></div><div class="rsk-cw h260"><canvas id="trxVolRatioChart"></canvas></div></div>
        <div class="card"><div class="chd"><div class="t">On-Balance Volume (OBV)</div><span class="cr" data-chart="trxObvChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">juta lembar kumulatif</div></div><div class="rsk-cw h260"><canvas id="trxObvChart"></canvas></div></div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Accumulation / Distribution Line</div><span class="cr" data-chart="trxAdlChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">posisi close dalam rentang H-L &times; volume</div></div><div class="rsk-cw h260"><canvas id="trxAdlChart"></canvas></div></div>
        <div class="card"><div class="chd"><div class="t">Rentang Harian (High&minus;Low)</div><span class="cr" data-chart="trxRangeChart"><button data-b="252">1T</button><button data-b="756">3T</button><button data-b="1260">5T</button><button data-b="0" class="on">ALL</button></span><div class="h">% terhadap close &middot; proxy volatilitas intraday</div></div><div class="rsk-cw h260"><canvas id="trxRangeChart"></canvas></div></div>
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
    </div>
  </div>
</template>
