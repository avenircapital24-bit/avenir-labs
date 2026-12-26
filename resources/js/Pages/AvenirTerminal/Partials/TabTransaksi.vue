<script setup>
function scrollCard(targetId, direction) {
  const table = document.getElementById(targetId);
  if (!table) return;
  const wrapper = table.closest('.table-scroll-wrapper') || table.parentElement;
  if (wrapper) {
    const distance = direction === 'left' ? -240 : 240;
    wrapper.scrollBy({ left: distance, behavior: 'smooth' });
  }
}
</script>

<template>
  <div class="view" id="v-trx">
    <div class="contents" id="trxWarn"></div>
    <div class="contents" id="trxBody">
      <div class="srcline">Sumber: OHLCV harian &middot; turnover = close &times; volume &middot; VWAP = typical price tertimbang volume</div>

      <div class="trx-hero">
        <span id="trxTicker" hidden></span>
        <span id="trxName" hidden></span>
        <span id="trxVwap"></span>
        <span id="trxVsVwap"></span>
      </div>

      <div class="rsk-badges" id="trxBadges"></div>
<h2 class="tg-sec">Likuiditas dan tekanan</h2>

<div class="card tg-4">
          <div class="chd"><div class="t">Nilai Transaksi Harian (Turnover)</div><span class="cr" data-chart="trxTurnoverChart"><button data-b="252">1Y</button><button data-b="756">3Y</button><button data-b="1260">5Y</button><button data-b="0" class="on">ALL</button></span><div class="h">miliar IDR &middot; garis = rata-rata bergerak volume 20h</div></div>
          <div class="rsk-cw h300"><canvas id="trxTurnoverChart"></canvas></div>
        </div>

<div class="card tg-4">
          <div class="chd">
            <div class="t">Volume vs Rata-rata 20 Hari</div>
            <span class="cr" data-chart="trxVolRatioChart">
              <button data-b="252">1Y</button>
              <button data-b="756">3Y</button>
              <button data-b="1260">5Y</button>
              <button data-b="0" class="on">ALL</button>
            </span>
            <div class="h">rasio &gt;1 = volume di atas normal</div>
          </div>
          <div class="rsk-cw h260"><canvas id="trxVolRatioChart"></canvas></div>
        </div>

<div class="card tg-4 tg-ganjil"><div class="chd"><div class="t">Rentang Harian (High&minus;Low)</div><span class="cr" data-chart="trxRangeChart"><button data-b="252">1Y</button><button data-b="756">3Y</button><button data-b="1260">5Y</button><button data-b="0" class="on">ALL</button></span><div class="h">% terhadap close &middot; proxy volatilitas intraday</div></div><div class="rsk-cw h260"><canvas id="trxRangeChart"></canvas></div></div>

<div class="card tg-4">
          <div class="chd">
            <div class="t">On-Balance Volume (OBV)</div>
            <span class="cr" data-chart="trxObvChart">
              <button data-b="252">1Y</button>
              <button data-b="756">3Y</button>
              <button data-b="1260">5Y</button>
              <button data-b="0" class="on">ALL</button>
            </span>
            <div class="h">juta lembar kumulatif</div>
          </div>
          <div class="rsk-cw h260">
            <canvas id="trxObvChart"></canvas>
          </div>
        </div>

<div class="card tg-4">
          <div class="chd">
            <div class="t">Accumulation / Distribution Line</div
              ><span class="cr" data-chart="trxAdlChart">
                <button data-b="252">1Y</button>
                <button data-b="756">3Y</button>
                <button data-b="1260">5Y</button>
                <button data-b="0" class="on">ALL</button>
              </span>
              <div class="h">posisi close dalam rentang H-L &times; volume</div>
            </div>
            <div class="rsk-cw h260">
              <canvas id="trxAdlChart"></canvas>
            </div>
          </div>

<div class="card tg-4 tg-ganjil">
          <div class="chd"><div class="t">Gap Pembukaan</div><span class="cr" data-chart="trxGapChart"><button data-b="252">1Y</button><button data-b="756">3Y</button><button data-b="1260">5Y</button><button data-b="0" class="on">ALL</button></span><div class="h">open vs close hari sebelumnya</div></div>
          <div class="rsk-cw h260"><canvas id="trxGapChart"></canvas></div>
        </div>

<h2 class="tg-sec">Rincian</h2>

<div class="card tg-6">
          <div class="chd">
            <div class="chd-left">
              <div class="t">10 Hari Volume Terbesar</div>
              <div class="h">indikasi hari distribusi/akumulasi besar</div>
            </div>
            <div class="chd-scroll-arrows">
              <button @click="scrollCard('trxTopVol', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button @click="scrollCard('trxTopVol', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="table-scroll-wrapper"><table class="rsk-stat" id="trxTopVol"></table></div>
        </div>

<div class="card tg-3">
          <div class="chd">
            <div class="chd-left"><div class="t">Statistik Likuiditas</div></div>
            <div class="chd-scroll-arrows">
              <button @click="scrollCard('trxStat1', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button @click="scrollCard('trxStat1', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="table-scroll-wrapper"><table class="rsk-stat" id="trxStat1"></table></div>
        </div>

<div class="card tg-3">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Perilaku Perdagangan</div>
            </div>
            <div class="chd-scroll-arrows">
              <button @click="scrollCard('trxStat2', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button @click="scrollCard('trxStat2', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="table-scroll-wrapper"><table class="rsk-stat" id="trxStat2"></table></div>
        </div>

<div class="card tg-12" id="trxBrokerDailyCard">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Aktivitas Broker Harian (Broker Daily Activity)</div>
              <div class="h" id="trxBrokerDailyHd">Top net buy &amp; top net sell per kode broker &middot; derived from IDX broker summary</div>
            </div>
            <div class="chd-scroll-arrows">
              <button @click="scrollCard('trxBrokerDaily', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button @click="scrollCard('trxBrokerDaily', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="table-scroll-wrapper">
            <table class="rsk-stat fl-sum" id="trxBrokerDaily"></table>
          </div>
        </div>

    </div>
  </div>
</template>
