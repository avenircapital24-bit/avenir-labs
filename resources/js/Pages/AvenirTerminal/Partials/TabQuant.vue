<script setup>
// Quant Tab partial component
</script>

<template>
<div class="view" id="v-quant">
  <div class="qpasar"><span class="qpasar-l">Emiten</span><span class="hr" id="qlPasar" role="group" aria-label="Pilih emiten tab Quant"><button type="button" data-q="" class="on" id="qlPasarBEI">BEI</button><button type="button" data-q="NVDA">NVDA</button><button type="button" data-q="AAPL">AAPL</button><button type="button" data-q="GOOGL">GOOGL</button><button type="button" data-q="MSFT">MSFT</button><button type="button" data-q="AMZN">AMZN</button></span><span class="qpasar-n" id="qlPasarNama"></span></div>
  <div id="qlWarn"></div>
  <div id="qlBody">
    <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">GARCH(1,1) &amp; GJR-GARCH via maximum likelihood · proyeksi Monte Carlo · validasi Kupiec</div>

    <div class="rsk-badges" id="qlBadges"></div>

    <div class="card qmc" id="qmcCard">
      <div class="chd"><div class="t">Proyeksi Monte Carlo</div>
        <span class="adh-alat">
          <button type="button" class="vl-info adh-info" id="qmcInfoBtn" aria-expanded="false" aria-controls="qmcInfo">&#9432; keterangan</button>
          <span class="hr" id="qmcModel" role="group" aria-label="Model"><button type="button" data-m="garch" class="on">GARCH-t</button><button type="button" data-m="boot">Bootstrap</button></span>
        </span>
        <div class="adh-pop" id="qmcInfo" role="dialog" aria-label="Keterangan proyeksi Monte Carlo" hidden></div>
      </div>
      <dl class="adh-kotak" id="qmcKotak"></dl>
      <div class="rsk-cw h360 qmc-grafik"><canvas id="qlFanChart"></canvas></div>
      <div class="qmc-target"><label for="qmcTarget">Harga target</label><input id="qmcTarget" type="text" inputmode="numeric" autocomplete="off" aria-describedby="qmcHasil"><span class="qmc-hasil" id="qmcHasil" aria-live="polite"></span></div>
      <ul class="adh-legenda ql-legenda" id="qmcLegenda"><li><i style="background:#22c98d"></i><i style="background:#ff5c72;margin-left:-4px"></i>Candle harian 3 bulan</li><li><i class="garis" style="background:#22c98d"></i>P95</li><li><i class="garis" style="background:#8fdcbc"></i>P75</li><li><i class="garis" style="background:#4d9fff"></i>Median (P50)</li><li><i class="garis" style="background:#ffa3b0"></i>P25</li><li><i class="garis" style="background:#ff5c72"></i>P5</li><li><i style="background:rgba(255,255,255,.35)"></i>Lintasan simulasi</li><li><i style="background:rgba(255,255,255,.2)"></i>Sebaran harga akhir</li><li><i class="garis" style="background:#e0a940"></i>Harga target</li></ul>
    </div>

    <div class="rsk-grid2">
      <div class="card"><div class="chd"><div class="t">Sebaran Harga Akhir</div><div class="h">GARCH-MC vs block bootstrap</div></div><table class="rsk-stat" id="qlDist"></table></div>
      <div class="card qpop" id="qvfCard"><div class="chd"><div class="t">Prakiraan Volatilitas</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qvfInfo" aria-expanded="false" aria-controls="qvfInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qvfInfo" role="dialog" aria-label="Keterangan prakiraan volatilitas" hidden></div></div><div class="rsk-cw h260"><canvas id="qlVolChart"></canvas></div></div>
    </div>

    <div class="card qpop" id="qvcCard">
      <div class="chd"><div class="t">Kerucut Volatilitas</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qvcInfo" aria-expanded="false" aria-controls="qvcInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qvcInfo" role="dialog" aria-label="Keterangan kerucut volatilitas" hidden></div></div>
      <div class="rsk-cw h300"><canvas id="qlConeChart"></canvas></div>
    </div>


    <div class="rsk-grid2">
      <div class="card qpop" id="qekCard">
        <div class="chd"><div class="t">Risiko Ekor</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qekInfo" aria-expanded="false" aria-controls="qekInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qekInfo" role="dialog" aria-label="Keterangan risiko ekor" hidden></div></div>
        <dl class="adh-kotak qk4" id="qekKotak"></dl>
        <div class="rsk-cw h260"><canvas id="qlQQChart"></canvas></div>
      </div>
      <div class="card qpop" id="qrwCard">
        <div class="chd"><div class="t">Autokorelasi &amp; Uji Random Walk</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qrwInfo" aria-expanded="false" aria-controls="qrwInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qrwInfo" role="dialog" aria-label="Keterangan autokorelasi dan uji random walk" hidden></div></div>
        <dl class="adh-kotak qk4" id="qrwKotak"></dl>
        <div class="rsk-cw h260"><canvas id="qlAcfChart"></canvas></div>
      </div>
    </div>

    <div class="card qpop" id="qmsCard">
      <div class="chd"><div class="t">Pola Musiman</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qmsInfo" aria-expanded="false" aria-controls="qmsInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qmsInfo" role="dialog" aria-label="Keterangan pola musiman" hidden></div></div>
      <div class="qms-dua"><div><div class="qms-sub">Return per bulan kalender</div><div class="rsk-cw h240"><canvas id="qlBulanChart"></canvas></div></div>
      <div><div class="qms-sub">Return harian per hari bursa</div><div class="rsk-cw h240"><canvas id="qlHariChart"></canvas></div></div></div>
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
<section class="view" id="v-sektor">
  <div id="skWarn"></div>
  <div id="skBody">
    <div class="card"><div class="chd"><div class="t">Kinerja Sektor</div>
      <div class="h" id="skKinSub"></div></div><div class="rsk-cw h300"><canvas id="skKinChart"></canvas></div></div>
    <div class="card"><div class="chd"><div class="t">Peta Rotasi Sektor</div>
      <div class="h">return tiap sektor per periode &middot; hijau memimpin, merah tertinggal</div></div>
      <div class="skscroll"><table class="tb" id="skRot"></table></div></div>
    <div class="card"><div class="chd"><div class="t">Korelasi Antar Sektor</div>
      <div class="h">seberapa searah gerak hariannya &middot; angka mendekati 1 berarti bergerak bersama</div></div>
      <div class="skscroll"><table class="tb" id="skKor"></table></div></div>
    <div class="card"><div class="chd"><div class="t">Posisi Emiten terhadap Sektornya</div>
      <div class="h" id="skRelSub"></div></div><div class="rsk-cw h300"><canvas id="skRelChart"></canvas></div></div>
    <div class="card"><div class="chd"><div class="t">Beta &amp; Korelasi terhadap Sektor</div>
      <div class="h">seberapa besar gerak emiten dijelaskan sektornya</div></div>
      <table class="tb" id="skBeta"></table></div>
    <div class="card"><div class="chd"><div class="t">Ringkasan Sektor</div></div>
      <div class="note" id="skNote"></div></div>
  </div>
</template>
