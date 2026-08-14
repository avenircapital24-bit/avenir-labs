<script setup>
// Technical & Risk Tab partial component
</script>

<template>
  <div class="view" id="v-risk" style="display:none">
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
            <div class="h">rebase 0% dari awal &middot; emiten aktif tebal</div>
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
          <div class="t">Uji Sinyal Teknikal</div>
          <div class="h">selisih return vs baseline &middot; t-stat terkoreksi overlap &middot; * = |t| &ge; 2</div>
        </div>
        <div class="qt-scroll"><table class="rsk-stat qt-table" id="qtEvent"></table></div>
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
            <div class="t">Variance Ratio Multi-Horizon</div>
            <div class="h">uji Lo&ndash;MacKinlay &middot; * = |z| &ge; 1,96</div>
          </div>
          <table class="rsk-stat" id="qtVR"></table>
        </div>

        <div class="card">
          <div class="chd">
            <div class="t">Struktur Pergerakan</div>
            <div class="h">persistensi &amp; efisiensi tren</div>
          </div>
          <table class="rsk-stat" id="qtStruct"></table>
        </div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Peta Parameter MA Crossover</div>
          <div class="h">Sharpe strategi long-only &middot; sinyal T&minus;1</div>
        </div>
        <div class="qt-scroll"><table class="rsk-stat qt-heat" id="qtGrid"></table></div>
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
            <div class="t">Support &amp; Resistance</div>
            <div class="h">swing pivot &amp; pivot klasik</div>
          </div>
          <table class="rsk-stat" id="taLevels"></table>
        </div>

        <div class="card">
          <div class="chd">
            <div class="t">Diagnostik Struktur Pasar</div>
            <div class="h">trending vs mean-reverting</div>
          </div>
          <table class="rsk-stat" id="taDiag"></table>
        </div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Ringkasan Teknikal</div><div class="h">skor berbasis aturan</div></div>
        <div id="taVerdict"></div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Peta Musiman &middot; Return Bulanan</div><div class="h">hijau positif &middot; merah negatif</div></div>
        <div class="rsk-hm-scroll"><table class="rsk-hm" id="heatmapTable"></table></div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Risk / Return Summary</div></div><table class="rsk-stat" id="statTable1"></table></div>
        <div class="card"><div class="chd"><div class="t">Distribusi &amp; Tail Risk</div></div><table class="rsk-stat" id="statTable2"></table></div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Trailing Returns</div><div class="h">per periode &middot; anualisasi &radic;252 &middot; periode di luar rentang data ditandai &mdash;</div></div>
        <table class="rsk-stat" id="trailTable"></table>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Drawdown Episodes</div><div class="h">5 koreksi terdalam</div></div>
        <table class="rsk-stat" id="drawdownTable"></table>
      </div>

      <div class="rsk-tooltip" id="hmTooltip"></div>
    </div>
  </div>
</template>
