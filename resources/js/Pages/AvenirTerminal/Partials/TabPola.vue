<script setup>
import Keterangan from './Keterangan.vue';
function scrollCard(targetId, direction) {
  const table = document.getElementById(targetId);
  if (!table) return;
  const wrapper = table.closest('.table-scroll-wrapper, .qt-scroll') || table.parentElement;
  if (wrapper) {
    const distance = direction === 'left' ? -240 : 240;
    wrapper.scrollBy({ left: distance, behavior: 'smooth' });
  }
}
</script>

<template>
  <div class="view" id="v-pola">
    <div id="paWarn"></div>
    <div class="contents" id="paBody">
      <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">Pola dideteksi dari pivot zigzag &middot; dinilai sejak bar konfirmasi &middot; * = |t| &ge; 2</div>
      <div class="card">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Uji Daya Prediksi Pola</div>
            <div class="h">agregat lintas emiten berdata asli</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('paStats', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('paStats', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper qt-scroll"><table class="rsk-stat qt-table" id="paStats"></table></div>
      </div>
      <div class="card">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Pola pada Emiten Aktif</div>
            <div class="h" id="paListHd">&mdash;</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('paList', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('paList', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper qt-scroll"><table class="rsk-stat qt-table" id="paList"></table></div>
        <div class="srcline" id="paListNote"></div>
      </div>
      <div class="card">
        <div class="chd">
          <div class="t">Ringkasan<Keterangan nama="ringkasan uji pola" isi="paInfo" /></div>
          <div class="h">pembacaan hasil uji pola</div>
        </div>
        <div id="paSummary"></div>
      </div>
    </div>
  </div>
</template>
