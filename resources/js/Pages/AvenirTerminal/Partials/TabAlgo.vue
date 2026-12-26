<script setup>
import Keterangan from './Keterangan.vue';
// Algo Tab partial component
</script>

<template>
  <div class="view" id="v-algo">
    <div id="algWarn"></div>
    <div  id="algBody">
      <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">Backtest 5 tahun &middot; parameter dipilih in-sample, dinilai out-of-sample &middot; biaya 0,15% beli + 0,25% jual</div>
<div class="card tg-4">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Putusan Validasi</div>
              <div class="h">strategi vs pembanding acak</div>
            </div>
          </div>
          <div id="algVerdict"></div>
        </div>

<div class="card tg-8">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Kurva Ekuitas</div>
              <div class="h">strategi terbaik vs buy &amp; hold</div>
            </div>
          </div>
          <div class="rsk-cw h300"><canvas id="algEquity"></canvas></div>
          <div class="srcline" id="algEquityNote"></div>
        </div>

<div class="card tg-12">
          <div class="chd">
            <div class="chd-left">
              <div class="t">
                Status Aturan yang Lolos<Keterangan nama="Status Aturan yang Lolos">
                  <p>Aturan yang lolos gerbang di periode uji (out-of-sample): paling sedikit 6 transaksi, Sharpe di atas 0,3, CAGR mengalahkan buy &amp; hold, dan drawdown tidak lebih dalam.</p>
                  <p><b>LONG</b> berarti aturannya sedang memegang saham itu, <b>CASH</b> berarti sedang di luar. Ini bukan rekomendasi.</p>
                </Keterangan>
              </div>
              <div class="h">posisi terkini per emiten</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" onclick="scrollTableLeft(this)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button type="button" onclick="scrollTableRight(this)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="qt-scroll"><table class="rsk-stat qt-table" id="algSignals"></table></div>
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

<div class="card tg-12">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Papan Skor Strategi</div>
              <div class="h">agregat lintas emiten &middot; median out-of-sample</div>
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
  </div>
</div>
</template>
