<template>
  <div>
    <div class="layout">
      <div>
        <div class="panelHead">
          <h3>Investor Network</h3>
          <div><span class="muted small" id="netMeta"></span> <button class="btn" id="fitBtn" style="margin-left:8px">Re-center</button></div>
        </div>
        <div class="networkWrap">
          <div class="nethint">Panah menunjuk dari <b>pemilik → yang dimiliki</b>. Hover node untuk lihat % kepemilikan · scroll = zoom · drag area kosong = geser · drag bulatan = pindah · klik = fokus</div>
          <div class="netctrls">
            <div class="netbtn" id="netZoomIn">+</div>
            <div class="netbtn" id="netZoomOut">−</div>
            <div class="netbtn" id="netFit" title="Fit ke tengah">⤢</div>
          </div>
          <div class="netlegend">
            <span class="lg"><span class="dot" style="background:#40e07a"></span>Domestic</span>
            <span class="lg"><span class="dot" style="background:#ff5c67"></span>Foreign</span>
            <span class="lg"><span class="dot" style="background:#9b6cff"></span>Emiten/holdco</span>
            <span class="lg"><span class="dot" style="background:#f6c247"></span>Government</span>
            <span class="lg"><span class="dot" style="background:#e8b923;box-shadow:0 0 0 2px #7a5c12"></span>UBO</span>
            <span class="lg"><span class="dot" style="background:#8a6d1f;border:1.5px solid #e8b923"></span>Pengendali</span>
            <span class="lg" style="border-left:1px solid var(--line);padding-left:10px"><span class="dot" style="background:#8fa39b;border-radius:0;width:14px;height:0;border-top:2.5px solid #8fa39b"></span>kepemilikan (KSEI)</span>
            <span class="lg"><span class="dot" style="background:#e8b923;border-radius:0;width:14px;height:0;border-top:2px dashed #e8b923"></span>rantai proxy</span>
            <span class="lg"><span class="dot" style="background:#38bdf8;border-radius:0;width:14px;height:0;border-top:2px dotted #38bdf8"></span>analisa (non-KSEI)</span>
            <span class="lg"><span class="dot" style="background:#2dd4bf;border-radius:0;width:14px;height:0;border-top:2px solid #2dd4bf"></span>masuk/beli</span>
            <span class="lg"><span class="dot" style="background:#f59e0b;border-radius:0;width:14px;height:0;border-top:2px solid #f59e0b"></span>keluar/jual</span>
          </div>
          <svg class="svgnet" id="networkSvg"></svg>
          <div id="netTip"></div>
        </div>
      </div>
    </div>
    <div class="netInsightRow">
      <div class="cards" id="insightCards"></div>
      <div class="cards" id="insightCards2"></div>
    </div>
    <div class="twoCols" style="padding:16px 18px 18px">
      <div class="panel" style="box-shadow:none">
        <div class="panelHead"><h3>Owners of selected issuer</h3><span class="muted small" id="ownersMeta"></span></div>
        <div class="tableWrap"><table class="tbl" id="ownersTable"></table></div>
      </div>
      <div class="panel" style="box-shadow:none">
        <div class="panelHead"><h3>Holdings by selected entity</h3><span class="muted small" id="holdingsMeta"></span></div>
        <div class="tableWrap"><table class="tbl" id="holdingsTable"></table></div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted } from 'vue';

onMounted(() => {
    if (window.renderAll) {
        window.renderAll();
    }
});
</script>
