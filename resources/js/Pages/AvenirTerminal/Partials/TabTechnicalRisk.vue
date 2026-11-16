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
    <!-- Interactive Stock Price Chart Card (DESKTOP & MOBILE RESPONSIVE) -->
    <div class="card tvcard">
      <div class="ch-legend order-1"><div class="ch-row0" id="chLegend"></div></div>
      
      <!-- Chart Canvas Container (CLICKABLE TO OPEN TRADINGVIEW FULLSCREEN ON DESKTOP & MOBILE) -->
      <div id="chWrap" @click="handleOpenTvModal" class="cursor-pointer relative group order-2" title="Klik grafik untuk membuka TradingView Fullscreen">
        <div class="ch-tools" id="chTools"></div>
        <canvas id="avChart"></canvas>
        <!-- Subtle hover overlay hint on desktop -->
        <div class="hidden md:flex absolute top-2 right-2 opacity-0 group-hover:opacity-100 transition-opacity bg-black/70 backdrop-blur text-emerald-400 text-[10px] font-mono font-bold px-2.5 py-1 rounded-none border border-emerald-500/30 pointer-events-none items-center gap-1.5 shadow-lg">
          <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
            <path d="M4 4h6v2H6v4H4V4zm16 0h-6v2h4v4h2V4zM4 20h6v-2H6v-4H4v6zm16 0h-6v-2h4v-4h2v6z"/>
          </svg>
          <span>Klik untuk Fullscreen TradingView</span>
        </div>
      </div>

      <!-- Desktop Bottom Toolbar (hidden on mobile - placed below chart) -->
      <div class="ch-bar hidden md:flex items-center justify-between gap-2 mt-2 pt-2 border-t border-gray-800/60 order-3">
        <div class="flex items-center gap-2 overflow-x-auto no-scrollbar py-0.5">
          <span class="ch-grp shrink-0" id="chRange"><button data-r="1W">1W</button><button data-r="1M">1M</button><button data-r="3M">3M</button><button data-r="YTD">YTD</button><button data-r="1Y" class="on">1Y</button><button data-r="3Y">3Y</button><button data-r="5Y">5Y</button><button data-r="ALL">ALL</button></span>
          <span class="ch-sep shrink-0"></span>
          <span class="ch-grp shrink-0" id="chInterval"><button data-tf="D" class="on">D</button><button data-tf="W">W</button><button data-tf="M">M</button></span>
          <span class="ch-sep shrink-0"></span>
          <!-- Candle vs Line Mode Toggle -->
          <span class="ch-grp shrink-0" id="chType">
            <button data-t="candle" title="Candlestick Chart">
              <svg class="w-3.5 h-3.5 inline-block" viewBox="0 0 24 24" fill="currentColor">
                <path d="M9 4h2v2h2v10h-2v4H9v-4H7V6h2V4zm-1 4v6h4V8H8zm8-6h2v4h2v6h-2v8h-2v-8h-2V6h2V2zm-1 6v2h4V8h-4z"/>
              </svg>
            </button>
            <button data-t="area" title="Line Chart" class="on">
              <svg class="w-3.5 h-3.5 inline-block" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 17l6-6 4 4 8-8"/>
              </svg>
            </button>
          </span>
        </div>

        <div class="flex items-center gap-2 ml-auto shrink-0">
          <!-- Stockbit-Style TradingView Fullscreen Action Icon Button -->
          <button type="button" id="btnFullTv" @click="handleOpenTvModal" title="TradingView Interactive Fullscreen Chart" class="tv-fullscreen-btn flex items-center justify-center p-2 bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 border border-emerald-500/40 rounded-none transition-all cursor-pointer shadow-sm">
            <svg class="w-4 h-4 text-emerald-400" viewBox="0 0 24 24" fill="currentColor">
              <path d="M4 4h6v2H6v4H4V4zm16 0h-6v2h4v4h2V4zM4 20h6v-2H6v-4H4v6zm16 0h-6v-2h4v-4h2v6z"/>
            </svg>
          </button>
        </div>

        <div class="ch-fxpanel" id="chFxPanel"></div>
        <div class="ch-fxpanel ind-mgr" id="chIndMgr"></div>
        <div class="ch-fxpanel grp-mgr" id="chGrpPanel"></div>
      </div>

      <!-- Stockbit Mobile Bottom Range & Tools Bar (block md:hidden - 1:1 Gambar 3) -->
      <div class="flex md:hidden items-center justify-between gap-2 mt-2 pt-2 border-t border-gray-800/60 px-1 order-3" id="mChBar">
        <div class="flex items-center gap-1 overflow-x-auto no-scrollbar py-1 shrink min-w-0" id="chRangeMobile" style="-webkit-overflow-scrolling: touch;">
          <span class="ch-grp shrink-0 flex items-center gap-1">
            <button type="button" data-r="1W" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">1W</button>
            <button type="button" data-r="1M" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">1M</button>
            <button type="button" data-r="3M" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">3M</button>
            <button type="button" data-r="YTD" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">YTD</button>
            <button type="button" data-r="1Y" class="on text-xs font-bold px-2.5 py-1 text-gray-300 hover:text-emerald-400 transition-all shrink-0 active:scale-95">1Y</button>
            <button type="button" data-r="3Y" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">3Y</button>
            <button type="button" data-r="5Y" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">5Y</button>
            <button type="button" data-r="ALL" class="text-xs font-bold px-2.5 py-1 text-gray-400 hover:text-emerald-400 transition-all shrink-0 active:scale-95">ALL</button>
          </span>
        </div>

        <div class="flex items-center gap-1.5 shrink-0 ml-auto">
          <!-- Floating Pill Chart Mode Toggle (Stockbit 1:1) -->
          <span class="flex items-center p-0.5 bg-gray-900 border border-gray-700/80 rounded-none" id="chTypeMobile">
            <button type="button" data-t="candle" title="Candlestick Mode" class="p-1.5 rounded-none text-gray-400 hover:text-emerald-400 transition-all active:scale-95">
              <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
                <path d="M9 4h2v2h2v10h-2v4H9v-4H7V6h2V4zm-1 4v6h4V8H8zm8-6h2v4h2v6h-2v8h-2v-8h-2V6h2V2zm-1 6v2h4V8h-4z"/>
              </svg>
            </button>
            <button type="button" data-t="area" title="Line Mode" class="p-1.5 rounded-none text-emerald-400 bg-emerald-500/20 transition-all active:scale-95">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 17l6-6 4 4 8-8"/>
              </svg>
            </button>
          </span>

          <!-- Stockbit Fullscreen Icon Button -->
          <button type="button" @click="handleOpenTvModal" title="TradingView Fullscreen" class="p-1.5 bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-400 border border-emerald-500/40 rounded-none cursor-pointer transition-all active:scale-95 shadow-md">
            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
              <path d="M4 4h6v2H6v4H4V4zm16 0h-6v2h4v4h2V4zM4 20h6v-2H6v-4H4v6zm16 0h-6v-2h4v-4h2v6z"/>
            </svg>
          </button>
        </div>
      </div>
    </div>
    <div id="riskBody" class="contents">
      <!--Sumber & Badges -->
      <div class="srcline">Sumber: harga penutupan harian &middot; metrik diannualisasi &radic;252 &middot; Rf 5,75%</div>
      <div class="rsk-badges" id="badgeStrip"></div>

      <!-- Drawdown dari Puncak; Underwater -->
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

      <!-- Distribusi Return Harian -->
      <div class="card adh" id="histCard">
        <div class="chd">
          <div class="t">Distribusi Return Harian</div>
          <span class="cr" id="histRange" role="group" aria-label="Periode">
            <button type="button" data-b="63">3B</button>
            <button type="button" data-b="126">6B</button>
            <button type="button" data-b="252">1T</button>
            <button type="button" data-b="756">3T</button>
            <button type="button" data-b="1260">5T</button>
            <button type="button" data-b="0" class="on">ALL</button>
          </span>
          <div class="h" id="histNote"></div>
        </div>
        <div class="chd">
          <dl class="adh-kotak" id="histKotak"></dl>
        </div>
        <div class="rsk-cw h260 adh-grafik"><canvas id="histChart"></canvas></div>
        <ul class="adh-legenda"><li><i style="background:var(--adh-naik)"></i>Hari naik</li><li><i style="background:var(--adh-turun)"></i>Hari turun</li><li><i style="background:var(--adh-datar)"></i>Harga tidak berubah</li><li><i class="garis" style="background:var(--adh-normal)"></i>Distribusi normal</li><li><i class="garis" style="background:var(--adh-var)"></i>VaR 95%</li></ul>
      </div>

      <!-- Rolling Volatility -->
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

      <!-- Rolling Sharpe -->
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
      
      <!-- Perbandingan Return Kumulatif -->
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

      <!-- Autocorrelation ACF -->
      <div class="card">
        <div class="chd">
          <div class="t">Autokorelasi Return &middot; ACF</div>
          <div class="h">lag 1&ndash;10 &middot; momentum vs reversal</div>
        </div>
        <div class="rsk-cw h300"><canvas id="hAcfChart"></canvas></div>
      </div>

      <!-- Return 5 Hari per Level RSI -->
      <div class="card">
        <div class="chd">
          <div class="t">Return 5 Hari per Level RSI</div>
          <div class="h">rata-rata forward return</div>
        </div>
        <div class="rsk-cw h260"><canvas id="qtRsiBucket"></canvas></div>
      </div>

      <!-- Return 5 Hari per %B Bollinger -->
      <div class="card">
        <div class="chd">
          <div class="t">Return 5 Hari per %B Bollinger</div>
          <div class="h">posisi dalam band</div>
        </div>
        <div class="rsk-cw h260"><canvas id="qtPbBucket"></canvas></div>
      </div>
    
      <!-- Uji Sinyal Teknikal -->
      <div class="card" id="fullRow">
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
    
      <!-- Return 5 Hari per Kekuatan Tren -->
      <div class="card">
        <div class="chd">
          <div class="t">Return 5 Hari per Kekuatan Tren</div>
          <div class="h">bucket ADX</div>
        </div>
        <div class="rsk-cw h260"><canvas id="qtAdxBucket"></canvas></div>
        </div>

      <!-- Return 5 Hari per Rezim Volatilitas -->
      <div class="card">
        <div class="chd">
          <div class="t">Return 5 Hari per Rezim Volatilitas</div>
          <div class="h">bucket volatilitas rolling</div>
        </div>
        <div class="rsk-cw h260"><canvas id="qtVolBucket"></canvas></div>
      </div>
      
      <!-- Variance Ratio Multi-Horizon -->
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

      <!-- Peta Parameter MA Crossover -->
      <div class="card" id="fullRow">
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

      <!-- Struktur Pergerakan -->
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

      <!-- Support & Resistance -->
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

      <!-- Diagnostik Struktur Pasar -->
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

      <!-- Ringkasan Teknikal -->
      <div class="card">
        <div class="chd"><div class="t">Ringkasan Teknikal</div><div class="h">skor berbasis aturan</div></div>
        <div id="taVerdict"></div>
      </div>

      <!-- Peta Musiman &middot; Return Bulanan -->
      <div class="card" id="fullRow">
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

      <!-- Ringkasan Kuantitatif -->
      <div class="card">
        <div class="chd">
          <div class="t">Ringkasan Kuantitatif</div>
          <div class="h">apa yang lolos uji, apa yang tidak</div>
        </div>
        <div id="qtSummary"></div>
      </div>

      <!-- Trailing Returns & Drawdown Episodes -->
      <div class="card" >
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

      <!-- Ringkasan Risiko & Return -->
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

      <!-- Distribusi & Tail Risk -->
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

      <!-- Drawdown Episodes -->
      <div class="card" id="fullRow">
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

