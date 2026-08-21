<script setup>
// Flow Analysis Tab partial component — matching Avenir-Terminal-20.html & PRD-Avenir-Flow.pdf
</script>

<template>
  <div class="view" id="v-flow">
    <div id="flowWarn"></div>
    <div id="flowBody">

      <div class="fl-datenav" id="flDateNav"></div>

      <div class="card" id="smiCard">
        <div class="chd"><div class="t">Avenir Smart Money Index</div><div class="h">seluruh broker ditimbang menurut ukuran transaksinya</div><span class="chd-act" id="flSmiTF"></span></div>
        <div id="smiBody"></div>
        <div class="srcline" id="smiNote"></div>
      </div>

      <div class="rsk-badges" id="flowBadges"></div>

      <div class="card">
        <div class="chd"><div class="t">Broker Summary</div><div class="h" id="flSumHd">&mdash;</div><span class="chd-act" id="flSumTF"></span></div>
        <div class="fl-actwrap">
          <div class="fl-actlbl">Broker Action
            <button class="note-btn" data-fold="flVerdict" aria-label="penjelasan">&#9432;</button>
          </div>
          <div class="fl-gauge"><div class="fl-track"><i id="flGaugeMark"></i></div>
            <div class="fl-scale"><span>Big Dist</span><span>Neutral</span><span>Big Acc</span></div>
          </div>
          <div class="fl-verdict note-fold" id="flVerdict"></div>
        </div>
        <div class="fl-sumwrap">
          <table class="rsk-stat fl-sum" id="flowSummary"></table>
        </div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Broker Distribution</div><div class="h" id="flDistHd">&mdash;</div><span class="chd-act" id="flDistTF"></span></div>
        <div id="flowDist"></div>
        <div class="fl-legend">
          <span><i style="background:#b794f6"></i>Domestik</span>
          <span><i style="background:#22c98d"></i>BUMN</span>
          <span><i style="background:#ff5c72"></i>Asing</span>
          <span><i style="background:#7a808c"></i>Tidak terklasifikasi</span>
        </div>
      </div>

      <div class="card" id="flCalCard">
        <div class="chd"><div class="t">Broker Daily Activity</div><div class="h">net harian satu broker &middot; hijau akumulasi, merah distribusi</div></div>
        <div class="fl-brnav" id="flBrNav"></div>
        <div class="fl-mtabs" id="flMonths"></div>
        <div id="flCalBody"></div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Broker Flow</div><div class="h" id="flowBFHd">&mdash;</div></div>
        <div class="fl-bfbar">
          <div class="fl-seg" id="flowMetric">
            <button class="on" data-m="val">Nilai</button><button data-m="vol">Volume</button>
          </div>
          <div class="fl-seg fl-tf" id="flowTF">
            <button data-t="10">10H</button><button data-t="20">1B</button>
            <button data-t="60">3B</button><button class="on" data-t="0">Semua</button>
          </div>
        </div>
        <div class="rsk-cw h300"><canvas id="flowBrokerChart"></canvas></div>
        <div class="fl-chips" id="flowChips"></div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Foreign Flow Harian</div><div class="h">net beli asing &middot; miliar IDR</div></div><div class="rsk-cw h260"><canvas id="flowForeignChart"></canvas></div></div>
        <div class="card"><div class="chd"><div class="t">Foreign Flow Kumulatif</div><div class="h">akumulasi net asing</div></div><div class="rsk-cw h260"><canvas id="flowForeignCum"></canvas></div></div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Posisi &amp; P/L Broker</div><div class="h" id="flPLHd"></div><span class="chd-act" id="flPLTF"></span></div>
        <div class="fl-bfbar">
          <div class="fl-seg" id="flPLMode">
            <button class="on" data-m="all">Total</button>
            <button data-m="real">Realized</button>
            <button data-m="unreal">Unrealized</button>
          </div>
          <button class="note-btn" data-fold="flPLNote" aria-label="penjelasan">&#9432;</button>
        </div>
        <div class="fl-plexp note-fold" id="flPLNote"></div>
        <div class="fl-sumwrap"><table class="rsk-stat fl-sum" id="flPL"></table></div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Net per Golongan Broker</div><div class="h">institusi &middot; ritel &middot; campuran</div></div><div class="rsk-cw h260"><canvas id="flCohortChart"></canvas></div></div>
        <div class="card"><div class="chd"><div class="t">Asing vs Domestik &middot; Kumulatif</div><div class="h">akumulasi net sepanjang periode</div></div><div class="rsk-cw h260"><canvas id="flOriginChart"></canvas></div></div>
      </div>

      <div class="card">
        <div class="chd"><div class="t">Net Flow vs Harga</div><div class="h">batang = net broker &middot; garis = harga penutupan</div></div>
        <div class="rsk-cw h300"><canvas id="flNetPriceChart"></canvas></div>
      </div>

      <div class="rsk-grid2">
        <div class="card"><div class="chd"><div class="t">Mikrostruktur Aliran</div><div class="h">konsentrasi &middot; momentum &middot; lead-lag</div></div><table class="rsk-stat" id="flMicro"></table></div>
        <div class="card"><div class="chd"><div class="t">Rotasi Broker</div><div class="h">berbalik arah antar paruh periode</div></div><table class="rsk-stat" id="flRotasi"></table></div>
      </div>

      <div class="card" id="flowAnalysisCard">
        <div class="chd"><div class="t">Analisis</div><div class="h">interpretasi otomatis dari data broker &amp; foreign flow</div></div>
        <div id="flowAnalysis"></div>
      </div>

    </div>
  </div>
</template>
