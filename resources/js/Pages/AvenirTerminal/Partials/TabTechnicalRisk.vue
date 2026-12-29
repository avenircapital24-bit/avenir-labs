<script setup>
import { defineAsyncComponent, onBeforeUnmount, onMounted, ref } from 'vue';
import ProyeksiHarga from './ProyeksiHarga.vue';

function scrollCard(targetId, direction) {
  const table = document.getElementById(targetId);
  if (!table) return;
  const wrapper = table.closest('.table-scroll-wrapper, .qt-scroll, .rsk-hm-scroll') || table.parentElement;
  if (wrapper) {
    const distance = direction === 'left' ? -240 : 240;
    wrapper.scrollBy({ left: distance, behavior: 'smooth' });
  }
}

/* Panel grafik beserta mesinnya baru diunduh saat menu Technical dibuka pertama kali. */
const PanelGrafik = defineAsyncComponent(() => import('./Teknikal/PanelGrafik.vue')), dibuka = ref(false);
const lihat = e => { if (e.detail?.view === 'risk') dibuka.value = true; };
onMounted(() => { window.addEventListener('terminal-tab-switching', lihat); window.addEventListener('terminal-tab-switched', lihat); });
onBeforeUnmount(() => { window.removeEventListener('terminal-tab-switching', lihat); window.removeEventListener('terminal-tab-switched', lihat); });
</script>

<template>
  <div class="view" id="v-risk">
    <PanelGrafik v-if="dibuka" />
    <div v-else class="card gt-tunggu"></div>
    <!-- Kotak pemilih grup saham milik mesin Terminal -->
    <div class="ch-fxpanel grp-mgr" id="chGrpPanel"></div>
    <ProyeksiHarga />
    <div id="riskBody" class="contents">
      <!--Sumber & Badges -->
      <div class="rsk-badges" id="badgeStrip"></div>

<div class="srcline">Sumber: harga penutupan harian &middot; metrik diannualisasi &radic;252 &middot; Rf 5,75%</div>

<h2 class="tg-sec">Risiko</h2>

<div class="card tg-6">
        <div class="chd">
          <div class="t">Drawdown dari Puncak &middot; Underwater</div>
          <span class="cr" data-chart="ddChart">
            <button data-b="252">1Y</button>
            <button data-b="756">3Y</button>
            <button data-b="1260">5Y</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h">max DD merah tua</div>
        </div>
        <div class="rsk-cw h260"><canvas id="ddChart"></canvas></div>
      </div>

<div class="card adh tg-6" id="histCard">
        <div class="chd">
          <div class="t">Distribusi Return Harian</div>
          <span class="cr" id="histRange" role="group" aria-label="Periode">
            <button type="button" data-b="63">3M</button>
            <button type="button" data-b="126">6M</button>
            <button type="button" data-b="252">1Y</button>
            <button type="button" data-b="756">3Y</button>
            <button type="button" data-b="1260">5Y</button>
            <button type="button" data-b="0" class="on">ALL</button>
          </span>
          <div class="h" id="histNote"></div>
        </div>
        <div class="rsk-cw h260 adh-grafik"><canvas id="histChart"></canvas></div>
        <ul class="adh-legenda"><li><i style="background:var(--adh-naik)"></i>Hari naik</li><li><i style="background:var(--adh-turun)"></i>Hari turun</li><li><i style="background:var(--adh-datar)"></i>Harga tidak berubah</li><li><i class="garis" style="background:var(--adh-normal)"></i>Distribusi normal</li><li><i class="garis" style="background:var(--adh-var)"></i>VaR 95%</li></ul>
        <div class="chd">
          <dl class="adh-kotak" id="histKotak"></dl>
        </div>
      </div>

<div class="card tg-4">
        <div class="chd">
          <div class="t">Rolling Volatility &middot; 20h Annualized</div>
          <span class="cr" data-chart="volRollChart">
            <button data-b="252">1Y</button>
            <button data-b="756">3Y</button>
            <button data-b="1260">5Y</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h">&sigma; harian &times; &radic;252</div>
        </div>
        <div class="rsk-cw h260"><canvas id="volRollChart"></canvas></div>
      </div>

<div class="card tg-4">
        <div class="chd">
          <div class="t">Rolling Sharpe &middot; 60h</div>
          <span class="cr" data-chart="sharpeRollChart">
            <button data-b="252">1Y</button>
            <button data-b="756">3Y</button>
            <button data-b="1260">5Y</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="rsk-rf"><span>Rf</span><input type="range" id="rfSlider" min="0" max="12" step="0.25" value="5.75"><b id="rfVal">5.75%</b></div>
        </div>
        <div class="rsk-cw h260"><canvas id="sharpeRollChart"></canvas></div>
      </div>

