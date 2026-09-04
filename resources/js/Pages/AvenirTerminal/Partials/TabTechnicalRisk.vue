<script setup>
function scrollCard(targetId, direction) {
  const table = document.getElementById(targetId);
  if (!table) return;
  const wrapper = table.closest('.table-scroll-wrapper, .qt-scroll, .rsk-hm-scroll') || table.parentElement;
  if (wrapper) {
    const distance = direction === 'left' ? -240 : 240;
    wrapper.scrollBy({ left: distance, behavior: 'smooth' });
  }
}
</script>

<template>
  <div class="view" id="v-risk">
    <div id="riskWarn"></div>
    <div id="riskBody">
      <div class="srcline">Sumber: harga penutupan harian &middot; metrik diannualisasi &radic;252 &middot; Rf 5,75%</div>

      <div class="rsk-badges" id="badgeStrip"></div>

      <div class="rsk-grid2">
        <div class="card">
          <div class="chd">
            <div class="t">Drawdown dari Puncak &middot; Underwater</div>
            <span class="cr" data-chart="ddChart">
              <button data-b="252">1T</button>
              <button data-b="756">3T</button>
              <button data-b="1260">5T</button>
              <button data-b="0" class="on">ALL</button>
            </span>
            <div class="h">max DD merah tua</div>
          </div>
          <div class="rsk-cw h260"><canvas id="ddChart"></canvas></div>
        </div>

        <div class="card">
          <div class="chd">
            <div class="t">Distribusi Return Harian</div>
            <div class="h" id="histNote"></div>
          </div>
          <div class="rsk-cw h260"><canvas id="histChart"></canvas></div>
        </div>
      </div>

      <div class="rsk-grid2">
        <div class="card">
          <div class="chd">
            <div class="t">Rolling Volatility &middot; 20h Annualized</div>
            <span class="cr" data-chart="volRollChart">
              <button data-b="252">1T</button>
              <button data-b="756">3T</button>
              <button data-b="1260">5T</button>
              <button data-b="0" class="on">ALL</button>
            </span>
            <div class="h">&sigma; harian &times; &radic;252</div>
          </div>
          <div class="rsk-cw h260"><canvas id="volRollChart"></canvas></div>
        </div>

        <div class="card">
          <div class="chd">
            <div class="t">Rolling Sharpe &middot; 60h</div>
            <span class="cr" data-chart="sharpeRollChart">
              <button data-b="252">1T</button>
              <button data-b="756">3T</button>
              <button data-b="1260">5T</button>
              <button data-b="0" class="on">ALL</button>
            </span>
            <div class="rsk-rf"><span>Rf</span><input type="range" id="rfSlider" min="0" max="12" step="0.25" value="5.75"><b id="rfVal">5.75%</b></div>
          </div>
          <div class="rsk-cw h260"><canvas id="sharpeRollChart"></canvas></div>
        </div>
      </div>

      <div class="rsk-grid2">
        <div class="card">
          <div class="chd">
            <div class="t">Perbandingan Return Kumulatif</div>
            <span class="cr" data-chart="hCmpChart">
              <button data-b="252">1T</button>
              <button data-b="756">3T</button>
              <button data-b="1260">5T</button>
              <button data-b="0" class="on">ALL</button>
            </span>
            <div class="h" id="hCmpSub">rebase 0% dari awal &middot; peer sub-industri &middot; emiten aktif tebal</div>
          </div>
          <div class="rsk-cw h300"><canvas id="hCmpChart"></canvas></div>
        </div>

        <div class="card">
          <div class="chd">
            <div class="t">Autokorelasi Return &middot; ACF</div>
            <div class="h">lag 1&ndash;10 &middot; momentum vs reversal</div>
          </div>
          <div class="rsk-cw h300"><canvas id="hAcfChart"></canvas></div>
        </div>
      </div>

      <div class="card">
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

      <div class="rsk-grid2">
        <div class="card">
          <div class="chd">
            <div class="t">Return 5 Hari per Level RSI</div>
            <div class="h">rata-rata forward return</div>
          </div>
          <div class="rsk-cw h260"><canvas id="qtRsiBucket"></canvas></div>
        </div>

        <div class="card">
          <div class="chd">
            <div class="t">Return 5 Hari per %B Bollinger</div>
            <div class="h">posisi dalam band</div>
          </div>
          <div class="rsk-cw h260"><canvas id="qtPbBucket"></canvas></div>
        </div>
      </div>

      <div class="rsk-grid2">
        <div class="card">
          <div class="chd">
            <div class="t">Return 5 Hari per Kekuatan Tren</div>
            <div class="h">bucket ADX</div>
          </div>
          <div class="rsk-cw h260"><canvas id="qtAdxBucket"></canvas></div>
        </div>

        <div class="card">
          <div class="chd">
            <div class="t">Return 5 Hari per Rezim Volatilitas</div>
            <div class="h">bucket volatilitas rolling</div>
          </div>
          <div class="rsk-cw h260"><canvas id="qtVolBucket"></canvas></div>
        </div>
      </div>

      <div class="rsk-grid2">
        <div class="card">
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

        <div class="card">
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
      </div>

      <div class="card">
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

      <div class="card">
        <div class="chd">
          <div class="t">Ringkasan Kuantitatif</div>
          <div class="h">apa yang lolos uji, apa yang tidak</div>
        </div>
        <div id="qtSummary"></div>
      </div>

      <div class="rsk-grid2">
        <div class="card">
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

        <div class="card">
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
      </div>

      <div class="card">
        <div class="chd"><div class="t">Ringkasan Teknikal</div><div class="h">skor berbasis aturan</div></div>
        <div id="taVerdict"></div>
      </div>

      <div class="card">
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

      <div class="rsk-grid2">
        <div class="card">
          <div class="chd">
            <div class="chd-left"><div class="t">Risk / Return Summary</div></div>
            <div class="chd-scroll-arrows">
              <button @click="scrollCard('statTable1', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button @click="scrollCard('statTable1', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="table-scroll-wrapper"><table class="rsk-stat" id="statTable1"></table></div>
        </div>

        <div class="card">
          <div class="chd">
            <div class="chd-left"><div class="t">Distribusi &amp; Tail Risk</div></div>
            <div class="chd-scroll-arrows">
              <button @click="scrollCard('statTable2', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button @click="scrollCard('statTable2', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="table-scroll-wrapper"><table class="rsk-stat" id="statTable2"></table></div>
        </div>
      </div>

      <div class="card">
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

      <div class="card">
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

      <div class="rsk-tooltip" id="hmTooltip"></div>
    </div>
  </div>
</template>
