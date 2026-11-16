<script setup>
function scrollCard(targetId, direction) {
  const table = document.getElementById(targetId);
  if (!table) return;
  const wrapper = table.closest('.table-scroll-wrapper, .fl-sumwrap') || table.parentElement;
  if (wrapper) {
    const distance = direction === 'left' ? -240 : 240;
    wrapper.scrollBy({ left: distance, behavior: 'smooth' });
  }
}
</script>

<template>
  <div class="view" id="v-flow">
  <div class="contents" id="flowWarn"></div>
  <div class="contents" id="flowBody">


    <!-- <div class="fl-datenav" id="flDateNav"></div> -->

    <div class="card qpop" id="smiCard">
      <div class="chd">
        <div class="t">Avenir Smart Money</div>
        <span class="adh-alat">
          <button type="button" class="vl-info adh-info" data-pop="smeLeg" aria-expanded="false" aria-controls="smeLeg">&#9776; lapisan &amp; legenda</button>
          <button type="button" class="vl-info adh-info" data-pop="smiInfo" aria-expanded="false" aria-controls="smiInfo">&#9432; keterangan</button>
          <button class="chd-act" id="flSmeTF"></button>
        </span>
        <div class="adh-pop" id="smiInfo" role="dialog" aria-label="Keterangan Smart Money" hidden></div>
        <div class="adh-pop sme-legpop" id="smeLeg" role="dialog" aria-label="Lapisan dan legenda grafik" hidden>
          <div class="sme-leg-j">Lapisan grafik</div>
          <div class="sme-chips" id="smeChip" role="group" aria-label="Lapisan grafik">
            <button type="button" data-l="lpm" aria-pressed="true"><i class="garis" style="background:#2fb5a5"></i>LPM</button>
            <button type="button" data-l="avg" aria-pressed="true"><i class="garis" style="background:#e8873a"></i>Average cost</button>
            <button type="button" data-l="int" aria-pressed="true"><i class="bt"></i>Intensitas harian</button>
            <button type="button" data-l="inv" aria-pressed="true"><i class="bt" style="background:#2fb5a5"></i>Inventory big money</button>
            <button type="button" data-l="ma" aria-pressed="true"><i class="garis" style="background:#f2c14e"></i>MA 20/60</button>
            <button type="button" data-l="dow" aria-pressed="true"><i style="background:none;width:auto;height:auto;font-style:normal;font-size:9px;color:#22c98d">HH</i>Struktur Dow</button>
            <button type="button" data-l="kohort" aria-pressed="false"><i class="garis" style="background:linear-gradient(90deg,#4d9fff 0 50%,#c792ea 50%)"></i>Asing & ritel</button>
            <button type="button" data-l="fase" aria-pressed="true"><i class="bt" style="background:linear-gradient(90deg,#22c98d 0 33%,#4d9fff 33% 66%,#ff9f43 66%)"></i>Fase Wyckoff</button>
          </div>
          <div class="sme-leg-j">Legenda</div>
          <div class="sme-leg">
            <span><i style="background:#22c98d"></i><i style="background:#ff5c72;margin-left:-3px"></i>Candle naik / turun</span>
            <span><i class="garis" style="background:#2fb5a5"></i>LPM (sumbu kanan panel atas)</span>
            <span><i class="garis" style="background:#e8873a"></i>Average cost big money</span>
            <span><i class="garis" style="background:#f2c14e"></i>MA20</span>
            <span><i class="garis putus" style="border-color:#b794f6"></i>MA60</span>
            <span><i style="background:rgba(255,255,255,.09);border:1px solid rgba(255,255,255,.2)"></i>Area arsir = harga sideways</span>
            <span><i style="background:#22c98d"></i><i style="background:#ff5c72;margin-left:-3px"></i><i style="background:#969ca8;margin-left:-3px"></i>Intensitas: net beli / net jual / seimbang (pekat = &ge; 1,5&times; biasa, skala log)</span>
            <span><i style="background:rgba(47,181,165,.35);border:1px solid #2fb5a5"></i>Inventory big money (lot perkiraan)</span>
            <span><i class="garis putus" style="border-color:#e8873a"></i>Average cost di panel inventory (sumbu kanan)</span>
          </div>
          <div class="sme-fase-leg" id="smeFaseLeg"></div>
          <div class="sme-baca">
            <div class="sme-baca-j">Cara membaca LPM</div>
            <div><span class="ik n">&#8593;</span><b>Naik</b> = pemain besar terindikasi <b>akumulasi</b> (belanja)</div>
            <div><span class="ik t">&#8595;</span><b>Turun</b> = pemain besar terindikasi <b>distribusi</b> (jualan)</div>
            <div><span class="ik d">&#8212;</span><b>Datar</b> = tidak ada tekanan berarti</div>
            <div class="sme-baca-k">Paling bermakna bila LPM naik saat harga sideways (area arsir) atau turun (penyerapan): pemain besar menampung barang dari penjual kecil. LPM = net beli-jual seluruh broker yang ditimbang menurut rata-rata nilai per transaksinya dibanding rata-rata pasar hari itu (bobot 0–3); LPM belum terbukti memprediksi harga.</div>
          </div>
        </div></div>
      <div class="smi-kosong" id="smiKosong" hidden></div>
      <div id="smeIsi">
        <div class="sme-status" id="smeStatus"></div>
        <div class="rsk-cw sme-satu"><canvas id="smePx"></canvas></div>
      </div>
    </div>

    <div class="card qpop" id="intCard">
      <div class="chd"><div class="t">Intensitas Broker</div>
        <span class="adh-alat"><button type="button" class="vl-info adh-info" data-pop="intInfo" aria-expanded="false" aria-controls="intInfo">&#9432; keterangan</button><span class="chd-act" id="flIntTF"></span></span>
        <div class="adh-pop" id="intInfo" role="dialog" aria-label="Keterangan intensitas broker" hidden></div></div>
        <div class="chd">     
          <dl class="adh-kotak smk5" id="intKotak"></dl>
        </div>
        <div class="smi-cap">Peta intensitas <span>(sumbu x: porsi partisipasi, sumbu y: porsi beli, besar gelembung: ukuran tiket)</span></div>
        <div class="rsk-cw h300 int"><canvas id="intPeta"></canvas></div>
        <div class="smi-twrap"><table class="smi-t" id="intTab"></table></div>
    </div>

    <div class="rsk-badges" id="flowBadges"></div>

    <div class="card card-span-2">
      <div class="chd">
          <div class="chd-left">
            <div class="t">Broker Summary</div>
            <div class="h" id="flSumHd">&mdash;</div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('flowSummary', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('flowSummary', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
          <span class="chd-act" id="flSumTF"></span>
        </div>
      <div class="fl-actwrap">
        <div class="fl-actlbl">Broker Action
          <button class="note-btn" data-fold="flVerdict" aria-label="penjelasan">&#9432;</button>
        </div>
        <div class="fl-gauge"><div class="fl-track"><i id="flGaugeMark"></i></div>
          <div class="fl-scale"><span>Big Dist</span><span>Neutral</span><span>Big Acc</span></div>
        </div>
        <!-- kelas srcline sengaja tidak dipakai: collapseNotes hanya melipat catatan
             yang panjangnya di atas 150 karakter dan MENGHAPUS lipatan dari yang
             lebih pendek, sehingga vonis ini selalu terbuka kembali -->
        <div class="fl-verdict note-fold" id="flVerdict"></div>
      </div>
      <div class="fl-sumwrap table-scroll-wrapper">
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
      <div class="chd"><div class="t">Broker Flow</div><div class="h" id="flowBFHd">&mdash;</div><span class="chd-act" id="flBfTF"></span></div>
      <div class="fl-bfbar">
        <div class="fl-seg" id="flowMetric">
          <button class="on" data-m="val">Nilai</button><button data-m="vol">Volume</button>
        </div>
        <select id="flInvestorSel2" class="fl-sel" style="background:#161b22;color:#d0d7de;border:1px solid #30363d;padding:2px 8px;border-radius:6px;font-size:11px;cursor:pointer;margin-left:auto;margin-right:6px">
          <option value="ALL">All Investor</option>
          <option value="F">Foreign</option>
          <option value="D">Domestic</option>
        </select>
        <div class="fl-mkt-tabs" id="flMarketTabs2" style="display:inline-flex;gap:3px;align-items:center">
          <button type="button" class="btn" data-m="RG" style="font-size:10px;padding:3px 8px;border-radius:0">Pasar Reguler (RG)</button>
          <button type="button" class="btn" data-m="NG" style="font-size:10px;padding:3px 8px;border-radius:0">Pasar Nego (NG)</button>
          <button type="button" class="btn" data-m="ALL" style="font-size:10px;padding:3px 8px;border-radius:0">Semua Pasar</button>
        </div>
      </div>
      <div class="rsk-cw h300"><canvas id="flowBrokerChart"></canvas></div>
      <div class="fl-chips" id="flowChips"></div>
    </div>




    <div class="card card-span-2">
      <div class="chd">
          <div class="chd-left">
            <div class="t">Posisi &amp; P/L Broker</div>
            <div class="h" id="flPLHd"></div>
          </div>
          <div class="chd-scroll-arrows">
            <button @click="scrollCard('flPL', 'left')" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
            <button @click="scrollCard('flPL', 'right')" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
          </div>
          <span class="chd-act" id="flPLTF"></span>
        </div>
      <div class="fl-bfbar">
        <div class="fl-seg" id="flPLMode">
          <button class="on" data-m="all">Total</button>
          <button data-m="real">Realized</button>
          <button data-m="unreal">Unrealized</button>
        </div>
        <button class="note-btn" data-fold="flPLNote" aria-label="penjelasan">&#9432;</button>
      </div>
      <div class="fl-plexp note-fold" id="flPLNote"></div>
      <div class="fl-sumwrap table-scroll-wrapper"><table class="rsk-stat fl-sum fl-pl1" id="flPL"></table></div>
    </div>

    <div class="contents">
      
      <div class="card"><div class="chd"><div class="t">Asing vs Domestik · Kumulatif</div><div class="h">akumulasi net sepanjang periode</div></div><div class="rsk-cw h260"><canvas id="flOriginChart"></canvas></div></div>
      <div class="card"><div class="chd"><div class="t">Net per Golongan Broker</div><div class="h">institusi · ritel · campuran</div></div><div class="rsk-cw h260"><canvas id="flCohortChart"></canvas></div></div>
      
      <div class="card">
        <div class="chd"><div class="t">Net Flow vs Harga</div><div class="h">batang = net broker asing · garis = harga penutupan</div></div>
        <div class="rsk-cw h300"><canvas id="flNetPriceChart"></canvas></div>
      </div>

      <div class="card"><div class="chd"><div class="t">Rotasi Broker</div><div class="h">berbalik arah antar paruh periode</div></div><table class="rsk-stat" id="flRotasi"></table></div>
      <div class="card"><div class="chd"><div class="t">Mikrostruktur Aliran</div><div class="h">konsentrasi · momentum · lead-lag</div></div><table class="rsk-stat" id="flMicro"></table></div>
      
      <div class="card" id="flowAnalysisCard">
        <div class="chd"><div class="t">Analisis</div><div class="h">dibaca otomatis dari data broker dan aliran dana asing</div></div>
        <div id="flowAnalysis"></div>
      </div>
    </div>
  </div>
</div>
</template>

<style scope>
.adh-kotak.smk5{display:grid;grid-template-columns:repeat(5,minmax(0,1fr)) !important;gap:1px;background:var(--border,#23322d);
  border:1px solid var(--border,#23322d);border-radius:6px;overflow:hidden;margin:0 0 12px;padding:0}

.adh-kotak{display:grid;grid-template-columns:repeat(4,minmax(0,1fr)) !important;gap:1px;background:var(--border,#23322d);
  border:1px solid var(--border,#23322d);border-radius:6px;overflow:hidden;margin:0 0 12px;padding:0}
.adh-kotak div{background:var(--panel-alt,#09100e);padding:3px 4px;margin:0;display:flex;flex-direction:column;justify-content:center;align-items:center;gap:2px}
.adh-kotak dt{font-family:var(--font-sans,system-ui);font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:var(--text-dimmer,#7a808c);margin:0 0 3px;justify-content: center;}
.adh-kotak ddd{font-family:var(--font-sans,system-ui);font-size:14px;font-weight:600;color:var(--text,#e7efe9);margin:0;white-space:nowrap;font-variant-numeric:tabular-nums}

</style>
