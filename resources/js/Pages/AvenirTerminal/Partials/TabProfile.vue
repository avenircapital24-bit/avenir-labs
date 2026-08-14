<script setup>
// Profile Tab partial component
</script>

<template>
  <div class="view" id="v-profile" style="display:none">
    <div id="pfWarn"></div>
    <div id="pfBody">
      <div class="card">
        <div class="rsk-hdr">
          <div>
            <div class="rsk-tik"><span id="pfTicker">—</span> <span class="rsk-sub" id="pfName">—</span></div>
            <div class="rsk-sub">Profil Emiten &amp; Informasi Korporasi</div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Riwayat Kinerja Kuartalan</div>
          <div class="h">perbandingan revenue &amp; laba bersih</div>
        </div>
        <div class="rsk-cw h300"><canvas id="pfQChart"></canvas></div>
      </div>
    </div>
  </div>
</template>
