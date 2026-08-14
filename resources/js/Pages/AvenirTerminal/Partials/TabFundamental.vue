<script setup>
// Fundamental Tab partial component
</script>

<template>
  <div class="view" id="v-financial">
    <div id="fbody"></div>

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
        <div class="chd"><div class="t">Pertumbuhan Fundamental</div><div class="h">riwayat EPS &amp; Sales TTM</div></div>
        <span class="ch-grp ft-tabs" id="vlGrowthTabs"><button data-m="eps" class="on">EPS TTM</button><button data-m="sales">Sales TTM</button></span>
        <div class="vl-kpis" id="vlGrowthHead"></div>
        <div class="rsk-cw h260"><canvas id="vlGrowthChart"></canvas></div>
        <div class="srcline" id="vlGrowthNote"></div>
      </div>
    </div>

    <div id="faWarn"></div>
    <div id="faBody">
      <div style="font-weight:700;font-size:11px;letter-spacing:.08em;color:var(--muted);margin:16px 0 8px;text-transform:uppercase">Analisis Fundamental</div>
      <div class="card"><div class="chd"><div class="t">Revenue &amp; Laba Bersih TTM</div><div class="h">miliar IDR · skala logaritmik</div></div><div class="rsk-cw h280"><canvas id="faRevChart"></canvas></div></div>
      <div class="card"><div class="chd"><div class="t">Profitabilitas &amp; Margin</div><div class="h">GPM · OPM · NPM (TTM)</div></div><div class="rsk-cw h280"><canvas id="faProfChart"></canvas></div></div>
      <div class="card"><div class="chd"><div class="t">Neraca &amp; Solvabilitas</div><div class="h">Aset · Liabilitas · Ekuitas</div></div><div class="rsk-cw h280"><canvas id="faBsChart"></canvas></div></div>
      <div class="card"><div class="chd"><div class="t">Arus Kas TTM</div><div class="h">CFO · CFI · CFF</div></div><div class="rsk-cw h280"><canvas id="faCfChart"></canvas></div></div>
    </div>
  </div>
</template>
