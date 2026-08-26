<script setup>
function scrollCard(targetId, direction) {
  const table = document.getElementById(targetId);
  if (!table) return;
  const wrapper = table.closest('.table-scroll-wrapper, .qt-scroll') || table.parentElement;
  if (wrapper) {
    const distance = direction === 'left' ? -240 : 240;
    wrapper.scrollBy({ left: distance, behavior: 'smooth' });
  }
}
</script>

<template>
  <div class="view" id="v-financial">
    <div id="fbody"></div>

    <!-- Income Statement -->
    <div class="card">
      <div class="chd">
        <div class="chd-left">
          <div class="t">Income Statement</div>
          <div class="h">kuartalan &middot; miliar IDR &middot; sumber IDX</div>
        </div>
      </div>
      <span class="ch-grp ft-tabs" id="isTabs"><button data-m="rev_q" class="on">Pendapatan</button><button data-m="ebt_q">Laba sebelum pajak</button><button data-m="ni_q">Laba bersih</button><button data-m="po_q">Laba pemilik induk</button></span>
      <span class="ch-grp ft-tabs" id="isBasis"><button data-b="ttm" class="on">TTM</button><button data-b="q">Per kuartal</button></span>
      <div class="ft-head" id="isHead"></div>
      <div class="rsk-cw h280"><canvas id="isChart"></canvas></div>
      <div class="srcline" id="isNote"></div>
    </div>

    <!-- Balance Sheet -->
    <div class="card">
      <div class="chd">
        <div class="chd-left">
          <div class="t">Balance Sheet</div>
          <div class="h">kuartalan &middot; miliar IDR &middot; sumber IDX</div>
        </div>
      </div>
      <span class="ch-grp ft-tabs" id="bsTabs"><button data-m="comp" class="on">Aset vs Liabilitas</button><button data-m="eq">Ekuitas</button><button data-m="der">Rasio D/E</button></span>
      <div class="ft-head" id="bsHead"></div>
      <div class="rsk-cw h280"><canvas id="bsChart"></canvas></div>
      <div class="srcline" id="bsNote"></div>
    </div>

    <!-- Cash Flow -->
    <div class="card">
      <div class="chd">
        <div class="chd-left">
          <div class="t">Cash Flow</div>
          <div class="h">kuartalan &middot; miliar IDR &middot; sumber IDX</div>
        </div>
      </div>
      <span class="ch-grp ft-tabs" id="cfTabs"><button data-m="all" class="on">Operasi / Investasi / Pendanaan</button><button data-m="cfo">Arus kas operasi</button><button data-m="fcf">Free Cash Flow (FCF)</button></span>
      <span class="ch-grp ft-tabs" id="cfBasis"><button data-b="ttm" class="on">TTM</button><button data-b="q">Per kuartal</button></span>
      <div class="ft-head" id="cfHead"></div>
      <div class="rsk-cw h280"><canvas id="cfChart"></canvas></div>
      <div class="srcline" id="cfNote"></div>
    </div>

    <!-- Pasar, Sektor & Sub-Sektor -->
    <div class="card">
      <div class="chd">
        <div class="chd-left">
          <div class="t">Pasar, Sektor &amp; Sub-Sektor</div>
          <div class="h">rasio agregat IDX &middot; kuartalan</div>
        </div>
      </div>
      <span class="ch-grp ft-tabs" id="ixTabs"><button data-m="pe" class="on">P/E</button><button data-m="pbv">P/BV</button><button data-m="der">D/E</button><button data-m="eps">EPS</button><button data-m="bv">Book Value</button></span>
      <div class="ft-head" id="ixHead"></div>
      <div class="rsk-cw h280"><canvas id="ixChart"></canvas></div>
      <div class="srcline" id="ixNote"></div>
    </div>

    <!-- Financial Indicators -->
    <div class="card">
      <div class="chd">
        <div class="chd-left">
          <div class="t">Financial Indicators</div>
          <div class="h">basis TTM &middot; sumber IDX</div>
        </div>
      </div>
      <span class="ch-grp ft-tabs" id="ftTabs"><button data-m="eps" class="on">EPS</button><button data-m="roe">ROE</button><button data-m="roa">ROA</button><button data-m="npm_ttm">Net Margin</button><button data-m="pe">P/E</button><button data-m="pbv">P/BV</button></span>
      <div class="ft-head" id="ftHead"></div>
      <div class="rsk-cw h280"><canvas id="ftChart"></canvas></div>
      <div class="srcline" id="ftNote"></div>
    </div>

    <!-- Valuasi -->
    <div id="vlWarn"></div>
    <div id="vlBody">
      <div class="card">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Nilai Intrinsik</div>
            <div class="h">perkiraan nilai wajar &middot; ubah asumsinya sendiri</div>
          </div>
        </div>
        <span class="ch-grp ft-tabs" id="ivTabs"><button data-m="dcf" class="on">Arus Kas Diskonto</button><button data-m="rel">Pembanding Industri</button><button data-m="ddm">Diskonto Dividen</button></span>
        <div id="ivBody"></div>
        <div class="srcline" id="ivNote"></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Valuasi</div>
            <div class="h">posisi terhadap riwayatnya sendiri &amp; industri</div>
          </div>
        </div>
        <span class="ch-grp ft-tabs" id="vlTabs"><button data-m="pe" class="on">P/E</button><button data-m="pb">P/BV</button><button data-m="ps">P/S</button></span>
        <div class="vl-kpis" id="vlHead"></div>
        <div class="rsk-cw h300"><canvas id="vlChart"></canvas></div>
        <div class="srcline" id="vlNote"></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Distribusi Industri</div>
            <div class="h">posisi di sub-industri</div>
          </div>
        </div>
        <span class="ch-grp ft-tabs" id="vlIndTabs"><button data-m="pe" class="on">P/E</button><button data-m="pb">P/BV</button><button data-m="ps">P/S</button></span>
        <div class="vl-kpis" id="vlRank"></div>
        <div class="rsk-cw h300"><canvas id="vlScatter"></canvas></div>
        <div class="srcline" id="vlScatterNote"></div>
      </div>

      <div class="card">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Laba vs Harga</div>
            <div class="h">apakah kenaikan harga ditopang laba</div>
          </div>
        </div>
        <div class="vl-kpis" id="vlGrowth"></div>
        <div class="rsk-cw h260"><canvas id="vlGrowthChart"></canvas></div>
      </div>
    </div>

    <!-- Analisis Fundamental -->
    <div class="chd" style="margin:26px 0 8px"><div class="t" style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:var(--text-dimmer)">Analisis Fundamental</div></div>
    <div id="faWarn"></div>
    <div id="faBody">
      <div class="card">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Pertumbuhan</div>
            <div class="h" id="faGrowthNote">&mdash;</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('faGrowth', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('faGrowth', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper qt-scroll">
          <table class="rsk-stat qt-table" id="faGrowth"></table>
        </div>
      </div>
      <div class="rsk-grid2">
        <div class="card">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Dekomposisi DuPont</div>
              <div class="h">dari mana ROE berasal</div>
            </div>
            <div class="chd-scroll-arrows">
              <button @click="scrollCard('faDupont', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button @click="scrollCard('faDupont', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="table-scroll-wrapper">
            <table class="rsk-stat" id="faDupont"></table>
          </div>
          <div class="srcline" id="faDupontNote"></div>
        </div>
        <div class="card">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Posisi vs Peer Sub-Industri</div>
              <div class="h">median seluruh emiten IDX</div>
            </div>
            <div class="chd-scroll-arrows">
              <button @click="scrollCard('faPeer', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button @click="scrollCard('faPeer', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="table-scroll-wrapper">
            <table class="rsk-stat" id="faPeer"></table>
          </div>
          <div class="srcline" id="faPeerNote"></div>
        </div>
      </div>
      <div class="card">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Kualitas Laba &amp; Kesehatan Neraca</div>
            <div class="h">konsistensi, struktur modal, kepemilikan laba</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('faQuality', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('faQuality', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
        </div>
        <div class="table-scroll-wrapper">
          <table class="rsk-stat" id="faQuality"></table>
        </div>
      </div>
      <div class="card">
        <div class="chd">
          <div class="chd-left">
            <div class="t">Ringkasan Fundamental</div>
            <div class="h">pembacaan angka</div>
          </div>
        </div>
        <div id="faSummary"></div>
      </div>
    </div>
  </div>
</template>
