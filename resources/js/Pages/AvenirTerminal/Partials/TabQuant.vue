<script setup>
// Quant Tab partial component
</script>

<template>
<div class="view" id="v-quant">
  <div id="qlWarn"></div>
  <div id="qlBody">
    <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">GARCH(1,1) &amp; GJR-GARCH via maximum likelihood · proyeksi Monte Carlo · validasi Kupiec</div>

    <div class="rsk-badges" id="qlBadges"></div>
<h2 class="tg-sec">Proyeksi</h2>

<div class="card qmc tg-8" id="qmcCard">
        <div class="chd"><div class="t">Proyeksi Monte Carlo</div>
          <span class="adh-alat">
            <button type="button" class="vl-info adh-info" id="qmcInfoBtn" aria-expanded="false" aria-controls="qmcInfo">&#9432; keterangan</button>
            <span class="hr" id="qmcModel" role="group" aria-label="Model"><button type="button" data-m="garch" class="on">GARCH-t</button><button type="button" data-m="boot">Bootstrap</button></span>
          </span>
          <div class="adh-pop" id="qmcInfo" role="dialog" aria-label="Keterangan proyeksi Monte Carlo" hidden></div>
        </div>
        <div class="chd">
          <dl class="adh-kotak mc3" id="qmcKotak"></dl>
        </div>
        <div class="rsk-cw h360 qmc-grafik"><canvas id="qlFanChart"></canvas></div>
        <div class="qmc-target"><label for="qmcTarget">Harga target</label><input id="qmcTarget" type="text" inputmode="numeric" autocomplete="off" aria-describedby="qmcHasil"><span class="qmc-hasil" id="qmcHasil" aria-live="polite"></span></div>
        <ul class="adh-legenda ql-legenda" id="qmcLegenda"><li><i style="background:#22c98d"></i><i style="background:#ff5c72;margin-left:-4px"></i>Candle harian 3 bulan</li><li><i class="garis" style="background:#22c98d"></i>P95</li><li><i class="garis" style="background:var(--qmc-p75,#8fdcbc)"></i>P75</li><li><i class="garis" style="background:#4d9fff"></i>Median (P50)</li><li><i class="garis" style="background:var(--qmc-p25,#ffa3b0)"></i>P25</li><li><i class="garis" style="background:#ff5c72"></i>P5</li><li><i style="background:color-mix(in srgb,var(--text) 45%,transparent)"></i>Lintasan simulasi</li><li><i style="background:color-mix(in srgb,var(--text) 24%,transparent)"></i>Sebaran harga akhir</li><li><i class="garis" style="background:#e0a940"></i>Harga target</li></ul>
      </div>

<div class="card tg-4 tg-lebar"><div class="chd"><div class="t">Sebaran Harga Akhir</div><div class="h">GARCH-MC vs block bootstrap</div></div><table class="rsk-stat" id="qlDist"></table></div>

<h2 class="tg-sec">Volatilitas dan risiko ekor</h2>

<div class="card qpop tg-6" id="qvfCard"><div class="chd"><div class="t">Prakiraan Volatilitas</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qvfInfo" aria-expanded="false" aria-controls="qvfInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qvfInfo" role="dialog" aria-label="Keterangan prakiraan volatilitas" hidden></div></div><div class="rsk-cw h260"><canvas id="qlVolChart"></canvas></div></div>

<div class="card qpop tg-6" id="qvcCard">
        <div class="chd"><div class="t">Kerucut Volatilitas</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qvcInfo" aria-expanded="false" aria-controls="qvcInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qvcInfo" role="dialog" aria-label="Keterangan kerucut volatilitas" hidden></div></div>
        <div class="rsk-cw h300"><canvas id="qlConeChart"></canvas></div>
      </div>

<div class="card qpop tg-6" id="qekCard">
        <div class="chd"><div class="t">Risiko Ekor</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qekInfo" aria-expanded="false" aria-controls="qekInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qekInfo" role="dialog" aria-label="Keterangan risiko ekor" hidden></div></div>
        <div class="chd">
            <dl class="adh-kotak qk4" id="qekKotak"></dl>
        </div>        
        <div class="rsk-cw h260"><canvas id="qlQQChart"></canvas></div>
      </div>

<div class="card qpop tg-6" id="qrwCard">
        <div class="chd"><div class="t">Autokorelasi &amp; Uji Random Walk</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qrwInfo" aria-expanded="false" aria-controls="qrwInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qrwInfo" role="dialog" aria-label="Keterangan autokorelasi dan uji random walk" hidden></div></div>
        <div class="chd">
          <dl class="adh-kotak qk4" id="qrwKotak"></dl>
        </div>
        <div class="rsk-cw h260"><canvas id="qlAcfChart"></canvas></div>
      </div>

<h2 class="tg-sec">Musiman dan rezim</h2>

<div class="card qpop tg-8" id="qmsCard">
        <div class="chd"><div class="t">Pola Musiman</div><span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="qmsInfo" aria-expanded="false" aria-controls="qmsInfo">&#9432; keterangan</button></span><div class="adh-pop" id="qmsInfo" role="dialog" aria-label="Keterangan pola musiman" hidden></div></div>
        <div class="qms-dua"><div><div class="qms-sub">Return per bulan kalender</div><div class="rsk-cw h240"><canvas id="qlBulanChart"></canvas></div></div>
        <div><div class="qms-sub">Return harian per hari bursa</div><div class="rsk-cw h240"><canvas id="qlHariChart"></canvas></div></div></div>
      </div>

<div class="card tg-4 tg-lebar"><div class="chd"><div class="t">Deteksi Rezim Volatilitas</div><div class="h">tenang vs bergejolak</div></div><table class="rsk-stat" id="qlRegime"></table></div>

<h2 class="tg-sec">Model</h2>

<div class="card tg-4"><div class="chd"><div class="t">Parameter Model</div><div class="h">GARCH vs GJR-GARCH</div></div><table class="rsk-stat" id="qlModel"></table></div>

<div class="card tg-4">
        <div class="chd"><div class="t">Validasi Model &mdash; Backtest Kupiec</div><div class="h">proportion of failures · p &gt; 0,05 = terkalibrasi</div></div>
        <table class="rsk-stat" id="qlValid"></table>
      </div>

<div class="card tg-4 tg-ganjil">
        <div class="chd"><div class="t">Ringkasan Model</div><div class="h">pembacaan hasil estimasi</div></div>
        <div id="qlSummary"></div>
      </div>
</div>
</div>
</template>
<style scoped>
.adh-kotak.qk4
{display:grid;
  grid-template-columns:repeat(4,minmax(0,1fr)) !important;
  gap:1px;
  border-radius:6px;
  overflow:hidden;
  margin:0 0 12px;
  padding:0
}
.adh-kotak div{
  background:transparent;
  padding:3px 4px;
  margin:0;
  display:flex;
  flex-direction:column;
  justify-content:center;
  align-items:center;
  gap:2px
}
.adh-kotak dt{font-family:var(--font-sans,system-ui);font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:var(--text-dimmer,#7a808c);margin:0 0 3px}
.adh-kotak ddd{font-family:var(--font-sans,system-ui);font-size:14px;font-weight:600;color:var(--text,#e7efe9);margin:0;white-space:nowrap;font-variant-numeric:tabular-nums}

.adh-kotak.mc3{
  display:grid;grid-template-columns:repeat(3,minmax(0,1fr)) !important;gap:1px;
  border-radius:6px;overflow:hidden;margin:0 0 12px;padding:0}
</style>