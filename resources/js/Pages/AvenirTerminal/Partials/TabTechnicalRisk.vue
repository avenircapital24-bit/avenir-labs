<script setup>
// Technical & Risk Tab partial component
</script>

<template>
  <div class="view" id="v-risk" style="display:none">
    <div id="riskWarn"></div>
    <div id="riskBody">
      <div class="card">
        <div class="rsk-hdr">
          <div>
            <div class="rsk-tik"><span id="rskTicker">—</span> <span class="rsk-sub" id="rskName">—</span></div>
            <div class="rsk-sub">Riset Risiko &amp; Kinerja Historis &middot; Basis Harian</div>
          </div>
          <div style="text-align:right">
            <div style="font-size:10px;color:var(--muted);letter-spacing:.05em">HARGA TERAKHIR</div>
            <div class="rsk-px" id="priceNow">—</div>
            <div class="rsk-chg" id="priceChg">—</div>
          </div>
        </div>

        <div class="chd" style="margin-top:12px">
          <div class="t">Grafik Harga &amp; Moving Average</div>
          <span class="cr" data-chart="avChart">
            <button data-b="252">1T</button>
            <button data-b="756">3T</button>
            <button data-b="1260">5T</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h">MA20 (hijau) &middot; MA50 (kuning) &middot; MA200 (biru)</div>
        </div>

        <div id="chWrap"><canvas id="avChart"></canvas></div>
        <div class="srcline" id="srcLine">Source: IDX EOD &middot; Calculated by Avenir Terminal</div>
      </div>

      <div class="rsk-strip" id="badgeStrip"></div>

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
          <div class="h">Sharpe 60 hari perdagangan</div>
        </div>
        <div class="rsk-cw h260"><canvas id="sharpeRollChart"></canvas></div>
      </div>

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
  </div>
</template>