<style>
/* Kartu distribusi return harian — gaya mengikuti kartu terminal & PRD */
.adh{--adh-naik:#1e9e6a;--adh-turun:#c0424f;--adh-datar:#6f7b77;--adh-normal:#e3b341;--adh-var:#e8834a}
.adh .chd{position:relative;margin-bottom:12px;display:flex;align-items:center;justify-content:center;flex-wrap:nowrap;gap:10px}
.adh-alat{display:inline-flex;align-items:center;gap:10px;margin-left:auto;flex-shrink:0}
.adh .adh-info{padding:2px 4px}

/* Tombol Info / Keterangan */
.vl-info{background:transparent;border:none !important;color:var(--text-dimmer,#7a808c);font-family:var(--font-sans,system-ui);font-size:11px;cursor:pointer;display:inline-flex;align-items:center;gap:4px;padding:3px 6px;line-height:1;transition:color .15s ease;user-select:none}
.vl-info:hover,.vl-info.on{color:var(--text,#e7efe9)}

/* Tombol Switch Periode .hr */
.hr{display:inline-flex !important;align-items:center !important;gap:3px !important;margin-left:auto;user-select:none}
.hr button{background:#09100e !important;border:1px solid var(--border,#23322d) !important;color:var(--text-dim,#8fa09a) !important;
  border-radius:4px !important;padding:3px 8px !important;font-size:10.5px !important;font-family:var(--font-sans,system-ui) !important;
  font-weight:500 !important;cursor:pointer !important;line-height:1 !important;height:24px !important;display:inline-flex !important;
  align-items:center !important;justify-content:center !important;transition:all .15s ease !important;white-space:nowrap !important}
.hr button:hover{color:var(--text,#e7efe9) !important;border-color:rgba(53,208,111,0.4) !important;background:rgba(53,208,111,0.08) !important}
.hr button.on{background:rgba(53,208,111,0.16) !important;border-color:var(--green,#35d06f) !important;color:var(--green,#35d06f) !important;font-weight:700 !important}

.adh-pop{position:absolute;right:0;top:calc(100% + 6px);z-index:120;width:min(340px,calc(100vw - 48px));
  background:var(--panel,#0d1412);border:1px solid var(--border,#23322d);border-radius:8px;padding:10px 12px;
  font-family:var(--sans);font-size:12px;line-height:1.6;color:var(--text-dim,#8fa09a);box-shadow:0 8px 24px rgba(0,0,0,.5)}
.adh-pop p{margin:0 0 6px}.adh-pop p:last-child{margin:0}
.adh-pop b{color:var(--text,#e7efe9);font-weight:600}
.adh-pop .kecil{font-family:var(--font-sans,system-ui);font-size:10px;color:var(--text-dimmer,#7a808c)}
.adh-catatan{font-family:var(--font-sans,system-ui);font-size:10.5px;color:var(--text-dim,#8fa09a);margin:0 0 10px}
.adh-catatan:empty{display:none}
.adh-kotak{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1px;background:var(--border,#23322d);
  border:1px solid var(--border,#23322d);border-radius:6px;overflow:hidden;margin:0 0 12px;padding:0}
.adh-kotak div{background:var(--panel-alt,#09100e);padding:3px 4px;margin:0;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:2px}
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
  .adh-pop{left:0;right:0;width:auto}
  .hr button{padding:2px 6px !important;font-size:9.5px !important}
}
@media(max-width:700px){
  .adh-kotak{grid-template-columns:repeat(3,minmax(0,1fr))}
  .adh-kotak div{padding:8px 9px}
  .adh-kotak dd{font-size:13px}
}
</style>
