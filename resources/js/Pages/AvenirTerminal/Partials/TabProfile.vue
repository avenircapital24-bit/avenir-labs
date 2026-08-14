<script setup>
// Profile Tab partial component
</script>

<template>
  <div class="view" id="v-profile" style="display:none">
    <div id="pfAlertTop"></div>
    <div id="pfBody">

      <div class="tags" id="pfTags" style="margin-bottom:16px"></div>
      <div id="pfAlert"></div>

      <div class="strip" id="pfStrip"></div>

      <div class="callout">
        <div class="col">
          <h3>Identitas &amp; Klasifikasi</h3>
          <div id="pfIdent"></div>
        </div>
        <div class="col">
          <h3>Neraca Ringkas &middot; per FS Date</h3>
          <div id="pfBalance"></div>
        </div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Rasio Kunci</div><div class="h">TTM / kuartal terakhir</div></div><table class="rsk-stat" id="pfRatio"></table></div>
        <div class="card"><div class="chd"><div class="t">Skor Faktor Kuantitatif</div><div class="h">persentil vs universe (0–100)</div></div><div id="pfFactors"></div></div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Struktur Pemegang Saham &amp; Manajemen</div><div class="h">rekap data emiten</div></div>
        <div id="pfInfo"></div>
      </div>

    </div>
  </div>
</template>
