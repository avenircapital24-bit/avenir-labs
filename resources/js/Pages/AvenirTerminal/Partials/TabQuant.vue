<script setup>
// Quant Tab partial component
</script>

<template>
  <div class="view" id="v-quant" style="display:none">
    <div id="qlWarn"></div>
    <div id="qlBody">
      <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">GARCH(1,1) &amp; GJR-GARCH via maximum likelihood &middot; proyeksi Monte Carlo &middot; validasi Kupiec</div>

      <div class="rsk-badges" id="qlBadges"></div>

      <div class="card">
        <div class="chd"><div class="t">Proyeksi Monte Carlo &middot; GARCH</div><div class="h" id="qlFanNote">&mdash;</div></div>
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
        <div class="chd"><div class="t">Validasi Model &mdash; Backtest Kupiec</div><div class="h">proportion of failures &middot; p &gt; 0,05 = terkalibrasi</div></div>
        <table class="rsk-stat" id="qlValid"></table>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Ringkasan Model</div><div class="h">pembacaan hasil estimasi</div></div>
        <div id="qlSummary"></div>
      </div>
    </div>
  </div>
</template>
