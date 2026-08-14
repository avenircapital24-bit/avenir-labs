<script setup>
// Pattern Tab partial component
</script>

<template>
  <div class="view" id="v-pola" style="display:none">
    <div id="paWarn"></div>
    <div id="paBody">
      <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">Pola dideteksi dari pivot zigzag &middot; dinilai sejak bar konfirmasi &middot; * = |t| &ge; 2</div>
      <div class="card">
        <div class="chd"><div class="t">Uji Daya Prediksi Pola</div><div class="h">agregat lintas emiten berdata asli</div></div>
        <div class="qt-scroll"><table class="rsk-stat qt-table" id="paStats"></table></div>
      </div>
      <div class="card">
        <div class="chd"><div class="t">Pola pada Emiten Aktif</div><div class="h" id="paListHd">&mdash;</div></div>
        <div class="qt-scroll"><table class="rsk-stat qt-table" id="paList"></table></div>
        <div class="srcline" id="paListNote"></div>
      </div>
      <div class="card"><div class="chd"><div class="t">Ringkasan</div><div class="h">pembacaan hasil uji pola</div></div><div id="paSummary"></div></div>
    </div>
  </div>
</template>
