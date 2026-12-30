<script setup>
import Keterangan from './Keterangan.vue';
// Algo Tab partial component
</script>

<template>
  <div class="view" id="v-algo">
    <div id="algWarn"></div>
    <div  id="algBody">
      <div class="srcline alg-em" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">Backtest emiten yang dibuka &middot; aturan dipilih di masa latih, dinilai di masa uji &middot; biaya 0,15% beli + 0,25% jual</div>
<div class="card tg-4 alg-em">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Putusan Validasi</div>
              <div class="h">aturan teknikal vs waktu acak</div>
            </div>
          </div>
          <div id="algVerdict"></div>
        </div>

<div class="card tg-8 alg-em">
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
          <p class="sny-catat" id="algBoardNote"></p>
        </div>

<div class="card tg-12 alg-em">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Posisi Strategi Sekarang</div>
              <div class="h" id="algPosHd">&mdash;</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" onclick="scrollTableLeft(this)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button type="button" onclick="scrollTableRight(this)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="qt-scroll"><table class="rsk-stat qt-table" id="algPos"></table></div>
        </div>

<div class="alg-pilih alg-em">
          <h2 class="tg-sec">Telusuri strategi <span id="algPilHd"></span></h2>
          <div class="hr" id="algPil" role="group" aria-label="Strategi"></div>
        </div>

<div class="card tg-7 alg-em">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Harga dan Sinyal</div>
              <div class="h" id="algHargaHd">&mdash;</div>
            </div>
          </div>
          <div class="rsk-cw h300"><canvas id="algHarga"></canvas></div>
          <p class="sny-catat" id="algHargaNote"></p>
        </div>

<div class="card tg-5 alg-em">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Daftar Transaksi</div>
              <div class="h" id="algTrxHd">&mdash;</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" onclick="scrollTableLeft(this)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button type="button" onclick="scrollTableRight(this)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="alg-ringkas4" id="algTrxRingkas"></div>
          <div class="qt-scroll"><table class="rsk-stat qt-table" id="algTrx"></table></div>
          <div id="algTrxLagi"></div>
        </div>

<div class="card tg-7 alg-em">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Kurva Ekuitas</div>
              <div class="h" id="algEquityHd">&mdash;</div>
            </div>
          </div>
          <div class="hr alg-pil-kiri" id="algKurvaPil" role="group" aria-label="Rentang kurva"></div>
          <div class="rsk-cw h300"><canvas id="algEquity"></canvas></div>
          <p class="sny-catat" id="algEquityNote"></p>
        </div>

<div class="card tg-5 alg-em">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Return per Bulan</div>
              <div class="h">strategi dibanding menahan saham</div>
            </div>
          </div>
          <div class="hr alg-pil-kiri" id="algBulanPil" role="group" aria-label="Isi tabel bulanan"></div>
          <table class="alg-bulan" id="algBulan"></table>
          <p class="sny-catat" id="algBulanNote"></p>
        </div>

<div class="card tg-12">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Sinyal Baru di Semua Emiten</div>
              <div class="h" id="algSemuaHd">&mdash;</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" onclick="scrollTableLeft(this)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button type="button" onclick="scrollTableRight(this)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="sny-saring"><div class="hr" id="algSemuaPil" role="group" aria-label="Strategi"></div><div class="hr" id="algSemuaArah" role="group" aria-label="Arah sinyal"></div></div>
          <div class="qt-scroll"><table class="rsk-stat qt-table" id="algSemua"></table></div>
          <div id="algSemuaLagi"></div>
          <p class="sny-catat" id="algSemuaNote"></p>
        </div>

<div class="card tg-12 alg-em">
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

<div class="card tg-12 alg-ringkas alg-em">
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
