<script setup>
// Profile Tab partial component matching PRD Avenir-Terminal-20.html
</script>

<template>
  <div class="view" id="v-profile">
    <div id="pfAlertTop"></div>
    <div id="pfBody">

      <div class="tags" id="pfTags" style="margin-bottom:16px"></div>
      <div id="pfAlert"></div>

      <div class="strip" id="pfStrip"></div>

      <div class="!grid grid-cols-1 lg:grid-cols-10 gap-4">
        
        <!-- 1. Identitas & Neraca -->
        <div class="callout lg:col-span-6">
          <div class="col">
            <h3>Identitas &amp; Klasifikasi</h3>
            <div id="pfIdent"></div>
          </div>
          <div class="col">
            <h3>Neraca Ringkas &middot; per FS Date</h3>
            <div id="pfBalance"></div>
          </div>
        </div>

        <!-- 2. Rasio Kunci (Indentasi Diperbaiki) -->
        <div class="card lg:col-span-4">
          <div class="chd">
            <div class="t">Rasio Kunci</div>
            <div class="h">TTM / kuartal terakhir</div>
          </div>
          <table class="rsk-stat" id="pfRatio"></table>
        </div>

        <!-- 3. Skor Faktor (col-span disesuaikan agar pas 4+6=10) -->
        <div class="card lg:col-span-4">
          <div class="chd">
            <div class="t">Skor Faktor Kuantitatif</div>
            <div class="h">persentil vs universe (0–100)</div>
          </div>
          <div id="pfFactors"></div>
        </div>

        <!-- 4. Tren Fundamental (diubah dari 8 ke 6 agar tidak overflow) -->
        <div class="card lg:col-span-6">
          <div class="chd">
            <div class="t">Tren Fundamental Kuartalan</div>
            <div class="h">8 kuartal terakhir &middot; data riil</div>
          </div>
          <div class="rsk-cw h300"><canvas id="pfQChart"></canvas></div>
        </div>

        <!-- 5. Profil Perusahaan -->
        <div class="card lg:col-span-10">
          <div class="chd">
            <div class="t">Profil Perusahaan</div>
            <div class="h" id="pfCoMeta">&mdash;</div>
          </div>
          <div id="pfCoDesc"></div>
        </div>

        <!-- 6. UBO (Ditambahkan col-span-4 agar berpasangan dengan Profil Perusahaan) -->
        <div class="card lg:col-span-4" id="pfUboCard" style="display:none">
          <div class="chd">
            <div class="t">Pemilik Manfaat Akhir (UBO) &amp; Struktur Pengendali</div>
            <div class="h" id="pfUboMeta">Keterbukaan Informasi &amp; Admin Input</div>
          </div>
          <div id="pfUboContent"></div>
        </div>

        <!-- 7. Struktur Pemegang Saham (Diberi col-span-10 agar full width) -->
        <div class="card lg:col-span-10">
          <div class="chd">
            <div class="t">Struktur Pemegang Saham</div>
            <div class="h" id="pfOwnAsof">&mdash;</div>
          </div>
          <div class="own-toggle" id="pfOwnToggle">
            <button data-mode="1" class="on">&gt; 1%</button><button data-mode="100">100%</button>
          </div>
          <div class="own-bar" id="pfOwnBar"></div>
          <div class="own-legend" id="pfOwnLegend"></div>
          <table class="own-table" id="pfOwnTable"></table>
          <div class="srcline" id="pfOwnSrc"></div>
        </div>

        <!-- 8. Peer Sub-Industri (Diberi col-span-5 agar setengah layar) -->
        <div class="card lg:col-span-5">
          <div class="chd">
            <div class="t">Peer Sub-Industri</div>
            <div class="h">urut skor komposit</div>
          </div>
          <div class="peerlist" id="pfPeers"></div>
        </div>

        <!-- 9. Posisi di Universe (Diberi col-span-5 agar setengah layar) -->
        <div class="card lg:col-span-5">
          <div class="chd">
            <div class="t">Posisi di Universe</div>
          </div>
          <table class="rsk-stat" id="pfRank"></table>
        </div>

      </div>
    </div>
  </div>
</template>