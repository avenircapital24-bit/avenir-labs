<script setup>
// Algo Tab partial component
</script>

<template>
  <div class="view" id="v-algo">
    <div id="algWarn"></div>
    <div id="algBody">
      <div class="srcline" style="border-top:none;padding-top:0;margin-top:0;margin-bottom:14px">Backtest 5 tahun &middot; parameter dipilih in-sample, dinilai out-of-sample &middot; biaya 0,15% beli + 0,25% jual</div>

      <div class="!grid grid-cols-1 lg:grid-cols-10 gap-4">
        
        <div class="card lg:col-span-5">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Putusan Validasi</div>
              <div class="h">strategi vs pembanding acak</div>
            </div>
          </div>
          <div id="algVerdict"></div>
        </div>

        <div class="card lg:col-span-5">
          <div class="chd">
            <div class="chd-left">
              <div class="t" style="display:inline-flex;align-items:center;gap:6px">
                Status Aturan yang Lolos
                <div class="info-tooltip-wrapper">
                  <button type="button" class="info-icon-btn" aria-label="Info Status Aturan" onclick="this.nextElementSibling.classList.toggle('show')">i</button>
                  <div class="info-tooltip-popup">
                    <div style="font-weight:600;color:#F5F7F6;margin-bottom:4px">Catatan Status Posisi</div>
                    Status posisi bukan rekomendasi. Karena tingkat kelolosan strategi tidak melampaui sinyal acak, kolom LONG/CASH hanya menunjukkan keadaan aturan saat ini.
                  </div>
                </div>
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

        <div class="card lg:col-span-10">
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

        <div class="card lg:col-span-7">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Kurva Ekuitas</div>
              <div class="h">strategi terbaik vs buy &amp; hold</div>
            </div>
          </div>
          <div class="rsk-cw h300"><canvas id="algEquity"></canvas></div>
          <div class="srcline" id="algEquityNote"></div>
        </div>

        <div class="card lg:col-span-3">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Ringkasan</div>
              <div class="h">pembacaan hasil uji</div>
            </div>
          </div>
          <div id="algSummary"></div>
        </div>
      </div>

        <div class="card lg:col-span-10">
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