<div class="card tg-4 tg-ganjil">
        <div class="chd">
          <div class="t">Autokorelasi Return &middot; ACF</div>
          <div class="h">lag 1&ndash;10 &middot; momentum vs reversal</div>
        </div>
        <div class="rsk-cw h300"><canvas id="hAcfChart"></canvas></div>
      </div>

<h2 class="tg-sec">Return</h2>

<div class="card tg-7">
        <div class="chd">
          <div class="t">Perbandingan Return Kumulatif</div>
          <span class="cr" data-chart="hCmpChart">
            <button data-b="252">1Y</button>
            <button data-b="756">3Y</button>
            <button data-b="1260">5Y</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h" id="hCmpSub">rebase 0% dari awal &middot; peer sub-industri &middot; emiten aktif tebal</div>
        </div>
        <div class="rsk-cw h300"><canvas id="hCmpChart"></canvas></div>
      </div>

<div class="card tg-5" >
        <div class="chd">
          <div class="chd-left">
            <div class="t">Trailing Returns</div>
            <div class="h">per periode &middot; anualisasi &radic;252 &middot; periode di luar rentang data ditandai &mdash;</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('trailTable', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('trailTable', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper"><table class="rsk-stat" id="trailTable"></table></div>
      </div>

<div class="card tg-7">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Peta Musiman &middot; Return Bulanan</div>
            <div class="h">hijau positif &middot; merah negatif</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('heatmapTable', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('heatmapTable', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper rsk-hm-scroll"><table class="rsk-hm" id="heatmapTable"></table></div>
      </div>

<div class="card tg-5">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Drawdown Episodes</div>
            <div class="h">5 koreksi terdalam</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('drawdownTable', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('drawdownTable', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper"><table class="rsk-stat" id="drawdownTable"></table></div>
      </div>

<h2 class="tg-sec">Statistik</h2>

<div class="card tg-4">
        <div class="chd">
          <div class="chd-left"><div class="t">Risk / Return Summary</div></div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('statTable1', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('statTable1', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper"><table class="rsk-stat" id="statTable1"></table></div>
      </div>

<div class="card tg-4">
        <div class="chd">
          <div class="chd-left"><div class="t">Distribusi &amp; Tail Risk</div></div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('statTable2', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('statTable2', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper"><table class="rsk-stat" id="statTable2"></table></div>
      </div>

<div class="card tg-4 tg-ganjil">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Struktur Pergerakan</div>
            <div class="h">persistensi &amp; efisiensi tren</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('qtStruct', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('qtStruct', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper"><table class="rsk-stat" id="qtStruct"></table></div>
      </div>

<h2 class="tg-sec">Teknikal</h2>

<div class="card tg-4">
        <div class="chd"><div class="t">Ringkasan Teknikal</div><div class="h">skor berbasis aturan</div></div>
        <div id="taVerdict"></div>
      </div>

<div class="card tg-4">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Support &amp; Resistance</div>
            <div class="h">swing pivot &amp; pivot klasik</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('taLevels', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('taLevels', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper"><table class="rsk-stat" id="taLevels"></table></div>
      </div>

<div class="card tg-4 tg-ganjil">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Diagnostik Struktur Pasar</div>
            <div class="h">trending vs mean-reverting</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('taDiag', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('taDiag', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper"><table class="rsk-stat" id="taDiag"></table></div>
      </div>

<h2 class="tg-sec">Uji sinyal<span>return 5 hari ke depan dan daya prediksi</span></h2>

<div class="card tg-3">
        <div class="chd">
          <div class="t">Return 5 Hari per Level RSI</div>
          <div class="h">rata-rata forward return</div>
        </div>
        <div class="rsk-cw h260"><canvas id="qtRsiBucket"></canvas></div>
      </div>

<div class="card tg-3">
        <div class="chd">
          <div class="t">Return 5 Hari per %B Bollinger</div>
          <div class="h">posisi dalam band</div>
        </div>
        <div class="rsk-cw h260"><canvas id="qtPbBucket"></canvas></div>
      </div>

<div class="card tg-3">
        <div class="chd">
          <div class="t">Return 5 Hari per Kekuatan Tren</div>
          <div class="h">bucket ADX</div>
        </div>
        <div class="rsk-cw h260"><canvas id="qtAdxBucket"></canvas></div>
        </div>

<div class="card tg-3">
        <div class="chd">
          <div class="t">Return 5 Hari per Rezim Volatilitas</div>
          <div class="h">bucket volatilitas rolling</div>
        </div>
        <div class="rsk-cw h260"><canvas id="qtVolBucket"></canvas></div>
      </div>

<div class="card tg-8">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Uji Sinyal Teknikal</div>
            <div class="h">selisih return vs baseline &middot; t-stat terkoreksi overlap &middot; * = |t| &ge; 2</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('qtEvent', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('qtEvent', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper qt-scroll"><table class="rsk-stat qt-table" id="qtEvent"></table></div>
      </div>

<div class="card tg-4 tg-lebar">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Variance Ratio Multi-Horizon</div>
            <div class="h">uji Lo&ndash;MacKinlay &middot; * = |z| &ge; 1,96</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('qtVR', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('qtVR', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper"><table class="rsk-stat" id="qtVR"></table></div>
      </div>

<div class="card tg-8">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Peta Parameter MA Crossover</div>
            <div class="h">Sharpe strategi long-only &middot; sinyal T&minus;1</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('qtGrid', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('qtGrid', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper qt-scroll"><table class="rsk-stat qt-heat" id="qtGrid"></table></div>
        <div class="srcline" id="qtGridNote"></div>
      </div>

<div class="card tg-4 tg-lebar">
        <div class="chd">
          <div class="t">Ringkasan Kuantitatif</div>
          <div class="h">apa yang lolos uji, apa yang tidak</div>
        </div>
        <div id="qtSummary"></div>
      </div>
<div class="rsk-tooltip" id="hmTooltip"></div>
    </div>
  </div>
</template>

<style>
/* Kartu distribusi return harian — gaya mengikuti kartu terminal & PRD */
.adh{--adh-naik:#1e9e6a;--adh-turun:#c0424f;--adh-datar:#6f7b77;--adh-normal:#e3b341;--adh-var:#e8834a}
.adh .chd{position:relative;margin-bottom:12px;display:flex;align-items:center;justify-content:center;flex-wrap:nowrap;gap:10px}
.adh-alat{display:inline-flex;align-items:center;gap:10px;margin-left:auto;flex-shrink:0}

/* Tombol Switch Periode .hr */
.hr {
  display: inline-flex !important;
  align-items: center !important;
  gap: 3px !important;
  margin-left: auto;
  user-select: none
}

.hr button {
  background: #09100e !important;
  border: 1px solid var(--border, #23322d) !important;
  color: var(--text-dim, #8fa09a) !important;
  padding: 3px 8px !important;
  font-size: 10.5px !important;
  font-family: var(--font-sans, system-ui) !important;
  font-weight: 500 !important;
  cursor: pointer !important;
  line-height: 1 !important;
  height: 24px !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  transition: all .15s ease !important;
  white-space: nowrap !important
}

.hr button:hover {
  color: var(--text, #e7efe9) !important;
  border-color: rgba(53, 208, 111, 0.4) !important;
  background: rgba(53, 208, 111, 0.08) !important
}

.hr button.on{background:rgba(53,208,111,0.16) !important;border-color:var(--green,#35d06f) !important;color:var(--green,#35d06f) !important;font-weight:700 !important}

.adh-catatan{font-family:var(--font-sans,system-ui);font-size:10.5px;color:var(--text-dim,#8fa09a);margin:0 0 10px}
.adh-catatan:empty{display:none}
.adh-kotak{
  display:grid;
  grid-template-columns:repeat(3,minmax(0,1fr));
  border-radius:6px;
  overflow:hidden;
  margin:0 0 12px;padding:0}
.adh-kotak div{padding:3px 4px;margin:0;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:2px}
.adh-kotak dt{font-family:var(--font-sans,system-ui);font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:var(--text-dimmer,#7a808c);margin:0 0 3px}
.adh-kotak dd{font-family:var(--font-sans,system-ui);font-size:14px;font-weight:600;color:var(--text,#e7efe9);margin:0;white-space:nowrap;font-variant-numeric:tabular-nums}
.adh-legenda{display:flex;flex-wrap:wrap;gap:4px 14px;list-style:none;margin:8px 0 0;padding:0;font-family:var(--font-sans,system-ui);font-size:9.5px;color:var(--text-dimmer,#7a808c)}
.adh-legenda li{display:inline-flex;align-items:center;gap:6px}
.adh-legenda i{display:inline-block;width:9px;height:9px;border-radius:2px}
.adh-legenda i.garis{width:14px;height:2px;border-radius:0}
.adh.adh-kosong .adh-grafik,.adh.adh-kosong .adh-legenda,.adh.adh-kosong .adh-kotak{display:none}

@media(max-width:768px){
  .adh .chd{flex-wrap:wrap;gap:8px}
  .adh-alat{margin-left:0;width:100%;justify-content:space-between}
  .hr button{padding:2px 6px !important;font-size:9.5px !important}
}
@media(max-width:700px){
  .adh-kotak{grid-template-columns:repeat(3,minmax(0,1fr))}
  .adh-kotak div{padding:8px 9px}
  .adh-kotak dd{font-size:13px}
}
</style>
