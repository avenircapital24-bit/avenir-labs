<script setup>
// Quant Tab partial component
</script>

<template>
  <div class="view" id="v-quant" style="display:none">
    <div id="quantWarn"></div>
    <div id="quantBody">
      <div class="card">
        <div class="rsk-hdr">
          <div>
            <div class="rsk-tik"><span id="qlTicker">—</span> <span class="rsk-sub" id="qlName">—</span></div>
            <div class="rsk-sub">Simulasi Monte Carlo &amp; Pemodelan Risiko Kuantitatif</div>
          </div>
          <div style="text-align:right">
            <div style="font-size:10px;color:var(--muted);letter-spacing:.05em">HARGA TERAKHIR</div>
            <div class="rsk-px" id="qlPriceNow">—</div>
            <div class="rsk-chg" id="qlPriceChg">—</div>
          </div>
        </div>
      </div>

      <div class="rsk-strip" id="qlBadgeStrip"></div>

      <div class="card">
        <div class="chd">
          <div class="t">Simulasi Lintasan Harga (Monte Carlo 500 Path)</div>
          <div class="h">60 hari ke depan &middot; GBM dengan drift &amp; volatilitas historis</div>
        </div>
        <div class="rsk-cw h300"><canvas id="qlFanChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Prakiraan Volatilitas</div>
          <div class="h">konvergen ke tingkat jangka panjang</div>
        </div>
        <div class="rsk-cw h260"><canvas id="qlVolChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Kerucut Probabilitas (Probability Cone)</div>
          <div class="h">rentang estimasi harga 1&sigma;, 2&sigma;</div>
        </div>
        <div class="rsk-cw h300"><canvas id="qlConeChart"></canvas></div>
      </div>
    </div>
  </div>
</template>
