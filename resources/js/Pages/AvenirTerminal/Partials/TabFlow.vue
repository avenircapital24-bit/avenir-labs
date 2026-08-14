<script setup>
// Flow Analysis Tab partial component
</script>

<template>
  <div class="view" id="v-flow" style="display:none">
    <div id="flowWarn"></div>
    <div id="flowBody">

      <div class="flow-gauge-card card">
        <div class="chd"><div class="t">Broker Action</div><div class="h" id="flowRange">&mdash;</div></div>
        <div class="fl-gauge"><div class="fl-track"><i id="flGaugeMark"></i></div>
          <div class="fl-scale"><span>Big Dist</span><span>Neutral</span><span>Big Acc</span></div>
        </div>
        <div class="fl-verdict" id="flVerdict"></div>
      </div>

      <div class="rsk-badges" id="flowBadges"></div>

      <div class="card">
        <div class="chd"><div class="t">Broker Summary</div><div class="h">nilai &middot; lot &middot; frekuensi &middot; harga rata-rata</div></div>
        <div class="fl-sumwrap">
          <table class="rsk-stat fl-sum" id="flowSummary"></table>
        </div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Broker Distribution</div><div class="h">pembeli bersih (kiri) vs penjual bersih (kanan) &middot; panjang bar = nilai net</div></div>
        <div id="flowDist"></div>
        <div class="fl-legend">
          <span><i style="background:#b794f6"></i>Domestik</span>
          <span><i style="background:#22c98d"></i>BUMN</span>
          <span><i style="background:#ff5c72"></i>Asing</span>
          <span><i style="background:#7a808c"></i>Tidak terklasifikasi</span>
        </div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Broker Flow &middot; Net Kumulatif</div><div class="h">akumulasi nilai net per broker sepanjang periode</div></div>
        <div class="rsk-cw h300"><canvas id="flowBrokerChart"></canvas></div>
        <div class="fl-chips" id="flowChips"></div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Foreign Flow Harian</div><div class="h">net beli asing &middot; miliar IDR</div></div><div class="rsk-cw h260"><canvas id="flowForeignChart"></canvas></div></div>
        <div class="card"><div class="chd"><div class="t">Foreign Flow Kumulatif</div><div class="h">akumulasi net asing</div></div><div class="rsk-cw h260"><canvas id="flowForeignCum"></canvas></div></div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Posisi &amp; P/L Broker</div><div class="h">harga rata-rata vs harga terakhir &middot; lot = 100 lembar</div></div>
        <div class="fl-sumwrap"><table class="rsk-stat fl-sum" id="flPL"></table></div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Net per Kohort Broker</div><div class="h">institusi &middot; ritel &middot; campuran</div></div><div class="rsk-cw h260"><canvas id="flCohortChart"></canvas></div></div>
        <div class="card"><div class="chd"><div class="t">Asing vs Domestik &middot; Kumulatif</div><div class="h">akumulasi net sepanjang periode</div></div><div class="rsk-cw h260"><canvas id="flOriginChart"></canvas></div></div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Net Flow vs Harga</div><div class="h">batang = net broker &middot; garis = harga penutupan</div></div>
        <div class="rsk-cw h300"><canvas id="flNetPriceChart"></canvas></div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Mikrostruktur Aliran</div><div class="h">konsentrasi &middot; momentum &middot; lead-lag</div></div><table class="rsk-stat" id="flMicro"></table></div>
        <div class="card"><div class="chd"><div class="t">Rotasi Broker</div><div class="h">berbalik arah antar paruh periode</div></div><table class="rsk-stat" id="flRotasi"></table></div>
      </div>

      <div class="card" id="flowAnalysisCard">
        <div class="chd"><div class="t">Analisis</div><div class="h">interpretasi otomatis dari data broker &amp; foreign flow</div></div>
        <div id="flowAnalysis"></div>
      </div>

    </div>
  </div>
</template>
