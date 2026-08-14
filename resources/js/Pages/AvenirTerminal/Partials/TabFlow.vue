<script setup>
// Flow Tab partial component
</script>

<template>
  <div class="view" id="v-flow" style="display:none">
    <div id="flowWarn"></div>
    <div id="flowBody">
      <div class="card">
        <div class="rsk-hdr">
          <div>
            <div class="rsk-tik"><span id="flTicker">—</span> <span class="rsk-sub" id="flName">—</span></div>
            <div class="rsk-sub">Analisis Arus Dana (Flow) &amp; Broker Cohort</div>
          </div>
          <div style="text-align:right">
            <div style="font-size:10px;color:var(--muted);letter-spacing:.05em">HARGA TERAKHIR</div>
            <div class="rsk-px" id="flPriceNow">—</div>
            <div class="rsk-chg" id="flPriceChg">—</div>
          </div>
        </div>
      </div>

      <div class="rsk-strip" id="flBadgeStrip"></div>

      <div class="card">
        <div class="chd">
          <div class="t">Akumulasi / Distribusi Broker Utama</div>
          <div class="h">top net buyers vs net sellers</div>
        </div>
        <div class="rsk-cw h300"><canvas id="flowBrokerChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Foreign Flow Harian</div>
          <div class="h">net beli asing · miliar IDR</div>
        </div>
        <div class="rsk-cw h260"><canvas id="flowForeignChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Net per Kohort Broker</div>
          <div class="h">institusi · ritel · campuran</div>
        </div>
        <div class="rsk-cw h260"><canvas id="flCohortChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Asing vs Domestik · Kumulatif</div>
          <div class="h">akumulasi net sepanjang periode</div>
        </div>
        <div class="rsk-cw h260"><canvas id="flOriginChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Net Flow vs Pergerakan Harga</div>
          <div class="h">korelasi arus dana &amp; tren harga</div>
        </div>
        <div class="rsk-cw h300"><canvas id="flNetPriceChart"></canvas></div>
      </div>
    </div>
  </div>
</template>
