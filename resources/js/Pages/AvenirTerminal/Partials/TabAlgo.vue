<script setup>
import Keterangan from './Keterangan.vue';
// Algo Tab partial component
</script>

<template>
  <div class="view" id="v-algo">
    <div id="algWarn"></div>
    <div  id="algBody">
      <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">Backtest emiten yang dibuka &middot; aturan dipilih di masa latih, dinilai di masa uji &middot; biaya 0,15% beli + 0,25% jual</div>
<div class="card tg-4">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Putusan Validasi</div>
              <div class="h">aturan teknikal vs waktu acak</div>
            </div>
          </div>
          <div id="algVerdict"></div>
        </div>

<div class="card tg-8">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Kurva Ekuitas</div>
              <div class="h" id="algEquityHd">aturan terbaik di masa latih vs Buy &amp; Hold</div>
            </div>
          </div>
          <div class="rsk-cw h300"><canvas id="algEquity"></canvas></div>
          <div class="srcline" id="algEquityNote"></div>
        </div>

<div class="card tg-12">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Papan Skor Strategi</div>
              <div class="h" id="algBoardHd">hasil di masa uji</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" onclick="scrollTableLeft(this)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button type="button" onclick="scrollTableRight(this)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="qt-scroll"><table class="rsk-stat qt-table" id="algBoard"></table></div>
        </div>

<div class="card tg-12">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Rincian Emiten Aktif</div>
              <div class="h" id="algDetailHd">&mdash;</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" onclick="scrollTableLeft(this)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button type="button" onclick="scrollTableRight(this)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="qt-scroll"><table class="rsk-stat qt-table" id="algDetail"></table></div>
        </div>

<div class="card tg-12 alg-ringkas">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Ringkasan Backtest<Keterangan nama="Ringkasan Backtest" isi="algInfo" /></div>
              <div class="h">pembacaan hasil uji</div>
            </div>
          </div>
          <div id="algSummary"></div>
        </div>
  </div>
</div>
</template>
