<script setup>
// Transaction Tab partial component
</script>

<template>
  <div class="view" id="v-trx" style="display:none">
    <div id="trxWarn"></div>
    <div id="trxBody">
      <div class="card">
        <div class="rsk-hdr">
          <div>
            <div class="rsk-tik"><span id="trxTicker">—</span> <span class="rsk-sub" id="trxName">—</span></div>
            <div class="rsk-sub">Analisis Volume &amp; Transaksi Harian (OHLCV)</div>
          </div>
          <div style="text-align:right">
            <div style="font-size:10px;color:var(--muted);letter-spacing:.05em">HARGA TERAKHIR</div>
            <div class="rsk-px" id="trxPriceNow">—</div>
            <div class="rsk-chg" id="trxPriceChg">—</div>
          </div>
        </div>
      </div>

      <div class="rsk-strip" id="trxBadgeStrip"></div>

      <div class="card">
        <div class="chd">
          <div class="t">Nilai Transaksi Harian (Turnover)</div>
          <span class="cr" data-chart="trxTurnoverChart">
            <button data-b="252">1T</button>
            <button data-b="756">3T</button>
            <button data-b="1260">5T</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h">miliar IDR &middot; garis = rata-rata bergerak volume 20h</div>
        </div>
        <div class="rsk-cw h300"><canvas id="trxTurnoverChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Volume vs Rata-rata 20 Hari</div>
          <span class="cr" data-chart="trxVolRatioChart">
            <button data-b="252">1T</button>
            <button data-b="756">3T</button>
            <button data-b="1260">5T</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h">rasio &gt;1 = volume di atas normal</div>
        </div>
        <div class="rsk-cw h260"><canvas id="trxVolRatioChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">On-Balance Volume (OBV)</div>
          <span class="cr" data-chart="trxObvChart">
            <button data-b="252">1T</button>
            <button data-b="756">3T</button>
            <button data-b="1260">5T</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h">juta lembar kumulatif</div>
        </div>
        <div class="rsk-cw h260"><canvas id="trxObvChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Accumulation / Distribution Line</div>
          <span class="cr" data-chart="trxAdlChart">
            <button data-b="252">1T</button>
            <button data-b="756">3T</button>
            <button data-b="1260">5T</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h">posisi close dalam rentang H-L &times; volume</div>
        </div>
        <div class="rsk-cw h260"><canvas id="trxAdlChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Rentang Harian (High&minus;Low)</div>
          <span class="cr" data-chart="trxRangeChart">
            <button data-b="252">1T</button>
            <button data-b="756">3T</button>
            <button data-b="1260">5T</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h">% terhadap close &middot; proxy volatilitas intraday</div>
        </div>
        <div class="rsk-cw h260"><canvas id="trxRangeChart"></canvas></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="t">Gap Pembukaan</div>
          <span class="cr" data-chart="trxGapChart">
            <button data-b="252">1T</button>
            <button data-b="756">3T</button>
            <button data-b="1260">5T</button>
            <button data-b="0" class="on">ALL</button>
          </span>
          <div class="h">open vs close hari sebelumnya</div>
        </div>
        <div class="rsk-cw h260"><canvas id="trxGapChart"></canvas></div>
      </div>
    </div>
  </div>
</template>
