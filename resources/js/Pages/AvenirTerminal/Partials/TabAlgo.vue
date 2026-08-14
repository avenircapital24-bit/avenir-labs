<script setup>
// Algo Tab partial component
</script>

<template>
  <div class="view" id="v-algo" style="display:none">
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
</template>
